<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditService;
use App\Support\Messagerie;
use App\Support\Mfa;
use App\Support\Organisations\Contexte;
use App\Support\Parametres;
use App\Support\SessionApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Hash bcrypt (coût 12) utilisé pour le hachage factice anti-timing au login.
     * Sa seule fonction est de faire travailler bcrypt quand l'email est inconnu ;
     * il ne correspond à aucun mot de passe réel.
     */
    private const HASH_FACTICE = '$2y$12$zCYxJ0ykvFyUeiSoV60tUuSo27cxsuLEfCcKzq0PzVnUNrQOa6LKe';

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // Une adresse identifie un compte sur toute la plateforme ; l'organisation en découle.
        $user = Contexte::plateforme(fn () => User::where('email', Str::lower(trim((string) $request->email)))->first());

        // Anti-énumération : on exécute TOUJOURS un hachage, même si l'utilisateur est
        // introuvable, pour égaliser le temps de réponse (sinon le coût bcrypt distingue
        // un email connu d'un email inconnu — timing oracle).
        $motDePasseValide = $user
            ? Hash::check($request->password, $user->password)
            : Hash::check($request->password, self::HASH_FACTICE);

        // Message unique : ne jamais révéler si l'email existe ni si le compte est désactivé.
        if (! $user || ! $motDePasseValide || ! $user->actif) {
            $this->tracerEchec($user, $request, match (true) {
                ! $user => 'compte inconnu',
                ! $motDePasseValide => 'mot de passe incorrect',
                default => 'compte désactivé',
            });

            throw ValidationException::withMessages([
                'email' => ['Identifiants incorrects.'],
            ]);
        }

        // Second facteur activé : le mot de passe seul n'ouvre pas de session.
        if ($user->mfaActive()) {
            return $this->success(['mfa_requise' => true, 'defi' => Mfa::defi($user)]);
        }

        return Contexte::pourUtilisateur($user, fn () => SessionApi::ouvrir($user, $request));
    }

    /** Deuxième étape de la connexion : code de l'application, ou code de secours. */
    public function verifierMfa(Request $request): JsonResponse
    {
        $request->validate(['defi' => 'required|string', 'code' => 'required|string|max:20']);

        $user = Contexte::plateforme(fn () => Mfa::compteDuDefi((string) $request->input('defi')));
        if (! $user || ! $user->actif || ! $user->mfaActive()) {
            throw ValidationException::withMessages(['defi' => ['Connexion expirée : saisissez de nouveau votre mot de passe.']]);
        }

        return Contexte::pourUtilisateur($user, function () use ($user, $request) {
            if (! Mfa::verifier($user, (string) $request->input('code'))) {
                $this->tracerEchec($user, $request, 'code de vérification incorrect');

                throw ValidationException::withMessages(['code' => ['Code incorrect ou déjà utilisé.']]);
            }

            return SessionApi::ouvrir($user->refresh(), $request);
        });
    }

    /** Secret et QR code à scanner. Refusé si la double authentification est déjà active. */
    public function preparerMfa(Request $request): JsonResponse
    {
        abort_if($request->user()->mfaActive(), 409, 'La double authentification est déjà active.');

        return $this->success(Mfa::preparer($request->user()));
    }

    /** Active la double authentification et montre, une seule fois, les codes de secours. */
    public function activerMfa(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string|max:20']);
        $user = $request->user();
        abort_if($user->mfaActive(), 409, 'La double authentification est déjà active.');

        $codes = Mfa::activer($user, (string) $request->input('code'));
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => ['Code incorrect : vérifiez l’heure de votre téléphone et réessayez.']]);
        }

        AuditService::log($user, 'MFA_ACTIVATION', 'session', $user->id, ['email' => $user->email]);

        return $this->success(['codes_secours' => $codes], 'Double authentification activée.');
    }

    /**
     * Paramètres › Sécurité « Journaliser les connexions » : trace l'échec dans le journal
     * de l'organisation du compte. Un compte inconnu n'appartient à aucune : l'essai va au
     * journal technique, sans l'adresse saisie.
     */
    private function tracerEchec(?User $user, Request $request, string $motif): void
    {
        if ($user === null) {
            Log::notice('Connexion refusée : compte inconnu.', ['ip' => $request->ip()]);

            return;
        }

        Contexte::pourUtilisateur($user, function () use ($user, $motif) {
            if (Parametres::journaliserConnexions()) {
                AuditService::log($user, 'LOGIN_ECHEC', 'session', null, ['email' => $user->email, 'motif' => $motif]);
            }
        });
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return SessionApi::fermer($this->success(null, 'Deconnexion reussie.'));
    }

    /**
     * Changement de mot de passe par l'utilisateur lui-même.
     * Lève l'indicateur must_change_password et révoque les autres sessions
     * (le token courant est conservé pour ne pas déconnecter l'utilisateur).
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', PasswordRule::defaults()],
        ]);

        $user = $request->user();

        if (! Hash::check($request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Mot de passe actuel incorrect.'],
            ]);
        }

        // Valeur en clair : le cast 'hashed' du modèle User se charge du hachage
        // (même convention que UserController). Un Hash::make préalable ferait
        // dépendre l'enregistrement de la tolérance du cast aux valeurs déjà hachées.
        $user->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
        ])->save();

        // Révoque toutes les autres sessions, conserve le token courant.
        // (En contexte de test, le token courant est transient et n'a pas d'id.)
        $courant = $request->user()->currentAccessToken();
        $autres = $user->tokens();
        if ($courant instanceof PersonalAccessToken) {
            $autres->where('id', '!=', $courant->id);
        }
        $autres->delete();

        // Événement de sécurité tracé (comme le login), sans jamais journaliser le secret.
        AuditService::log($user, 'PWD_CHANGE', 'session', $user->id, ['email' => $user->email]);

        return $this->success(null, 'Mot de passe mis à jour.');
    }

    public function me(Request $request): JsonResponse
    {
        // La fiche agent préremplit la demande de mission, le plus souvent faite pour soi.
        $user = $request->user()->loadMissing('agent');

        // Une session reprise au rechargement doit savoir si l'enrôlement reste à faire.
        return $this->success((new UserResource($user))->resolve($request) + [
            'mfa_a_activer' => ! $user->mfaActive() && Mfa::exigeePour($user),
        ]);
    }

    /** Liste des permissions effectives de l'utilisateur courant (pilote l'UI). */
    public function permissions(Request $request): JsonResponse
    {
        return $this->success($request->user()->permissions());
    }

    public function sendResetLink(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);

        // Anti-énumération : on déclenche l'envoi mais on renvoie TOUJOURS la même réponse,
        // que l'email existe ou non (ne pas révéler l'existence d'un compte).
        $email = ['email' => Str::lower(trim((string) $request->input('email')))];
        $user = Contexte::plateforme(fn () => User::where($email)->first());

        if ($user !== null) {
            Contexte::pourUtilisateur($user, function () use ($email) {
                Messagerie::appliquer(); // serveur et expéditeur de Paramètres › Messagerie
                Password::sendResetLink($email);
            });
        }

        return $this->success(null, 'Si un compte existe pour cette adresse e-mail, un lien de réinitialisation a été envoyé.');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Contexte::plateforme(fn () => Password::reset(
            ['email' => Str::lower(trim((string) $request->input('email')))]
                + $request->only('password', 'password_confirmation', 'token'),
            fn (User $user, string $password) => Contexte::pourUtilisateur($user, function () use ($user, $password) {
                // Valeur en clair : le cast 'hashed' du modèle hache (pas de double hachage).
                $user->forceFill([
                    'password' => $password,
                    // L'utilisateur vient de choisir son mot de passe : le verrou de
                    // changement forcé (posé à une réinitialisation admin) est levé.
                    'must_change_password' => false,
                ])->save();

                // Une réinitialisation invalide TOUS les accès en cours : on révoque
                // l'ensemble des tokens (un reset fait souvent suite à une compromission).
                $user->tokens()->delete();

                // Événement de sécurité tracé dans le journal d'audit (jamais le secret).
                AuditService::log($user, 'PWD_RESET', 'session', $user->id, ['email' => $user->email]);
            })
        ));

        if ($status === Password::PASSWORD_RESET) {
            return $this->success(null, 'Mot de passe réinitialisé avec succès.');
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}

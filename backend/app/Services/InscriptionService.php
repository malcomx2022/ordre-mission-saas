<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\Organisation;
use App\Models\User;
use App\Support\JetonChiffre;
use App\Support\Messagerie;
use App\Support\Organisations\Contexte;
use App\Support\Parametres;
use App\Support\Pays;
use App\Support\PermissionRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Entrée dans la plateforme : une organisation s'inscrit elle-même, puis invite ses membres.
 *
 * Rien n'est créé tant que l'adresse n'est pas prouvée par le lien reçu. Les liens portent un
 * jeton chiffré placé après le « # » : il n'apparaît dans aucun journal de serveur.
 */
class InscriptionService
{
    private const HEURES_INSCRIPTION = 48;

    private const JOURS_INVITATION = 7;

    public function __construct(private readonly OrganisationService $organisations) {}

    // ── Organisation ──

    /** Envoie le lien de confirmation. La réponse est la même que l'adresse soit connue ou non. */
    public function demander(array $data): void
    {
        $email = Str::lower(trim($data['email']));
        $connue = Contexte::plateforme(fn () => User::where('email', $email)->exists());

        $this->ecrire($email, 'Confirmez votre inscription', $connue
            ? "Vous avez demandé à inscrire « {$data['organisation']} », mais cette adresse a déjà un compte.\n\nConnectez-vous : ".$this->lien('/login')."\n\nPour ouvrir une autre organisation, utilisez une autre adresse."
            : "Bonjour {$data['nom']},\n\nConfirmez l’inscription de « {$data['organisation']} » et choisissez votre mot de passe :\n\n"
                .$this->lien('/inscription/confirmer#'.JetonChiffre::emettre('inscription', [...array_intersect_key($data, array_flip(['organisation', 'sigle', 'pays', 'modele', 'nom'])), 'email' => $email], self::HEURES_INSCRIPTION * 60))
                ."\n\nCe lien est valable ".self::HEURES_INSCRIPTION.' heures. Si vous n’êtes pas à l’origine de cette demande, ignorez ce message : rien n’a été créé.');
    }

    /** @return array{organisation:string, email:string, nom:string} */
    public function lireInscription(string $jeton): array
    {
        $d = JetonChiffre::lire('inscription', $jeton) ?? $this->lienPerime('jeton');

        return ['organisation' => $d['organisation'], 'email' => $d['email'], 'nom' => $d['nom']];
    }

    /** @return array{organisation:Organisation, admin:User} */
    public function confirmer(string $jeton, string $motDePasse): array
    {
        $d = JetonChiffre::lire('inscription', $jeton) ?? $this->lienPerime('jeton');

        return DB::transaction(function () use ($d, $motDePasse) {
            // Deux clics simultanés sur le même lien : le second attend, puis trouve le compte.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['inscription:'.$d['email']]);
            if (Contexte::plateforme(fn () => User::where('email', $d['email'])->exists())) {
                throw ValidationException::withMessages(['jeton' => ['Cette inscription est déjà confirmée : connectez-vous.']]);
            }

            return $this->organisations->creer([
                'code' => $this->organisations->codeLibre(($d['sigle'] ?? null) ?: $d['organisation']),
                'nom' => $d['organisation'], 'sigle' => $d['sigle'] ?? null, 'modele' => $d['modele'], 'pays' => $d['pays'] ?? Pays::origine(),
                'admin_name' => $d['nom'], 'admin_email' => $d['email'], 'admin_password' => $motDePasse,
            ]);
        });
    }

    // ── Membres ──

    /** Invite une adresse ; une invitation encore ouverte pour la même adresse est remplacée. */
    public function inviter(string $email, string $role, ?int $agent, User $auteur): Invitation
    {
        return DB::transaction(function () use ($email, $role, $agent, $auteur) {
            app(AbonnementService::class)->exigerCompte();
            $email = Str::lower(trim($email));
            Invitation::where('email', $email)->whereNull('acceptee_le')->whereNull('revoquee_le')->update(['revoquee_le' => now()]);

            $secret = Str::random(48);
            $invitation = Invitation::create([
                'email' => $email, 'role' => $role, 'agent_id' => $agent, 'secret' => hash('sha256', $secret),
                'invitee_par' => $auteur->id, 'invitee_par_nom' => $auteur->name, 'expire_le' => now()->addDays(self::JOURS_INVITATION),
            ]);
            AuditService::log($auteur, 'INVITE_USER', 'invitation', $invitation->id, ['email' => $email, 'role' => $role]);

            $organisation = Organisation::findOrFail(Contexte::exiger());
            $profil = app(PermissionRepository::class)->libelle($role);
            $lien = $this->lien('/invitation#'.JetonChiffre::emettre('invitation', ['organisation' => $organisation->id, 'id' => $invitation->id, 'secret' => $secret], self::JOURS_INVITATION * 24 * 60));
            DB::afterCommit(fn () => $this->ecrire($email, "Invitation à rejoindre {$organisation->nom}",
                "Bonjour,\n\n{$auteur->name} vous invite à rejoindre {$organisation->nom} avec le profil « {$profil} ».\n\nCréez votre compte :\n\n{$lien}\n\nCe lien est valable ".self::JOURS_INVITATION.' jours et ne sert qu’une fois.'));

            return $invitation;
        });
    }

    public function revoquer(Invitation $invitation, User $auteur): void
    {
        if ($invitation->acceptee_le !== null) {
            throw ValidationException::withMessages(['invitation' => ['Cette invitation est déjà acceptée.']]);
        }
        $invitation->update(['revoquee_le' => now()]);
        AuditService::log($auteur, 'REVOKE_INVITATION', 'invitation', $invitation->id, ['email' => $invitation->email]);
    }

    /** @return array{organisation:string, email:string, profil:string} */
    public function lireInvitation(string $jeton): array
    {
        return $this->avecInvitation($jeton, fn (Invitation $i, Organisation $o) => [
            'organisation' => $o->nom, 'email' => $i->email, 'profil' => app(PermissionRepository::class)->libelle($i->role),
        ]);
    }

    public function accepter(string $jeton, string $nom, string $motDePasse): User
    {
        return $this->avecInvitation($jeton, fn (Invitation $vue) => DB::transaction(function () use ($vue, $nom, $motDePasse) {
            $i = Invitation::lockForUpdate()->findOrFail($vue->id);
            if ($i->acceptee_le !== null || $i->revoquee_le !== null) {
                $this->lienPerime('jeton');
            }
            if (Contexte::plateforme(fn () => User::where('email', $i->email)->exists())) {
                throw ValidationException::withMessages(['jeton' => ['Cette adresse a déjà un compte : connectez-vous.']]);
            }

            app(AbonnementService::class)->exigerCompte();

            // Fiche rattachée entre-temps à un autre compte : on ne la prend pas.
            $agent = $i->agent_id !== null && User::where('agent_id', $i->agent_id)->doesntExist() ? $i->agent_id : null;
            $user = new User(['name' => $nom, 'email' => $i->email, 'password' => $motDePasse, 'agent_id' => $agent, 'cree_par' => $i->invitee_par]);
            $user->forceFill(['role' => $i->role, 'actif' => true, 'must_change_password' => false])->save();
            $i->update(['acceptee_le' => now()]);
            AuditService::log($user, 'ACCEPT_INVITATION', 'user', $user->id, ['email' => $user->email, 'role' => $user->role, 'invite_par' => $i->invitee_par_nom]);

            return $user;
        }));
    }

    private function avecInvitation(string $jeton, \Closure $action): mixed
    {
        $d = JetonChiffre::lire('invitation', $jeton) ?? $this->lienPerime('jeton');
        $organisation = Contexte::plateforme(fn () => Organisation::where('actif', true)->find($d['organisation'])) ?? $this->lienPerime('jeton');

        return Contexte::pour($organisation->id, function () use ($d, $organisation, $action) {
            $i = Invitation::whereNull('acceptee_le')->whereNull('revoquee_le')->where('expire_le', '>', now())->find($d['id']);
            // Un rôle personnalisé supprimé depuis l'invitation ne donne plus d'accès.
            if ($i === null || ! hash_equals($i->secret, hash('sha256', $d['secret'])) || ! app(PermissionRepository::class)->roleExiste($i->role)) {
                $this->lienPerime('jeton');
            }

            return $action($i, $organisation);
        });
    }

    private function lienPerime(string $champ): never
    {
        throw ValidationException::withMessages([$champ => ['Ce lien n’est plus valable. Demandez-en un nouveau.']]);
    }

    private function lien(string $chemin): string
    {
        return rtrim((string) config('app.frontend_url'), '/').$chemin;
    }

    /** Un serveur de messagerie en panne ne doit ni bloquer l'écran ni révéler quoi que ce soit : il est journalisé. */
    private function ecrire(string $a, string $sujet, string $texte): void
    {
        Messagerie::appliquer();
        try {
            Mail::raw($texte."\n\n".Parametres::nomApplication(), fn ($m) => $m->to($a)->subject($sujet));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}

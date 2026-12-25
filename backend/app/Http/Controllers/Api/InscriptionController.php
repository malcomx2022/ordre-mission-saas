<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Rules\EmailDisponible;
use App\Services\InscriptionService;
use App\Services\PaysService;
use App\Support\Pays;
use App\Support\PermissionRepository;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Inscription d'une organisation, invitation de ses membres. */
class InscriptionController extends Controller
{
    /** Repris dans un e-mail envoyé à une adresse non vérifiée : ni lien, ni retour à la ligne. */
    private const TEXTE_SIMPLE = 'not_regex:~(://|www\.|[\r\n<>])~i';

    public function __construct(private readonly InscriptionService $service) {}

    public function modeles(): JsonResponse
    {
        return $this->success([
            'ouverte' => (bool) config('plateforme.inscription_ouverte'),
            'modeles' => collect(config('modeles_organisation'))->map(fn (array $m, string $code) => ['code' => $code, 'libelle' => $m['libelle'], 'description' => $m['description'], 'pays' => $m['pays'] ?? null])->values(),
            'pays' => array_map(fn (string $code) => ['code' => $code, 'nom' => config("pays.{$code}.nom"), 'devise' => config("pays.{$code}.devise")], app(PaysService::class)->ouverts()),
            'pays_defaut' => Pays::origine(),
        ]);
    }

    public function demander(Request $request): JsonResponse
    {
        $this->exigerOuverte();
        $data = $request->validate([
            'organisation' => ['required', 'string', 'min:2', 'max:150', self::TEXTE_SIMPLE],
            'sigle' => ['nullable', 'string', 'max:30', self::TEXTE_SIMPLE],
            'modele' => ['required', Rule::in(array_keys(config('modeles_organisation')))],
            'nom' => ['required', 'string', 'max:255', self::TEXTE_SIMPLE],
            'email' => ['required', 'email', 'max:255'],
            'pays' => ['sometimes', 'string', 'size:2'],
        ]);
        app(PaysService::class)->exigerOuvert($data['pays'] ?? Pays::origine(), $data['modele']);
        $this->service->demander($data);

        return $this->success(null, 'Consultez votre messagerie : un lien vous attend pour terminer l’inscription.');
    }

    public function lire(Request $request): JsonResponse
    {
        return $this->success($this->service->lireInscription($request->validate(['jeton' => 'required|string|max:4000'])['jeton']));
    }

    public function confirmer(Request $request): JsonResponse
    {
        $this->exigerOuverte();
        $data = $request->validate(['jeton' => 'required|string|max:4000', 'password' => ['required', 'string', 'confirmed', Password::defaults()]]);
        $r = $this->service->confirmer($data['jeton'], $data['password']);

        return $this->created(['organisation' => $r['organisation']->nom, 'code' => $r['organisation']->code, 'email' => $r['admin']->email], 'Votre organisation est prête : connectez-vous.');
    }

    public function lireInvitation(Request $request): JsonResponse
    {
        return $this->success($this->service->lireInvitation($request->validate(['jeton' => 'required|string|max:4000'])['jeton']));
    }

    public function accepterInvitation(Request $request): JsonResponse
    {
        $data = $request->validate(['jeton' => 'required|string|max:4000', 'nom' => 'required|string|max:255', 'password' => ['required', 'string', 'confirmed', Password::defaults()]]);
        $user = $this->service->accepter($data['jeton'], $data['nom'], $data['password']);

        return $this->created(['email' => $user->email], 'Votre compte est prêt : connectez-vous.');
    }

    // ── Gestion des invitations (utilisateurs.gerer) ──

    public function invitations(): JsonResponse
    {
        return $this->success(Invitation::latest('id')->limit(100)->get()->map(fn (Invitation $i) => $this->presenter($i)));
    }

    public function inviter(Request $request, PermissionRepository $profils): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', new EmailDisponible],
            'role' => ['required', Rule::in($profils->codes())],
            'agent_id' => 'nullable|integer|exists:agents,id|unique:users,agent_id',
        ], ['agent_id.unique' => 'Cette fiche agent est déjà rattachée à un compte.']);
        // Même règle que la création de compte : seul un super administrateur en désigne un autre.
        abort_if($data['role'] === Permissions::SUPER_ADMIN && ! $request->user()->hasPermission(Permissions::SUPERADMINS_GERER), 403, 'Seul un super administrateur peut inviter un super administrateur.');

        return $this->created($this->presenter($this->service->inviter($data['email'], $data['role'], $data['agent_id'] ?? null, $request->user())), 'Invitation envoyée.');
    }

    public function revoquer(Request $request, Invitation $invitation): JsonResponse
    {
        $this->service->revoquer($invitation, $request->user());

        return $this->success($this->presenter($invitation), 'Invitation révoquée.');
    }

    private function presenter(Invitation $i): array
    {
        return [
            'id' => $i->id, 'email' => $i->email, 'role' => $i->role, 'role_libelle' => app(PermissionRepository::class)->libelle($i->role),
            'invitee_par' => $i->invitee_par_nom, 'expire_le' => $i->expire_le->toISOString(), 'created_at' => $i->created_at->toISOString(),
            'etat' => match (true) {
                $i->acceptee_le !== null => 'ACCEPTEE', $i->revoquee_le !== null => 'REVOQUEE', $i->expire_le->isPast() => 'EXPIREE', default => 'EN_ATTENTE',
            },
        ];
    }

    private function exigerOuverte(): void
    {
        abort_unless(config('plateforme.inscription_ouverte'), 403, 'Les inscriptions sont fermées : adressez-vous à l’exploitant de la plateforme.');
    }
}

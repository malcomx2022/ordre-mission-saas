<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Circuit;
use App\Models\Delegation;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CircuitService;
use App\Support\PermissionRepository;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Circuit d'approbation (brouillon, essai, publication) et délégations temporaires. */
class CircuitController extends Controller
{
    public function __construct(private readonly CircuitService $service, private readonly PermissionRepository $profils) {}

    public function show(): JsonResponse
    {
        $brouillon = Circuit::with('etapes.utilisateur')->where('statut', 'BROUILLON')->first();

        return $this->success([
            'publie' => ($publie = $this->service->publie()) ? $this->presenter($publie) : null,
            'brouillon' => $brouillon ? $this->presenter($brouillon) : null,
            // Seuls les profils et les comptes capables d'approuver peuvent être désignés.
            'profils' => collect($this->profils->codes())
                ->filter(fn (string $r) => $r === Permissions::SUPER_ADMIN || in_array(Permissions::DEMANDES_APPROUVER, $this->profils->pour($r), true))
                ->map(fn (string $r) => ['code' => $r, 'libelle' => $this->profils->libelle($r)])->values(),
            'comptes' => $this->habilites()->map(fn (User $u) => ['id' => $u->id, 'nom' => $u->name, 'profil' => $this->profils->libelle($u->role)])->values(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $circuit = $this->service->enregistrer($request->validate($this->regles())['etapes'], $request->user());

        return $this->success($this->presenter($circuit), 'Brouillon du circuit enregistré.');
    }

    public function publier(Request $request): JsonResponse
    {
        return $this->success($this->presenter($this->service->publier($request->user())), 'Circuit publié : il s’applique aux prochaines demandes.');
    }

    /** Abandonne le brouillon ; le circuit publié ne bouge pas. */
    public function abandonner(Request $request): JsonResponse
    {
        if ($brouillon = Circuit::where('statut', 'BROUILLON')->first()) {
            $brouillon->delete();
            AuditService::log($request->user(), 'DISCARD_CIRCUIT', 'circuit', $brouillon->id, ['version' => $brouillon->version]);
        }

        return $this->success(null, 'Modifications abandonnées.');
    }

    /** Essai d'une demande fictive sur le brouillon, ou à défaut sur le circuit publié. */
    public function simuler(Request $request): JsonResponse
    {
        $data = $request->validate([
            'montant' => 'required|integer|min:0|max:100000000000', 'zone_code' => 'required|string|exists:zones_geographiques,code',
            'projet_id' => 'nullable|integer|exists:projets,id', 'agent_id' => 'nullable|integer|exists:agents,id',
        ]);
        $circuit = Circuit::with('etapes.utilisateur')->where('statut', 'BROUILLON')->first() ?? $this->service->publie();
        abort_if($circuit === null, 422, 'Aucun circuit à essayer.');

        return $this->success([
            'version' => $circuit->version, 'statut' => $circuit->statut, 'anomalies' => $this->service->anomalies($circuit),
            'etapes' => $this->service->simuler($circuit, $data['montant'], $data['zone_code'], $data['projet_id'] ?? null, isset($data['agent_id']) ? Agent::find($data['agent_id']) : null),
        ]);
    }

    // ── Délégations : chacun délègue ses propres approbations ──

    public function delegations(Request $request): JsonResponse
    {
        $moi = $request->user()->id;

        return $this->success([
            'delegations' => Delegation::with(['delegant', 'delegataire'])->where(fn ($q) => $q->where('delegant_id', $moi)->orWhere('delegataire_id', $moi))
                ->latest('du')->latest('id')->limit(50)->get()->map(fn (Delegation $d) => $this->presenterDelegation($d, $moi)),
            'delegataires' => $this->habilites()->reject(fn (User $u) => $u->id === $moi)->map(fn (User $u) => ['id' => $u->id, 'nom' => $u->name])->values(),
        ]);
    }

    public function deleguer(Request $request): JsonResponse
    {
        $moi = $request->user();
        $data = $request->validate([
            'delegataire_id' => ['required', 'integer', Rule::exists('users', 'id'), Rule::notIn([$moi->id])],
            'du' => 'required|date|after_or_equal:today',
            'au' => 'required|date|after_or_equal:du|before_or_equal:'.now()->addYear()->toDateString(),
            'motif' => 'required|string|min:3|max:250',
        ], ['delegataire_id.not_in' => 'Choisissez une autre personne que vous.']);

        if (! $this->habilites()->contains('id', $data['delegataire_id'])) {
            throw ValidationException::withMessages(['delegataire_id' => ['Cette personne n’a pas le droit d’approuver des demandes.']]);
        }
        if (Delegation::where('delegant_id', $moi->id)->whereNull('revoquee_le')->whereDate('du', '<=', $data['au'])->whereDate('au', '>=', $data['du'])->exists()) {
            throw ValidationException::withMessages(['du' => ['Une de vos délégations couvre déjà ces dates : révoquez-la d’abord.']]);
        }

        $d = Delegation::create($data + ['delegant_id' => $moi->id]);
        AuditService::log($moi, 'CREATE_DELEGATION', 'delegation', $d->id, ['a' => $d->delegataire->name, 'du' => $data['du'], 'au' => $data['au'], 'motif' => $data['motif']]);

        return $this->created($this->presenterDelegation($d, $moi->id), 'Délégation enregistrée.');
    }

    public function revoquerDelegation(Request $request, Delegation $delegation): JsonResponse
    {
        abort_unless($delegation->delegant_id === $request->user()->id, 404);
        if ($delegation->revoquee_le === null) {
            $delegation->update(['revoquee_le' => now()]);
            AuditService::log($request->user(), 'REVOKE_DELEGATION', 'delegation', $delegation->id, ['a' => $delegation->delegataire->name]);
        }

        return $this->success($this->presenterDelegation($delegation, $request->user()->id), 'Délégation révoquée.');
    }

    private function habilites()
    {
        return User::where('actif', true)->with('permissionOverrides')->orderBy('name')->get()->filter(fn (User $u) => $u->hasPermission(Permissions::DEMANDES_APPROUVER));
    }

    private function regles(): array
    {
        return [
            'etapes' => 'required|array|min:1|max:10',
            'etapes.*.libelle' => 'required|string|max:120',
            'etapes.*.approbateur' => 'required|in:RESPONSABLE,ROLE,UTILISATEUR',
            'etapes.*.role' => ['nullable', 'required_if:etapes.*.approbateur,ROLE', Rule::in($this->profils->codes())],
            'etapes.*.utilisateur_id' => 'nullable|required_if:etapes.*.approbateur,UTILISATEUR|integer|exists:users,id',
            'etapes.*.montant_min' => 'nullable|integer|min:0|max:100000000000',
            'etapes.*.zones' => 'sometimes|array',
            'etapes.*.zones.*' => 'string|exists:zones_geographiques,code',
            'etapes.*.projets' => 'sometimes|array',
            'etapes.*.projets.*' => 'integer|exists:projets,id',
            'etapes.*.sur_projet' => 'sometimes|boolean',
        ];
    }

    private function presenter(Circuit $c): array
    {
        return [
            'version' => $c->version, 'statut' => $c->statut, 'publie_le' => $c->publie_le?->toISOString(), 'publie_par' => $c->publie_par_nom,
            'anomalies' => $this->service->anomalies($c),
            'etapes' => $c->etapes->map(fn ($e) => [
                'rang' => $e->rang, 'libelle' => $e->libelle, 'approbateur' => $e->approbateur, 'role' => $e->role, 'utilisateur_id' => $e->utilisateur_id,
                'montant_min' => $e->montant_min, 'zones' => $e->zones, 'projets' => $e->projets, 'sur_projet' => $e->sur_projet,
            ]),
        ];
    }

    private function presenterDelegation(Delegation $d, int $moi): array
    {
        return [
            'id' => $d->id, 'de' => $d->delegant->name, 'a' => $d->delegataire->name, 'du' => $d->du->toDateString(), 'au' => $d->au->toDateString(),
            'motif' => $d->motif, 'donnee' => $d->delegant_id === $moi,
            'etat' => match (true) {
                $d->revoquee_le !== null => 'REVOQUEE', $d->au->lt(today()) => 'TERMINEE', $d->du->gt(today()) => 'A_VENIR', default => 'EN_COURS',
            },
        ];
    }
}

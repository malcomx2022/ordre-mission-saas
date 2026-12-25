<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DemandeRequest;
use App\Http\Resources\DemandeResource;
use App\Models\Agent;
use App\Models\Demande;
use App\Models\DocumentEmis;
use App\Models\Mission;
use App\Models\User;
use App\Services\AbonnementService;
use App\Services\ChevauchementService;
use App\Services\CircuitService;
use App\Services\DemandeService;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Demandes de mission et avenants. Chacun voit les siennes et celles qu'il doit décider ; `demandes.consulter` ouvre toutes les autres. */
class DemandeController extends Controller
{
    private const DETAIL = ['participants.agent', 'etapes', 'livrables', 'approbations.utilisateur', 'demandeur'];

    public function __construct(
        private readonly DemandeService $service,
        private readonly CircuitService $circuits,
        private readonly ChevauchementService $chevauchements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vue' => 'sometimes|in:mes,a_decider,toutes',
            'statut' => 'sometimes|in:BROUILLON,SOUMISE,A_CORRIGER,APPROUVEE,REFUSEE,ANNULEE',
            'recherche' => 'nullable|string|max:100',
        ]);
        $user = $request->user();

        if (($data['vue'] ?? 'mes') === 'a_decider') {
            $attente = $user->hasPermission(Permissions::DEMANDES_APPROUVER) ? $this->service->aDecider($user) : collect();

            return $this->success(DemandeResource::collection($attente)->resolve($request));
        }

        $toutes = ($data['vue'] ?? 'mes') === 'toutes' && $user->hasPermission(Permissions::DEMANDES_CONSULTER);
        $demandes = Demande::with('approbations')
            // Un brouillon reste à son auteur : il n'a encore rien demandé.
            ->when($toutes, fn ($q) => $q->where(fn ($q) => $q->where('statut', '!=', 'BROUILLON')->orWhere('demandeur_id', $user->id)))
            ->when(! $toutes, fn ($q) => $q->where('demandeur_id', $user->id))
            ->when($data['statut'] ?? null, fn ($q, $s) => $q->where('statut', $s))
            ->when($data['recherche'] ?? null, fn ($q, $r) => $q->where(fn ($q) => $q->where('numero', 'ilike', "%{$r}%")->orWhere('objet', 'ilike', "%{$r}%")->orWhere('destination', 'ilike', "%{$r}%")->orWhere('demandeur_nom', 'ilike', "%{$r}%")))
            ->latest('id')->paginate($this->getPerPage($request));

        return DemandeResource::collection($demandes)->response();
    }

    public function show(Request $request, Demande $demande): JsonResponse
    {
        return $this->detail($request, $this->visible($demande, $request->user()));
    }

    public function store(DemandeRequest $request): JsonResponse
    {
        app(AbonnementService::class)->exigerMission();

        return $this->detail($request, $this->service->creer($request->validated(), $request->user()), 'Brouillon enregistré.', 201);
    }

    public function update(DemandeRequest $request, Demande $demande): JsonResponse
    {
        return $this->detail($request, $this->service->modifier($this->sienne($demande, $request->user()), $request->validated(), $request->user()), 'Demande enregistrée.');
    }

    public function soumettre(Request $request, Demande $demande): JsonResponse
    {
        return $this->detail($request, $this->service->soumettre($this->sienne($demande, $request->user()), $request->user()), 'Demande envoyée.');
    }

    public function annuler(Request $request, Demande $demande): JsonResponse
    {
        return $this->detail($request, $this->service->annuler($this->sienne($demande, $request->user()), $request->user()), 'Demande annulée.');
    }

    public function decider(Request $request, Demande $demande): JsonResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:APPROUVEE,REFUSEE,CORRECTION',
            'commentaire' => 'nullable|required_unless:decision,APPROUVEE|string|max:1000',
        ], ['commentaire.required_unless' => 'Indiquez le motif : le demandeur le recevra.']);
        $demande = $this->service->decider($this->visible($demande, $request->user()), $data['decision'], $data['commentaire'] ?? null, $request->user());

        return $this->detail($request, $demande, match ($data['decision']) {
            'APPROUVEE' => $demande->statut === 'APPROUVEE' ? 'Demande approuvée : ordres de mission émis.' : 'Étape approuvée.',
            'REFUSEE' => 'Demande refusée.',
            default => 'Demande renvoyée pour correction.',
        });
    }

    /** Personnes que l'on peut envoyer en mission : identité seulement, sans salaire ni téléphone. */
    public function agents(Request $request): JsonResponse
    {
        $q = trim($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');

        return $this->success(Agent::where('actif', true)
            ->when($q !== '', fn ($r) => $r->where(fn ($r) => $r->where('nom', 'ilike', "%{$q}%")->orWhere('prenoms', 'ilike', "%{$q}%")->orWhere('matricule', 'ilike', "%{$q}%")))
            ->orderBy('nom')->orderBy('prenoms')->limit(20)->get()
            ->map(fn (Agent $a) => ['id' => $a->id, 'nom' => $a->nom_complet, 'matricule' => $a->matricule]));
    }

    /** Alerte avant envoi : ces personnes sont-elles déjà en mission à ces dates ? */
    public function chevauchements(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agents' => 'required|array|max:50', 'agents.*' => 'integer',
            'date_depart' => 'required|date', 'date_retour' => 'required|date|after_or_equal:date_depart', 'demande_id' => 'nullable|integer',
        ]);
        $demande = isset($data['demande_id']) ? Demande::find($data['demande_id']) : null;

        return $this->success($this->alertes($request->user(), $data['agents'], $data['date_depart'], $data['date_retour'], $demande?->mission_id, $demande?->id));
    }

    public function avenant(Request $request, Mission $mission): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission(Permissions::DEMANDES_CONSULTER)
            || $mission->demandes()->where('demandeur_id', $user->id)->exists()
            || ($user->agent_id !== null && $mission->ordresMission()->where('agent_id', $user->agent_id)->exists()), 404);

        return $this->detail($request, $this->service->ouvrirAvenant($mission, $user), 'Avenant ouvert : modifiez les dates, le lieu ou l’itinéraire, puis envoyez-le.', 201);
    }

    public function annulerMission(Request $request, Mission $mission): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|min:5|max:1000']);
        $this->service->annulerMission($mission, $data['motif'], $request->user());

        return $this->success(null, 'Mission annulée : ses ordres ne sont plus valables.');
    }

    private function detail(Request $request, Demande $demande, ?string $message = null, int $code = 200): JsonResponse
    {
        $demande = $demande->fresh(self::DETAIL);
        $user = $request->user();
        $alertes = in_array($demande->statut, ['BROUILLON', 'SOUMISE', 'A_CORRIGER'], true) && $demande->participants->isNotEmpty()
            ? $this->alertes($user, $demande->participants->pluck('agent_id')->all(), $demande->date_depart->toDateString(), $demande->date_retour->toDateString(), $demande->mission_id, $demande->id)
            : [];

        return $this->success((new DemandeResource($demande))->resolve($request) + [
            'a_decider' => $this->service->peutDecider($demande, $user),
            'approbateurs' => ($etape = $demande->approbationCourante()) ? $this->circuits->approbateurs($demande, $etape)->pluck('user.name')->values() : [],
            'chevauchements' => $alertes,
            'mission' => $this->mission($demande, $user),
        ], $message, $code);
    }

    /** Suite donnée : ordres émis, avec leur document en vigueur. */
    private function mission(Demande $demande, User $user): ?array
    {
        $mission = $demande->mission?->load(['ordresMission.agent', 'ordresMission.documents', 'rapport']);

        return $mission === null ? null : [
            'id' => $mission->id,
            'annulee_le' => $mission->annulee_le?->toISOString(),
            'motif_annulation' => $mission->motif_annulation,
            'rapport' => $mission->rapport?->statut,
            'peut_annuler' => $mission->annulee_le === null && $mission->rapport?->statut !== 'VALIDE' && $user->hasPermission(Permissions::DEMANDES_APPROUVER),
            'peut_avenant' => $mission->annulee_le === null && $mission->rapport?->statut !== 'VALIDE' && $user->hasPermission(Permissions::DEMANDES_CREER),
            'ordres' => $mission->ordresMission->map(fn ($o) => [
                'id' => $o->id, 'reference' => $o->reference_om, 'agent' => $o->agent->nom_complet, 'statut' => $o->statut,
                'documents' => $o->documents->map(fn (DocumentEmis $d) => ['id' => $d->id, 'version' => $d->version, 'statut' => $d->statut, 'emis_le' => $d->emis_le->toISOString()]),
            ]),
        ];
    }

    /** Sans droit de consultation, on apprend qu'une personne est prise, pas où ni pourquoi. */
    private function alertes(User $user, array $agents, string $depart, string $retour, ?int $mission, ?int $demande): array
    {
        $ouvert = $user->hasPermission(Permissions::DEMANDES_CONSULTER) || $user->hasPermission(Permissions::OM_CONSULTER);

        return array_map(fn (array $c) => $ouvert || $c['agent_id'] === $user->agent_id ? $c : ['reference' => null, 'destination' => null] + $c,
            $this->chevauchements->detecter($agents, $depart, $retour, $mission, $demande));
    }

    private function sienne(Demande $demande, User $user): Demande
    {
        $this->visible($demande, $user);
        abort_unless($demande->demandeur_id === $user->id, 403, 'Seul le demandeur modifie sa demande.');

        return $demande;
    }

    private function visible(Demande $demande, User $user): Demande
    {
        $visible = $demande->demandeur_id === $user->id
            || ($demande->statut !== 'BROUILLON' && ($user->hasPermission(Permissions::DEMANDES_CONSULTER)
                || $demande->approbations()->where('decidee_par', $user->id)->exists()
                || ($user->hasPermission(Permissions::DEMANDES_APPROUVER) && $this->service->peutDecider($demande->load(self::DETAIL), $user))));
        abort_unless($visible, 404);

        return $demande;
    }
}

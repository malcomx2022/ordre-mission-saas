<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Services\PreuveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Preuves de mission côté comptabilité : file de vérification, consultation
 * d'un fichier (visualiser / imprimer), dépôt au guichet, acceptation, refus.
 *
 * Lecture : om.consulter (fiche OM, fichiers) ; file et décisions : paiements.preuves.
 * Cf. docs/preuves-mission.md.
 */
class PreuveController extends Controller
{
    public function __construct(private readonly PreuveService $service) {}

    /**
     * File de vérification, paginée « à plat » (data + current_page/last_page/total…)
     * avec les compteurs globaux (`compteurs`). Filtres : statut, mission_id, search.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'statut' => ['nullable', Rule::in(OmPreuve::STATUTS)],
            'mission_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = OmPreuve::with(['ordreMission.agent', 'ordreMission.mission'])
            ->when($request->filled('statut'), fn (Builder $q) => $q->where('statut', $request->string('statut')))
            ->when($request->filled('mission_id'), fn (Builder $q) => $q->whereHas(
                'ordreMission', fn (Builder $om) => $om->where('mission_id', $request->integer('mission_id')),
            ))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn (Builder $w) => $w
                    ->where('reference', 'ilike', $like)
                    ->orWhere('depot', 'ilike', $like)
                    ->orWhereHas('ordreMission', fn (Builder $om) => $om->search((string) $request->string('search'))));
            });

        // File « à vérifier » : dans l'ordre d'arrivée (premier déposé, premier vérifié).
        // Ailleurs (acceptées, refusées, toutes) : les plus récentes d'abord.
        $sens = $request->string('statut')->toString() === OmPreuve::SOUMISE ? 'asc' : 'desc';
        $query->orderBy('created_at', $sens)->orderBy('id', $sens);

        $page = $query->paginate($this->getPerPage($request, 20));
        $page->setCollection($page->getCollection()->map(fn (OmPreuve $p) => $this->presenter($p, true)));

        return response()->json($page->toArray() + ['compteurs' => $this->compteurs()]);
    }

    /** Preuves d'un OM (bloc « Preuves de mission » de la fiche). */
    public function pourOrdre(OrdreMission $ordre): JsonResponse
    {
        $preuves = $ordre->preuves()->orderBy('id')->get()->each->setRelation('ordreMission', $ordre);

        return $this->success([
            'reliquat_a_justifier' => (int) $ordre->reliquat > 0 && ! in_array($ordre->statut, ['REJETE', 'ANNULE'], true),
            'justifie' => $preuves->contains('statut', OmPreuve::ACCEPTEE),
            'preuves' => $preuves->map(fn (OmPreuve $p) => $this->presenter($p))->values(),
        ]);
    }

    /** Détail d'une preuve, avec les contrôles automatiques (écran de vérification). */
    public function show(OmPreuve $preuve): JsonResponse
    {
        $preuve->load(['ordreMission.agent', 'ordreMission.mission']);
        $autres = OmPreuve::where('ordre_mission_id', $preuve->ordre_mission_id)
            ->where('id', '!=', $preuve->id)
            ->orderBy('id')
            ->get();

        return $this->success($this->presenter($preuve, true) + [
            'controles' => $this->service->controles($preuve),
            'autres' => $autres->map(fn (OmPreuve $p) => [
                'id' => $p->id, 'nom' => $p->nom_original, 'mime' => $p->mime, 'statut' => $p->statut,
            ])->values(),
        ]);
    }

    /** Le fichier, servi EN LIGNE : le navigateur l'affiche et l'imprime. */
    public function fichier(OmPreuve $preuve): Response
    {
        $nom = str_replace(['"', '\\'], '', $preuve->nom_original);

        return response($this->service->contenu($preuve), 200, [
            'Content-Type' => $preuve->mime,
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Dépôt au guichet par la comptabilité (agent sans smartphone). */
    public function store(Request $request, OrdreMission $ordre): JsonResponse
    {
        $data = $this->validerDepot($request);

        $preuves = $this->service->deposer(
            $ordre,
            $request->file('fichiers', []),
            $data,
            OmPreuve::SOURCE_GUICHET,
            $request->user(),
        );

        return $this->created(
            $preuves->map(fn (OmPreuve $p) => $this->presenter($p->setRelation('ordreMission', $ordre)))->values(),
            $preuves->count() > 1 ? 'Preuves déposées : à vérifier.' : 'Preuve déposée : à vérifier.',
        );
    }

    public function accepter(Request $request, OmPreuve $preuve): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['sometimes', 'nullable', 'string', 'max:60'],
            'date_realisation' => ['sometimes', 'nullable', 'date'],
            'lieu' => ['sometimes', 'nullable', 'string', 'max:250'],
        ]);

        $preuve = $this->service->accepter($preuve, $request->user(), $data);

        return $this->success($this->presenter($preuve->load('ordreMission.agent', 'ordreMission.mission'), true), 'Preuve acceptée : le reliquat est justifié.');
    }

    public function refuser(Request $request, OmPreuve $preuve): JsonResponse
    {
        $data = $request->validate([
            'motif' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $preuve = $this->service->refuser($preuve, $data['motif'], $request->user());

        return $this->success($this->presenter($preuve->load('ordreMission.agent', 'ordreMission.mission'), true), 'Preuve refusée : le motif sera affiché à l’agent.');
    }

    public function destroy(Request $request, OmPreuve $preuve): JsonResponse
    {
        $this->service->supprimer($preuve, $request->user());

        return $this->success(null, 'Preuve supprimée.');
    }

    /**
     * @return array<string,mixed>
     */
    private function validerDepot(Request $request): array
    {
        return $request->validate([
            'fichiers' => ['required', 'array', 'min:1', 'max:'.OmPreuve::FICHIERS_MAX],
            'fichiers.*' => ['required', 'file', 'mimes:'.implode(',', OmPreuve::MIMES), 'max:'.OmPreuve::TAILLE_MAX_KO],
            'reference' => ['nullable', 'string', 'max:60'],
            'date_realisation' => ['nullable', 'date'],
            'lieu' => ['nullable', 'string', 'max:250'],
        ], [
            'fichiers.max' => 'Au plus '.OmPreuve::FICHIERS_MAX.' fichiers par dépôt.',
            'fichiers.*.mimes' => 'Seuls les fichiers PDF, JPG et PNG sont acceptés.',
            'fichiers.*.max' => 'Un fichier ne doit pas dépasser 5 Mo.',
        ]);
    }

    /** @return array<string,int> */
    private function compteurs(): array
    {
        $parStatut = OmPreuve::selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut');

        // OM dont le reliquat attend encore une preuve acceptée (hors payés).
        $sansPreuve = OrdreMission::whereNotIn('statut', ['REJETE', 'ANNULE', 'SOLDE'])
            ->where('reliquat', '>', 0)
            ->whereDoesntHave('preuves', fn (Builder $p) => $p->where('statut', OmPreuve::ACCEPTEE))
            ->whereDoesntHave('versements', fn (Builder $v) => $v->where('type', 'RELIQUAT')->where('statut', 'CONFIRME'))
            ->count();

        return [
            'soumises' => (int) ($parStatut[OmPreuve::SOUMISE] ?? 0),
            'acceptees' => (int) ($parStatut[OmPreuve::ACCEPTEE] ?? 0),
            'refusees' => (int) ($parStatut[OmPreuve::REFUSEE] ?? 0),
            'om_sans_preuve' => $sansPreuve,
        ];
    }

    /** @return array<string,mixed> */
    private function presenter(OmPreuve $p, bool $avecOm = false): array
    {
        $donnees = [
            'id' => $p->id,
            'ordre_mission_id' => $p->ordre_mission_id,
            'depot' => $p->depot,
            'source' => $p->source,
            'statut' => $p->statut,
            'nom' => $p->nom_original,
            'mime' => $p->mime,
            'taille' => $p->taille,
            'empreinte' => $p->empreinte,
            'reference' => $p->reference,
            'date_realisation' => $p->date_realisation?->format('Y-m-d'),
            'lieu' => $p->lieu,
            'motif_refus' => $p->motif_refus,
            'verifiee_par_nom' => $p->verifiee_par_nom,
            'verifiee_le' => $p->verifiee_le?->toISOString(),
            'deposee_le' => $p->created_at?->toISOString(),
            'figee' => $this->service->estFigee($p),
        ];

        if ($avecOm) {
            $om = $p->ordreMission;
            $mission = $om?->mission;
            $donnees['ordre_mission'] = $om ? [
                'id' => $om->id,
                'reference_om' => $om->reference_om,
                'statut' => $om->statut,
                'reliquat' => (int) $om->reliquat,
                'beneficiaire' => $om->agent ? trim($om->agent->nom.' '.$om->agent->prenoms) : null,
                'matricule' => $om->agent?->matricule,
                'role' => $om->role,
            ] : null;
            $donnees['mission'] = $mission ? [
                'id' => $mission->id,
                'objet' => $mission->objet,
                'destination' => $mission->destination,
                'date_depart' => $mission->date_depart?->format('Y-m-d'),
                'date_retour' => $mission->date_retour?->format('Y-m-d'),
            ] : null;
        }

        return $donnees;
    }
}

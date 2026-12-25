<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Livrable;
use App\Models\Mission;
use App\Models\Rapport;
use App\Models\User;
use App\Services\CarnetService;
use App\Services\DocumentService;
use App\Support\CodeQr;
use App\Support\HorsConnexion;
use App\Support\Parametres;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Carnet de mission (ses propres missions) et rapports à valider.
 *
 * AUCUN MONTANT dans ces réponses : le téléphone les conserve pour la lecture hors connexion.
 */
class CarnetController extends Controller
{
    private const RELATIONS = ['ordresMission.agent', 'ordresMission.documentValide', 'ordresMission.passages', 'etapes', 'livrables', 'rapport', 'vehicule', 'projet'];

    public function __construct(private readonly CarnetService $service, private readonly DocumentService $documents) {}

    public function index(Request $request): JsonResponse
    {
        $moi = $request->user()->agent_id;

        return $this->success($this->service->missions($request->user())->with(['ordresMission', 'rapport'])
            ->orderByDesc('date_depart')->orderByDesc('id')->limit(100)->get()->map(fn (Mission $m) => [
                'id' => $m->id, 'objet' => $m->objet, 'destination' => $m->destination,
                'date_depart' => $m->date_depart->toDateString(), 'date_retour' => $m->date_retour->toDateString(),
                'reference' => $m->ordresMission->firstWhere('agent_id', $moi)?->reference_om,
                'annulee' => $this->annulee($m, $moi), 'rapport' => $m->rapport?->statut,
            ]));
    }

    public function show(Request $request, int $mission): JsonResponse
    {
        return $this->success($this->carnet($this->service->mission($mission, $request->user()), $request->user()));
    }

    public function enregistrerRapport(Request $request, int $mission): JsonResponse
    {
        $data = $request->validate([
            'depart_reel' => 'nullable|date', 'retour_reel' => 'nullable|date',
            'activites' => 'nullable|string|max:20000', 'resultats' => 'nullable|string|max:20000',
            'difficultes' => 'nullable|string|max:20000', 'recommandations' => 'nullable|string|max:20000',
            'version' => 'sometimes|integer|min:0',
        ] + HorsConnexion::regles());
        $data['hors_connexion'] = $request->boolean('hors_connexion');
        $m = $this->service->mission($mission, $request->user());
        $this->service->enregistrerRapport($m, $data, $request->user());

        return $this->success($this->carnet($m, $request->user()), 'Rapport enregistré.');
    }

    public function soumettreRapport(Request $request, int $mission): JsonResponse
    {
        $m = $this->service->mission($mission, $request->user());
        $this->service->soumettreRapport($m, $request->user());

        return $this->success($this->carnet($m, $request->user()), 'Rapport envoyé pour validation.');
    }

    /** Remet un livrable prévu (`livrable_id`) ou en ajoute un (`intitule`). */
    public function remettreLivrable(Request $request, int $mission): JsonResponse
    {
        $m = $this->service->mission($mission, $request->user());
        $data = $request->validate([
            'livrable_id' => 'nullable|integer', 'intitule' => 'required_without:livrable_id|nullable|string|max:200',
            'fichier' => 'required|file|max:5120',
        ], ['fichier.max' => 'Le fichier dépasse 5 Mo.', 'intitule.required_without' => 'Donnez un intitulé au livrable.']);
        $livrable = isset($data['livrable_id']) ? $m->livrables()->findOrFail($data['livrable_id']) : null;
        $this->service->remettreLivrable($m, $livrable, $data['intitule'] ?? null, $request->file('fichier'), $request->user());

        return $this->success($this->carnet($m, $request->user()), 'Livrable remis.');
    }

    public function livrable(Request $request, Livrable $livrable)
    {
        $user = $request->user();
        abort_unless($livrable->chemin !== null && ($user->hasPermission(Permissions::COMPTES_RENDUS_VALIDER)
            || $this->service->missions($user)->whereKey($livrable->mission_id)->exists()), 404);

        return Storage::disk('local')->download($livrable->chemin, $livrable->nom_original, ['Content-Type' => $livrable->mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    // ── Validation du travail rendu ──

    public function rapports(Request $request): JsonResponse
    {
        $statut = $request->validate(['statut' => 'sometimes|in:SOUMIS,A_COMPLETER,VALIDE'])['statut'] ?? 'SOUMIS';

        return $this->success(Rapport::with('mission')->where('statut', $statut)->orderBy('soumis_le')->limit(200)->get()->map(fn (Rapport $r) => [
            'id' => $r->id, 'objet' => $r->mission->objet, 'destination' => $r->mission->destination,
            'date_retour' => $r->mission->date_retour->toDateString(), 'auteur' => $r->auteur_nom, 'soumis_le' => $r->soumis_le?->toISOString(), 'statut' => $r->statut,
        ]));
    }

    public function rapport(Request $request, Rapport $rapport): JsonResponse
    {
        abort_if($rapport->statut === 'BROUILLON', 404);
        $m = $rapport->mission->load(self::RELATIONS);

        return $this->success([
            'id' => $rapport->id,
            'mission' => $this->resume($m) + ['participants' => $this->participants($m)],
            'rapport' => $this->presenterRapport($rapport),
            'livrables' => $this->livrables($m),
            'peut_decider' => $rapport->statut === 'SOUMIS' && $this->service->peutDecider($rapport, $request->user()),
        ]);
    }

    public function decider(Request $request, Rapport $rapport): JsonResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:VALIDE,A_COMPLETER', 'commentaire' => 'nullable|required_if:decision,A_COMPLETER|string|max:2000',
        ], ['commentaire.required_if' => 'Indiquez ce qu’il faut compléter.']);
        $this->service->decider($rapport, $data['decision'], $data['commentaire'] ?? null, $request->user());

        return $this->rapport($request, $rapport->fresh());
    }

    // ── Présentation ──

    private function carnet(Mission $m, User $user): array
    {
        $m = $m->fresh(self::RELATIONS);
        $ordre = $m->ordresMission->firstWhere('agent_id', $user->agent_id);
        $document = $ordre->documentValide;

        return $this->resume($m) + [
            'reference' => $ordre->reference_om,
            'role' => $ordre->role,
            'annulee' => $this->annulee($m, $user->agent_id),
            'motif_annulation' => $m->motif_annulation ?? $ordre->commentaire_rejet,
            'participants' => $this->participants($m),
            'moyen_transport' => $ordre->moyen_transport,
            'vehicule' => $m->vehicule ? "{$m->vehicule->libelle} ({$m->vehicule->code})" : null,
            'projet' => $m->projet?->libelle,
            'ordre' => $document ? [
                'document_id' => $document->id, 'version' => $document->version, 'emis_le' => $document->donnees['emis_le'],
                'visas' => array_map(fn ($v) => ['libelle' => $v['libelle'], 'nom' => $v['nom'], 'fonction' => $v['fonction'], 'le' => $v['le']], $document->donnees['visas']),
                'verification' => $this->documents->adresse($document), 'qr' => CodeQr::dataUri($this->documents->adresse($document)),
            ] : null,
            'etapes' => $m->etapes->map(fn ($e) => [
                'id' => $e->id, 'lieu' => $e->lieu, 'date_arrivee' => $e->date_arrivee->toDateString(), 'date_depart' => $e->date_depart->toDateString(),
                'activites' => $e->activites, 'contact_nom' => $e->contact_nom, 'contact_telephone' => $e->contact_telephone,
            ]),
            // Passages sans coordonnées ; les réglages disent ce que le téléphone peut proposer.
            'passages' => $ordre->passages->map(PresenceController::presenter(...)),
            'presence' => array_intersect_key(Parametres::presence(), array_flip(['active', 'position', 'depart', 'conservation'])) + [
                'ouverte' => $m->close_le === null && ! $this->annulee($m, $user->agent_id),
            ],
            'livrables' => $this->livrables($m),
            'rapport' => $m->rapport ? $this->presenterRapport($m->rapport) : null,
            'rapport_ouvert' => ! $this->annulee($m, $user->agent_id) && in_array($m->rapport?->statut, [null, ...Rapport::MODIFIABLES], true),
        ];
    }

    private function annulee(Mission $m, ?int $agent): bool
    {
        return $m->annulee_le !== null || in_array($m->ordresMission->firstWhere('agent_id', $agent)?->statut, ['REJETE', 'ANNULE'], true);
    }

    private function resume(Mission $m): array
    {
        return ['id' => $m->id, 'objet' => $m->objet, 'destination' => $m->destination, 'date_depart' => $m->date_depart->toDateString(), 'date_retour' => $m->date_retour->toDateString()];
    }

    private function participants(Mission $m)
    {
        return $m->ordresMission->whereNotIn('statut', ['REJETE', 'ANNULE'])->map(fn ($o) => ['nom' => $o->agent->nom_complet, 'role' => $o->role])->values();
    }

    private function livrables(Mission $m)
    {
        return $m->livrables->map(fn (Livrable $l) => [
            'id' => $l->id, 'intitule' => $l->intitule, 'echeance' => $l->echeance?->toDateString(), 'statut' => $l->statut, 'exige_par' => $l->exige_par,
            'fichier' => $l->nom_original, 'depose_par' => $l->depose_par_nom, 'depose_le' => $l->depose_le?->toISOString(),
        ]);
    }

    private function presenterRapport(Rapport $r): array
    {
        return [
            'statut' => $r->statut, 'auteur' => $r->auteur_nom, 'depart_reel' => $r->depart_reel?->toDateString(), 'retour_reel' => $r->retour_reel?->toDateString(),
            'activites' => $r->activites, 'resultats' => $r->resultats, 'difficultes' => $r->difficultes, 'recommandations' => $r->recommandations,
            'soumis_le' => $r->soumis_le?->toISOString(), 'decide_par' => $r->decide_par_nom, 'decide_le' => $r->decide_le?->toISOString(), 'commentaire' => $r->commentaire,
            'version' => $r->version, 'hors_connexion' => (bool) $r->hors_connexion, 'declare_le' => $r->declare_le?->toISOString(),
        ];
    }
}

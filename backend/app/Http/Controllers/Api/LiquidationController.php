<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Depense;
use App\Models\Liquidation;
use App\Models\OrdreMission;
use App\Services\CarnetService;
use App\Services\ChangeService;
use App\Services\LiquidationService;
use App\Support\Pays;
use App\Support\Permissions;
use App\Support\PieceJointe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Dépenses réelles et liquidation des ordres. Ces réponses portent des montants : le téléphone ne les conserve pas. */
class LiquidationController extends Controller
{
    public function __construct(private readonly LiquidationService $service, private readonly CarnetService $carnet, private readonly ChangeService $change) {}

    // ── La personne en mission ──

    public function mesDepenses(Request $request, int $mission): JsonResponse
    {
        $ordre = $this->mienne($request, $mission);

        return $this->success([
            'natures' => Depense::NATURES, 'devises' => $this->change->disponibles(), 'bailleur' => $this->regles($ordre),
            'ouvert' => $ordre->mission->estInterne() && $ordre->mission->annulee_le === null && $ordre->mission->close_le === null
                && ! in_array($ordre->statut, ['REJETE', 'ANNULE'], true) && $ordre->liquidation === null,
            'depenses' => $ordre->depenses->map(self::presenter(...)),
            'liquidation' => $ordre->liquidation?->statut === 'VALIDEE' ? $this->presenterLiquidation($ordre->liquidation) : null,
        ]);
    }

    public function declarer(Request $request, int $mission): JsonResponse
    {
        return $this->creer($request, $this->mienne($request, $mission));
    }

    public function retirer(Request $request, int $mission, int $depense): JsonResponse
    {
        $this->service->retirer($this->mienne($request, $mission)->depenses()->findOrFail($depense), $request->user());

        return $this->success(null, 'Dépense retirée.');
    }

    public function piece(Request $request, Depense $depense)
    {
        $user = $request->user();
        abort_unless($user->hasPermission(Permissions::LIQUIDATIONS_CONSULTER) || ($user->agent_id !== null && $depense->ordreMission->agent_id === $user->agent_id), 404);

        return PieceJointe::telecharger($depense);
    }

    // ── La comptabilité ──

    public function depenses(Request $request): JsonResponse
    {
        $statut = $request->validate(['statut' => 'sometimes|in:SOUMISE,A_AUTORISER,ACCEPTEE,REFUSEE'])['statut'] ?? 'SOUMISE';

        return $this->success(Depense::with(['ordreMission.agent', 'mission'])->where('statut', $statut)->orderByDesc('id')->limit(300)->get()
            ->map(fn (Depense $d) => self::presenter($d) + ['ordre_id' => $d->ordre_mission_id, 'mission_id' => $d->mission_id, 'objet' => $d->mission->objet, 'agent' => $d->ordreMission->agent->nom_complet, 'reference_om' => $d->ordreMission->reference_om]));
    }

    /** Dépense remise au guichet, pour qui n'a pas de compte. */
    public function saisir(Request $request, OrdreMission $ordre): JsonResponse
    {
        return $this->creer($request, $ordre);
    }

    public function verifier(Request $request, Depense $depense): JsonResponse
    {
        $data = $request->validate(['accepte' => 'required|boolean', 'montant_retenu' => 'nullable|integer|min:1', 'motif' => 'nullable|string|max:1000', 'hors_bailleur' => 'nullable|string|min:5|max:500']);
        $d = $this->service->verifier($depense, $request->boolean('accepte'), $data['montant_retenu'] ?? null, $data['motif'] ?? null, $request->user(), $data['hors_bailleur'] ?? null);

        return $this->success(self::presenter($d), $d->statut === 'A_AUTORISER' ? 'Le budget approuvé est dépassé : la dépense attend une autorisation.' : 'Décision enregistrée.');
    }

    public function autoriser(Request $request, Depense $depense): JsonResponse
    {
        $data = $request->validate(['accorde' => 'required|boolean', 'motif' => 'required|string|min:5|max:1000']);

        return $this->success(self::presenter($this->service->autoriser($depense, $request->boolean('accorde'), $data['motif'], $request->user())), 'Décision enregistrée.');
    }

    /** Ordres à liquider (rapport validé, aucune liquidation en cours), à valider ou validés. */
    public function index(Request $request): JsonResponse
    {
        $vue = $request->validate(['vue' => 'sometimes|in:A_PREPARER,A_VALIDER,VALIDEE'])['vue'] ?? 'A_PREPARER';
        $ordres = OrdreMission::with(['agent', 'mission.rapport', 'liquidation'])->whereNotIn('statut', ['REJETE', 'ANNULE'])
            ->whereHas('mission', fn ($m) => $m->where('origine', 'INTERNE')->whereNull('annulee_le')
                ->when($vue === 'A_PREPARER', fn ($q) => $q->whereHas('rapport', fn ($r) => $r->where('statut', 'VALIDE'))))
            ->when($vue === 'A_PREPARER', fn ($q) => $q->whereDoesntHave('liquidation'), fn ($q) => $q->whereHas('liquidation', fn ($l) => $l->where('statut', $vue)))
            ->orderByDesc('id')->limit(300)->get();

        return $this->success($ordres->map(fn (OrdreMission $o) => [
            'ordre_id' => $o->id, 'reference_om' => $o->reference_om, 'agent' => $o->agent->nom_complet, 'mission_id' => $o->mission_id, 'objet' => $o->mission->objet,
            'date_retour' => $o->mission->date_retour->toDateString(), 'solde' => $o->liquidation?->solde, 'preparee_par' => $o->liquidation?->preparee_par_nom,
        ]));
    }

    public function show(Request $request, OrdreMission $ordre): JsonResponse
    {
        abort_unless($ordre->mission->estInterne(), 404, 'Cette mission est liquidée dans son système d’origine.');

        return $this->success([
            'ordre' => ['id' => $ordre->id, 'reference_om' => $ordre->reference_om, 'agent' => $ordre->agent->nom_complet, 'statut' => $ordre->statut],
            'mission' => ['id' => $ordre->mission_id, 'objet' => $ordre->mission->objet, 'close' => $ordre->mission->close_le !== null],
            'concerne' => $ordre->mission->comprend($request->user()),
            // Validée, la liquidation est arrêtée : son propre détail fait foi.
            'compte' => $ordre->liquidation?->statut === 'VALIDEE' ? null : $this->service->compte($ordre), 'natures' => Depense::NATURES, 'devises' => $this->change->disponibles(), 'bailleur' => $this->regles($ordre),
            'depenses' => $ordre->depenses->map(self::presenter(...)),
            'liquidations' => $ordre->liquidations->map($this->presenterLiquidation(...)),
        ]);
    }

    public function preparer(Request $request, OrdreMission $ordre): JsonResponse
    {
        $data = $request->validate(['jours_retenus' => 'nullable|integer|min:0', 'observation' => 'nullable|string|max:1000']);

        return $this->success($this->presenterLiquidation($this->service->preparer($ordre, $data['jours_retenus'] ?? null, $data['observation'] ?? null, $request->user())), 'Liquidation préparée : une autre personne la valide.', 201);
    }

    public function decider(Request $request, Liquidation $liquidation): JsonResponse
    {
        $data = $request->validate(['valide' => 'required|boolean', 'commentaire' => 'nullable|string|max:1000']);
        $l = $this->service->decider($liquidation, $request->boolean('valide'), $data['commentaire'] ?? null, $request->user());

        return $this->success($this->presenterLiquidation($l), $l->statut === 'VALIDEE' ? 'Liquidation validée.' : 'Liquidation renvoyée.');
    }

    public function annuler(Request $request, Liquidation $liquidation): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|min:5|max:1000']);

        return $this->success($this->presenterLiquidation($this->service->annuler($liquidation, $data['motif'], $request->user())), 'Liquidation annulée.');
    }

    // ── Présentation ──

    private function creer(Request $request, OrdreMission $ordre): JsonResponse
    {
        $data = $request->validate([
            'nature' => ['required', Rule::in(array_keys(Depense::NATURES))], 'libelle' => 'required|string|max:200',
            'date_depense' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$ordre->mission->date_depart->copy()->subDays(30)->toDateString()],
            'devise' => ['nullable', Rule::in(array_keys(config('devises')))], 'montant' => 'required_without:montant_origine|nullable|integer|between:1,1000000000',
            'montant_origine' => ['required_without:montant', 'nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'fichier' => 'nullable|required_without:sans_justificatif|file|max:5120', 'sans_justificatif' => 'nullable|string|min:5|max:500',
        ], [
            'montant.required_without' => 'Indiquez le montant.', 'montant_origine.required_without' => 'Indiquez le montant.', 'montant_origine.regex' => 'Montant attendu : un nombre positif, deux décimales au plus.',
            'fichier.required_without' => 'Joignez la pièce, ou expliquez pourquoi elle manque.', 'fichier.max' => 'Le fichier dépasse 5 Mo.',
            'date_depense.after_or_equal' => 'Cette date est trop éloignée de celles de la mission.', 'date_depense.before_or_equal' => 'La date ne peut pas être à venir.',
        ]);
        unset($data['fichier']);
        $etrangere = ($data['devise'] ?? Pays::devise()) !== Pays::devise();
        if (! $etrangere) {
            unset($data['devise'], $data['montant_origine']);
        }
        if (! isset($data[$etrangere ? 'montant_origine' : 'montant'])) {
            throw ValidationException::withMessages([$etrangere ? 'montant_origine' : 'montant' => ['Indiquez le montant dans la devise choisie.']]);
        }

        return $this->success(self::presenter($this->service->declarer($ordre, $data, $request->file('fichier'), $request->user())), 'Dépense enregistrée.', 201);
    }

    private static function presenter(Depense $d): array
    {
        return $d->only(['id', 'nature', 'libelle', 'montant', 'montant_retenu', 'statut', 'motif', 'motif_autorisation', 'sans_justificatif', 'devise_origine', 'montant_origine', 'taux', 'taux_source', 'charge', 'charge_motif']) + [
            'taux_date' => $d->taux_date?->toDateString(),
            'nature_libelle' => Depense::NATURES[$d->nature] ?? $d->nature, 'date_depense' => $d->date_depense->toDateString(), 'piece' => $d->nom_original,
            'saisie_par' => $d->saisie_par_nom, 'verifiee_par' => $d->verifiee_par_nom, 'autorisee_par' => $d->autorisee_par_nom,
        ];
    }

    /** Règles du bailleur, montrées avant la dépense plutôt qu'après. */
    private function regles(OrdreMission $ordre): ?array
    {
        return $ordre->mission->projet?->bailleur?->only(['libelle', 'natures', 'justificatif_obligatoire', 'consignes']);
    }

    private function presenterLiquidation(Liquidation $l): array
    {
        return $l->only(['id', 'statut', 'jours_prevus', 'jours_realises', 'jours_retenus', 'indemnites', 'frais', 'total', 'avance', 'solde', 'observation', 'commentaire']) + [
            'preparee_par' => $l->preparee_par_nom, 'preparee_le' => $l->preparee_le->toISOString(), 'decidee_par' => $l->decidee_par_nom, 'decidee_le' => $l->decidee_le?->toISOString(),
            'intacte' => $l->statut === 'VALIDEE' ? $this->service->intacte($l) : null,
        ];
    }

    private function mienne(Request $request, int $mission): OrdreMission
    {
        return $this->carnet->mission($mission, $request->user())->ordresMission()->where('agent_id', $request->user()->agent_id)->firstOrFail();
    }
}

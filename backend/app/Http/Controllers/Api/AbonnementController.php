<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\EcheanceAbonnement;
use App\Models\Offre;
use App\Models\Organisation;
use App\Services\AbonnementService;
use App\Support\Organisations\Contexte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Offres et abonnements : tenus par l'exploitant, consultés par l'administrateur de l'organisation. */
class AbonnementController extends Controller
{
    public function __construct(private readonly AbonnementService $service) {}

    // ── Organisation ──

    public function show(): JsonResponse
    {
        $a = $this->service->courant();

        return $this->success(['abonnement' => $a ? $this->presenter($a) : null, 'usage' => $this->service->usage(Contexte::exiger())]);
    }

    // ── Exploitant ──

    public function index(): JsonResponse
    {
        $abonnements = Abonnement::with('echeances')->where('statut', '!=', 'RESILIE')->get()->keyBy('organisation_id');

        return $this->success([
            'revenu_mensuel' => (int) round($abonnements->sum(fn (Abonnement $a) => $a->revenuMensuel())),
            'devise' => config('paiement.devise'),
            'offres' => Offre::orderBy('prix_mensuel')->orderBy('id')->get(),
            'modules' => Offre::MODULES,
            'organisations' => Organisation::orderBy('nom')->get()->map(fn (Organisation $o) => [
                'id' => $o->id, 'nom' => $o->nom, 'code' => $o->code, 'actif' => (bool) $o->actif, 'usage' => $this->service->usage($o->id),
                'abonnement' => $abonnements->has($o->id) ? $this->presenter($abonnements[$o->id]) : null,
            ]),
        ]);
    }

    public function creerOffre(Request $request): JsonResponse
    {
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);
        $data = $request->validate(['code' => 'required|string|max:40|regex:/^[A-Z0-9_-]+$/|unique:offres,code'] + $this->regles(), ['code.unique' => 'Ce code est déjà utilisé.']);

        return $this->created(Offre::create($data), 'Offre créée.');
    }

    /** Les abonnements en cours gardent leurs conditions ; la nouvelle offre vaut pour les suivants. */
    public function modifierOffre(Request $request, Offre $offre): JsonResponse
    {
        $offre->update($request->validate($this->regles()));

        return $this->success($offre, 'Offre enregistrée. Les abonnements en cours gardent leurs conditions.');
    }

    public function souscrire(Request $request, Organisation $organisation): JsonResponse
    {
        $data = $request->validate([
            'offre_id' => ['required', 'integer', Rule::exists('offres', 'id')->where('actif', true)],
            'periodicite' => 'required|in:MENSUEL,ANNUEL', 'essai_jours' => 'nullable|integer|between:0,180',
        ]);
        $a = $this->service->souscrire($organisation, Offre::findOrFail($data['offre_id']), $data['periodicite'], (int) ($data['essai_jours'] ?? 0), $request->user());

        return $this->success($this->presenter($a), 'Abonnement enregistré.');
    }

    public function resilier(Request $request, Organisation $organisation): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|min:5|max:500']);
        $a = Abonnement::where('organisation_id', $organisation->id)->where('statut', '!=', 'RESILIE')->firstOrFail();

        return $this->success($this->presenter($this->service->resilier($a, $data['motif'], $request->user())), 'Abonnement résilié : l’organisation n’a plus de limite d’offre. Suspendez-la pour fermer l’accès.');
    }

    public function regler(Request $request, EcheanceAbonnement $echeance): JsonResponse
    {
        $data = $request->validate(['reglee_le' => 'required|date_format:Y-m-d|before_or_equal:today', 'reference' => 'required|string|max:100']);

        return $this->success($this->presenter($this->service->regler($echeance, $data['reglee_le'], $data['reference'], $request->user())), 'Règlement enregistré : l’abonnement est prolongé.');
    }

    /** @return array<string,mixed> */
    private function regles(): array
    {
        return [
            'nom' => 'required|string|max:100', 'description' => 'nullable|string|max:500',
            'prix_mensuel' => 'required|integer|min:0|max:1000000000', 'prix_annuel' => 'required|integer|min:0|max:10000000000',
            'max_utilisateurs' => 'nullable|integer|min:1|max:1000000', 'max_missions' => 'nullable|integer|min:1|max:1000000',
            'modules' => 'present|array', 'modules.*' => ['distinct', Rule::in(array_keys(Offre::MODULES))], 'actif' => 'required|boolean',
        ];
    }

    /** @return array<string,mixed> */
    private function presenter(Abonnement $a): array
    {
        return [
            'id' => $a->id, 'offre_id' => $a->offre_id, 'offre' => $a->offre_nom, 'statut' => $a->statut, 'etat' => $a->etat(), 'periodicite' => $a->periodicite, 'prix' => $a->prix, 'devise' => $a->devise,
            'max_utilisateurs' => $a->max_utilisateurs, 'max_missions' => $a->max_missions, 'modules' => $a->modules,
            'debut' => $a->debut->toDateString(), 'fin' => $a->fin->toDateString(), 'limite_grace' => $a->limiteGrace()->toDateString(),
            'echeances' => $a->echeances->take(24)->map(fn (EcheanceAbonnement $e) => [
                'id' => $e->id, 'du' => $e->du->toDateString(), 'au' => $e->au->toDateString(), 'montant' => $e->montant, 'statut' => $e->statut,
                'reglee_le' => $e->reglee_le?->toDateString(), 'reference' => $e->reference,
            ])->values(),
        ];
    }
}

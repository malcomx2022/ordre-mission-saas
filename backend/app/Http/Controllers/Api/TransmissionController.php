<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LotPaiementResource;
use App\Models\ConnexionPaiement;
use App\Models\EvenementPaiement;
use App\Models\InstructionPaiement;
use App\Models\LotPaiement;
use App\Models\Organisation;
use App\Services\Paiement\Prestataires\Prestataires;
use App\Services\TransmissionService;
use App\Support\Organisations\Contexte;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lot confié au prestataire de paiement : transmission, suivi, notifications reçues. */
class TransmissionController extends Controller
{
    public function __construct(private readonly TransmissionService $service) {}

    /** Prestataires actifs, sans rien de leurs clés : l'écran des paiements sait s'il peut transmettre. */
    public function connexions(): JsonResponse
    {
        return $this->success(ConnexionPaiement::where('actif', true)->orderBy('id')->get()->map(fn (ConnexionPaiement $c) => [
            'prestataire' => $c->prestataire, 'libelle' => $c->libelle(), 'environnement' => $c->environnement,
            'operateurs' => $c->operateurs, 'double_controle' => $c->double_controle,
        ]));
    }

    public function transmettre(Request $request, LotPaiement $lot): JsonResponse
    {
        $deja = $lot->statut === 'TRANSMIS';
        $lot = $this->service->transmettre($lot, $request->user());

        return $this->success($this->suivi($lot), $deja ? 'Ce lot est déjà transmis : rien n’a été envoyé de nouveau.' : 'Lot transmis au prestataire.');
    }

    public function instructions(LotPaiement $lot): JsonResponse
    {
        return $this->success($this->suivi($lot));
    }

    /** Ce qui attend une réponse ou une personne, tous lots confondus. */
    public function aSuivre(Request $request): JsonResponse
    {
        $page = InstructionPaiement::with(['versement.ordreMission.mission', 'evenements'])
            ->where(fn ($q) => $q->enSuspens()->orWhereNotNull('alerte'))
            ->orderByRaw('alerte is null')->orderBy('id')->paginate($this->getPerPage($request));

        return response()->json([
            'data' => array_map($this->presenter(...), $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function actualiser(InstructionPaiement $instruction): JsonResponse
    {
        return $this->success($this->presenter($this->service->suivre($instruction)->load(['versement.ordreMission.mission', 'evenements'])));
    }

    public function abandonner(Request $request, InstructionPaiement $instruction): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|min:5|max:400']);
        $i = $this->service->abandonner($instruction, $data['motif'], $request->user());

        return $this->success($this->presenter($i->load(['versement.ordreMission.mission', 'evenements'])),
            $i->statut === 'REUSSIE' ? 'Ce paiement avait abouti : il est enregistré comme payé.' : 'Instruction abandonnée : le versement est de nouveau à payer.');
    }

    /**
     * Notification d'un prestataire. Même refus pour une organisation, un prestataire ou une
     * signature inconnus. Une organisation suspendue reste suivie : l'argent, lui, est parti.
     */
    public function notifier(Request $request, string $organisation, string $prestataire): JsonResponse
    {
        abort_if(strlen($request->getContent()) > 65536, 413);
        $code = strtoupper($prestataire);
        $id = in_array($code, Prestataires::codes(), true)
            ? Contexte::plateforme(fn () => Organisation::where('code', strtolower($organisation))->value('id')) : null;

        return Contexte::pour($id, function () use ($request, $code, $id) {
            $c = $id === null ? null : ConnexionPaiement::where('prestataire', $code)->first();
            try {
                $notification = $c === null ? null : Prestataires::connecteur($c)->lireNotification($request);
            } catch (DecryptException) {
                $notification = null;
            }
            abort_if($notification === null, 401, 'Signature refusée.');

            return $this->success(['nouvelle' => $this->service->recevoir($c, $notification)]);
        });
    }

    /** @return array<string,mixed> */
    private function suivi(LotPaiement $lot): array
    {
        return [
            'lot' => new LotPaiementResource($lot->load('mission')),
            'instructions' => InstructionPaiement::with(['versement.ordreMission.mission', 'evenements'])->where('lot_id', $lot->id)->orderBy('id')->get()->map($this->presenter(...)),
        ];
    }

    /** @return array<string,mixed> */
    private function presenter(InstructionPaiement $i): array
    {
        return [
            'id' => $i->id, 'lot_id' => $i->lot_id, 'reference' => $i->reference, 'statut' => $i->statut, 'environnement' => $i->environnement,
            'prestataire' => config("paiement.prestataires.{$i->prestataire}.libelle", $i->prestataire),
            'reference_om' => $i->versement->ordreMission->reference_om, 'mission' => $i->versement->ordreMission->mission?->objet,
            'beneficiaire' => $i->beneficiaire, 'telephone' => $i->telephone, 'operateur' => $i->operateur, 'montant' => $i->montant, 'devise' => $i->devise,
            'motif' => $i->motif, 'alerte' => $i->alerte, 'reference_operateur' => $i->reference_operateur, 'reference_prestataire' => $i->reference_prestataire,
            'transmis_par' => $i->transmis_par_nom, 'transmise_le' => $i->created_at->toISOString(),
            'ordonnee_le' => $i->ordonnee_le?->toISOString(), 'terminee_le' => $i->terminee_le?->toISOString(),
            'abandon_possible' => ! $i->terminee() && ($i->ordonnee_le === null || $i->ordonnee_le->lte(now()->subMinutes((int) config('paiement.abandon_apres')))),
            'journal' => $i->evenements->map(fn (EvenementPaiement $e) => [
                'source' => $e->source, 'nom' => $e->nom, 'statut' => $e->statut_apres, 'detail' => $e->detail, 'par' => $e->par_nom, 'le' => $e->created_at?->toISOString(),
            ]),
        ];
    }
}

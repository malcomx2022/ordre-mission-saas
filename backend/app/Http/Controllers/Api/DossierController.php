<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Services\DossierService;
use App\Services\TerrainPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dossier de mission : consultation, synthèse en PDF et clôture. */
class DossierController extends Controller
{
    public function __construct(private readonly DossierService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['etat' => 'sometimes|in:OUVERT,CLOS', 'search' => 'nullable|string|max:100', 'per_page' => 'sometimes|integer|between:1,100']);
        $page = Mission::where('origine', 'INTERNE')->whereNull('annulee_le')
            ->when(($data['etat'] ?? 'OUVERT') === 'CLOS', fn ($q) => $q->whereNotNull('close_le'), fn ($q) => $q->whereNull('close_le'))
            ->when(filled($data['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('objet', 'ilike', '%'.addcslashes($data['search'], '%_\\').'%')->orWhere('destination', 'ilike', '%'.addcslashes($data['search'], '%_\\').'%')))
            ->with(['rapport', 'ordresActifs' => fn ($q) => $q->with(['agent', 'passages', 'liquidation', 'preuves'])])
            ->orderByDesc('date_retour')->orderByDesc('id')->paginate($data['per_page'] ?? 20);

        return $this->success([
            'dossiers' => $page->getCollection()->map(fn (Mission $m) => [
                'id' => $m->id, 'objet' => $m->objet, 'destination' => $m->destination, 'date_depart' => $m->date_depart->toDateString(), 'date_retour' => $m->date_retour->toDateString(),
                'ordres' => $m->ordresActifs->count(), 'restes' => $m->close_le ? 0 : count($this->service->restes($m)), 'close_le' => $m->close_le?->toISOString(),
            ]),
            'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total(),
        ]);
    }

    public function show(Mission $mission): JsonResponse
    {
        return $this->success($this->service->presenter($mission));
    }

    public function pdf(Mission $mission, TerrainPdf $pdf)
    {
        // Même forme que la réponse JSON : dates et collections déjà mises à plat.
        return PresenceController::pdf($pdf->dossier(json_decode(json_encode($this->service->presenter($mission)), true)), "dossier-mission-{$mission->id}.pdf");
    }

    public function clore(Request $request, Mission $mission): JsonResponse
    {
        $this->service->clore($mission, $request->user());

        return $this->success($this->service->presenter($mission->fresh()), 'Dossier clos : il ne reçoit plus aucune écriture.');
    }
}

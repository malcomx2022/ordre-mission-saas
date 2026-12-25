<?php

namespace App\Http\Controllers\Api;

use App\Exports\EtatExport;
use App\Http\Controllers\Controller;
use App\Models\ExportComptable;
use App\Services\AbonnementService;
use App\Services\ComptabiliteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Plan de comptes de l'organisation et exports remis au comptable. */
class ComptabiliteController extends Controller
{
    public function __construct(private readonly ComptabiliteService $service) {}

    public function index(Request $request): JsonResponse
    {
        $au = $request->validate(['jusqu_au' => 'nullable|date_format:Y-m-d'])['jusqu_au'] ?? now()->toDateString();
        $plan = $this->service->plan();

        return $this->success([
            'plan' => $plan ?? ComptabiliteService::propose() + ['depuis' => now()->startOfYear()->toDateString()],
            'plan_enregistre' => $plan !== null,
            'jusqu_au' => $au,
            'apercu' => $this->service->apercu($au),
            'exports' => ExportComptable::orderByDesc('numero')->limit(100)->get()->map($this->presenter(...)),
        ]);
    }

    public function plan(Request $request): JsonResponse
    {
        $code = 'required|string|max:20|regex:/^[A-Za-z0-9]+$/';
        $data = $request->validate(array_fill_keys(array_keys(ComptabiliteService::propose()), $code) + ['depuis' => 'required|date_format:Y-m-d'],
            ['regex' => 'Lettres et chiffres seulement.']);
        $this->service->enregistrerPlan($data, $request->user());

        return $this->success($data, 'Comptes enregistrés.');
    }

    public function exporter(Request $request, AbonnementService $abonnements): JsonResponse
    {
        $abonnements->exigerModule('EXPORT_COMPTABLE');
        $data = $request->validate(['jusqu_au' => 'required|date_format:Y-m-d|before_or_equal:today'], ['jusqu_au.before_or_equal' => 'Choisissez une date passée ou celle d’aujourd’hui.']);

        return $this->created($this->presenter($this->service->exporter($data['jusqu_au'], $request->user())), 'Export prêt : téléchargez le fichier.');
    }

    public function annuler(Request $request, ExportComptable $export): JsonResponse
    {
        $data = $request->validate(['motif' => 'required|string|min:5|max:500']);

        return $this->success($this->presenter($this->service->annuler($export, $data['motif'], $request->user())), 'Export annulé : ses écritures ressortiront dans le prochain.');
    }

    public function fichier(Request $request, ExportComptable $export)
    {
        $format = $request->validate(['format' => 'required|in:csv,xlsx'])['format'];
        abort_if($export->annule_le !== null, 422, 'Cet export est annulé.');
        $nom = sprintf('ecritures-%05d.%s', $export->numero, $format);
        $lignes = $this->service->lignes($export);
        if ($format === 'xlsx') {
            return Excel::download(new EtatExport(ComptabiliteService::ENTETES, $lignes, 'Écritures'), $nom);
        }

        return response()->streamDownload(function () use ($lignes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");          // accents lisibles dans Excel
            foreach ([ComptabiliteService::ENTETES, ...$lignes] as $l) {
                fputcsv($f, $l, ';', '"', '', "\r\n");
            }
            fclose($f);
        }, $nom, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string,mixed> */
    private function presenter(ExportComptable $e): array
    {
        return [
            'id' => $e->id, 'numero' => $e->numero, 'jusqu_au' => $e->jusqu_au->toDateString(), 'nb_pieces' => $e->nb_pieces, 'total' => $e->total,
            'par' => $e->exporte_par_nom, 'le' => $e->exporte_le->toISOString(),
            'annule_le' => $e->annule_le?->toISOString(), 'annule_par' => $e->annule_par_nom, 'motif_annulation' => $e->motif_annulation,
        ];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Exports\EtatExport;
use App\Http\Controllers\Controller;
use App\Models\Bailleur;
use App\Services\BailleurService;
use App\Support\Devise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Dépenses et justificatifs par bailleur. */
class BailleurController extends Controller
{
    public function __construct(private readonly BailleurService $service) {}

    public function index(): JsonResponse
    {
        return $this->success($this->service->ventilation());
    }

    public function show(Request $request, Bailleur $bailleur): JsonResponse
    {
        return $this->success([
            'bailleur' => $bailleur->only(['id', 'code', 'libelle', 'natures', 'pieces', 'indemnites', 'justificatif_obligatoire', 'consignes']),
            'depenses' => $this->service->depenses($bailleur, ...$this->periode($request)),
        ]);
    }

    public function exporter(Request $request, Bailleur $bailleur)
    {
        $lignes = $this->service->depenses($bailleur, ...$this->periode($request))->map(fn (array $d) => [
            $d['date'], $d['projet'], $d['reference_om'], $d['agent'], $d['nature'], $d['libelle'], $d['montant'], $d['devise_origine'], $d['montant_origine'], $d['taux'],
            $d['charge'] === 'BAILLEUR' ? $d['montant'] : 0, $d['charge'] === 'BAILLEUR' ? 0 : $d['montant'], $d['charge_motif'], $d['piece'] ?? 'Sans pièce : '.$d['sans_justificatif'],
        ])->map(fn (array $l) => array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $l))->all();

        return Excel::download(new EtatExport(['Date', 'Projet', 'Ordre', 'Agent', 'Nature', 'Libellé', 'Montant retenu ('.Devise::symbole().')', 'Devise d’origine', 'Montant d’origine', 'Cours', 'À la charge du bailleur', 'À la charge de l’organisation', 'Raison', 'Pièce'], $lignes, 'Dépenses'), 'depenses-'.strtolower($bailleur->code).'.xlsx');
    }

    /** @return array{0:?string,1:?string} */
    private function periode(Request $request): array
    {
        $d = $request->validate(['du' => 'nullable|date_format:Y-m-d', 'au' => 'nullable|date_format:Y-m-d|after_or_equal:du']);

        return [$d['du'] ?? null, $d['au'] ?? null];
    }
}

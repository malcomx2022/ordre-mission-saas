<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LotPaiementResource;
use App\Models\LotPaiement;
use App\Services\RapprochementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Relevé de l'opérateur rapproché d'un lot déposé : l'application propose, une personne décide. */
class RapprochementController extends Controller
{
    public function __construct(private readonly RapprochementService $service) {}

    public function show(LotPaiement $lot): JsonResponse
    {
        return $this->success($this->presenter($lot));
    }

    public function importer(Request $request, LotPaiement $lot): JsonResponse
    {
        $data = $request->validate([
            'fichier' => 'required|file|max:5120', 'colonnes' => 'nullable|array:telephone,montant,statut,reference', 'colonnes.*' => 'nullable|integer|between:0,200',
        ], ['fichier.max' => 'Le fichier dépasse 5 Mo.']);
        $r = $this->service->importer($lot, $request->file('fichier'), $data['colonnes'] ?? [], $request->user());

        return $this->success($this->presenter($lot) + ['colonnes' => $r['colonnes'], 'entetes' => $r['entetes'], 'colonnes_a_designer' => $r['releve'] === null],
            $r['releve'] === null ? 'Indiquez les colonnes du numéro et du montant.' : 'Relevé lu : vérifiez chaque ligne avant d’appliquer.');
    }

    public function appliquer(Request $request, LotPaiement $lot): JsonResponse
    {
        $data = $request->validate([
            'releve_id' => 'required|integer', 'decisions' => 'required|array|max:5000', 'decisions.*.versement_id' => 'required|integer|distinct', 'decisions.*.paye' => 'required|boolean',
            'motif' => 'nullable|string|max:1000',
        ]);
        $releve = $lot->releves()->findOrFail($data['releve_id']);
        $lot = $this->service->appliquer($lot, $releve, array_map(fn ($d) => ['versement_id' => (int) $d['versement_id'], 'paye' => filter_var($d['paye'], FILTER_VALIDATE_BOOL)], $data['decisions']), $data['motif'] ?? null, $request->user());

        return $this->success($this->presenter($lot), 'Rapprochement appliqué.');
    }

    private function presenter(LotPaiement $lot): array
    {
        $releve = $this->service->dernier($lot);
        $enCours = $releve !== null && $releve->applique_le === null && $lot->statut === 'GENERE';

        return [
            'lot' => new LotPaiementResource($lot->load('mission')),
            'releve' => $releve ? [
                'id' => $releve->id, 'nom' => $releve->nom_original, 'nb_lignes' => count($releve->lignes), 'importe_par' => $releve->importe_par_nom, 'importe_le' => $releve->created_at->toISOString(),
                'applique_par' => $releve->applique_par_nom, 'applique_le' => $releve->applique_le?->toISOString(), 'decisions' => $releve->decisions,
            ] : null,
        ] + ($enCours ? $this->service->proposer($lot, $releve) : ['versements' => [], 'inconnues' => []]);
    }
}

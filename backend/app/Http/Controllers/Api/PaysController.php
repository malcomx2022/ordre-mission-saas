<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaysService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plateforme › Pays : où une organisation peut s'inscrire, et sur la foi de quelles analyses. */
class PaysController extends Controller
{
    public function __construct(private readonly PaysService $service) {}

    public function index(): JsonResponse
    {
        return $this->success($this->service->lister());
    }

    public function ouvrir(Request $request, string $pays): JsonResponse
    {
        abort_if(config("pays.{$pays}") === null, 404);
        $data = $request->validate([
            'juridique_par' => 'required|string|max:200', 'juridique_le' => 'required|date_format:Y-m-d|before_or_equal:today', 'juridique_reference' => 'required|string|max:200',
            'securite_par' => 'required|string|max:200', 'securite_le' => 'required|date_format:Y-m-d|before_or_equal:today',
            'conclusions' => 'required|string|min:20|max:5000',
        ], ['conclusions.min' => 'Résumez les conditions à respecter dans ce pays.', '*.before_or_equal' => 'Une analyse se consigne une fois rendue.']);
        $this->service->ouvrir($pays, $data, $request->user());

        return $this->success($this->service->lister(), 'Pays ouvert aux inscriptions.');
    }

    public function fermer(Request $request, string $pays): JsonResponse
    {
        $this->service->fermer($pays, $request->validate(['motif' => 'required|string|min:5|max:500'])['motif'], $request->user());

        return $this->success($this->service->lister(), 'Pays fermé : les organisations qui y travaillent continuent.');
    }
}

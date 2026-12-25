<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AnalyseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Prévu contre réalisé, délais et points à regarder, sur les missions parties dans la période. */
class AnalyseController extends Controller
{
    public function __construct(private readonly AnalyseService $service) {}

    public function index(Request $request): JsonResponse
    {
        [$du, $au] = $this->periode($request);

        return $this->success(['du' => $du, 'au' => $au] + $this->service->realise($du, $au));
    }

    public function signalements(Request $request): JsonResponse
    {
        return $this->success($this->service->signalements(...$this->periode($request)));
    }

    public function examiner(Request $request): JsonResponse
    {
        $data = $request->validate(['cle' => 'required|string|max:120', 'motif' => 'required|string|min:5|max:1000']);
        $signalement = $this->service->signalements(...$this->periode($request))->firstWhere('cle', $data['cle']);
        abort_if($signalement === null, 404, 'Ce signalement n’existe plus : la situation a changé.');
        $this->service->examiner($signalement, $data['motif'], $request->user());

        return $this->success(null, 'Examen enregistré.');
    }

    /** @return array{0:string,1:string} douze derniers mois par défaut */
    private function periode(Request $request): array
    {
        $d = $request->validate(['du' => 'nullable|date_format:Y-m-d', 'au' => 'nullable|date_format:Y-m-d|after_or_equal:du'], ['au.after_or_equal' => 'La fin de la période précède son début.']);
        $au = $d['au'] ?? today()->toDateString();

        return [$d['du'] ?? Carbon::parse($au)->subYear()->addDay()->toDateString(), $au];
    }
}

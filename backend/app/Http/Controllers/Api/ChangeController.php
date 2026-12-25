<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TauxChange;
use App\Services\ChangeService;
use App\Support\Pays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cours des devises, tenus par la comptabilité. */
class ChangeController extends Controller
{
    public function __construct(private readonly ChangeService $service) {}

    public function index(): JsonResponse
    {
        return $this->success([
            'devise' => Pays::devise(),
            'devises' => array_map(fn (string $d) => ['code' => $d, 'nom' => config("devises.{$d}.nom"), 'parite' => ChangeService::parite($d)], ChangeService::etrangeres()),
            'cours' => TauxChange::orderByDesc('date_effet')->orderBy('devise')->limit(300)->get()->map(self::presenter(...)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'devise' => ['required', Rule::in(ChangeService::etrangeres())], 'taux' => ['required', 'regex:/^\d{1,9}(\.\d{1,6})?$/', 'numeric', 'gt:0'],
            'date_effet' => 'required|date_format:Y-m-d|before_or_equal:today', 'source' => 'required|string|min:3|max:150',
        ], ['date_effet.before_or_equal' => 'Un cours s’enregistre une fois connu, pas à l’avance.', 'taux.regex' => 'Cours attendu : un nombre positif, six décimales au plus.']);
        $data['taux'] = (string) $data['taux'];

        return $this->success(self::presenter($this->service->enregistrer($data, $request->user())), 'Cours enregistré.', 201);
    }

    public function destroy(Request $request, TauxChange $taux): JsonResponse
    {
        $this->service->supprimer($taux, $request->user());

        return $this->success(null, 'Cours supprimé. Les dépenses déjà converties gardent le leur.');
    }

    private static function presenter(TauxChange $t): array
    {
        return $t->only(['id', 'devise', 'taux', 'source']) + ['date_effet' => $t->date_effet->toDateString(), 'saisi_par' => $t->saisi_par_nom];
    }
}

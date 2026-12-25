<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConnexionPaiement;
use App\Models\InstructionPaiement;
use App\Models\Organisation;
use App\Services\ConnexionPaiementService;
use App\Services\Paiement\Prestataires\Prestataires;
use App\Support\Organisations\Contexte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Paramètres › Prestataire de paiement. Les secrets entrent, ils ne ressortent jamais. */
class ConnexionPaiementController extends Controller
{
    public function __construct(private readonly ConnexionPaiementService $service) {}

    public function index(): JsonResponse
    {
        $connexions = ConnexionPaiement::all()->keyBy('prestataire');

        return $this->success([
            'tests_autorises' => Prestataires::testsAutorises(),
            'prestataires' => array_map(fn (string $code) => $this->presenter($code, $connexions->get($code)), Prestataires::codes()),
        ]);
    }

    public function update(Request $request, string $prestataire): JsonResponse
    {
        abort_unless(in_array($prestataire, Prestataires::codes(), true), 404);
        $data = $request->validate([
            'environnement' => ['required', Rule::in(['TEST', 'REEL'])],
            'operateurs' => 'present|array', 'operateurs.*' => ['distinct', Rule::in(array_keys(config("paiement.prestataires.{$prestataire}.operateurs")))],
            'actif' => 'required|boolean', 'double_controle' => 'required|boolean',
            'cle_api' => 'nullable|string|max:500|regex:/^\S+$/', 'secret_webhook' => 'nullable|string|max:500|regex:/^\S+$/',
        ], ['cle_api.regex' => 'La clé ne contient pas d’espace.', 'secret_webhook.regex' => 'Le secret ne contient pas d’espace.']);
        $data['operateurs'] = array_values($data['operateurs']);

        return $this->success($this->presenter($prestataire, $this->service->enregistrer($prestataire, $data, $request->user())), 'Prestataire enregistré.');
    }

    public function verifier(Request $request, string $prestataire): JsonResponse
    {
        abort_unless(in_array($prestataire, Prestataires::codes(), true), 404);
        $c = ConnexionPaiement::where('prestataire', $prestataire)->firstOrFail();

        return $this->success($this->presenter($prestataire, $this->service->verifier($c, $request->user())), 'Le prestataire a accepté la clé.');
    }

    /** @return array<string,mixed> */
    private function presenter(string $code, ?ConnexionPaiement $c): array
    {
        return [
            'prestataire' => $code, 'libelle' => config("paiement.prestataires.{$code}.libelle"),
            'operateurs_possibles' => array_keys(config("paiement.prestataires.{$code}.operateurs")),
            'environnement' => $c->environnement ?? 'TEST', 'operateurs' => $c->operateurs ?? [],
            'actif' => (bool) $c?->actif, 'double_controle' => $c === null || $c->double_controle,
            'cle_api_definie' => filled($c?->getRawOriginal('cle_api')), 'secret_webhook_defini' => filled($c?->getRawOriginal('secret_webhook')),
            'verifiee_le' => $c?->verifiee_le?->toISOString(),
            'en_suspens' => $c === null ? 0 : InstructionPaiement::where('connexion_id', $c->id)->enSuspens()->count(),
            'adresse_notifications' => url('/api/webhooks/paiements/'.Organisation::whereKey(Contexte::exiger())->value('code').'/'.strtolower($code)),
        ];
    }
}

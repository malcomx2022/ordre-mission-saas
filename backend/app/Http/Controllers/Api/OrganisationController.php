<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organisation;
use App\Rules\EmailDisponible;
use App\Services\OrganisationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Espace de l'EXPLOITANT : cycle de vie des organisations clientes. Il voit leur
 * identité et leur nombre de comptes, jamais leurs ordres, agents ou paiements.
 */
class OrganisationController extends Controller
{
    public function __construct(private readonly OrganisationService $service) {}

    public function index(): JsonResponse
    {
        $comptes = DB::table('users')->whereNotNull('organisation_id')->groupBy('organisation_id')
            ->selectRaw('organisation_id, count(*) as nb')->pluck('nb', 'organisation_id');

        return $this->success(Organisation::orderBy('nom')->get()->map(
            fn (Organisation $o) => $this->presenter($o) + ['nb_comptes' => (int) ($comptes[$o->id] ?? 0)],
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => Str::lower(trim((string) $request->input('code')))]);
        $data = $request->validate([
            // Saisi par les agents sur le portail des preuves : court et sans ambiguïté.
            'code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'unique:organisations,code'],
            'nom' => ['required', 'string', 'max:150'],
            'sigle' => ['nullable', 'string', 'max:30'],
            'modele' => ['sometimes', Rule::in(array_keys(config('modeles_organisation')))],
            'pays' => ['sometimes', 'string', 'size:2'],
            'bareme_modele' => ['sometimes', 'boolean'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', new EmailDisponible],
        ], [
            'code.regex' => 'Le code ne contient que des lettres minuscules, des chiffres et des tirets.',
            'code.unique' => 'Ce code est déjà utilisé.',
        ]);

        $resultat = $this->service->creer($data, $request->user());

        return $this->created([
            'organisation' => $this->presenter($resultat['organisation']),
            'admin' => ['name' => $resultat['admin']->name, 'email' => $resultat['admin']->email],
            // Montré une seule fois ; changement forcé à la première connexion.
            'mot_de_passe' => $resultat['mot_de_passe'],
        ], 'Organisation créée.');
    }

    public function suspendre(Request $request, Organisation $organisation): JsonResponse
    {
        return $this->success($this->presenter($this->service->activer($organisation, false, $request->user())), 'Organisation suspendue.');
    }

    public function reactiver(Request $request, Organisation $organisation): JsonResponse
    {
        return $this->success($this->presenter($this->service->activer($organisation, true, $request->user())), 'Organisation réactivée.');
    }

    /** Actions de l'exploitant (créations, suspensions, sauvegardes), les plus récentes d'abord. */
    public function journal(): JsonResponse
    {
        return $this->success(AuditLog::with('user')->whereNull('organisation_id')->latest('id')->limit(100)->get()->map(fn (AuditLog $l) => [
            'id' => $l->id,
            'action' => $l->action,
            'par' => $l->user?->name,
            'donnees' => $l->donnees,
            'le' => $l->created_at?->toISOString(),
        ]));
    }

    /** @return array<string,mixed> */
    private function presenter(Organisation $o): array
    {
        return [
            'id' => $o->id,
            'code' => $o->code,
            'nom' => $o->nom,
            'sigle' => $o->sigle,
            'pays' => $o->pays,
            'devise' => $o->devise,
            'actif' => (bool) $o->actif,
            'suspendue_le' => $o->suspendue_le?->toISOString(),
            'created_at' => $o->created_at?->toISOString(),
        ];
    }
}

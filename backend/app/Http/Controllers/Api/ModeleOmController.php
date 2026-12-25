<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModeleOm;
use App\Models\ModeleOmVersion;
use App\Services\DocumentService;
use App\Services\ModeleOmService;
use App\Support\Langue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Modèles d'ordre de mission : contenu, numérotation, champs exigés ; une version publiée est figée. */
class ModeleOmController extends Controller
{
    public function __construct(private readonly ModeleOmService $service) {}

    public function index(): JsonResponse
    {
        $options = fn (array $liste) => collect($liste)->map(fn ($libelle, $code) => compact('code', 'libelle'))->values();

        return $this->success([
            'modeles' => ModeleOm::with('versions')->orderByDesc('par_defaut')->orderBy('nom')->get()->map(fn (ModeleOm $m) => $this->presenter($m)),
            'blocs' => $options(ModeleOmService::BLOCS),
            'champs' => $options(ModeleOmService::CHAMPS),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['nom' => 'required|string|max:120|unique:modeles_om,nom']);

        return $this->created($this->presenter($this->service->creer($data['nom'], $request->user())), 'Modèle créé.');
    }

    public function update(Request $request, ModeleOm $modele): JsonResponse
    {
        $data = $request->validate(['nom' => ['required', 'string', 'max:120', Rule::unique('modeles_om', 'nom')->ignore($modele->id)]] + $this->regles(), $this->messages());
        $this->service->enregistrer($modele, $data['nom'], $data['contenu'], $request->user());

        return $this->success($this->presenter($modele->fresh()), 'Brouillon du modèle enregistré.');
    }

    public function publier(Request $request, ModeleOm $modele): JsonResponse
    {
        $version = $this->service->publier($modele, $request->user());

        return $this->success($this->presenter($modele->fresh()), "Version {$version->version} publiée : elle s’applique aux prochains ordres.");
    }

    public function regler(Request $request, ModeleOm $modele): JsonResponse
    {
        $data = $request->validate(['par_defaut' => 'required|boolean', 'actif' => 'required|boolean']);

        return $this->success($this->presenter($this->service->regler($modele, $data['par_defaut'], $data['actif'], $request->user())), 'Modèle mis à jour.');
    }

    /** PDF d'un contenu en cours de saisie, avec des données fictives et sans QR code. */
    public function apercu(Request $request, DocumentService $documents)
    {
        $contenu = ModeleOmService::contenu($request->validate($this->regles(), $this->messages())['contenu']);

        return response($documents->apercu($contenu), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="apercu.pdf"']);
    }

    private function regles(): array
    {
        return [
            'contenu' => 'required|array',
            'contenu.langue' => 'sometimes|'.Langue::regle(),
            'contenu.titre' => 'required|string|max:120',
            'contenu.numerotation' => ['required', 'string', 'max:60', 'regex:~^(?:[A-Za-z0-9 _./-]|\{(?:SIGLE|ANNEE|MOIS|NUMERO)\})+$~', 'regex:/\{NUMERO\}/'],
            'contenu.blocs' => 'required|array|min:1',
            'contenu.blocs.*' => ['string', 'distinct', Rule::in(array_keys(ModeleOmService::BLOCS))],
            'contenu.champs_obligatoires' => 'present|array',
            'contenu.champs_obligatoires.*' => ['string', 'distinct', Rule::in(array_keys(ModeleOmService::CHAMPS))],
            'contenu.mentions' => 'nullable|string|max:3000',
        ];
    }

    private function messages(): array
    {
        return ['contenu.numerotation.regex' => 'La numérotation contient {NUMERO}, et au choix {SIGLE}, {ANNEE}, {MOIS}, des lettres, des chiffres et les signes . _ / -.'];
    }

    private function presenter(ModeleOm $m): array
    {
        $version = fn (?ModeleOmVersion $v) => $v === null ? null : [
            'version' => $v->version, 'contenu' => $v->contenu, 'publie_le' => $v->publie_le?->toISOString(), 'publie_par' => $v->publie_par_nom,
        ];
        $m->loadMissing('versions');

        return [
            'id' => $m->id, 'nom' => $m->nom, 'par_defaut' => (bool) $m->par_defaut, 'actif' => (bool) ($m->actif ?? true),
            'publiee' => $version($m->versions->firstWhere('statut', 'PUBLIE')), 'brouillon' => $version($m->versions->firstWhere('statut', 'BROUILLON')),
        ];
    }
}

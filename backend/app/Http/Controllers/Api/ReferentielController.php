<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModeleOm;
use App\Services\ReferentielService;
use App\Support\CategorieIndice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Listes de référence de l'organisation : catégories, zones, types, centres, projets, bailleurs, sites, véhicules. */
class ReferentielController extends Controller
{
    public function __construct(private readonly ReferentielService $service) {}

    /** Toutes les listes, entrées actives seulement : alimente les formulaires et les libellés. */
    public function index(): JsonResponse
    {
        return $this->success(collect(array_keys(ReferentielService::LISTES))
            ->mapWithKeys(fn (string $liste) => [$liste => $this->service->lister($liste)])
            ->put('modeles_om', ModeleOm::with('publiee')->where('actif', true)->whereHas('publiee')->orderByDesc('par_defaut')->orderBy('nom')->get()->map(fn (ModeleOm $m) => [
                'id' => $m->id, 'nom' => $m->nom, 'par_defaut' => $m->par_defaut, 'champs_obligatoires' => $m->publiee->contenu['champs_obligatoires'],
            ]))
            ->put('categorie_par_seuils', CategorieIndice::parSeuils()));
    }

    /** Une liste complète, entrées désactivées comprises (écran de gestion). */
    public function show(string $liste): JsonResponse
    {
        return $this->success($this->service->lister($liste, actives: false));
    }

    public function store(Request $request, string $liste): JsonResponse
    {
        ReferentielService::modele($liste);
        $data = $request->validate($this->service->regles($liste, creation: true), $this->messages());

        return $this->created($this->service->creer($liste, $data, $request->user()), 'Entrée ajoutée.');
    }

    public function update(Request $request, string $liste, int $entree): JsonResponse
    {
        $modele = ReferentielService::modele($liste)::findOrFail($entree);
        $data = $request->validate($this->service->regles($liste, creation: false), $this->messages());

        return $this->success($this->service->modifier($liste, $modele, $data, $request->user()), 'Entrée mise à jour.');
    }

    public function destroy(Request $request, string $liste, int $entree): JsonResponse
    {
        $this->service->supprimer($liste, ReferentielService::modele($liste)::findOrFail($entree), $request->user());

        return $this->success(null, 'Entrée supprimée.');
    }

    private function messages(): array
    {
        return [
            'code.regex' => 'Le code ne contient que des majuscules, des chiffres et des tirets bas.',
            'code.unique' => 'Ce code existe déjà dans cette liste.',
            'date_fin.after_or_equal' => 'La fin du projet précède son début.',
        ];
    }
}

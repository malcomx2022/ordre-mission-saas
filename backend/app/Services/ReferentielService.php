<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Bailleur;
use App\Models\Bareme;
use App\Models\Categorie;
use App\Models\CentreCout;
use App\Models\Demande;
use App\Models\Depense;
use App\Models\Etape;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Projet;
use App\Models\Site;
use App\Models\TypePriseEnCharge;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\ZoneGeographique;
use App\Support\CategorieIndice;
use App\Support\Pays;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Listes de référence propres à chaque organisation.
 *
 * Une entrée se désactive plutôt qu'elle ne se supprime dès qu'un dossier l'emploie : un
 * ordre signé garde son vocabulaire. Le code ne change jamais, il relie barème, agents et ordres.
 */
class ReferentielService
{
    /** Liste => [modèle, champs propres et leurs règles]. */
    public const LISTES = [
        'categories' => [Categorie::class, [
            'libelle_court' => 'nullable|string|max:60', 'rang' => 'sometimes|integer|min:0|max:999',
            'indice_min' => 'nullable|integer|min:0|max:100000', 'salaire_min' => 'nullable|integer|min:0|max:1000000000',
        ]],
        'zones' => [ZoneGeographique::class, [
            'libelle_court' => 'nullable|string|max:60', 'rang' => 'sometimes|integer|min:0|max:999',
            'portee' => 'required|in:INTERIEUR,EXTERIEUR', 'mots_cles' => 'sometimes|array|max:300', 'mots_cles.*' => 'string|max:80',
        ]],
        'types' => [TypePriseEnCharge::class, [
            'rang' => 'sometimes|integer|min:0|max:999', 'portee' => 'required|in:INTERIEUR,EXTERIEUR,TOUTES',
        ]],
        'centres' => [CentreCout::class, []],
        'projets' => [Projet::class, [
            'bailleur_id' => 'nullable|integer|exists:bailleurs,id', 'budget' => 'nullable|integer|min:0|max:1000000000000', 'date_debut' => 'nullable|date', 'date_fin' => 'nullable|date|after_or_equal:date_debut',
        ]],
        'bailleurs' => [Bailleur::class, [
            'natures' => 'sometimes|array', 'pieces' => 'sometimes|array|max:20', 'pieces.*' => 'required|string|max:200|distinct',
            'indemnites' => 'sometimes|boolean', 'justificatif_obligatoire' => 'sometimes|boolean', 'consignes' => 'nullable|string|max:3000',
        ]],
        'sites' => [Site::class, [
            'adresse' => 'nullable|string|max:250', 'contact_nom' => 'nullable|string|max:150', 'contact_telephone' => 'nullable|string|max:60',
            'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90', 'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180',
            'rayon' => 'nullable|integer|min:20|max:50000',
        ]],
        'vehicules' => [Vehicule::class, ['places' => 'nullable|integer|min:1|max:200']],
    ];

    /**
     * Installe les catégories, zones et types d'un modèle d'organisation (config/modeles_organisation.php).
     * Rejouable : complète sans effacer.
     */
    public function installer(string $modele): void
    {
        $definition = config("modeles_organisation.{$modele}.referentiels") ?? throw new \InvalidArgumentException("Modèle d’organisation inconnu : {$modele}");

        foreach ($definition as $liste => $entrees) {
            foreach ($entrees as $rang => $entree) {
                if (($entree['mots_cles'] ?? null) === 'VILLES_DU_PAYS') {
                    // Un modèle réservé à un pays décrit ce pays-là.
                    $entree['mots_cles'] = Pays::profil(config("modeles_organisation.{$modele}.pays")[0] ?? null)['villes'];
                }
                self::LISTES[$liste][0]::updateOrCreate(['code' => $entree['code']], $entree + ['rang' => $rang + 1]);
            }
        }
        CategorieIndice::oublier();
    }

    /** @return Collection<int,Model> */
    public function lister(string $liste, bool $actives = true): Collection
    {
        $modele = self::modele($liste);

        return $modele::query()
            ->when($actives, fn ($q) => $q->where('actif', true))
            ->when(in_array($liste, ['categories', 'zones', 'types'], true), fn ($q) => $q->orderBy('rang'))
            ->orderBy('code')
            ->get();
    }

    /** @return array<string,mixed> */
    public function regles(string $liste, bool $creation): array
    {
        $regles = self::LISTES[$liste][1] + ['libelle' => 'required|string|max:120', 'actif' => 'sometimes|boolean'];
        if ($liste === 'bailleurs') {
            $regles['natures.*'] = ['distinct', Rule::in(array_keys(Depense::NATURES))];
        }
        if ($creation) {
            // Codes en majuscules sans espace, sauf l'immatriculation et les codes comptables, repris tels quels.
            $technique = in_array($liste, ['categories', 'zones', 'types'], true);
            $regles['code'] = ['required', 'string', 'max:40', $technique ? 'regex:/^[A-Z0-9_]+$/' : 'regex:/^[^\s].*$/',
                Rule::unique((new (self::modele($liste)))->getTable(), 'code')];
        }

        return $regles;
    }

    public function creer(string $liste, array $data, User $user): Model
    {
        return $this->ecrire($liste, new (self::modele($liste)), $data, $user, 'CREATE_REFERENTIEL');
    }

    public function modifier(string $liste, Model $entree, array $data, User $user): Model
    {
        unset($data['code']);

        return $this->ecrire($liste, $entree, $data, $user, 'UPDATE_REFERENTIEL');
    }

    public function supprimer(string $liste, Model $entree, User $user): void
    {
        if ($this->employee($liste, $entree)) {
            throw ValidationException::withMessages([
                'code' => ["« {$entree->code} » est employé par des dossiers : désactivez-le plutôt que de le supprimer."],
            ]);
        }

        DB::transaction(function () use ($liste, $entree, $user) {
            $entree->delete();
            AuditService::log($user, 'DELETE_REFERENTIEL', $liste, $entree->id, ['code' => $entree->code, 'libelle' => $entree->libelle]);
        });
        CategorieIndice::oublier();
    }

    /** @return class-string<Model> */
    public static function modele(string $liste): string
    {
        return (self::LISTES[$liste] ?? abort(404, 'Liste de référence inconnue.'))[0];
    }

    private function ecrire(string $liste, Model $entree, array $data, User $user, string $action): Model
    {
        if (isset($data['mots_cles'])) {
            $data['mots_cles'] = array_values(array_unique(array_filter(array_map(fn ($m) => Str::squish(Str::upper(Str::ascii($m))), $data['mots_cles']))));
        }

        DB::transaction(function () use ($liste, $entree, $data, $user, $action) {
            $entree->fill($data);
            $avant = array_intersect_key($entree->getOriginal(), $entree->getDirty());
            $change = $entree->getDirty();
            $entree->save();
            AuditService::log($user, $action, $liste, $entree->id, ['code' => $entree->code, 'apres' => $change] + ($avant === [] ? [] : ['avant' => $avant]));
        });
        CategorieIndice::oublier();

        return $entree->refresh();
    }

    private function employee(string $liste, Model $entree): bool
    {
        $par = fn (array $usages, string $valeur) => collect($usages)->contains(fn ($u) => $u[0]::where($u[1], $valeur)->exists());

        return match ($liste) {
            'categories' => $par([[Agent::class, 'categorie'], [Bareme::class, 'categorie'], [OrdreMission::class, 'categorie']], $entree->code),
            'zones' => $par([[Bareme::class, 'zone_code'], [Mission::class, 'zone_code'], [OrdreMission::class, 'zone_code'], [Demande::class, 'zone_code']], $entree->code),
            'types' => $par([[Bareme::class, 'type_prise_en_charge'], [OrdreMission::class, 'type_prise_en_charge']], $entree->code)
                || OrdreMission::whereJsonContains('lignes_per_diem', [['type' => $entree->code]])->exists(),
            'centres' => $par([[Demande::class, 'centre_cout_id'], [Mission::class, 'centre_cout_id']], (string) $entree->id),
            'projets' => $par([[Demande::class, 'projet_id'], [Mission::class, 'projet_id']], (string) $entree->id),
            'bailleurs' => $par([[Projet::class, 'bailleur_id']], (string) $entree->id),
            'sites' => $par([[Etape::class, 'site_id']], (string) $entree->id),
            'vehicules' => $par([[Demande::class, 'vehicule_id'], [Mission::class, 'vehicule_id']], (string) $entree->id),
        };
    }
}

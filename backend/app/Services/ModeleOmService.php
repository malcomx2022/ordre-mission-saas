<?php

namespace App\Services;

use App\Models\ModeleOm;
use App\Models\ModeleOmVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modèles d'ordre de mission de l'organisation : on modifie un brouillon, on publie une
 * version. Une version publiée ne change plus ; les ordres déjà émis gardent la leur.
 */
class ModeleOmService
{
    /** Blocs disponibles, dans l'ordre proposé. « visas » et le QR code sont toujours imprimés. */
    public const BLOCS = [
        'beneficiaire' => 'Bénéficiaire',
        'mission' => 'Mission',
        'itineraire' => 'Itinéraire',
        'activites' => 'Activités et livrables attendus',
        'logistique' => 'Transport et imputation',
        'indemnites' => 'Indemnités',
    ];

    /** Champs qu'un modèle peut exiger de la demande. */
    public const CHAMPS = [
        'contexte' => 'Contexte',
        'projet' => 'Projet',
        'centre_cout' => 'Centre de coûts',
        'vehicule' => 'Véhicule',
        'moyen_transport' => 'Moyen de transport',
        'contact' => 'Contact à chaque étape',
        'activites' => 'Activités à chaque étape',
        'livrables' => 'Livrables attendus',
    ];

    /** Installe et publie le modèle d'ordre d'un modèle d'organisation, si elle n'en a aucun. */
    public function installer(array $definition): void
    {
        if (ModeleOm::exists()) {
            return;
        }
        $modele = ModeleOm::create(['nom' => $definition['nom'], 'par_defaut' => true]);
        $modele->versions()->create([
            'version' => 1, 'statut' => 'PUBLIE', 'publie_le' => now(), 'publie_par_nom' => 'Modèle d’organisation',
            'contenu' => self::contenu(array_diff_key($definition, ['nom' => 0])),
        ]);
    }

    /** Contenu complet d'une version : les réglages absents prennent leur valeur de départ. */
    public static function contenu(array $partiel = []): array
    {
        return array_intersect_key($partiel, self::depart()) + self::depart();
    }

    public function creer(string $nom, User $user): ModeleOm
    {
        return DB::transaction(function () use ($nom, $user) {
            $modele = ModeleOm::create(['nom' => $nom]);
            $modele->versions()->create(['version' => 1, 'statut' => 'BROUILLON', 'contenu' => self::contenu()]);
            AuditService::log($user, 'CREATE_MODELE_OM', 'modele_om', $modele->id, ['nom' => $nom]);

            return $modele;
        });
    }

    public function enregistrer(ModeleOm $modele, string $nom, array $contenu, User $user): ModeleOmVersion
    {
        return DB::transaction(function () use ($modele, $nom, $contenu, $user) {
            ModeleOm::lockForUpdate()->findOrFail($modele->id)->update(['nom' => $nom]);
            $version = $modele->versions()->where('statut', 'BROUILLON')->first()
                ?? $modele->versions()->make(['version' => (int) $modele->versions()->max('version') + 1, 'statut' => 'BROUILLON']);
            $version->fill(['contenu' => self::contenu($contenu)])->save();
            AuditService::log($user, 'UPDATE_MODELE_OM', 'modele_om', $modele->id, ['nom' => $nom, 'version' => $version->version]);

            return $version;
        });
    }

    public function publier(ModeleOm $modele, User $user): ModeleOmVersion
    {
        return DB::transaction(function () use ($modele, $user) {
            ModeleOm::lockForUpdate()->findOrFail($modele->id);
            $version = $modele->versions()->where('statut', 'BROUILLON')->first();
            if ($version === null) {
                throw ValidationException::withMessages(['modele' => ['Aucune modification à publier.']]);
            }
            $modele->versions()->where('statut', 'PUBLIE')->update(['statut' => 'ARCHIVE']);
            $version->update(['statut' => 'PUBLIE', 'publie_le' => now(), 'publie_par_nom' => $user->name]);
            AuditService::log($user, 'PUBLISH_MODELE_OM', 'modele_om', $modele->id, ['nom' => $modele->nom, 'version' => $version->version]);

            return $version;
        });
    }

    /** Modèle proposé par défaut, ou retiré du choix. Le modèle par défaut reste actif et publié. */
    public function regler(ModeleOm $modele, bool $parDefaut, bool $actif, User $user): ModeleOm
    {
        return DB::transaction(function () use ($modele, $parDefaut, $actif, $user) {
            if ($parDefaut && ! $modele->publiee()->exists()) {
                throw ValidationException::withMessages(['par_defaut' => ['Publiez ce modèle avant d’en faire le modèle par défaut.']]);
            }
            if (($parDefaut || $modele->par_defaut) && ! $actif) {
                throw ValidationException::withMessages(['actif' => ['Le modèle par défaut reste actif : choisissez-en d’abord un autre.']]);
            }
            if ($parDefaut) {
                ModeleOm::where('par_defaut', true)->update(['par_defaut' => false]);
                $modele->par_defaut = true;
            }
            $modele->actif = $actif;
            $modele->save();
            AuditService::log($user, 'UPDATE_MODELE_OM', 'modele_om', $modele->id, ['nom' => $modele->nom, 'par_defaut' => $modele->par_defaut, 'actif' => $actif]);

            return $modele;
        });
    }

    /** Version publiée du modèle choisi, à défaut du modèle par défaut. */
    public function applicable(?int $modele): ModeleOmVersion
    {
        $q = ModeleOmVersion::with('modele')->where('statut', 'PUBLIE');

        return ($modele !== null ? (clone $q)->where('modele_id', $modele)->first() : null)
            ?? $q->whereHas('modele', fn ($m) => $m->where('par_defaut', true))->first()
            ?? throw ValidationException::withMessages(['modele_om_id' => ['Aucun modèle d’ordre de mission n’est publié : votre administrateur doit en publier un.']]);
    }

    private static function depart(): array
    {
        return [
            'langue' => 'fr',
            'titre' => 'Ordre de mission',
            'numerotation' => 'OM/{SIGLE}/{ANNEE}/{NUMERO}',
            'blocs' => ['beneficiaire', 'mission', 'itineraire', 'activites', 'logistique'],
            'champs_obligatoires' => [],
            'mentions' => '',
        ];
    }
}

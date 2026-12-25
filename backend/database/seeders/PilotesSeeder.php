<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Bailleur;
use App\Models\Bareme;
use App\Models\Organisation;
use App\Models\Projet;
use App\Models\User;
use App\Services\OrganisationService;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/**
 * DÉMONSTRATION : trois organisations pilotes fictives, chacune d'après un modèle différent,
 * prêtes à mener une mission de la demande au rapport validé (scripts/recette/pilotes.cjs).
 *
 * Comptes (mot de passe « password ») : agent@, responsable@, finance@, daf@, direction@ et
 * superadmin@, suivis du domaine de l'organisation.
 */
class PilotesSeeder extends Seeder
{
    /** code => [nom, sigle, modèle, domaine, catégorie du missionnaire, catégorie du responsable] */
    public const ORGANISATIONS = [
        'pilote-mairie' => ['Mairie de Démonstration', 'MDD', 'ADMINISTRATION_BJ', 'mairie.demo.test', 'INDICE_400_799', 'INDICE_SUP_800'],
        'pilote-pme' => ['Terrain Services (démonstration)', 'TSD', 'PME', 'pme.demo.test', 'AGENT', 'CADRE'],
        'pilote-ong' => ['Eau pour Tous (démonstration)', 'EPT', 'ONG', 'ong.demo.test', 'AGENT', 'CADRE'],
    ];

    /** Taux fictifs, uniquement pour les modèles livrés sans barème. */
    private const TAUX = ['DIRECTION' => 40000, 'CADRE' => 30000, 'AGENT' => 20000];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error('PilotesSeeder pose des mots de passe connus : refusé hors développement.');

            return;
        }

        foreach (self::ORGANISATIONS as $code => [$nom, $sigle, $modele, $domaine, $categorie, $categorieResponsable]) {
            if (Contexte::plateforme(fn () => Organisation::where('code', $code)->exists())) {
                continue;
            }
            $cree = app(OrganisationService::class)->creer([
                'code' => $code, 'nom' => $nom, 'sigle' => $sigle, 'modele' => $modele, 'bareme_modele' => true,
                'admin_name' => 'Administration '.$sigle, 'admin_email' => "superadmin@{$domaine}", 'admin_password' => 'password',
            ]);
            Contexte::pour($cree['organisation']->id, fn () => $this->remplir($modele, $domaine, $categorie, $categorieResponsable));
        }
    }

    private function remplir(string $modele, string $domaine, string $categorie, string $categorieResponsable): void
    {
        if ($modele !== 'ADMINISTRATION_BJ') {
            foreach (self::TAUX as $cat => $taux) {
                foreach (['NATIONAL' => 1, 'INTERNATIONAL' => 3] as $zone => $facteur) {
                    foreach (['REPAS' => 0.25, 'JOURNEE_COMPLETE' => 0.5, 'NUITEE' => 1] as $type => $part) {
                        Bareme::create(['categorie' => $cat, 'zone_code' => $zone, 'type_prise_en_charge' => $type, 'taux_journalier' => (int) ($taux * $facteur * $part)]);
                    }
                }
            }
        }
        if ($modele === 'ONG') {
            $bailleur = Bailleur::create(['code' => 'FONDS-DEMO', 'libelle' => 'Fonds de démonstration', 'natures' => ['TRANSPORT', 'CARBURANT', 'HEBERGEMENT'], 'justificatif_obligatoire' => true, 'pieces' => ['Liste de présence signée']]);
            Projet::create(['bailleur_id' => $bailleur->id, 'budget' => 5000000] + ['code' => 'EAU-RURALE', 'libelle' => 'Eau rurale (projet fictif)', 'actif' => true]);
        }

        $responsable = $this->agent('PIL-001', 'LAWANI', 'Rachidath', 'Responsable de service', $categorieResponsable, '0197000101');
        $missionnaire = $this->agent('PIL-002', 'HOUNSOU', 'Bienvenue', 'Chargé de suivi', $categorie, '0197000102', $responsable->id);
        $this->agent('PIL-003', 'TCHABI', 'Moussa', 'Conducteur', $categorie, '0197000103', $responsable->id);

        $this->compte('agent', $domaine, 'Bienvenue HOUNSOU', Permissions::MISSIONNAIRE, 'Chargé de suivi', $missionnaire->id);
        $this->compte('responsable', $domaine, 'Rachidath LAWANI', Permissions::RESPONSABLE, 'Responsable de service', $responsable->id);
        $this->compte('finance', $domaine, 'Clarisse SOSSOU', Permissions::AGENT_FINANCIER, 'Comptable');
        $this->compte('daf', $domaine, 'Rodrigue ALAPINI', Permissions::DAF, 'Direction financière');
        $this->compte('direction', $domaine, 'Ganiath BIO', Permissions::DG, 'Direction générale');
    }

    private function agent(string $matricule, string $nom, string $prenoms, string $fonction, string $categorie, string $telephone, ?int $responsable = null): Agent
    {
        return Agent::create([
            'matricule' => $matricule, 'nom' => $nom, 'prenoms' => $prenoms, 'grade' => $fonction, 'categorie' => $categorie,
            'indice' => ['INDICE_SUP_800' => 850, 'INDICE_400_799' => 520][$categorie] ?? null,
            'telephone' => $telephone, 'operateur' => 'MTN', 'responsable_id' => $responsable, 'actif' => true,
        ]);
    }

    private function compte(string $nom, string $domaine, string $identite, string $profil, string $fonction, ?int $agent = null): void
    {
        $user = new User(['name' => $identite, 'email' => "{$nom}@{$domaine}", 'password' => 'password']);
        $user->forceFill(['role' => $profil, 'fonction' => $fonction, 'agent_id' => $agent, 'actif' => true, 'must_change_password' => false])->save();
    }
}

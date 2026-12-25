<?php

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/**
 * DÉMONSTRATION uniquement : deux organisations fictives et leurs comptes, puis trois
 * organisations pilotes (PilotesSeeder), une par modèle.
 *
 * En production, rien n'est semé : `php artisan plateforme:installer` crée le compte de
 * l'exploitant, qui crée ensuite chaque organisation depuis son espace.
 *
 * Lancé au nom d'une organisation (tests), il ne remplit que celle-ci.
 */
class DatabaseSeeder extends Seeder
{
    /** code => [nom, sigle, couleur, adresse, domaine des comptes] */
    private const ORGANISATIONS = [
        'demo-nord' => ['Agence de Démonstration Nord', 'ADN', '#1F5F8B', 'Quartier des Essais, Ville Nord', 'demo.test'],
        'demo-sud' => ['Office de Démonstration Sud', 'ODS', '#7A3E9D', 'Avenue de la Recette, Ville Sud', 'sud.demo.test'],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->error('Données de démonstration refusées hors développement. Utilisez `php artisan plateforme:installer`.');

            return;
        }

        if (Contexte::id() !== null) {
            $this->remplir();

            return;
        }

        $this->creerExploitant();

        foreach (self::ORGANISATIONS as $code => [$nom, $sigle, $couleur, $adresse, $domaine]) {
            $organisation = Contexte::plateforme(fn () => Organisation::updateOrCreate(
                ['code' => $code],
                ['nom' => $nom, 'sigle' => $sigle, 'couleur' => $couleur, 'adresse' => $adresse, 'email' => "contact@{$domaine}"],
            ));

            UserSeeder::$domaine = $domaine;
            Contexte::pour($organisation->id, function () {
                $this->remplir();
                $this->call(DemoCircuitSeeder::class);
            });
        }
        UserSeeder::$domaine = 'demo.test';

        $this->call(PilotesSeeder::class);
    }

    private function creerExploitant(): void
    {
        Contexte::avecPlateformeSeule(function () {
            if (User::where('role', Permissions::EXPLOITANT)->doesntExist()) {
                $user = new User(['name' => 'Exploitant de démonstration', 'email' => 'exploitant@demo.test', 'password' => 'password']);
                $user->forceFill(['role' => Permissions::EXPLOITANT, 'actif' => true])->save();
            }
        });
    }

    /** Une organisation complète : comptes, barème modèle, agents, missions, paiements factices. */
    private function remplir(): void
    {
        $this->call([
            UserSeeder::class,        // un compte par profil
            ZoneSeeder::class,        // 4 zones de référence
            BaremeSeeder::class,      // barème modèle
            AgentSeeder::class,       // référentiel bénéficiaires (dont CAV)
            MissionSeeder::class,     // mission de démonstration (BOHICON, à traiter)
            OrdreMissionSeeder::class, // OM participant + OM CAV (statut IMPORTE)
            PaiementDemoSeeder::class, // missions soldées + versements CONFIRMÉS (mois courant)
            AuditLogSeeder::class,    // journal d'activité
        ]);
    }
}

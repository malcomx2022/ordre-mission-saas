<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /** Domaine des comptes de démonstration : une adresse est unique sur toute la plateforme. */
    public static string $domaine = 'demo.test';

    public static function email(string $compte): string
    {
        return $compte.'@'.self::$domaine;
    }

    public function run(): void
    {
        // Super administrateur de l'organisation de démonstration.
        $sa = config('profils.superadmin');
        $sa['email'] = self::$domaine === 'demo.test' ? $sa['email'] : self::email('superadmin');
        User::updateOrCreate(
            ['email' => $sa['email']],
            ['name' => $sa['name'], 'password' => Hash::make($this->motDePasseSuperAdmin($sa)), 'role' => User::ROLE_SUPER_ADMIN, 'actif' => true],
        );

        // Comptes de démonstration (mot de passe 'password') : JAMAIS en production.
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        // Un compte de démonstration par profil.
        $comptes = [
            ['name' => 'Aubin LANTONKPO', 'email' => self::email('admin'), 'role' => User::ROLE_ADMIN],
            ['name' => 'Marie DOSSOU', 'email' => self::email('gestion'), 'role' => User::ROLE_GESTIONNAIRE_OM],
            ['name' => 'Amina BELLO', 'email' => self::email('finance'), 'role' => User::ROLE_AGENT_FINANCIER],
            ['name' => 'Firmin D. KPONTON', 'email' => self::email('daf'), 'role' => User::ROLE_DAF],
            ['name' => 'Armel ZANNOU', 'email' => self::email('dg'), 'role' => User::ROLE_DG],
            ['name' => 'Paul KOTIN', 'email' => self::email('controle'), 'role' => User::ROLE_CONTROLEUR],
            ['name' => 'Pierre HOUNGBO', 'email' => self::email('lecteur'), 'role' => User::ROLE_LECTEUR],
        ];

        foreach ($comptes as $c) {
            // Ne jamais écraser le super admin si un email de démo coïncide avec le sien.
            if ($c['email'] === $sa['email']) {
                continue;
            }
            User::updateOrCreate(
                ['email' => $c['email']],
                ['name' => $c['name'], 'password' => Hash::make('password'), 'role' => $c['role'], 'actif' => true],
            );
        }
    }

    /**
     * Mot de passe du super admin initial.
     * - Défini via SUPERADMIN_PASSWORD : utilisé tel quel.
     * - Absent en local/testing : repli de développement 'password'.
     * - Absent en production : ERREUR (aucun mot de passe par défaut en prod).
     *
     * @param  array{name:string,email:string,password:?string}  $sa
     */
    private function motDePasseSuperAdmin(array $sa): string
    {
        if (! empty($sa['password'])) {
            return $sa['password'];
        }

        if (app()->environment(['local', 'testing'])) {
            return 'password';
        }

        throw new \RuntimeException(
            'SUPERADMIN_PASSWORD doit être défini dans le .env en production '
            .'(aucun mot de passe par défaut autorisé).'
        );
    }
}

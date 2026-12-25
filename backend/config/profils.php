<?php

use App\Support\Permissions;

/*
|--------------------------------------------------------------------------
| Profils, permissions et matrice d'accès (RBAC natif, sans package)
|--------------------------------------------------------------------------
| Vue de App\Support\Permissions, seule source de vérité : lue par
| PermissionRepository quand la matrice n'est pas personnalisée.
|
| Le SUPER_ADMIN n'apparaît PAS dans la matrice : il a accès implicite à TOUT
| via Gate::before (cf. App\Providers\AuthServiceProvider).
| superadmins.gerer et parametres.gerer ne sont attribués à aucun profil :
| ils restent exclusifs au SUPER_ADMIN.
*/

return [

    'profils' => Permissions::PROFILS,
    'libelles' => Permissions::LIBELLES,
    'permissions' => Permissions::TOUTES,
    'matrice' => Permissions::MATRICE,

    // SUPER_ADMIN de l'organisation de démonstration (développement seulement : en
    // production, chaque organisation reçoit le sien à sa création par l'exploitant).
    'superadmin' => [
        'name' => env('SUPERADMIN_NAME', 'Super Administrateur'),
        'email' => env('SUPERADMIN_EMAIL', 'superadmin@demo.test'),
        'password' => env('SUPERADMIN_PASSWORD'),
    ],
];

<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Le SUPER_ADMIN a accès implicite à tout, dans SON organisation : la
        // plateforme (autres organisations, sauvegardes) n'en fait pas partie.
        Gate::before(fn (User $user, string $cle) => $user->isSuperAdmin() && $cle !== Permissions::PLATEFORME_GERER ? true : null);

        // Une Gate par clé de permission, adossée à la matrice des profils.
        foreach ([...Permissions::TOUTES, Permissions::PLATEFORME_GERER] as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
    }
}

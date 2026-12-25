<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Parametres;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paramètres › Maintenance « Mode maintenance » : l'API répond 503 à tous,
 * sauf au super administrateur, qui garde la main pour lever le mode.
 *
 * Propre à une organisation : les autres ne sont pas touchées. La connexion reste
 * ouverte, sans quoi le super administrateur ne pourrait plus lever le mode.
 * Le SPA bascule sur son écran
 * Maintenance au premier 503 et y revient seul une fois le mode levé.
 * Distinct de `php artisan down`, réservé aux mises à jour.
 */
class MaintenanceApplication
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Parametres::maintenance() || $request->is('api/auth/logout')) {
            return $next($request);
        }

        $utilisateur = $request->user();
        if ($utilisateur instanceof User && $utilisateur->role === User::ROLE_SUPER_ADMIN) {
            return $next($request);
        }

        return response()->json(['message' => 'Application en maintenance. Merci de réessayer plus tard.'], 503)
            ->header('Retry-After', '300');
    }
}

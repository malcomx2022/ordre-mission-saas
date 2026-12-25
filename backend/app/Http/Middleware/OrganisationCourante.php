<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Support\Organisations\Contexte;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exécute la requête au nom de l'organisation du compte connecté. Placé juste après
 * l'authentification et AVANT la résolution des modèles de route : l'identifiant d'un
 * objet d'une autre organisation répond 404, comme un objet inexistant.
 */
class OrganisationCourante
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        return Contexte::pourUtilisateur($user, function () use ($user, $request, $next) {
            if (! $user->estExploitant() && ! Organisation::whereKey($user->organisation_id)->where('actif', true)->exists()) {
                return response()->json([
                    'message' => 'Votre organisation est suspendue. Contactez l’exploitant de la plateforme.',
                    'code' => 'ORGANISATION_SUSPENDUE',
                ], 403);
            }

            return $next($request);
        });
    }
}

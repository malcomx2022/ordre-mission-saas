<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session de l'interface : le jeton voyage dans un cookie HttpOnly, illisible par
 * JavaScript. Le reste de l'application continue de raisonner en jeton « Bearer ».
 *
 * Un cookie est joint par le navigateur sans que la page l'ait demandé : une écriture
 * exige donc l'en-tête X-Requested-With, qu'un formulaire tiers ne peut pas poser et
 * que CORS refuse aux origines non déclarées (en plus de SameSite=Lax).
 */
class JetonDepuisCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $jeton = $request->cookies->get((string) config('plateforme.cookie.nom'));

        if (is_string($jeton) && $jeton !== '' && ! $request->headers->has('Authorization')) {
            if (! $request->isMethodSafe() && $request->headers->get('X-Requested-With') !== 'XMLHttpRequest') {
                return response()->json(['message' => 'Requête refusée : origine non vérifiée.'], 403);
            }
            $request->headers->set('Authorization', 'Bearer '.$jeton);
        }

        return $next($request);
    }
}

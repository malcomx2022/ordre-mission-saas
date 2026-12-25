<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FORCER_HTTPS (réglage de la plateforme) : l'API refuse le HTTP en clair.
 *
 * Une lecture (GET/HEAD) est redirigée vers la même adresse en HTTPS ; une
 * écriture est refusée (403) plutôt que redirigée, car une redirection ferait
 * perdre son corps à la requête — et l'aurait déjà transmis en clair.
 * À n'activer qu'une fois le certificat en place.
 */
class ForcerHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('plateforme.forcer_https') || $request->isSecure()) {
            return $next($request);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        return response()->json(['message' => 'HTTPS requis : cette requête doit être envoyée en https://.'], 403);
    }
}

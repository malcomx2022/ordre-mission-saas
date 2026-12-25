<?php

namespace App\Http\Middleware;

use App\Support\Mfa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un profil sensible (signature, paiement, administration) n'accède à rien tant qu'il
 * n'a pas activé la double authentification — sauf de quoi l'activer ou se déconnecter.
 */
class ExigerMfa
{
    private const ROUTES_AUTORISEES = [
        'api/auth/logout',
        'api/auth/me',
        'api/auth/me/permissions',
        'api/auth/mot-de-passe/changer',
        'api/auth/mfa/preparer',
        'api/auth/mfa/activer',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->mfaActive() && Mfa::exigeePour($user) && ! in_array($request->path(), self::ROUTES_AUTORISEES, true)) {
            return response()->json([
                'message' => 'Activez la double authentification pour continuer.',
                'code' => 'MFA_REQUISE',
            ], 423);
        }

        return $next($request);
    }
}

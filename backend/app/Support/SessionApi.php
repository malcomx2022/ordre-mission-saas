<?php

namespace App\Support;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Ouverture et fermeture d'une session d'API.
 *
 * L'interface reçoit son jeton dans un cookie HttpOnly et jamais dans la réponse :
 * un script injecté ne peut pas le lire. Un client sans navigateur (scripts de
 * recette, intégration) le demande explicitement avec `jeton: true`.
 */
final class SessionApi
{
    public static function ouvrir(User $user, Request $request): JsonResponse
    {
        $user->forceFill(['derniere_connexion' => now()])->saveQuietly();

        AuditService::log($user, 'LOGIN', 'session', null, [
            'email' => $user->email,
            'role' => $user->role,
        ]);

        $jeton = $user->createToken('auth-token')->plainTextToken;
        $donnees = [
            'user' => new UserResource($user->loadMissing('agent')),
            'permissions' => $user->permissions(),
            'mfa_a_activer' => ! $user->mfaActive() && Mfa::exigeePour($user),
        ];

        if ($request->boolean('jeton')) {
            return response()->json(['data' => ['token' => $jeton] + $donnees]);
        }

        return response()->json(['data' => $donnees])->withCookie(self::cookie($jeton));
    }

    public static function fermer(JsonResponse $reponse): JsonResponse
    {
        return $reponse->withCookie(self::cookie('', expire: 1));
    }

    /** Cookie de session du navigateur ; la durée réelle est celle du jeton, contrôlée par le serveur. */
    private static function cookie(string $valeur, int $expire = 0): Cookie
    {
        $c = config('plateforme.cookie');

        return Cookie::create($c['nom'], $valeur, $expire, '/', $c['domaine'], $c['securise'], true, true, Cookie::SAMESITE_LAX);
    }
}

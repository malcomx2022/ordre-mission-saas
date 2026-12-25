<?php

namespace App\Models;

use App\Support\Organisations\Contexte;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Jeton d'accès Sanctum. Son titulaire est chargé en mode plateforme : à cet instant
 * l'organisation n'est pas encore connue, c'est lui qui la détermine.
 */
class JetonAcces extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    public static function findToken($token)
    {
        $jeton = parent::findToken($token);

        if ($jeton !== null) {
            Contexte::plateforme(fn () => $jeton->load('tokenable'));
        }

        return $jeton;
    }
}

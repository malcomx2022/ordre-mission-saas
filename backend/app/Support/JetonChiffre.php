<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Jeton chiffré et authentifié (APP_KEY), à usage et durée limités ; ne laisse aucune ligne en base. */
final class JetonChiffre
{
    public static function emettre(string $usage, array $donnees, int $minutes): string
    {
        return rtrim(strtr(Crypt::encryptString(json_encode(['usage' => $usage, 'exp' => now()->addMinutes($minutes)->timestamp, 'd' => $donnees], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /** Données du jeton, ou null s'il est altéré, périmé ou émis pour un autre usage. */
    public static function lire(string $usage, string $jeton): ?array
    {
        $jeton = strtr($jeton, '-_', '+/');
        try {
            $charge = json_decode(Crypt::decryptString($jeton.str_repeat('=', (4 - strlen($jeton) % 4) % 4)), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        return ($charge['usage'] ?? null) === $usage && ($charge['exp'] ?? 0) >= now()->timestamp ? $charge['d'] : null;
    }
}

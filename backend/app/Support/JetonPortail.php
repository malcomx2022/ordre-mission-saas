<?php

namespace App\Support;

use App\Models\OrdreMission;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** Jeton du portail des preuves : chiffré (APP_KEY), limité à UN ordre d'UNE organisation. */
final class JetonPortail
{
    /** Durée de validité, en minutes. */
    public const DUREE = 120;

    public static function emettre(OrdreMission $om): string
    {
        return Crypt::encryptString(json_encode([
            'organisation' => $om->organisation_id,
            'om' => $om->id,
            'exp' => now()->addMinutes(self::DUREE)->timestamp,
        ]));
    }

    /** @return array{organisation:int, om:int}|null */
    public static function lire(Request $request): ?array
    {
        try {
            $charge = json_decode(Crypt::decryptString((string) $request->header('X-Jeton-Preuve', '')), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($charge) || ! isset($charge['organisation'], $charge['om'], $charge['exp']) || (int) $charge['exp'] < now()->timestamp) {
            return null;
        }

        return ['organisation' => (int) $charge['organisation'], 'om' => (int) $charge['om']];
    }
}

<?php

namespace App\Support;

use App\Models\ZoneGeographique;
use Illuminate\Support\Str;

/** Déduction de la zone du barème à partir d'une destination libre, d'après les lieux de chaque zone. */
class ZoneResolver
{
    /** Déduit le code de zone, ou null si la destination est inconnue. */
    public static function deduire(?string $destination): ?string
    {
        if (! $destination) {
            return null;
        }

        $cible = self::normaliser($destination);

        foreach (ZoneGeographique::where('actif', true)->orderBy('rang')->get() as $zone) {
            foreach ($zone->mots_cles ?? [] as $lieu) {
                // Correspondance exacte ou destination contenant le libellé de référence.
                if (str_contains($cible, self::normaliser($lieu))) {
                    return $zone->code;
                }
            }
        }

        return null;
    }

    /** Portée (INTERIEUR / EXTERIEUR) d'une zone de l'organisation. */
    public static function portee(string $zoneCode): string
    {
        return ZoneGeographique::where('code', $zoneCode)->value('portee') ?? 'EXTERIEUR';
    }

    private static function normaliser(string $valeur): string
    {
        // Sans accents, en majuscules, espaces normalisés.
        return Str::squish(Str::upper(Str::ascii($valeur)));
    }
}

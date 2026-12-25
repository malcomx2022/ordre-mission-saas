<?php

namespace App\Support;

/** Numéros mobiles nationaux, d'après le profil du pays de l'organisation (config/pays.php). */
class Telephone
{
    public static function estValide(?string $tel): bool
    {
        return is_string($tel) && preg_match(Pays::profil()['telephone']['regex'], $tel) === 1;
    }

    /** Opérateur désigné par le début du numéro ; null s'il n'en désigne aucun. */
    public static function operateurPour(?string $tel): ?string
    {
        if (! self::estValide($tel)) {
            return null;
        }
        foreach (Pays::operateurs() as $code => $o) {
            foreach ($o['prefixes'] as $prefixe) {
                if (str_starts_with($tel, (string) $prefixe)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** Motif de refus du couple numéro/opérateur, ou null s'il convient. */
    public static function incoherence(?string $tel, ?string $operateur): ?string
    {
        if (! $tel || ! $operateur || ! isset(Pays::operateurs()[$operateur]) || Pays::operateurs()[$operateur]['prefixes'] === []) {
            return null;   // rien à comparer : le début du numéro ne désigne pas cet opérateur
        }
        $deduit = self::operateurPour($tel);

        return match (true) {
            $deduit === $operateur => null,
            $deduit !== null => "Le numéro correspond à l'opérateur {$deduit}, pas à {$operateur}.",
            default => 'Le préfixe du numéro ne correspond à aucun opérateur connu.',
        };
    }

    public static function estCoherent(?string $tel, ?string $operateur): bool
    {
        return self::estValide($tel) && $operateur !== null && self::incoherence($tel, $operateur) === null;
    }
}

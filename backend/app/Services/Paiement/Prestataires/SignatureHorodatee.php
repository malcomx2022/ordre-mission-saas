<?php

namespace App\Services\Paiement\Prestataires;

/**
 * Signature « t=<horodatage>,s=<HMAC-SHA256> » du corps brut, telle que FedaPay l'envoie dans
 * X-FEDAPAY-SIGNATURE. L'horodatage est signé : un message intercepté ne se rejoue pas plus tard.
 */
final class SignatureHorodatee
{
    private const TOLERANCE = 300;

    public static function valide(string $corps, string $entete, ?string $secret): bool
    {
        if (blank($secret)) {
            return false;
        }
        $horodatage = null;
        $signatures = [];
        foreach (explode(',', $entete) as $partie) {
            [$cle, $valeur] = array_pad(explode('=', trim($partie), 2), 2, '');
            match ($cle) {
                't' => $horodatage = ctype_digit($valeur) ? (int) $valeur : null,
                's' => $signatures[] = $valeur,
                default => null,
            };
        }
        if ($horodatage === null || abs(now()->timestamp - $horodatage) > self::TOLERANCE) {
            return false;
        }
        $attendue = hash_hmac('sha256', "{$horodatage}.{$corps}", $secret);

        return array_filter($signatures, fn (string $s) => hash_equals($attendue, $s)) !== [];
    }

    public static function signer(string $corps, string $secret): string
    {
        $t = now()->timestamp;

        return "t={$t},s=".hash_hmac('sha256', "{$t}.{$corps}", $secret);
    }
}

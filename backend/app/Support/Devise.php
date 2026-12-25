<?php

namespace App\Support;

/** Écriture des montants. Ils sont tenus en unités entières de la devise de l'organisation. */
final class Devise
{
    /** Écriture courante : « FCFA » pour les francs CFA, le code sinon. */
    public static function symbole(?string $code = null): string
    {
        $code ??= Pays::devise();

        return config("devises.{$code}.symbole") ?? $code;
    }

    public static function montant(int $montant, ?string $code = null): string
    {
        return number_format($montant, 0, ',', ' ').' '.self::symbole($code);
    }

    /** Nom employé dans l'arrêté en toutes lettres. */
    public static function lettres(): string
    {
        return config('devises.'.Pays::devise().'.lettres') ?? Pays::devise();
    }

    /** Arrondi en entiers : `$numerateur` / `$diviseur`, ramené au multiple de `$pas` selon le sens. */
    public static function arrondir(int $numerateur, int $diviseur, string $sens, int $pas): int
    {
        $unite = $diviseur * $pas;
        $bas = intdiv($numerateur, $unite);
        $reste = $numerateur % $unite;

        return $pas * match ($sens) {
            'INFERIEUR' => $bas,
            'SUPERIEUR' => $bas + ($reste > 0 ? 1 : 0),
            default => $bas + ($reste * 2 >= $unite ? 1 : 0),
        };
    }
}

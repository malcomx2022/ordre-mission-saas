<?php

namespace App\Support;

/**
 * Langue des documents et des pages remises à des personnes extérieures. Le français est la clé
 * des traductions (resources/lang/*.json) ; l'interface de gestion, elle, reste en français.
 */
final class Langue
{
    public const LANGUES = ['fr' => 'Français', 'en' => 'English', 'pt' => 'Português'];

    public static function regle(): string
    {
        return 'in:'.implode(',', array_keys(self::LANGUES));
    }

    /** @param  array<string,mixed>  $valeurs */
    public static function dire(string $texte, string $langue, array $valeurs = []): string
    {
        return (string) __($texte, $valeurs, $langue);
    }
}

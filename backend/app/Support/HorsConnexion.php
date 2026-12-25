<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Saisie faite sans réseau, transmise plus tard. L'heure du téléphone est une déclaration :
 * elle s'affiche à côté de l'heure de réception, et ne la remplace jamais.
 */
final class HorsConnexion
{
    /** Au-delà, l'application a effacé la saisie du téléphone. */
    public const JOURS = 30;

    /** @return array<string,string> règles communes aux saisies transmissibles */
    public static function regles(): array
    {
        return ['cle_saisie' => 'nullable|uuid', 'hors_connexion' => 'sometimes|boolean', 'saisi_le' => 'nullable|required_if:hors_connexion,true|date'];
    }

    /** @return array{hors_connexion:bool, declare_le:?CarbonImmutable} */
    public static function champs(array $data): array
    {
        if (! ($data['hors_connexion'] ?? false)) {
            return ['hors_connexion' => false, 'declare_le' => null];
        }
        $le = CarbonImmutable::parse($data['saisi_le'])->setTimezone(config('app.timezone'));
        // Quelques minutes d'avance : l'horloge d'un téléphone n'est pas exacte.
        if ($le->gt(now()->addMinutes(10)) || $le->lt(now()->subDays(self::JOURS + 1))) {
            throw ValidationException::withMessages(['saisi_le' => ['L’heure déclarée par ce téléphone n’est pas plausible : refaites la saisie en ligne.']]);
        }

        return ['hors_connexion' => true, 'declare_le' => $le->min(now())];
    }
}

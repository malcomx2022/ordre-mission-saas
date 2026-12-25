<?php

namespace App\Services\Paiement\Prestataires;

use App\Models\ConnexionPaiement;
use App\Support\Pays;
use InvalidArgumentException;

/** Annuaire des connecteurs : ajouter un prestataire, c'est une classe et une entrée de config/paiement.php. */
final class Prestataires
{
    private const CONNECTEURS = [
        'FEDAPAY' => ConnecteurFedaPay::class,
        'SIMULATION' => ConnecteurSimulation::class,
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_values(array_filter(array_keys(self::CONNECTEURS), fn (string $c) => ($c !== 'SIMULATION' || self::testsAutorises()) && self::operateurs($c) !== []));
    }

    public static function connecteur(ConnexionPaiement $connexion): Connecteur
    {
        $classe = self::CONNECTEURS[$connexion->prestataire] ?? throw new InvalidArgumentException("Prestataire inconnu : {$connexion->prestataire}");

        return new $classe($connexion);
    }

    /** Opérateurs que ce prestataire paie dans le pays de l'organisation. @return array<string,string> opérateur => mode du prestataire */
    public static function operateurs(string $code): array
    {
        $modes = config("paiement.prestataires.{$code}.operateurs");
        $dansLePays = $modes === '*' ? array_map(fn () => $code, Pays::operateurs()) : ($modes[Pays::code()] ?? []);

        return array_intersect_key($dansLePays, Pays::operateurs());
    }

    public static function testsAutorises(): bool
    {
        return (bool) config('paiement.tests_autorises');
    }
}

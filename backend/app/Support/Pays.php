<?php

namespace App\Support;

use App\Models\Organisation;
use App\Support\Organisations\Contexte;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Pays de l'organisation courante : numéros, opérateurs, devise, heure affichée.
 * Hors organisation (exploitant), celui de la plateforme.
 */
final class Pays
{
    /** Pays où la plateforme est née : ouvert sans formalité, et pays par défaut. */
    public static function origine(): string
    {
        return strtoupper((string) config('paiement.pays'));
    }

    /** @return list<string> codes de tous les opérateurs, tous pays confondus */
    public static function tousLesOperateurs(): array
    {
        return collect(config('pays'))->flatMap(fn (array $p) => array_keys($p['operateurs']))->unique()->values()->all();
    }

    public static function code(): string
    {
        // Le pays d'une organisation ne change jamais (verrou en base).
        return Contexte::id() === null ? self::origine()
            : Cache::remember(Contexte::cle('pays'), 3600, fn () => Organisation::whereKey(Contexte::id())->value('pays') ?? self::origine());
    }

    /** @return array<string,mixed> */
    public static function profil(?string $code = null): array
    {
        return config('pays.'.($code ?? self::code()));
    }

    public static function devise(): string
    {
        return self::profil()['devise'];
    }

    public static function indicatif(): string
    {
        return self::profil()['indicatif'];
    }

    /** @return array<string,array{libelle:string, prefixes:list<string>, format:?string}> */
    public static function operateurs(): array
    {
        return self::profil()['operateurs'];
    }

    public static function regleOperateur(): string
    {
        return 'in:'.implode(',', array_keys(self::operateurs()));
    }

    public static function libelleOperateur(?string $code): string
    {
        return self::operateurs()[$code]['libelle'] ?? (string) $code;
    }

    /** L'instant à l'heure du pays, pour l'affichage ; les horodatages stockés ne changent pas. */
    public static function heure(CarbonInterface $instant, string $format = 'd/m/Y H:i'): string
    {
        return $instant->copy()->setTimezone(self::profil()['fuseau'])->format($format);
    }

    /** Ce que l'interface doit savoir du pays. @return array<string,mixed> */
    public static function presenter(): array
    {
        $p = self::profil();

        return [
            'code' => self::code(), 'nom' => $p['nom'], 'devise' => $p['devise'], 'symbole' => Devise::symbole($p['devise']), 'indicatif' => $p['indicatif'], 'fuseau' => $p['fuseau'],
            'telephone' => ['motif' => trim($p['telephone']['regex'], '/'), 'exemple' => $p['telephone']['exemple'], 'regle' => $p['telephone']['regle']],
            'operateurs' => collect($p['operateurs'])->map(fn (array $o, string $code) => [
                'code' => $code, 'libelle' => $o['libelle'], 'prefixes' => $o['prefixes'], 'extension' => $o['format'] === 'MTN' ? 'txt' : 'xlsx', 'actif' => Parametres::operateurActif($code),
            ])->values()->all(),
        ];
    }
}

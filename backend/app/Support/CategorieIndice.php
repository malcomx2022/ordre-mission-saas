<?php

namespace App\Support;

use App\Models\Categorie;
use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\Cache;

/**
 * Source de vérité des catégories de bénéficiaires.
 *
 * Elles appartiennent à l'organisation (table `categories`). La catégorie est reprise telle
 * quelle du système externe ; à défaut elle se déduit de l'indice de l'agent (prioritaire)
 * ou de son salaire brut, si l'organisation a fixé des seuils (modèle « administration
 * béninoise »). Sans seuil, elle se choisit sur la fiche.
 *
 * Le vocabulaire ORDRE_1/2/3 n'est plus produit ; il reste ACCEPTÉ en entrée (cf.
 * normaliser()) pour les fichiers d'import et les filtres déjà en circulation.
 */
class CategorieIndice
{
    /** Codes du modèle « administration béninoise ». */
    public const SUP_800 = 'INDICE_SUP_800';

    public const DE_400_A_799 = 'INDICE_400_799';

    public const INF_400 = 'INDICE_INF_400';

    /** Vocabulaire hérité, accepté en entrée mais jamais réémis. */
    public const ANCIENS_CODES = [
        'ORDRE_1' => self::SUP_800,
        'ORDRE_2' => self::DE_400_A_799,
        'ORDRE_3' => self::INF_400,
    ];

    /**
     * Catégorie déduite de l'indice (prioritaire) ou, à défaut, du salaire brut : la plus
     * haute dont le seuil est atteint. Null si l'organisation n'a pas de seuil.
     */
    public static function determiner(?int $indice, ?int $salaireBrut): ?string
    {
        foreach (['indice_min' => $indice, 'salaire_min' => $salaireBrut] as $seuil => $valeur) {
            if ($valeur !== null) {
                return collect(self::toutes())
                    ->filter(fn (array $c) => $c['actif'] && $c[$seuil] !== null && $valeur >= $c[$seuil])
                    ->sortByDesc($seuil)->first()['code'] ?? null;
            }
        }

        return null;
    }

    /** L'organisation déduit-elle la catégorie de l'indice ou du salaire ? */
    public static function parSeuils(): bool
    {
        return collect(self::toutes())->contains(fn (array $c) => $c['actif'] && ($c['indice_min'] !== null || $c['salaire_min'] !== null));
    }

    /**
     * Ramène une valeur d'entrée au vocabulaire de l'organisation ; null si elle est
     * inconnue, à charge de la validation de produire son message.
     */
    public static function normaliser(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $code = strtoupper(trim($code));
        $code = self::ANCIENS_CODES[$code] ?? $code;

        return isset(self::toutes()[$code]) ? $code : null;
    }

    /** Libellé complet d'un code, ou le code brut s'il est inconnu (données héritées). */
    public static function libelle(?string $code): string
    {
        return self::toutes()[$code]['libelle'] ?? (string) $code;
    }

    /**
     * Forme courte de la colonne « Grade/Indice » de l'état de paiement ; à défaut de code
     * connu, l'indice réel de l'agent, puis un tiret cadratin.
     */
    public static function plage(?string $code, ?int $indice = null): string
    {
        $c = self::toutes()[$code] ?? null;

        return $c !== null
            ? ($c['libelle_court'] ?: $c['libelle'])
            : ($indice !== null ? (string) $indice : '—');
    }

    /** Fragment de règle Laravel : catégorie active de l'organisation (ou ancien code). */
    public static function regleIn(): string
    {
        $codes = array_keys(array_filter(self::toutes(), fn (array $c) => $c['actif']));

        return 'in:'.implode(',', [...$codes, ...array_keys(array_intersect(self::ANCIENS_CODES, $codes))]);
    }

    /** À appeler après toute écriture dans `categories`. */
    public static function oublier(): void
    {
        Cache::forget(Contexte::cle('referentiels.categories'));
    }

    /** @return array<string,array{code:string,libelle:string,libelle_court:?string,indice_min:?int,salaire_min:?int,actif:bool}> */
    private static function toutes(): array
    {
        if (Contexte::id() === null) {
            return [];
        }

        return Cache::remember(Contexte::cle('referentiels.categories'), 60, fn () => Categorie::orderBy('rang')
            ->get(['code', 'libelle', 'libelle_court', 'indice_min', 'salaire_min', 'actif'])->keyBy('code')->toArray());
    }
}

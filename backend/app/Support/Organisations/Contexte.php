<?php

namespace App\Support\Organisations;

use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * Organisation au nom de laquelle le code s'exécute (requête HTTP, job, commande).
 *
 * SOURCE UNIQUE du cloisonnement. Fixer le contexte ici règle d'un coup :
 *   - la portée Eloquent des modèles (AppartientOrganisation) ;
 *   - la variable PostgreSQL lue par les règles RLS et par la valeur par défaut
 *     des colonnes organisation_id, donc aussi DB::table() et la validation ;
 *   - le dossier du disque privé `local` ;
 *   - le préfixe des clés de cache (cle()).
 *
 * Sans contexte, rien n'est lisible ni inscriptible : l'oublier fait échouer
 * l'opération, jamais fuir une donnée.
 *
 * L'organisation vient toujours du compte connecté, du jeton du portail ou de la
 * charge utile du job ; jamais d'un identifiant choisi par le navigateur.
 *
 * `plateforme` ouvre, en plus, les seules tables d'identification (organisations,
 * users, événements d'audit sans organisation) : connexion et espace exploitant.
 * Il n'ouvre AUCUNE table métier.
 */
final class Contexte
{
    private static ?int $organisation = null;

    private static bool $plateforme = false;

    public static function id(): ?int
    {
        return self::$organisation;
    }

    public static function exiger(): int
    {
        return self::$organisation ?? throw new LogicException('Aucune organisation courante : opération métier refusée.');
    }

    public static function enModePlateforme(): bool
    {
        return self::$plateforme;
    }

    /**
     * Exécute $action au nom d'une organisation, puis rétablit le contexte précédent.
     *
     * @template T
     *
     * @param  Closure():T  $action
     * @return T
     */
    public static function pour(?int $organisation, Closure $action): mixed
    {
        return self::avec($organisation, false, $action);
    }

    /**
     * Ouvre les tables d'identification, le temps de $action (connexion, exploitant).
     *
     * @template T
     *
     * @param  Closure():T  $action
     * @return T
     */
    public static function plateforme(Closure $action): mixed
    {
        return self::avec(self::$organisation, true, $action);
    }

    /**
     * Plateforme sans aucune organisation : actions de l'exploitant et leur journal.
     *
     * @template T
     *
     * @param  Closure():T  $action
     * @return T
     */
    public static function avecPlateformeSeule(Closure $action): mixed
    {
        return self::avec(null, true, $action);
    }

    /**
     * Contexte normal d'un compte : son organisation, ou la plateforme pour l'exploitant.
     *
     * @template T
     *
     * @param  Closure():T  $action
     * @return T
     */
    public static function pourUtilisateur(User $user, Closure $action): mixed
    {
        return self::avec($user->organisation_id, $user->estExploitant(), $action);
    }

    /** Fixe le contexte sans le rétablir : amorçage (tests, commandes, workers). */
    public static function definir(?int $organisation, bool $plateforme = false): void
    {
        $change = self::$organisation !== $organisation;
        self::$organisation = $organisation;
        self::$plateforme = $plateforme;
        self::appliquerBase();

        if ($change) {
            self::appliquerDisque();
        }
    }

    /** Transmet le contexte courant à la session PostgreSQL. */
    public static function appliquerBase(): void
    {
        DB::select(
            "select set_config('app.organisation_id', ?, false), set_config('app.plateforme', ?, false)",
            [(string) (self::$organisation ?? ''), self::$plateforme ? 'on' : ''],
        );
    }

    /** Racine du disque privé : un dossier par organisation. */
    public static function appliquerDisque(): void
    {
        $dossier = self::$organisation === null ? 'sans-organisation' : 'organisations/'.self::$organisation;
        config(['filesystems.disks.local.root' => config('filesystems.racine_privee').'/'.$dossier]);
        Storage::forgetDisk('local');
    }

    /** Clé de cache propre à l'organisation courante. */
    public static function cle(string $cle): string
    {
        return 'organisation:'.(self::$organisation ?? 'aucune').':'.$cle;
    }

    private static function avec(?int $organisation, bool $plateforme, Closure $action): mixed
    {
        [$avantOrganisation, $avantPlateforme] = [self::$organisation, self::$plateforme];
        self::definir($organisation, $plateforme);

        try {
            return $action();
        } finally {
            try {
                self::definir($avantOrganisation, $avantPlateforme);
            } catch (QueryException) {
                // Transaction en échec : PostgreSQL refuse toute requête jusqu'au
                // retour arrière. L'état PHP est déjà rétabli ; la base le sera par
                // l'écouteur TransactionRolledBack (AppServiceProvider).
                self::appliquerDisque();
            }
        }
    }
}

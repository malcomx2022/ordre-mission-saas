<?php

namespace Tests\Support;

use App\Support\Organisations\Contexte;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * Seconde session PostgreSQL, pour éprouver les verrous (SELECT … FOR UPDATE).
 *
 * Elle ne voit que des données validées : tests/Verrou recrée la base à chaque test
 * (DatabaseTruncation) au lieu de l'envelopper dans une transaction.
 */
final class SessionConcurrente
{
    public const CONNEXION = 'concurrente';

    /** Un verrou déjà pris échoue au bout d'une seconde au lieu d'attendre sans fin. */
    public static function ouvrir(): Connection
    {
        config(['database.connections.'.self::CONNEXION => DB::connection()->getConfig()]);
        DB::purge(self::CONNEXION);

        $session = DB::connection(self::CONNEXION);
        $session->statement("set lock_timeout = '1s'");
        $session->select("select set_config('app.organisation_id', ?, false)", [(string) Contexte::exiger()]);

        return $session;
    }

    /** Ferme la session ; la base, qui contient des données validées, sera recréée. */
    public static function fermer(): void
    {
        DB::purge(self::CONNEXION);
        RefreshDatabaseState::$migrated = false;
    }

    /** Vrai si l'exception est une attente de verrou expirée (lock_not_available). */
    public static function verrouRefuse(?\Throwable $e): bool
    {
        return $e !== null && (string) $e->getCode() === '55P03';
    }
}

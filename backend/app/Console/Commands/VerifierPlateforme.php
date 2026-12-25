<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle, à lancer à chaque mise en ligne, que PostgreSQL applique réellement le
 * cloisonnement. Un compte superutilisateur ou BYPASSRLS ignore toutes les règles
 * SANS le signaler : l'application semblerait fonctionner normalement.
 */
class VerifierPlateforme extends Command
{
    protected $signature = 'plateforme:verifier';

    protected $description = 'Vérifier que le cloisonnement des organisations est appliqué par la base';

    public function handle(): int
    {
        $anomalies = self::anomalies();
        if (app()->isProduction() && config('paiement.tests_autorises')) {
            $anomalies[] = 'Les paiements d’essai sont autorisés : ils solderaient des ordres sans verser d’argent. Réglez PAIEMENT_TESTS=false.';
        }
        foreach ($anomalies as $a) {
            $this->error($a);
        }
        if ($anomalies === []) {
            $this->info('Cloisonnement actif : compte sans privilège et règles forcées sur toutes les tables d’organisation.');
        }

        return $anomalies === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return string[] */
    public static function anomalies(): array
    {
        $anomalies = [];

        $role = DB::selectOne('select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user');
        if ($role->rolsuper || $role->rolbypassrls) {
            $anomalies[] = "Le compte « {$role->rolname} » contourne le cloisonnement (superutilisateur ou BYPASSRLS) : utilisez un compte sans privilège.";
        }

        $tables = DB::select(<<<'SQL'
            select c.relname, c.relrowsecurity and c.relforcerowsecurity
                   and exists (select 1 from pg_policy p where p.polrelid = c.oid) as protegee
            from pg_class c
            join pg_namespace n on n.oid = c.relnamespace and n.nspname = current_schema()
            where c.relkind in ('r', 'p')
              and (c.relname = 'organisations'
                   or exists (select 1 from pg_attribute a where a.attrelid = c.oid and a.attname = 'organisation_id' and not a.attisdropped))
        SQL);
        foreach ($tables as $t) {
            if (! $t->protegee) {
                $anomalies[] = "La table « {$t->relname} » n’est pas protégée par une règle de cloisonnement forcée.";
            }
        }

        return $tables === [] ? ['Aucune table d’organisation : lancez les migrations.'] : $anomalies;
    }
}

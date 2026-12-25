<?php

namespace App\Support\Organisations;

use Illuminate\Support\Facades\DB;

/**
 * Cloisonne une table métier dans une migration : organisation_id alimenté par la session
 * PostgreSQL, clés étrangères composées, sécurité au niveau des lignes forcée.
 *
 * À appeler pour TOUTE nouvelle table métier (contrôlé par `plateforme:verifier`).
 */
final class TableOrganisation
{
    private const COURANTE = "nullif(current_setting('app.organisation_id', true), '')::bigint";

    /**
     * @param  array<string,array{0:string,1?:string}>  $references  colonne => [table visée, action à la suppression]
     * @param  list<list<string>>  $unicites  colonnes uniques DANS une organisation
     */
    public static function cloisonner(string $table, array $references = [], array $unicites = []): void
    {
        DB::statement("alter table {$table} add column organisation_id bigint not null default ".self::COURANTE.' references organisations (id)');
        DB::statement("alter table {$table} add constraint {$table}_organisation_id_id_unique unique (organisation_id, id)");
        foreach ($unicites as $colonnes) {
            DB::statement("alter table {$table} add constraint {$table}_".implode('_', $colonnes).'_unique unique (organisation_id, '.implode(', ', $colonnes).')');
        }
        self::referencer($table, $references);

        $regle = 'organisation_id = '.self::COURANTE;
        DB::statement("alter table {$table} enable row level security");
        DB::statement("alter table {$table} force row level security");
        DB::statement("create policy {$table}_organisation on {$table} using ({$regle}) with check ({$regle})");
    }

    /**
     * Clés étrangères composées : une ligne ne se rattache jamais à l'objet d'une autre organisation.
     *
     * @param  array<string,array{0:string,1?:string}>  $references
     */
    public static function referencer(string $table, array $references): void
    {
        foreach ($references as $colonne => $cible) {
            $suppression = match ($cible[1] ?? 'refuser') {
                'cascade' => ' on delete cascade',
                // Ne détache que la référence : organisation_id reste renseigné.
                'detacher' => " on delete set null ({$colonne})",
                default => '',
            };
            DB::statement(
                "alter table {$table} add constraint {$table}_{$colonne}_meme_organisation "
                ."foreign key (organisation_id, {$colonne}) references {$cible[0]} (organisation_id, id){$suppression}"
            );
            DB::statement("create index {$table}_{$colonne}_index on {$table} ({$colonne})");
        }
    }

    /** Rend des colonnes non modifiables dès que la condition est remplie (document signé, version publiée). */
    public static function figer(string $table, string $condition, array $colonnes, string $message): void
    {
        $change = implode(' or ', array_map(fn ($c) => "new.{$c} is distinct from old.{$c}", $colonnes));
        $message = str_replace("'", "''", $message);
        DB::unprepared(<<<SQL
            create or replace function {$table}_figer() returns trigger language plpgsql as \$\$
            begin
                if ({$condition}) and ({$change}) then
                    raise exception '{$message}';
                end if;
                return new;
            end \$\$;
            create trigger {$table}_figer before update on {$table} for each row execute function {$table}_figer();
        SQL);
    }
}

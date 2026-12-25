<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** POC : redéfinit un « enum » Laravel sous PostgreSQL (varchar + contrainte CHECK). */
final class EnumPg
{
    public static function redefinir(string $table, string $colonne, array $valeurs): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }
        $liste = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $valeurs));
        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_{$colonne}_check");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$colonne}_check CHECK ({$colonne} IN ({$liste}))");

        return true;
    }
}

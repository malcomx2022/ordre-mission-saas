<?php

use App\Support\EnumPg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * RBAC niveau 3 : la colonne users.role était un ENUM figé sur les 8 profils
 * système (contrainte CHECK). Les rôles personnalisés exigent une chaîne libre.
 * L'intégrité des codes est désormais assurée applicativement (validation contre
 * PermissionRepository::codes()), pas par une contrainte de base gravée dans le marbre.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 50)->default('LECTEUR')->change();
        });
    }

    public function down(): void
    {
        // Repli best-effort vers l'énumération des profils système.
        if (! EnumPg::redefinir('users', 'role', [
            'SUPER_ADMIN', 'ADMIN', 'GESTIONNAIRE_OM', 'AGENT_FINANCIER',
            'DAF', 'DG', 'CONTROLEUR', 'LECTEUR',
        ])) {
            Schema::table('users', function (Blueprint $table) {
                $table->enum('role', [
                    'SUPER_ADMIN', 'ADMIN', 'GESTIONNAIRE_OM', 'AGENT_FINANCIER',
                    'DAF', 'DG', 'CONTROLEUR', 'LECTEUR',
                ])->default('LECTEUR')->change();
            });
        }
    }
};

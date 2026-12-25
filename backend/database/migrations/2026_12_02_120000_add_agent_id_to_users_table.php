<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Fiche agent d'un compte utilisateur (facultative) : relie la personne qui
 * signe dans l'application à la personne payée. Sert la règle « signataire
 * non bénéficiaire » (EtatPaiementService, MissionService::valider).
 * Une fiche agent ne se rattache qu'à un seul compte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->unique()->after('telephone')
                ->constrained('agents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
        });
    }
};

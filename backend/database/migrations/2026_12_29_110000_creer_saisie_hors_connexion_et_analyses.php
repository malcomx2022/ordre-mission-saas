<?php

use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Saisies faites sans réseau puis transmises : jamais rejouées deux fois, toujours signalées comme telles. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['pointages', 'rapports'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('hors_connexion')->default(false);
                $t->timestamp('declare_le')->nullable();         // heure du téléphone : déclarée, jamais vérifiée
            });
        }
        foreach (['pointages', 'demandes'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->uuid('cle_saisie')->nullable());
            DB::statement("alter table {$table} add constraint {$table}_cle_saisie_unique unique (organisation_id, cle_saisie)");
        }
        Schema::table('rapports', function (Blueprint $t) {
            $t->unsignedInteger('version')->default(1);          // deux appareils ne s'écrasent pas
            $t->uuid('cle_saisie')->nullable();                  // dernière saisie appliquée
        });
        DB::unprepared('drop trigger pointages_figer on pointages');
        TableOrganisation::figer('pointages', 'true',
            ['mission_id', 'ordre_mission_id', 'sens', 'methode', 'date_passage', 'enregistre_le', 'enregistre_par_nom', 'distance_m', 'precision_m', 'hors_connexion', 'declare_le'],
            'Un passage enregistré ne se réécrit pas : il se confirme, s’écarte ou se conteste.');

        Schema::create('signalements_examines', function (Blueprint $t) {
            $t->id();
            $t->string('cle', 120);                              // type et objet du signalement
            $t->string('motif', 1000);
            $t->unsignedBigInteger('examine_par')->nullable();
            $t->string('examine_par_nom', 255);
            $t->timestamp('examine_le');
        });
        TableOrganisation::cloisonner('signalements_examines', ['examine_par' => ['users', 'detacher']], [['cle']]);
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }
};

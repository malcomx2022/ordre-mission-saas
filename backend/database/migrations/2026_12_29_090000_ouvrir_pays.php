<?php

use App\Support\EnumPg;
use App\Support\Organisations\TableOrganisation;
use App\Support\Pays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Chaque organisation relève d'un pays ; un pays s'ouvre après des analyses juridique et de sécurité tracées. */
return new class extends Migration
{
    private const PLATEFORME = "current_setting('app.plateforme', true) = 'on'";

    public function up(): void
    {
        $origine = Pays::origine();
        Schema::table('organisations', function (Blueprint $t) use ($origine) {
            // Valeur par défaut : le pays où travaillaient toutes les organisations existantes.
            $t->char('pays', 2)->default($origine);
            $t->char('devise', 3)->default(Pays::profil($origine)['devise']);
        });
        // Changer de devise ferait dire autre chose aux montants déjà enregistrés.
        TableOrganisation::figer('organisations', 'true', ['pays', 'devise'], 'Le pays et la devise d’une organisation ne changent pas.');

        foreach (['agents', 'lots_paiement', 'versements'] as $table) {
            EnumPg::redefinir($table, 'operateur', Pays::tousLesOperateurs());
        }

        Schema::create('ouvertures_pays', function (Blueprint $t) {
            $t->id();
            $t->char('pays', 2);
            $t->string('juridique_par', 200);
            $t->date('juridique_le');
            $t->string('juridique_reference', 200);
            $t->string('securite_par', 200);
            $t->date('securite_le');
            $t->text('conclusions');                              // conditions et réserves à respecter dans ce pays
            $t->string('ouvert_par_nom', 255);
            $t->timestamp('ouvert_le');
            $t->timestamp('ferme_le')->nullable();
            $t->string('ferme_par_nom', 255)->nullable();
            $t->string('motif_fermeture', 500)->nullable();
        });
        DB::statement('create unique index ouvertures_pays_une_en_cours on ouvertures_pays (pays) where ferme_le is null');
        TableOrganisation::figer('ouvertures_pays', 'true', ['pays', 'juridique_par', 'juridique_le', 'juridique_reference', 'securite_par', 'securite_le', 'conclusions', 'ouvert_par_nom', 'ouvert_le'], 'Une ouverture de pays ne se modifie pas : fermez-la, puis ouvrez de nouveau.');
        DB::statement('alter table ouvertures_pays enable row level security');
        DB::statement('alter table ouvertures_pays force row level security');
        DB::statement('create policy ouvertures_pays_plateforme on ouvertures_pays using ('.self::PLATEFORME.') with check ('.self::PLATEFORME.')');
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }
};

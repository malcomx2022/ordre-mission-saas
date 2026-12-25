<?php

use App\Models\Organisation;
use App\Support\Organisations\Contexte;
use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Dépenses en devise étrangère, converties à un cours figé ; bailleurs, leurs règles et la charge de chaque dépense. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taux_change', function (Blueprint $t) {
            $t->id();
            $t->char('devise', 3);
            $t->decimal('taux', 18, 6);
            $t->date('date_effet');
            $t->string('source', 150);                          // banque, bordereau de change…
            $t->string('saisi_par_nom', 255);
            $t->timestamp('created_at')->nullable();
        });
        TableOrganisation::cloisonner('taux_change', unicites: [['devise', 'date_effet']]);
        DB::statement('alter table taux_change add constraint taux_change_positif check (taux > 0)');

        Schema::create('bailleurs', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('libelle', 150);
            $t->boolean('actif')->default(true);
            $t->jsonb('natures')->default('[]');                // natures de dépense financées ; vide : toutes
            $t->jsonb('pieces')->default('[]');                 // pièces à remettre avant la clôture du dossier
            $t->boolean('indemnites')->default(true);           // finance aussi les indemnités de mission
            $t->boolean('justificatif_obligatoire')->default(false);
            $t->text('consignes')->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('bailleurs', unicites: [['code']]);

        $this->projets();

        Schema::table('depenses', function (Blueprint $t) {
            $t->char('devise_origine', 3)->nullable();          // null : dépense dans la devise de l'organisation
            $t->decimal('montant_origine', 14, 2)->nullable();
            $t->decimal('taux', 18, 6)->nullable();
            $t->date('taux_date')->nullable();
            $t->string('taux_source', 150)->nullable();
            // Fixée à la vérification, avec les règles du bailleur ce jour-là.
            $t->enum('charge', ['BAILLEUR', 'ORGANISATION'])->nullable();
            $t->string('charge_motif', 500)->nullable();
        });
        DB::statement('alter table depenses add constraint depenses_conversion_complete check (num_nonnulls(devise_origine, montant_origine, taux, taux_date, taux_source) in (0, 5))');
        TableOrganisation::figer('depenses', 'true', ['nature', 'libelle', 'date_depense', 'montant', 'devise_origine', 'montant_origine', 'taux', 'taux_date', 'taux_source', 'saisie_par_nom'],
            'Une dépense déclarée ne se réécrit pas : retirez-la et déclarez-la de nouveau.');

        Schema::table('livrables', fn (Blueprint $t) => $t->string('exige_par', 150)->nullable());
    }

    /** Le bailleur, texte libre jusqu'ici, devient une entrée de liste. */
    private function projets(): void
    {
        Schema::table('projets', function (Blueprint $t) {
            $t->unsignedBigInteger('bailleur_id')->nullable();
            $t->unsignedBigInteger('budget')->nullable();
        });
        TableOrganisation::referencer('projets', ['bailleur_id' => ['bailleurs']]);

        foreach (Contexte::plateforme(fn () => Organisation::pluck('id')) as $organisation) {
            Contexte::pour($organisation, function () {
                $noms = DB::table('projets')->where('organisation_id', Contexte::id())->whereNotNull('bailleur')->distinct()->orderBy('bailleur')->pluck('bailleur');
                foreach ($noms->filter(fn ($n) => trim($n) !== '')->values() as $i => $nom) {
                    $code = Str::limit(Str::upper(Str::slug($nom)) ?: 'BAILLEUR', 34, '');
                    $code = DB::table('bailleurs')->where('organisation_id', Contexte::id())->where('code', $code)->exists() ? $code.'-'.($i + 1) : $code;
                    $id = DB::table('bailleurs')->insertGetId(['code' => $code, 'libelle' => trim($nom), 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('projets')->where('organisation_id', Contexte::id())->where('bailleur', $nom)->update(['bailleur_id' => $id]);
                }
            });
        }
        Schema::table('projets', fn (Blueprint $t) => $t->dropColumn('bailleur'));
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }
};

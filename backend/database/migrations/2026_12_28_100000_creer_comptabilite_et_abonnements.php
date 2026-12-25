<?php

use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Export comptable (chaque pièce sort une fois) et abonnement de chaque organisation à la plateforme. */
return new class extends Migration
{
    private const PLATEFORME = "current_setting('app.plateforme', true) = 'on'";

    private const COURANTE = "nullif(current_setting('app.organisation_id', true), '')::bigint";

    public function up(): void
    {
        $this->comptabilite();
        $this->abonnements();
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }

    private function comptabilite(): void
    {
        Schema::create('exports_comptables', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('numero');
            $t->date('jusqu_au');
            $t->unsignedInteger('nb_pieces');
            $t->unsignedBigInteger('total');                      // total des débits, égal à celui des crédits
            $t->jsonb('plan');                                    // comptes et journaux au moment de l'export
            $t->string('exporte_par_nom', 255);
            $t->timestamp('exporte_le');
            $t->timestamp('annule_le')->nullable();
            $t->string('annule_par_nom', 255)->nullable();
            $t->string('motif_annulation', 500)->nullable();
        });
        TableOrganisation::cloisonner('exports_comptables', [], [['numero']]);
        TableOrganisation::figer('exports_comptables', 'true', ['numero', 'jusqu_au', 'nb_pieces', 'total', 'plan', 'exporte_par_nom', 'exporte_le'], 'Un export comptable ne se modifie pas : il s’annule.');

        Schema::create('pieces_comptables', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('export_id');
            $t->unsignedInteger('rang');
            $t->string('source', 60);                             // VERSEMENT:12, LIQUIDATION:4, CONTREPASSATION:87…
            $t->date('date_piece');
            $t->string('libelle', 200);
            $t->unsignedBigInteger('montant');
            $t->jsonb('lignes');
            $t->boolean('annulee')->default(false);
            $t->unsignedBigInteger('contrepassee_par')->nullable();
        });
        TableOrganisation::cloisonner('pieces_comptables', ['export_id' => ['exports_comptables'], 'contrepassee_par' => ['exports_comptables']]);
        // Une pièce ne sort jamais deux fois, sauf export annulé ou écriture contre-passée.
        DB::statement('create unique index pieces_comptables_une_sortie on pieces_comptables (organisation_id, source) where not annulee and contrepassee_par is null');
        TableOrganisation::figer('pieces_comptables', 'true', ['export_id', 'rang', 'source', 'date_piece', 'libelle', 'montant', 'lignes'], 'Une pièce exportée ne se modifie pas.');
    }

    private function abonnements(): void
    {
        // Catalogue de l'exploitant : lu par tous, écrit par lui seul.
        Schema::create('offres', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('nom', 100);
            $t->string('description', 500)->nullable();
            $t->unsignedBigInteger('prix_mensuel');
            $t->unsignedBigInteger('prix_annuel');
            $t->unsignedInteger('max_utilisateurs')->nullable();  // null : sans limite
            $t->unsignedInteger('max_missions')->nullable();      // par mois civil
            $t->jsonb('modules');
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        $this->reserver('offres', 'true');

        Schema::create('abonnements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations');
            $t->foreignId('offre_id')->constrained('offres');
            $t->enum('statut', ['ESSAI', 'ACTIF', 'RESILIE']);
            $t->enum('periodicite', ['MENSUEL', 'ANNUEL']);
            // Conditions convenues : l'offre peut changer, pas l'abonnement en cours.
            $t->string('offre_nom', 100);
            $t->unsignedBigInteger('prix');
            $t->string('devise', 3);
            $t->unsignedInteger('max_utilisateurs')->nullable();
            $t->unsignedInteger('max_missions')->nullable();
            $t->jsonb('modules');
            $t->date('debut');
            $t->date('fin');                                      // dernier jour couvert (essai ou période réglée)
            $t->timestamp('resilie_le')->nullable();
            $t->string('motif_resiliation', 500)->nullable();
            $t->timestamps();
        });
        DB::statement("create unique index abonnements_un_en_cours on abonnements (organisation_id) where statut <> 'RESILIE'");
        DB::statement('alter table abonnements add constraint abonnements_organisation_id_id_unique unique (organisation_id, id)');
        $this->reserver('abonnements', 'organisation_id = '.self::COURANTE.' or '.self::PLATEFORME);

        Schema::create('echeances_abonnement', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations');
            $t->unsignedBigInteger('abonnement_id');
            $t->date('du');
            $t->date('au');
            $t->unsignedBigInteger('montant');
            $t->string('devise', 3);
            $t->enum('statut', ['A_REGLER', 'REGLEE', 'ANNULEE'])->default('A_REGLER');
            $t->date('reglee_le')->nullable();
            $t->string('reference', 100)->nullable();
            $t->string('reglee_par_nom', 255)->nullable();
            $t->timestamps();
        });
        DB::statement('alter table echeances_abonnement add constraint echeances_abonnement_abonnement_id_meme_organisation foreign key (organisation_id, abonnement_id) references abonnements (organisation_id, id)');
        // Une période ne se facture qu'une fois.
        DB::statement("create unique index echeances_abonnement_une_par_periode on echeances_abonnement (abonnement_id, du) where statut <> 'ANNULEE'");
        TableOrganisation::figer('echeances_abonnement', "old.statut <> 'A_REGLER'", ['statut', 'montant', 'du', 'au', 'reglee_le', 'reference'], 'Une échéance réglée ou annulée ne se modifie pas.');
        $this->reserver('echeances_abonnement', 'organisation_id = '.self::COURANTE.' or '.self::PLATEFORME);
    }

    /** Lecture selon $lecture ; écriture réservée à l'exploitant. */
    private function reserver(string $table, string $lecture): void
    {
        DB::statement("alter table {$table} enable row level security");
        DB::statement("alter table {$table} force row level security");
        DB::statement("create policy {$table}_lecture on {$table} for select using ({$lecture})");
        DB::statement("create policy {$table}_ecriture on {$table} for all using (".self::PLATEFORME.') with check ('.self::PLATEFORME.')');
    }
};

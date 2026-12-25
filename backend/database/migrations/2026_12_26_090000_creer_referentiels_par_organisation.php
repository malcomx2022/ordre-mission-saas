<?php

use App\Models\Organisation;
use App\Services\ReferentielService;
use App\Support\Organisations\Contexte;
use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiels propres à chaque organisation : catégories, zones et types de prise en
 * charge quittent le code ; centres de coûts, projets, sites et véhicules apparaissent.
 *
 * Les organisations existantes reçoivent le modèle « administration béninoise », dont les
 * codes sont exactement ceux qu'elles emploient déjà.
 */
return new class extends Migration
{
    /** Listes fermées figées en base : elles dépendent désormais de l'organisation. */
    private const LISTES_FERMEES = [
        'agents' => ['categorie'],
        'zones_geographiques' => ['code'],
        'baremes' => ['categorie', 'zone_code', 'type_prise_en_charge'],
        'missions' => ['zone_code'],
        'ordre_missions' => ['categorie', 'zone_code', 'type_prise_en_charge'],
    ];

    public function up(): void
    {
        foreach (self::LISTES_FERMEES as $table => $colonnes) {
            foreach ($colonnes as $colonne) {
                DB::statement("alter table {$table} drop constraint if exists {$table}_{$colonne}_check");
                DB::statement("alter table {$table} alter column {$colonne} type varchar(40)");
            }
        }

        Schema::table('zones_geographiques', function (Blueprint $t) {
            $t->string('libelle_court', 60)->nullable();
            $t->jsonb('mots_cles')->default('[]');      // lieux qui désignent cette zone
            $t->string('jumelle', 40)->nullable();      // zone partageant les mêmes taux
            $t->unsignedSmallInteger('rang')->default(0);
            $t->boolean('actif')->default(true);
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('libelle', 120);
            $t->string('libelle_court', 60)->nullable();
            // Seuils facultatifs : ils déduisent la catégorie de l'indice ou du salaire.
            $t->unsignedInteger('indice_min')->nullable();
            $t->unsignedInteger('salaire_min')->nullable();
            $t->unsignedSmallInteger('rang')->default(0);
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        Schema::create('types_prise_en_charge', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('libelle', 120);
            $t->enum('portee', ['INTERIEUR', 'EXTERIEUR', 'TOUTES'])->default('TOUTES');
            $t->unsignedSmallInteger('rang')->default(0);
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        Schema::create('centres_couts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('libelle', 150);
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        Schema::create('projets', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('libelle', 150);
            $t->string('bailleur', 150)->nullable();
            $t->date('date_debut')->nullable();
            $t->date('date_fin')->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        Schema::create('sites', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('libelle', 150);
            $t->string('adresse', 250)->nullable();
            $t->string('contact_nom', 150)->nullable();
            $t->string('contact_telephone', 60)->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        Schema::create('vehicules', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);          // immatriculation
            $t->string('libelle', 150);
            $t->unsignedSmallInteger('places')->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        foreach (['categories', 'types_prise_en_charge', 'centres_couts', 'projets', 'sites', 'vehicules'] as $table) {
            TableOrganisation::cloisonner($table, unicites: [['code']]);
        }

        // Responsable hiérarchique : étape « responsable » des circuits d'approbation.
        Schema::table('agents', fn (Blueprint $t) => $t->unsignedBigInteger('responsable_id')->nullable());
        TableOrganisation::referencer('agents', ['responsable_id' => ['agents', 'detacher']]);

        Schema::create('invitations', function (Blueprint $t) {
            $t->id();
            $t->string('email', 255);
            $t->string('role', 60);
            $t->unsignedBigInteger('agent_id')->nullable();
            $t->string('secret', 64);            // empreinte : le lien n'est jamais conservé
            $t->unsignedBigInteger('invitee_par')->nullable();
            $t->string('invitee_par_nom', 255);
            $t->timestamp('expire_le');
            $t->timestamp('acceptee_le')->nullable();
            $t->timestamp('revoquee_le')->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('invitations', ['agent_id' => ['agents', 'detacher'], 'invitee_par' => ['users', 'detacher']]);

        foreach (Contexte::plateforme(fn () => Organisation::pluck('id')) as $organisation) {
            Contexte::pour($organisation, fn () => app(ReferentielService::class)->installer('ADMINISTRATION_BJ'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Référentiels par organisation irréversibles : restaurer une sauvegarde.');
    }
};

<?php

use App\Models\Organisation;
use App\Services\OrganisationService;
use App\Support\Organisations\Contexte;
use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mission de bout en bout : demande, circuit d'approbation, ordre émis, carnet et rapport.
 *
 * Les missions déjà présentes sont « EXTERNE » (reprises d'un système externe) et gardent
 * leur fonctionnement. Une mission « INTERNE » naît d'une demande approuvée.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->circuits();
        $this->modeles();
        $this->demandes();
        $this->missions();
        $this->documents();
        $this->rapports();

        // Numérotation continue par organisation (demandes, ordres).
        Schema::create('compteurs', function (Blueprint $t) {
            $t->id();
            $t->string('cle', 60);
            $t->unsignedInteger('valeur')->default(0);
        });
        TableOrganisation::cloisonner('compteurs', unicites: [['cle']]);

        foreach (Contexte::plateforme(fn () => Organisation::pluck('id')) as $organisation) {
            Contexte::pour($organisation, fn () => app(OrganisationService::class)->equiper('ADMINISTRATION_BJ'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }

    /** Une version de circuit publiée ne change plus : la suivante est un nouveau brouillon. */
    private function circuits(): void
    {
        Schema::create('circuits', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('version');
            $t->enum('statut', ['BROUILLON', 'PUBLIE', 'ARCHIVE'])->default('BROUILLON');
            $t->timestamp('publie_le')->nullable();
            $t->string('publie_par_nom', 255)->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('circuits', unicites: [['version']]);
        DB::statement("create unique index circuits_un_seul_publie on circuits (organisation_id) where statut = 'PUBLIE'");
        DB::statement("create unique index circuits_un_seul_brouillon on circuits (organisation_id) where statut = 'BROUILLON'");

        Schema::create('circuit_etapes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('circuit_id');
            $t->unsignedSmallInteger('rang');
            $t->string('libelle', 120);
            $t->enum('approbateur', ['RESPONSABLE', 'ROLE', 'UTILISATEUR']);
            $t->string('role', 60)->nullable();
            $t->unsignedBigInteger('utilisateur_id')->nullable();
            // Conditions cumulatives ; absentes, l'étape est toujours requise.
            $t->unsignedBigInteger('montant_min')->nullable();
            $t->jsonb('zones')->default('[]');
            $t->jsonb('projets')->default('[]');
            $t->boolean('sur_projet')->default(false);
        });
        TableOrganisation::cloisonner('circuit_etapes', ['circuit_id' => ['circuits', 'cascade'], 'utilisateur_id' => ['users']], [['circuit_id', 'rang']]);

        Schema::create('delegations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delegant_id');
            $t->unsignedBigInteger('delegataire_id');
            $t->date('du');
            $t->date('au');
            $t->string('motif', 250);
            $t->timestamp('revoquee_le')->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('delegations', ['delegant_id' => ['users', 'cascade'], 'delegataire_id' => ['users', 'cascade']]);
        DB::statement('alter table delegations add constraint delegations_deux_personnes check (delegant_id <> delegataire_id and au >= du)');
    }

    private function modeles(): void
    {
        Schema::create('modeles_om', function (Blueprint $t) {
            $t->id();
            $t->string('nom', 120);
            $t->boolean('par_defaut')->default(false);
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });
        TableOrganisation::cloisonner('modeles_om', unicites: [['nom']]);
        DB::statement('create unique index modeles_om_un_seul_defaut on modeles_om (organisation_id) where par_defaut');

        Schema::create('modele_om_versions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('modele_id');
            $t->unsignedInteger('version');
            $t->enum('statut', ['BROUILLON', 'PUBLIE', 'ARCHIVE'])->default('BROUILLON');
            $t->jsonb('contenu');
            $t->timestamp('publie_le')->nullable();
            $t->string('publie_par_nom', 255)->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('modele_om_versions', ['modele_id' => ['modeles_om', 'cascade']], [['modele_id', 'version']]);
        DB::statement("create unique index modele_om_versions_un_publie on modele_om_versions (modele_id) where statut = 'PUBLIE'");
        DB::statement("create unique index modele_om_versions_un_brouillon on modele_om_versions (modele_id) where statut = 'BROUILLON'");
        TableOrganisation::figer('modele_om_versions', "old.statut <> 'BROUILLON'", ['contenu', 'version', 'modele_id'], 'Une version publiée de modèle ne se modifie pas.');
    }

    private function demandes(): void
    {
        Schema::create('demandes', function (Blueprint $t) {
            $t->id();
            $t->string('numero', 40);
            // AVENANT : modification des dates ou du lieu d'une mission déjà autorisée.
            $t->enum('type', ['INITIALE', 'AVENANT'])->default('INITIALE');
            $t->enum('statut', ['BROUILLON', 'SOUMISE', 'A_CORRIGER', 'APPROUVEE', 'REFUSEE', 'ANNULEE'])->default('BROUILLON');
            $t->unsignedBigInteger('demandeur_id')->nullable();
            $t->string('demandeur_nom', 255);
            $t->unsignedBigInteger('mission_id')->nullable();
            $t->string('objet', 255);
            $t->text('contexte')->nullable();
            $t->string('destination', 255);
            $t->string('zone_code', 40);
            $t->date('date_depart');
            $t->date('date_retour');
            $t->unsignedBigInteger('projet_id')->nullable();
            $t->unsignedBigInteger('centre_cout_id')->nullable();
            $t->unsignedBigInteger('vehicule_id')->nullable();
            $t->unsignedBigInteger('modele_om_id')->nullable();
            $t->string('moyen_transport', 120)->nullable();
            $t->boolean('prise_en_charge_tiers')->default(false);
            $t->unsignedBigInteger('autres_frais')->default(0);
            $t->unsignedBigInteger('montant_estime')->default(0);
            $t->text('motif')->nullable();
            $t->unsignedBigInteger('circuit_id')->nullable();
            $t->unsignedSmallInteger('tour')->default(0);
            $t->timestamp('soumise_le')->nullable();
            $t->timestamp('decidee_le')->nullable();
            $t->timestamps();
            $t->index('statut');
        });
        TableOrganisation::cloisonner('demandes', [
            'demandeur_id' => ['users', 'detacher'], 'mission_id' => ['missions'], 'projet_id' => ['projets'],
            'centre_cout_id' => ['centres_couts'], 'vehicule_id' => ['vehicules'], 'modele_om_id' => ['modeles_om'], 'circuit_id' => ['circuits'],
        ], [['numero']]);
        // Un seul avenant en cours par mission.
        DB::statement("create unique index demandes_un_avenant_en_cours on demandes (mission_id) where type = 'AVENANT' and statut in ('BROUILLON', 'SOUMISE', 'A_CORRIGER')");

        Schema::create('demande_participants', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('demande_id');
            $t->unsignedBigInteger('agent_id');
            $t->enum('role', ['PARTICIPANT', 'CAV'])->default('PARTICIPANT');
            $t->string('type_prise_en_charge', 40);
            $t->unsignedSmallInteger('nb_jours')->nullable();      // null : durée de la mission
            $t->unsignedBigInteger('montant_transport')->default(0);
            $t->unsignedBigInteger('montant_estime')->nullable();  // null : barème incomplet
        });
        TableOrganisation::cloisonner('demande_participants', ['demande_id' => ['demandes', 'cascade'], 'agent_id' => ['agents']], [['demande_id', 'agent_id']]);

        Schema::create('etapes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('demande_id');
            $t->unsignedBigInteger('mission_id')->nullable();      // itinéraire en vigueur de la mission
            $t->unsignedSmallInteger('rang');
            $t->string('lieu', 200);
            $t->unsignedBigInteger('site_id')->nullable();
            $t->date('date_arrivee');
            $t->date('date_depart');
            $t->text('activites')->nullable();
            $t->string('contact_nom', 150)->nullable();
            $t->string('contact_telephone', 60)->nullable();
        });
        TableOrganisation::cloisonner('etapes', ['demande_id' => ['demandes', 'cascade'], 'mission_id' => ['missions'], 'site_id' => ['sites']], [['demande_id', 'rang']]);

        Schema::create('approbations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('demande_id');
            $t->unsignedSmallInteger('tour');
            $t->unsignedSmallInteger('rang');
            $t->string('libelle', 120);
            $t->enum('approbateur', ['RESPONSABLE', 'ROLE', 'UTILISATEUR']);
            $t->string('role', 60)->nullable();
            $t->unsignedBigInteger('utilisateur_id')->nullable();
            $t->enum('statut', ['EN_ATTENTE', 'APPROUVEE', 'REFUSEE', 'CORRECTION', 'SANS_OBJET'])->default('EN_ATTENTE');
            $t->unsignedBigInteger('decidee_par')->nullable();
            $t->string('decidee_par_nom', 255)->nullable();
            $t->string('decidee_par_fonction', 255)->nullable();
            $t->string('pour_nom', 255)->nullable();              // délégant
            $t->text('commentaire')->nullable();
            $t->timestamp('decidee_le')->nullable();
            $t->string('sceau', 64)->nullable();
        });
        TableOrganisation::cloisonner('approbations', [
            'demande_id' => ['demandes', 'cascade'], 'utilisateur_id' => ['users', 'detacher'], 'decidee_par' => ['users', 'detacher'],
        ], [['demande_id', 'tour', 'rang']]);
        TableOrganisation::figer('approbations', "old.statut <> 'EN_ATTENTE'",
            ['statut', 'decidee_par_nom', 'decidee_par_fonction', 'pour_nom', 'commentaire', 'decidee_le', 'sceau', 'libelle', 'tour', 'rang'],
            'Une décision rendue ne se modifie pas.');
    }

    private function missions(): void
    {
        Schema::table('missions', function (Blueprint $t) {
            $t->enum('origine', ['EXTERNE', 'INTERNE'])->default('EXTERNE');
            $t->unsignedBigInteger('projet_id')->nullable();
            $t->unsignedBigInteger('centre_cout_id')->nullable();
            $t->unsignedBigInteger('vehicule_id')->nullable();
            $t->timestamp('annulee_le')->nullable();
            $t->text('motif_annulation')->nullable();
        });
        TableOrganisation::referencer('missions', ['projet_id' => ['projets'], 'centre_cout_id' => ['centres_couts'], 'vehicule_id' => ['vehicules']]);

        // Avenants : au nombre de jours s'ajoutent les dates et le lieu.
        Schema::table('om_amendements', function (Blueprint $t) {
            $t->unsignedBigInteger('demande_id')->nullable();
            foreach (['avant', 'apres'] as $etat) {
                $t->date("date_depart_{$etat}")->nullable();
                $t->date("date_retour_{$etat}")->nullable();
                $t->string("destination_{$etat}", 255)->nullable();
                $t->string("zone_code_{$etat}", 40)->nullable();
            }
        });
        TableOrganisation::referencer('om_amendements', ['demande_id' => ['demandes']]);
    }

    /** Un document émis est figé : données, scellé et code ne changent jamais, seul son statut évolue. */
    private function documents(): void
    {
        Schema::create('documents_emis', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ordre_mission_id');
            $t->unsignedBigInteger('modele_version_id');
            $t->unsignedInteger('version');
            $t->string('code', 32);                 // porté par le QR code
            $t->jsonb('donnees');
            $t->string('sceau', 64);
            $t->enum('statut', ['VALIDE', 'REMPLACE', 'REVOQUE'])->default('VALIDE');
            $t->timestamp('emis_le');
            $t->timestamp('retire_le')->nullable();
            $t->text('motif_retrait')->nullable();
            $t->string('chemin', 250)->nullable();   // PDF produit à la première demande, puis conservé
            $t->string('empreinte', 64)->nullable();
        });
        TableOrganisation::cloisonner('documents_emis', ['ordre_mission_id' => ['ordre_missions'], 'modele_version_id' => ['modele_om_versions']],
            [['code'], ['ordre_mission_id', 'version']]);
        DB::statement("create unique index documents_emis_un_valide on documents_emis (ordre_mission_id) where statut = 'VALIDE'");
        TableOrganisation::figer('documents_emis', 'true', ['ordre_mission_id', 'modele_version_id', 'version', 'code', 'donnees', 'sceau', 'emis_le'], 'Un document émis ne se modifie pas : passez par un avenant.');
    }

    private function rapports(): void
    {
        Schema::create('rapports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mission_id');
            $t->unsignedBigInteger('auteur_id')->nullable();
            $t->string('auteur_nom', 255);
            $t->enum('statut', ['BROUILLON', 'SOUMIS', 'A_COMPLETER', 'VALIDE'])->default('BROUILLON');
            $t->date('depart_reel')->nullable();
            $t->date('retour_reel')->nullable();
            $t->text('activites')->nullable();
            $t->text('resultats')->nullable();
            $t->text('difficultes')->nullable();
            $t->text('recommandations')->nullable();
            $t->timestamp('soumis_le')->nullable();
            $t->unsignedBigInteger('decide_par')->nullable();
            $t->string('decide_par_nom', 255)->nullable();
            $t->timestamp('decide_le')->nullable();
            $t->text('commentaire')->nullable();
            $t->string('sceau', 64)->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('rapports', ['mission_id' => ['missions'], 'auteur_id' => ['users', 'detacher'], 'decide_par' => ['users', 'detacher']], [['mission_id']]);
        TableOrganisation::figer('rapports', "old.statut = 'VALIDE'",
            ['statut', 'depart_reel', 'retour_reel', 'activites', 'resultats', 'difficultes', 'recommandations', 'decide_par_nom', 'decide_le', 'sceau'],
            'Un rapport validé ne se modifie pas.');

        Schema::create('livrables', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('demande_id')->nullable();
            $t->unsignedBigInteger('mission_id')->nullable();
            $t->string('intitule', 200);
            $t->date('echeance')->nullable();
            $t->enum('statut', ['PREVU', 'REMIS'])->default('PREVU');
            $t->string('nom_original', 255)->nullable();
            $t->string('chemin', 250)->nullable();
            $t->string('mime', 60)->nullable();
            $t->unsignedInteger('taille')->nullable();
            $t->string('empreinte', 64)->nullable();
            $t->string('depose_par_nom', 255)->nullable();
            $t->timestamp('depose_le')->nullable();
        });
        TableOrganisation::cloisonner('livrables', ['demande_id' => ['demandes', 'cascade'], 'mission_id' => ['missions']]);
    }
};

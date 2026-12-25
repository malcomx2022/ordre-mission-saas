<?php

use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Terrain et finance : passages, QR codes temporaires, visas d'accueil, dépenses, liquidation,
 * relevés d'opérateur et clôture du dossier.
 *
 * Tout est additif. Les missions « EXTERNE » gardent leur circuit (preuve acceptée, puis état des
 * reliquats) ; la liquidation ne s'impose qu'aux missions nées d'une demande dans la plateforme.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->presence();
        $this->finance();
        $this->rapprochement();

        // Clôture : l'essentiel du dossier est recopié et scellé.
        Schema::table('missions', function (Blueprint $t) {
            $t->timestamp('close_le')->nullable();
            $t->string('close_par_nom', 255)->nullable();
            $t->jsonb('cloture_synthese')->nullable();
            $t->string('cloture_sceau', 64)->nullable();
        });
        TableOrganisation::figer('missions', 'old.close_le is not null',
            ['objet', 'destination', 'zone_code', 'date_depart', 'date_retour', 'annulee_le', 'close_le', 'close_par_nom', 'cloture_synthese', 'cloture_sceau'],
            'Un dossier de mission clos ne se modifie pas.');
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }

    private function presence(): void
    {
        // Lieu prévu : sans coordonnées, une position reçue reste « à vérifier ».
        Schema::table('sites', function (Blueprint $t) {
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->unsignedInteger('rayon')->nullable();           // mètres ; à défaut, celui de l'organisation
        });

        Schema::create('qr_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16);
            $t->unsignedBigInteger('mission_id')->nullable();
            $t->unsignedBigInteger('site_id')->nullable();
            $t->string('lieu', 200);
            $t->timestamp('expire_le');
            $t->timestamp('revoque_le')->nullable();
            $t->unsignedBigInteger('cree_par')->nullable();
            $t->string('cree_par_nom', 255);
            $t->timestamps();
        });
        TableOrganisation::cloisonner('qr_codes', ['mission_id' => ['missions'], 'site_id' => ['sites'], 'cree_par' => ['users', 'detacher']], [['code']]);
        DB::statement('alter table qr_codes add constraint qr_codes_un_objet check ((mission_id is null) <> (site_id is null))');

        Schema::create('visas_accueil', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mission_id');
            $t->unsignedBigInteger('etape_id')->nullable();
            $t->string('lieu', 200);
            $t->string('contact_nom', 150);
            $t->string('contact_fonction', 150)->nullable();
            // Lien remis par un responsable, et non par la personne en mission elle-même.
            $t->boolean('emis_par_responsable');
            $t->string('jeton_hash', 64);                        // le lien n'est jamais conservé en clair
            $t->timestamp('expire_le');
            $t->timestamp('revoque_le')->nullable();
            $t->unsignedBigInteger('emis_par')->nullable();
            $t->string('emis_par_nom', 255);
            $t->string('signataire_nom', 150)->nullable();
            $t->string('signataire_fonction', 150)->nullable();
            $t->jsonb('ordres')->nullable();                     // personnes reconnues présentes
            $t->date('arrivee')->nullable();
            $t->date('depart')->nullable();
            $t->text('observation')->nullable();
            $t->timestamp('signe_le')->nullable();
            $t->string('sceau', 64)->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('visas_accueil', ['mission_id' => ['missions'], 'etape_id' => ['etapes', 'detacher'], 'emis_par' => ['users', 'detacher']], [['jeton_hash']]);
        TableOrganisation::figer('visas_accueil', 'old.signe_le is not null',
            ['mission_id', 'lieu', 'contact_nom', 'signataire_nom', 'signataire_fonction', 'ordres', 'arrivee', 'emis_par_responsable'],
            'Un visa d’accueil signé ne se modifie pas.');

        Schema::create('pointages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mission_id');
            $t->unsignedBigInteger('ordre_mission_id');
            $t->unsignedBigInteger('etape_id')->nullable();
            $t->enum('sens', ['ARRIVEE', 'DEPART']);
            // DECLARATION : signalé sans position ni code (pas de GPS, pas de réseau sur place).
            $t->enum('methode', ['POSITION', 'QR', 'VISA', 'DECLARATION', 'EXCEPTION']);
            $t->string('lieu', 200)->nullable();
            $t->date('date_passage');
            $t->timestamp('enregistre_le');                      // heure du serveur, jamais celle du téléphone
            $t->string('enregistre_par_nom', 255);
            // Position ponctuelle, effacée au terme de la durée de conservation.
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
            $t->unsignedInteger('precision_m')->nullable();
            $t->unsignedInteger('distance_m')->nullable();
            $t->timestamp('position_effacee_le')->nullable();
            $t->enum('resultat', ['CORROBORE', 'A_VERIFIER', 'JUSTIFICATIF_REQUIS', 'ECARTE']);
            $t->string('explication', 300);
            $t->text('note')->nullable();
            $t->unsignedBigInteger('qr_code_id')->nullable();
            $t->unsignedBigInteger('visa_id')->nullable();
            $this->fichier($t);
            $t->unsignedBigInteger('decide_par')->nullable();
            $t->string('decide_par_nom', 255)->nullable();
            $t->timestamp('decide_le')->nullable();
            $t->text('motif')->nullable();
            $t->text('contestation')->nullable();
            $t->timestamp('conteste_le')->nullable();
            $t->index('resultat');
        });
        TableOrganisation::cloisonner('pointages', [
            'mission_id' => ['missions'], 'ordre_mission_id' => ['ordre_missions'], 'etape_id' => ['etapes', 'detacher'],
            'qr_code_id' => ['qr_codes'], 'visa_id' => ['visas_accueil'], 'decide_par' => ['users', 'detacher'],
        ]);
        // Le fait déclaré ne change pas : seule son appréciation évolue, et la position s'efface.
        TableOrganisation::figer('pointages', 'true',
            ['mission_id', 'ordre_mission_id', 'sens', 'methode', 'date_passage', 'enregistre_le', 'enregistre_par_nom', 'distance_m', 'precision_m'],
            'Un passage enregistré ne se réécrit pas : il se confirme, s’écarte ou se conteste.');
    }

    private function finance(): void
    {
        Schema::table('ordre_missions', function (Blueprint $t) {
            $t->unsignedBigInteger('frais_retenus')->default(0);  // ajoutés au total par la liquidation
        });

        Schema::create('depenses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mission_id');
            $t->unsignedBigInteger('ordre_mission_id');
            $t->string('nature', 30);
            $t->string('libelle', 200);
            $t->date('date_depense');
            $t->unsignedBigInteger('montant');
            $this->fichier($t);
            $t->string('sans_justificatif', 500)->nullable();    // motif, faute de pièce
            $t->enum('statut', ['SOUMISE', 'A_AUTORISER', 'ACCEPTEE', 'REFUSEE'])->default('SOUMISE');
            $t->unsignedBigInteger('montant_retenu')->nullable();
            $t->text('motif')->nullable();
            $t->unsignedBigInteger('verifiee_par')->nullable();
            $t->string('verifiee_par_nom', 255)->nullable();
            $t->timestamp('verifiee_le')->nullable();
            $t->string('autorisee_par_nom', 255)->nullable();
            $t->timestamp('autorisee_le')->nullable();
            $t->text('motif_autorisation')->nullable();
            $t->string('saisie_par_nom', 255);
            $t->timestamps();
            $t->index('statut');
        });
        TableOrganisation::cloisonner('depenses', ['mission_id' => ['missions'], 'ordre_mission_id' => ['ordre_missions'], 'verifiee_par' => ['users', 'detacher']]);
        DB::statement('alter table depenses add constraint depenses_montants check (montant > 0 and (montant_retenu is null or montant_retenu <= montant))');

        Schema::create('liquidations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('mission_id');
            $t->unsignedBigInteger('ordre_mission_id');
            $t->enum('statut', ['A_VALIDER', 'RENVOYEE', 'VALIDEE', 'ANNULEE'])->default('A_VALIDER');
            $t->unsignedSmallInteger('jours_prevus');
            $t->unsignedSmallInteger('jours_realises')->nullable();
            $t->unsignedSmallInteger('jours_retenus');            // au plus ceux de l'ordre
            $t->jsonb('lignes_prevues')->nullable();              // per diem de l'ordre avant liquidation, au taux d'alors
            $t->bigInteger('indemnites');
            $t->bigInteger('frais');
            $t->bigInteger('total');
            $t->bigInteger('avance');
            $t->bigInteger('solde');                              // négatif : trop-perçu à recouvrer
            $t->text('observation')->nullable();
            $t->unsignedBigInteger('preparee_par')->nullable();
            $t->string('preparee_par_nom', 255);
            $t->timestamp('preparee_le');
            $t->unsignedBigInteger('decidee_par')->nullable();
            $t->string('decidee_par_nom', 255)->nullable();
            $t->string('decidee_par_fonction', 255)->nullable();
            $t->timestamp('decidee_le')->nullable();
            $t->text('commentaire')->nullable();
            $t->string('sceau', 64)->nullable();
        });
        TableOrganisation::cloisonner('liquidations', [
            'mission_id' => ['missions'], 'ordre_mission_id' => ['ordre_missions'], 'preparee_par' => ['users', 'detacher'], 'decidee_par' => ['users', 'detacher'],
        ]);
        DB::statement("create unique index liquidations_une_en_cours on liquidations (ordre_mission_id) where statut in ('A_VALIDER', 'VALIDEE')");
        TableOrganisation::figer('liquidations', "old.statut <> 'A_VALIDER'",
            ['ordre_mission_id', 'jours_prevus', 'jours_realises', 'jours_retenus', 'lignes_prevues', 'indemnites', 'frais', 'total', 'avance', 'solde', 'preparee_par_nom', 'preparee_le', 'decidee_par_nom', 'decidee_le', 'sceau'],
            'Une liquidation décidée ne se modifie pas.');
    }

    private function rapprochement(): void
    {
        Schema::table('versements', function (Blueprint $t) {
            $t->string('reference_operateur', 80)->nullable();
        });
        // Une même transaction de l'opérateur ne règle jamais deux versements.
        DB::statement('create unique index versements_reference_operateur on versements (organisation_id, operateur, reference_operateur) where reference_operateur is not null');

        Schema::create('releves_paiement', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('lot_id');
            $t->string('nom_original', 255);
            $t->string('empreinte', 64);
            $t->jsonb('lignes');
            $t->string('importe_par_nom', 255);
            $t->timestamp('applique_le')->nullable();
            $t->string('applique_par_nom', 255)->nullable();
            $t->jsonb('decisions')->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('releves_paiement', ['lot_id' => ['lots_paiement']]);
        TableOrganisation::figer('releves_paiement', 'old.applique_le is not null', ['lot_id', 'empreinte', 'lignes', 'decisions', 'applique_le', 'applique_par_nom'], 'Un relevé appliqué ne se modifie pas.');
    }

    /** Pièce jointe : même contrôle et même rangement privé que les preuves. */
    private function fichier(Blueprint $t): void
    {
        $t->string('nom_original', 255)->nullable();
        $t->string('chemin', 250)->nullable();
        $t->string('mime', 60)->nullable();
        $t->unsignedInteger('taille')->nullable();
        $t->string('empreinte', 64)->nullable();
    }
};

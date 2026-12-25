<?php

use App\Support\EnumPg;
use App\Support\Organisations\TableOrganisation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement par un prestataire : connexion de l'organisation, instructions et journal.
 *
 * Tout est additif : le dépôt manuel des fichiers et le rapprochement d'un relevé restent.
 * La plateforme ne détient aucun fonds ; elle transmet des instructions au prestataire de
 * l'organisation et suit leurs réponses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connexions_paiement', function (Blueprint $t) {
            $t->id();
            $t->string('prestataire', 30);
            $t->enum('environnement', ['TEST', 'REEL'])->default('TEST');
            $t->text('cle_api')->nullable();                      // chiffrée, jamais renvoyée
            $t->text('secret_webhook')->nullable();               // chiffré, jamais renvoyé
            $t->jsonb('operateurs');
            $t->boolean('actif')->default(false);
            $t->boolean('double_controle')->default(true);        // transmettre ≠ avoir généré
            $t->timestamp('verifiee_le')->nullable();
            $t->timestamps();
        });
        TableOrganisation::cloisonner('connexions_paiement', [], [['prestataire']]);

        EnumPg::redefinir('lots_paiement', 'statut', ['GENERE', 'TRANSMIS', 'CONFIRME', 'ERREUR']);
        Schema::table('lots_paiement', function (Blueprint $t) {
            $t->timestamp('transmis_le')->nullable();
            $t->unsignedBigInteger('transmis_par')->nullable();
            $t->string('transmis_par_nom', 255)->nullable();
            $t->string('prestataire', 30)->nullable();
        });
        TableOrganisation::referencer('lots_paiement', ['transmis_par' => ['users', 'detacher']]);

        DB::statement('alter table versements add constraint versements_organisation_id_id_unique unique (organisation_id, id)');
        Schema::create('instructions_paiement', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('lot_id');
            $t->unsignedBigInteger('versement_id');
            $t->unsignedBigInteger('connexion_id');
            $t->string('prestataire', 30);
            $t->enum('environnement', ['TEST', 'REEL']);
            $t->string('reference', 40);                          // la nôtre, connue du prestataire
            $t->uuid('cle_idempotence');
            $t->string('beneficiaire', 255);
            $t->string('operateur', 10);
            $t->string('telephone', 20);
            $t->unsignedBigInteger('montant');
            $t->string('devise', 3);
            // PREPAREE : rien n'est parti. TRANSMISE : échange en cours. INCERTAINE : l'ordre a pu partir,
            // la réponse manque ; seul le prestataire peut trancher.
            $t->enum('statut', ['PREPAREE', 'TRANSMISE', 'EN_COURS', 'INCERTAINE', 'REUSSIE', 'ECHOUEE', 'ANNULEE'])->default('PREPAREE');
            $t->unsignedSmallInteger('tentative')->default(0);
            $t->unsignedSmallInteger('verifications')->default(0);
            $t->string('reference_prestataire', 80)->nullable();
            $t->string('reference_operateur', 80)->nullable();
            $t->string('motif', 500)->nullable();
            $t->string('alerte', 500)->nullable();
            $t->string('transmis_par_nom', 255);
            $t->timestamp('transmise_le')->nullable();
            $t->timestamp('ordonnee_le')->nullable();             // écrit AVANT l'ordre de paiement
            $t->timestamp('prochaine_verif_le')->nullable();
            $t->timestamp('terminee_le')->nullable();
            $t->timestamps();
            $t->index(['statut', 'prochaine_verif_le']);
        });
        TableOrganisation::cloisonner('instructions_paiement', [
            'lot_id' => ['lots_paiement'], 'versement_id' => ['versements'], 'connexion_id' => ['connexions_paiement'],
        ], [['reference'], ['cle_idempotence']]);
        // Le verrou décisif contre un double paiement : une seule instruction en vie ou réglée par versement.
        DB::statement("create unique index instructions_paiement_une_par_versement on instructions_paiement (versement_id) where statut not in ('ECHOUEE', 'ANNULEE')");
        DB::statement('alter table instructions_paiement add constraint instructions_paiement_montant check (montant > 0)');
        TableOrganisation::figer('instructions_paiement', 'true',
            ['lot_id', 'versement_id', 'connexion_id', 'prestataire', 'environnement', 'reference', 'cle_idempotence', 'beneficiaire', 'operateur', 'telephone', 'montant', 'devise', 'transmis_par_nom'],
            'Une instruction de paiement ne se réécrit pas : seul son suivi évolue.');
        DB::unprepared(<<<'SQL'
            create or replace function instructions_paiement_parcours() returns trigger language plpgsql as $$
            begin
                if old.statut = 'REUSSIE' and new.statut <> 'REUSSIE' then
                    raise exception 'Un paiement réussi ne change plus de statut.';
                end if;
                if old.ordonnee_le is not null and new.ordonnee_le is distinct from old.ordonnee_le then
                    raise exception 'Un ordre de paiement déjà donné ne se redonne pas.';
                end if;
                return new;
            end $$;
            create trigger instructions_paiement_parcours before update on instructions_paiement
                for each row execute function instructions_paiement_parcours();
        SQL);

        Schema::create('evenements_paiement', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('connexion_id');
            $t->unsignedBigInteger('instruction_id')->nullable();
            $t->enum('source', ['ENVOI', 'CONSULTATION', 'NOTIFICATION', 'DECISION']);
            $t->string('evenement', 100)->nullable();             // identifiant donné par le prestataire
            $t->string('nom', 100);
            $t->string('statut_avant', 20)->nullable();
            $t->string('statut_apres', 20)->nullable();
            $t->string('detail', 500)->nullable();
            $t->string('par_nom', 255)->nullable();
            $t->timestamp('created_at');
        });
        TableOrganisation::cloisonner('evenements_paiement', ['connexion_id' => ['connexions_paiement'], 'instruction_id' => ['instructions_paiement']]);
        // Une notification répétée ne se traite qu'une fois.
        DB::statement('create unique index evenements_paiement_notification on evenements_paiement (connexion_id, evenement) where evenement is not null');
        DB::unprepared(<<<'SQL'
            create or replace function evenements_paiement_ajout_seul() returns trigger language plpgsql as $$
            begin
                raise exception 'Le journal des paiements est en ajout seul.';
            end $$;
            create trigger evenements_paiement_ajout_seul before update or delete on evenements_paiement
                for each row execute function evenements_paiement_ajout_seul();
            create trigger evenements_paiement_sans_vidage before truncate on evenements_paiement
                for each statement execute function evenements_paiement_ajout_seul();
        SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Migration irréversible : restaurer une sauvegarde.');
    }
};

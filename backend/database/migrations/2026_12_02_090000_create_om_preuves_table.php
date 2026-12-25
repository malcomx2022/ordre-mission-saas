<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preuves de mission : pièces justificatives (attestation de présence, photo, compte
 * rendu…) qui conditionnent le paiement du RELIQUAT d'un OM.
 *
 * Plusieurs preuves par OM. Déposées par l'agent sur le portail public (source
 * AGENT) ou par la comptabilité au guichet (source GUICHET), puis vérifiées :
 * SOUMISE → ACCEPTEE | REFUSEE (motif transmis à l'agent).
 *
 * `etats_paiement.exclus` garde, figée avec le récapitulatif de l'état des
 * reliquats, la liste des bénéficiaires écartés faute de preuve acceptée.
 * Cf. docs/preuves-mission.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('om_preuves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ordre_mission_id')->constrained('ordre_missions')->cascadeOnDelete();
            $table->string('depot', 30)->index();          // n° de dépôt (fichiers envoyés ensemble)
            $table->string('source', 10);                  // AGENT | GUICHET
            $table->string('statut', 10)->default('SOUMISE'); // SOUMISE | ACCEPTEE | REFUSEE
            $table->string('nom_original');
            $table->string('chemin');                      // disque local (privé)
            $table->string('mime', 100);
            $table->unsignedInteger('taille');
            $table->char('empreinte', 64);                 // SHA-256 du fichier
            $table->string('reference', 60)->nullable()->index(); // ex. PDM-2026-342552145483
            $table->date('date_realisation')->nullable();
            $table->string('lieu')->nullable();
            $table->text('motif_refus')->nullable();
            $table->foreignId('deposee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verifiee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verifiee_par_nom')->nullable();
            $table->timestamp('verifiee_le')->nullable();
            $table->timestamps();

            $table->index(['ordre_mission_id', 'statut']);
            $table->index(['statut', 'created_at']);
        });

        Schema::table('etats_paiement', function (Blueprint $table) {
            $table->json('exclus')->nullable()->after('lignes');
        });
    }

    public function down(): void
    {
        Schema::table('etats_paiement', function (Blueprint $table) {
            $table->dropColumn('exclus');
        });

        Schema::dropIfExists('om_preuves');
    }
};

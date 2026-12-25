<?php

use App\Models\Agent;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use App\Services\Paiement\MtnFileGenerator;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\SessionConcurrente;

/*
 * Génération d'un lot pendant la confirmation du lot précédent.
 *
 * Si FileGenerator::generer ne prenait pas les verrous dans le même ordre que la
 * confirmation, un lot complémentaire pourrait repartir avec des versements déjà
 * payés — double paiement.
 *
 * Le test rejoue ce croisement : une SECONDE session confirme le lot (lot et
 * versements CONFIRME) et valide sa transaction juste après la lecture de la
 * mission par la génération. La génération doit voir la confirmation et refuser.
 */

beforeEach(function () {
    Storage::fake('local');

    $this->payeur = User::factory()->agentFinancier()->create();
    // Mission sans état (circuit par OM) : l'OM VALIDE suffit à rendre l'avance payable.
    $this->mission = Mission::create([
        'objet' => 'Atelier', 'destination' => 'Bohicon', 'zone_code' => 'INTERIEUR',
        'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03', 'prise_en_charge_tiers' => false,
    ]);
    $agent = Agent::create([
        'nom' => 'TESTD', 'prenoms' => 'Agent', 'matricule' => 'M-LOCK-1',
        'categorie' => 'INDICE_SUP_800', 'telephone' => '0167000455', 'operateur' => 'MTN', 'actif' => true,
    ]);
    $om = OrdreMission::create([
        'reference_om' => 'REF-LOCK-1', 'mission_id' => $this->mission->id, 'agent_id' => $agent->id,
        'role' => 'PARTICIPANT', 'categorie' => 'INDICE_SUP_800', 'zone_code' => 'INTERIEUR',
        'type_prise_en_charge' => 'JOURNEE_COMPLETE', 'nb_jours' => 3,
        'montant_total' => 135000, 'avance' => 45000, 'reliquat' => 90000, 'statut' => 'VALIDE',
    ]);
    $this->versement = Versement::create([
        'ordre_mission_id' => $om->id, 'type' => 'AVANCE', 'montant' => 45000,
        'operateur' => 'MTN', 'telephone' => '0167000455', 'statut' => 'EN_ATTENTE',
    ]);

    // Lot initial généré (séquence 1, GENERE), en attente de confirmation.
    $this->lot = app(MtnFileGenerator::class)->generer($this->mission->id, 'AVANCE', $this->payeur)['lot'];
});

afterEach(function () {
    SessionConcurrente::fermer();
});

it('une génération qui croise la confirmation du lot ne repaie pas les versements confirmés', function () {
    // La confirmation concurrente tient le lot et a passé lot et versements CONFIRME,
    // transaction encore ouverte (comme LotPaiementService::confirmer).
    $confirmation = SessionConcurrente::ouvrir();
    $confirmation->beginTransaction();
    LotPaiement::on(SessionConcurrente::CONNEXION)->lockForUpdate()->findOrFail($this->lot->id);
    $confirmation->table('lots_paiement')->where('id', $this->lot->id)->update(['statut' => 'CONFIRME', 'confirme_le' => now()]);
    $confirmation->table('versements')->where('lot_id', $this->lot->id)->update(['statut' => 'CONFIRME', 'date_paiement' => now()]);

    // Elle est validée juste après la lecture de la mission par la génération.
    $validee = false;
    DB::listen(function (QueryExecuted $q) use (&$validee, $confirmation) {
        if ($validee || $q->connectionName === SessionConcurrente::CONNEXION) {
            return;
        }
        if (preg_match('/^select \* from "missions" where "missions"\."id" = \?/i', $q->sql)) {
            $validee = true;
            $confirmation->commit();
        }
    });

    $refus = null;
    try {
        app(MtnFileGenerator::class)->generer($this->mission->id, 'AVANCE', $this->payeur);
    } catch (ValidationException $e) {
        $refus = $e;
    }

    expect($validee)->toBeTrue('la lecture de la mission par la génération n’a pas été observée');
    expect($refus)->toBeInstanceOf(ValidationException::class, 'un lot complémentaire a été généré avec des versements déjà confirmés');

    // Aucun lot complémentaire ; le versement reste payé, dans le lot confirmé.
    $versement = $this->versement->fresh();
    expect(LotPaiement::where('mission_id', $this->mission->id)->count())->toBe(1)
        ->and($versement->statut)->toBe('CONFIRME')
        ->and($versement->lot_id)->toBe($this->lot->id);
});

it('pendant la génération, les versements du lot sont verrouillés : un amendement concurrent attend', function () {
    $sonde = null;
    $sondee = false;
    DB::listen(function (QueryExecuted $q) use (&$sonde, &$sondee) {
        if ($sondee || $q->connectionName === SessionConcurrente::CONNEXION) {
            return;
        }
        // Juste après la lecture des versements éligibles par la génération.
        if (preg_match('/^select \* from "versements" where "type" = \?.* for update$/is', $q->sql)) {
            $sondee = true;
            $session = SessionConcurrente::ouvrir();
            $session->beginTransaction();
            try {
                Versement::on(SessionConcurrente::CONNEXION)->lockForUpdate()->findOrFail($this->versement->id);
            } catch (Throwable $e) {
                $sonde = $e;
            } finally {
                $session->rollBack();
            }
        }
    });

    app(MtnFileGenerator::class)->generer($this->mission->id, 'AVANCE', $this->payeur);

    expect($sondee)->toBeTrue('la lecture verrouillante des versements n’a pas été observée')
        ->and(SessionConcurrente::verrouRefuse($sonde))->toBeTrue('le versement n’était pas verrouillé pendant la génération');
});

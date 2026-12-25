<?php

use App\Models\EtatPaiement;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use App\Services\EtatPaiementPdf;

/*
 * ÉTAT GÉNÉRAL de paiement — le document de clôture de la mission.
 *
 * Consolidation des deux tranches (avances + reliquats), servie en flux
 * UNIQUEMENT lorsque les deux états ont bouclé leur circuit (VALIDE).
 * Aucune entité propre, aucun troisième circuit : chaque colonne provient
 * de l'instantané figé de l'état de sa tranche.
 */

beforeEach(function () {

    $this->gestionnaire = User::factory()->gestionnaireOm()->create();
    $this->controleur = User::factory()->controleur()->create(['name' => 'Paul KOTIN']);
    $this->daf = User::factory()->daf()->create(['name' => 'Firmin D. KPONTON']);
    $this->dg = User::factory()->dg()->create(['name' => 'Armel ZANNOU']);

    $this->mission = Mission::factory()->create(['objet' => 'Vérification des hangars']);

    // Deux bénéficiaires : 210 000 et 135 000, comme sur l'état de référence.
    OrdreMission::factory()->create([
        'mission_id' => $this->mission->id,
        'statut' => 'IMPORTE',
        'montant_total' => 210000, 'avance' => 147000, 'reliquat' => 63000,
    ]);
    OrdreMission::factory()->create([
        'mission_id' => $this->mission->id,
        'statut' => 'IMPORTE',
        'montant_total' => 135000, 'avance' => 94500, 'reliquat' => 40500,
    ]);
    // Preuves de mission : le reliquat n'est dû que sur preuve acceptée.
    justifierReliquats($this->mission->id);
});

/** Conduit UNE tranche jusqu'à la validation finale, par le vrai circuit. */
function validerTranche(object $t, string $tranche, string $numero): EtatPaiement
{
    $t->actingAs($t->gestionnaire)
        ->postJson("/api/missions/{$t->mission->id}/etat/recapituler", ['tranche' => $tranche])
        ->assertOk();
    $etat = EtatPaiement::where('mission_id', $t->mission->id)->where('tranche', $tranche)->firstOrFail();

    $t->actingAs($t->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();
    $t->actingAs($t->daf)->postJson("/api/etats/{$etat->id}/viser")->assertOk();
    $t->actingAs($t->daf)->putJson("/api/etats/{$etat->id}/numero", ['numero' => $numero])->assertOk();
    $t->actingAs($t->dg)->postJson("/api/etats/{$etat->id}/approuver")->assertOk();

    return $etat->fresh();
}

/** Circuit complet sur les deux tranches. */
function toutValider(object $t): void
{
    validerTranche($t, 'AVANCE', '0069/ORG/DAF/C-SFC');
    validerTranche($t, 'RELIQUAT', '0070/ORG/DAF/C-SFC');
}

// ── Garde-fou : pas d'état général avant le bout du bout ──

it('refuse l’état général tant qu’aucune tranche n’existe', function () {
    $this->actingAs($this->gestionnaire)
        ->getJson("/api/missions/{$this->mission->id}/etat/final")
        ->assertStatus(422)
        ->assertJsonValidationErrors('etat');
});

it('refuse l’état général avec seules les avances validées', function () {
    validerTranche($this, 'AVANCE', '0069/ORG/DAF/C-SFC');

    $this->actingAs($this->gestionnaire)
        ->getJson("/api/missions/{$this->mission->id}/etat/final")
        ->assertStatus(422);
});

it('refuse l’état général tant que les reliquats sont encore en circuit', function () {
    validerTranche($this, 'AVANCE', '0069/ORG/DAF/C-SFC');
    $this->actingAs($this->gestionnaire)
        ->postJson("/api/missions/{$this->mission->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])
        ->assertOk();   // reliquats en BROUILLON seulement

    $this->actingAs($this->gestionnaire)
        ->getJson("/api/missions/{$this->mission->id}/etat/final")
        ->assertStatus(422);
});

// ── Document servi ──

it('sert l’état général en PDF une fois les deux tranches validées', function () {
    toutValider($this);

    $reponse = $this->actingAs($this->gestionnaire)
        ->get("/api/missions/{$this->mission->id}/etat/final")
        ->assertOk();

    expect($reponse->headers->get('content-type'))->toStartWith('application/pdf')
        ->and($reponse->headers->get('content-disposition'))->toContain('ETAT-GENERAL-0069orgdafc-sfc.pdf');
});

it('exige un utilisateur authentifié', function () {
    // Le garde-fou Sanctum frappe avant le contrôleur : aucun état requis.
    $this->getJson("/api/missions/{$this->mission->id}/etat/final")->assertUnauthorized();
});

// ── Contenu consolidé : chaque colonne vient de SA tranche scellée ──

it('consolide les montants des deux instantanés sans les recalculer', function () {
    toutValider($this);

    $avance = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'AVANCE')->firstOrFail();
    $reliquat = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'RELIQUAT')->firstOrFail();

    $donnees = app(EtatPaiementPdf::class)->donneesFinal($avance, $reliquat);

    expect($donnees['nb_beneficiaires'])->toBe(2)
        ->and($donnees['total_avance'])->toBe('241 500')      // 147 000 + 94 500
        ->and($donnees['total_reliquat'])->toBe('103 500')    // 63 000 + 40 500
        ->and($donnees['total'])->toBe('345 000')
        ->and($donnees['mention_arret'])->toBe('Trois cent quarante-cinq mille (345 000) FRANCS CFA');

    // Chaque ligne porte les DEUX tranches ; son total en est la somme exacte.
    foreach ($donnees['lignes'] as $ligne) {
        expect($ligne['montant_total_brut'])->toBe($ligne['avance_brut'] + $ligne['reliquat_brut']);
        expect($ligne['avance'])->not->toBe('-')
            ->and($ligne['reliquat'])->not->toBe('-');
    }

    // La traçabilité cite les deux registres et leurs validations.
    expect($donnees['references'][0]['numero'])->toBe('0069/ORG/DAF/C-SFC')
        ->and($donnees['references'][1]['numero'])->toBe('0070/ORG/DAF/C-SFC')
        ->and($donnees['references'][0]['signataire'])->toBe('Armel ZANNOU');
});

// ── Exécution du paiement : colonne « Payé le » et lots confirmés ──

it('rend compte des paiements : dates par tranche, versé, reste et lots confirmés', function () {
    toutValider($this);
    [$om1, $om2] = OrdreMission::where('mission_id', $this->mission->id)->orderBy('id')->get()->all();

    $finance = User::factory()->agentFinancier()->create(['name' => 'Awa COMPTA']);
    $lotAvance = LotPaiement::create([
        'mission_id' => $this->mission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN', 'sequence' => 1,
        'statut' => 'CONFIRME', 'nom_fichier' => 'paiements/1/mission_AVANCE.txt', 'nb_lignes' => 2, 'montant_total' => 241500,
        'confirme_le' => '2026-12-01 10:00:00', 'confirme_par' => $finance->id,
    ]);
    LotPaiement::create([
        'mission_id' => $this->mission->id, 'tranche' => 'RELIQUAT', 'operateur' => 'MTN', 'sequence' => 1,
        'statut' => 'GENERE', 'nom_fichier' => 'mission_RELIQUAT.txt', 'nb_lignes' => 1, 'montant_total' => 63000,
    ]);
    foreach ([[$om1, 147000, 63000], [$om2, 94500, 40500]] as [$om, $av, $rel]) {
        Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => 'AVANCE', 'montant' => $av,
            'lot_id' => $lotAvance->id, 'statut' => 'CONFIRME', 'date_paiement' => '2026-12-01 10:00:00']);
    }
    Versement::factory()->create(['ordre_mission_id' => $om1->id, 'type' => 'RELIQUAT', 'montant' => 63000,
        'statut' => 'CONFIRME', 'date_paiement' => '2026-12-02 09:00:00']);
    Versement::factory()->create(['ordre_mission_id' => $om2->id, 'type' => 'RELIQUAT', 'montant' => 40500,
        'statut' => 'GENERE']);

    $avance = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'AVANCE')->firstOrFail();
    $reliquat = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'RELIQUAT')->firstOrFail();
    $donnees = app(EtatPaiementPdf::class)->donneesFinal($avance, $reliquat);

    $paiements = collect($donnees['lignes'])->pluck('paiements', 'numero');
    expect($paiements[$om1->reference_om])->toBe(['Av. 01/12/2026', 'Rel. 02/12/2026'])
        ->and($paiements[$om2->reference_om])->toBe(['Av. 01/12/2026', 'Rel. non payé'])
        ->and($donnees['total_verse'])->toBe('304 500')       // 241 500 + 63 000
        ->and($donnees['reste_a_payer'])->toBe('40 500 FCFA');

    // Seuls les lots CONFIRMÉS figurent, avec leur auteur.
    expect($donnees['lots'])->toHaveCount(1)
        ->and($donnees['lots'][0])->toMatchArray([
            'id' => $lotAvance->id, 'tranche' => 'Avance', 'operateur' => 'MTN', 'sequence' => 'Initial',
            'fichier' => 'mission_AVANCE.txt', 'montant' => '241 500', 'confirme_le' => '01/12/2026 10:00', 'confirme_par' => 'Awa COMPTA',
        ]);

    // Le PDF se produit avec ces données.
    $this->actingAs($this->dg)->get("/api/missions/{$this->mission->id}/etat/final")
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('annonce un trop-perçu à recouvrer dans la colonne « Payé le »', function () {
    toutValider($this);
    $om = OrdreMission::where('mission_id', $this->mission->id)->orderBy('id')->firstOrFail();
    Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => 'AVANCE', 'montant' => 0, 'statut' => 'EN_ATTENTE']);
    Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => 'RELIQUAT', 'montant' => -12000, 'statut' => 'A_RECOUVRER']);

    $etats = EtatPaiement::where('mission_id', $this->mission->id)->get()->keyBy('tranche');
    $donnees = app(EtatPaiementPdf::class)->donneesFinal($etats['AVANCE'], $etats['RELIQUAT']);

    expect(collect($donnees['lignes'])->firstWhere('numero', $om->reference_om)['paiements'])->toBe(['Rel. à recouvrer'])
        ->and($donnees['lots'])->toBe([])
        ->and($donnees['total_verse'])->toBe('0');
});

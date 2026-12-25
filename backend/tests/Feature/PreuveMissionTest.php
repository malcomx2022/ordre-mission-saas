<?php

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\EtatPaiement;
use App\Models\Mission;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use App\Services\EtatPaiementPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * PREUVES DE MISSION — le reliquat n'est payé que sur preuve acceptée.
 *
 *   agent (portail, référence d'OM + matricule) ──dépôt──▶ SOUMISE
 *   comptabilité ──▶ ACCEPTEE (reliquat justifié) | REFUSEE (motif à l'agent)
 *
 * Cf. docs/preuves-mission.md.
 */

function pdfFactice(string $nom = 'attestation.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
}

beforeEach(function () {
    Storage::fake('local');

    $this->finance = User::factory()->agentFinancier()->create(['name' => 'Awa COMPTA']);
    $this->gestionnaire = User::factory()->gestionnaireOm()->create();
    $this->controleur = User::factory()->controleur()->create();
    $this->daf = User::factory()->daf()->create();
    $this->dg = User::factory()->dg()->create();
    $this->lecteur = User::factory()->lecteur()->create();

    $this->mission = Mission::factory()->create([
        'objet' => 'Contrôle routier', 'destination' => 'Grand-Popo',
        'date_depart' => '2026-11-14', 'date_retour' => '2026-11-17',
    ]);

    $this->agent = Agent::factory()->mtn()->create(['nom' => 'KPADE', 'prenoms' => 'Élise M. Rose', 'matricule' => 'EMP-12345']);
    $this->om = OrdreMission::factory()->statut('VALIDE')->create([
        'mission_id' => $this->mission->id, 'agent_id' => $this->agent->id,
        'reference_om' => 'OM-OM-2026-004812',
        'montant_total' => 100000, 'avance' => 70000, 'reliquat' => 30000,
    ]);
    $this->reliquat = Versement::factory()->create([
        'ordre_mission_id' => $this->om->id, 'type' => 'RELIQUAT', 'montant' => 30000,
        'operateur' => 'MTN', 'telephone' => $this->agent->telephone, 'statut' => 'EN_ATTENTE',
    ]);
});

function accesPortail(object $t, string $matricule = 'EMP-12345'): string
{
    return $t->postJson('/api/portail/acces', [
        'organisation' => 'org-test',
        'reference_om' => 'OM-OM-2026-004812', 'matricule' => $matricule,
    ])->assertOk()->json('data.jeton');
}

// ── Portail public de l'agent ──

it('identifie l’agent par la référence de son OM et son matricule', function () {
    $this->postJson('/api/portail/acces', ['organisation' => 'org-test', 'reference_om' => 'OM-OM-2026-004812', 'matricule' => ' emp-12345 '])
        ->assertOk()
        ->assertJsonPath('data.ordre.reference_om', 'OM-OM-2026-004812')
        ->assertJsonPath('data.ordre.beneficiaire', 'KPADE Élise M. Rose')
        ->assertJsonPath('data.ordre.reliquat.montant', 30000)
        ->assertJsonPath('data.ordre.reliquat.statut', 'A_JUSTIFIER')
        ->assertJsonPath('data.ordre.peut_deposer', true)
        ->assertJsonPath('data.ordre.telephone_fin', substr($this->agent->telephone, -4));
});

it('refuse un matricule erroné sans dire si la référence existe', function () {
    $faux = $this->postJson('/api/portail/acces', ['organisation' => 'org-test', 'reference_om' => 'OM-OM-2026-004812', 'matricule' => 'EMP-99999'])
        ->assertStatus(422)->json('errors.matricule.0');
    $inconnu = $this->postJson('/api/portail/acces', ['organisation' => 'org-test', 'reference_om' => 'INCONNUE', 'matricule' => 'EMP-12345'])
        ->assertStatus(422)->json('errors.matricule.0');

    expect($faux)->toBe($inconnu);
});

it('exige un jeton valide pour consulter et déposer', function () {
    $this->getJson('/api/portail/ordre')->assertStatus(401);
    $this->withHeader('X-Jeton-Preuve', 'n-importe-quoi')->getJson('/api/portail/ordre')->assertStatus(401);

    $jeton = accesPortail($this);
    $this->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre')
        ->assertOk()->assertJsonPath('data.reference_om', 'OM-OM-2026-004812');
});

it('enregistre le dépôt de l’agent en SOUMISE, sous un numéro de dépôt', function () {
    $jeton = accesPortail($this);

    $reponse = $this->withHeader('X-Jeton-Preuve', $jeton)->post('/api/portail/preuves', [
        'fichiers' => [pdfFactice(), UploadedFile::fake()->image('photo.jpg')],
        'reference' => 'pdm-2026-342552145483',
        'date_realisation' => '2026-11-16',
        'lieu' => 'Grand-Popo',
        'certification' => '1',
    ], ['Accept' => 'application/json'])->assertCreated();

    expect($reponse->json('data.nb_fichiers'))->toBe(2)
        ->and($reponse->json('data.depot'))->toStartWith('DEP-')
        ->and($reponse->json('data.ordre.reliquat.statut'))->toBe('EN_VERIFICATION');

    $preuves = OmPreuve::orderBy('id')->get();
    expect($preuves)->toHaveCount(2)
        ->and($preuves->pluck('statut')->unique()->all())->toBe(['SOUMISE'])
        ->and($preuves->pluck('source')->unique()->all())->toBe(['AGENT'])
        ->and($preuves[0]->reference)->toBe('PDM-2026-342552145483')
        ->and($preuves[1]->mime)->toBe('image/jpeg')
        ->and($preuves[0]->depot)->toBe($preuves[1]->depot);

    Storage::disk('local')->assertExists($preuves[0]->chemin);
    expect(AuditLog::where('action', 'PREUVE_DEPOT')->exists())->toBeTrue();
});

it('refuse un fichier qui n’est ni un PDF ni une photo, même renommé', function () {
    $jeton = accesPortail($this);

    $this->withHeader('X-Jeton-Preuve', $jeton)->post('/api/portail/preuves', [
        'fichiers' => [UploadedFile::fake()->createWithContent('faux.pdf', 'MZ exécutable déguisé')],
        'certification' => '1',
    ], ['Accept' => 'application/json'])->assertStatus(422);

    expect(OmPreuve::count())->toBe(0);
});

it('plafonne les pièces en attente de vérification par OM (portail public)', function () {
    // Revue du 07/12/2026 : sans plafond, un couple référence + matricule permettait
    // de remplir le disque de l'hébergement (5 × 5 Mo par dépôt, sans limite cumulée).
    $jeton = accesPortail($this);
    $deposer = fn (int $n) => $this->withHeader('X-Jeton-Preuve', $jeton)->post('/api/portail/preuves', [
        'fichiers' => array_map(fn ($i) => pdfFactice("piece-{$i}.pdf"), range(1, $n)),
        'certification' => '1',
    ], ['Accept' => 'application/json']);

    $deposer(5)->assertCreated();
    $deposer(5)->assertCreated();
    $deposer(1)->assertStatus(422)->assertJsonValidationErrors('fichiers');
    expect(OmPreuve::count())->toBe(OmPreuve::EN_ATTENTE_MAX);

    // Une pièce examinée libère une place.
    OmPreuve::first()->update(['statut' => OmPreuve::REFUSEE]);
    $deposer(1)->assertCreated();
});

it('exige la certification d’authenticité de l’agent', function () {
    $jeton = accesPortail($this);

    $this->withHeader('X-Jeton-Preuve', $jeton)->post('/api/portail/preuves', [
        'fichiers' => [pdfFactice()],
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('certification');
});

it('n’attend aucune preuve d’un OM sans reliquat à payer', function () {
    $this->om->update(['reliquat' => 0, 'avance' => 100000]);
    $jeton = accesPortail($this);

    $this->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre')
        ->assertJsonPath('data.reliquat.statut', 'SANS_RELIQUAT')
        ->assertJsonPath('data.peut_deposer', false);

    $this->withHeader('X-Jeton-Preuve', $jeton)->post('/api/portail/preuves', [
        'fichiers' => [pdfFactice()], 'certification' => '1',
    ], ['Accept' => 'application/json'])->assertStatus(422);
});

// ── Comptabilité ──

it('ouvre la file de vérification à la comptabilité, pas au lecteur', function () {
    OmPreuve::factory()->create(['ordre_mission_id' => $this->om->id]);

    $this->actingAs($this->lecteur)->getJson('/api/preuves')->assertForbidden();
    $this->actingAs($this->finance)->getJson('/api/preuves?statut=SOUMISE')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.ordre_mission.reference_om', 'OM-OM-2026-004812')
        ->assertJsonPath('compteurs.soumises', 1)
        ->assertJsonPath('compteurs.om_sans_preuve', 1);
});

it('trie la file à vérifier par ordre d’arrivée, les autres onglets du plus récent au plus ancien', function () {
    $creer = fn (string $depot, string $statut, string $le) => OmPreuve::factory()->create([
        'ordre_mission_id' => $this->om->id, 'depot' => $depot, 'statut' => $statut, 'created_at' => $le,
    ]);
    $creer('DEP-2026-00001', OmPreuve::SOUMISE, '2026-11-20 08:00:00');
    $creer('DEP-2026-00002', OmPreuve::REFUSEE, '2026-11-21 08:00:00');
    $creer('DEP-2026-00003', OmPreuve::SOUMISE, '2026-11-22 08:00:00');
    $creer('DEP-2026-00004', OmPreuve::REFUSEE, '2026-11-23 08:00:00');

    $depots = fn (string $url) => collect($this->actingAs($this->finance)->getJson($url)->assertOk()->json('data'))->pluck('depot')->all();

    expect($depots('/api/preuves?statut=SOUMISE'))->toBe(['DEP-2026-00001', 'DEP-2026-00003'])
        ->and($depots('/api/preuves?statut=REFUSEE'))->toBe(['DEP-2026-00004', 'DEP-2026-00002'])
        ->and($depots('/api/preuves'))->toBe(['DEP-2026-00004', 'DEP-2026-00003', 'DEP-2026-00002', 'DEP-2026-00001']);
});

it('dépose au guichet pour un agent sans smartphone', function () {
    $this->actingAs($this->finance)->post("/api/ordres/{$this->om->id}/preuves", [
        'fichiers' => [pdfFactice()],
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.0.source', 'GUICHET');

    $this->actingAs($this->gestionnaire)->post("/api/ordres/{$this->om->id}/preuves", [
        'fichiers' => [pdfFactice()],
    ], ['Accept' => 'application/json'])->assertForbidden();
});

it('accepte une preuve, puis refuse avec un motif d’au moins 10 caractères', function () {
    $preuve = OmPreuve::factory()->create(['ordre_mission_id' => $this->om->id]);

    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/accepter", ['reference' => 'PDM-1', 'date_realisation' => '2026-11-16'])
        ->assertOk()
        ->assertJsonPath('data.statut', 'ACCEPTEE')
        ->assertJsonPath('data.verifiee_par_nom', 'Awa COMPTA');

    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/refuser", ['motif' => 'court'])
        ->assertStatus(422)->assertJsonValidationErrors('motif');

    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/refuser", ['motif' => 'Attestation d’une autre mission.'])
        ->assertOk()->assertJsonPath('data.statut', 'REFUSEE');

    // Le motif est rendu à l'agent sur le portail.
    $jeton = accesPortail($this);
    $this->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre')
        ->assertJsonPath('data.preuves.0.motif_refus', 'Attestation d’une autre mission.');
});

it('verse au journal la décision annulée quand on revient sur un refus ou une acceptation', function () {
    $preuve = OmPreuve::factory()->create(['ordre_mission_id' => $this->om->id]);

    // Première décision : aucune décision annulée.
    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/refuser", ['motif' => 'Attestation d’une autre mission.'])->assertOk();
    $refus = AuditLog::where('action', 'PREUVE_REFUSEE')->latest('id')->first();
    expect($refus->donnees)->not->toHaveKey('decision_annulee');

    // Revenir sur le refus : statut, auteur, date et motif du refus annulé.
    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/accepter")->assertOk();
    $acceptation = AuditLog::where('action', 'PREUVE_ACCEPTEE')->latest('id')->first();
    expect($acceptation->donnees['decision_annulee'])->toMatchArray([
        'statut' => 'REFUSEE',
        'par' => 'Awa COMPTA',
        'motif' => 'Attestation d’une autre mission.',
    ])->and($acceptation->donnees['decision_annulee']['le'])->toEndWith('Z');

    // Revenir sur l'acceptation : la décision annulée n'a pas de motif.
    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/refuser", ['motif' => 'Cachet illisible, à redéposer.'])->assertOk();
    $second = AuditLog::where('action', 'PREUVE_REFUSEE')->latest('id')->first();
    expect($second->donnees['decision_annulee'])->toMatchArray(['statut' => 'ACCEPTEE', 'par' => 'Awa COMPTA'])
        ->not->toHaveKey('motif');
});

it('refuse qu’une même référence de preuve justifie deux OM', function () {
    $autre = OrdreMission::factory()->statut('VALIDE')->create(['mission_id' => $this->mission->id]);
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $autre->id, 'reference' => 'PDM-2026-1']);
    $preuve = OmPreuve::factory()->create(['ordre_mission_id' => $this->om->id]);

    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/accepter", ['reference' => 'pdm-2026-1'])
        ->assertStatus(422)->assertJsonValidationErrors('reference');
});

it('signale les contrôles automatiques : référence et date dans la période', function () {
    $preuve = OmPreuve::factory()->create([
        'ordre_mission_id' => $this->om->id, 'reference' => 'PDM-9', 'date_realisation' => '2026-11-30',
    ]);

    $controles = collect($this->actingAs($this->finance)->getJson("/api/preuves/{$preuve->id}")
        ->assertOk()->json('data.controles'))->keyBy('cle');

    expect($controles['reference_unique']['ok'])->toBeTrue()
        ->and($controles['date_periode']['ok'])->toBeFalse();
});

it('sert le fichier en ligne pour le visualiser et l’imprimer', function () {
    $jeton = accesPortail($this);
    $this->withHeader('X-Jeton-Preuve', $jeton)->post('/api/portail/preuves', [
        'fichiers' => [pdfFactice()], 'certification' => '1',
    ], ['Accept' => 'application/json'])->assertCreated();
    $preuve = OmPreuve::firstOrFail();

    $reponse = $this->actingAs($this->lecteur)->get("/api/preuves/{$preuve->id}/fichier")->assertOk();
    expect($reponse->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($reponse->headers->get('Content-Disposition'))->toStartWith('inline');
});

// ── Verrou du reliquat ──

it('ne paie pas le reliquat d’un OM sans preuve acceptée', function () {
    $selection = ['mission_id' => $this->mission->id, 'tranche' => 'RELIQUAT', 'operateur' => 'MTN'];

    $this->actingAs($this->finance)->getJson('/api/paiements/lots/previsualiser?'.http_build_query($selection))
        ->assertOk()->assertJsonPath('data.nb_lignes', 0)->assertJsonPath('data.sans_preuve', 1);

    // Une preuve seulement SOUMISE ou REFUSEE ne suffit pas.
    OmPreuve::factory()->create(['ordre_mission_id' => $this->om->id]);
    OmPreuve::factory()->refusee()->create(['ordre_mission_id' => $this->om->id]);
    $this->actingAs($this->finance)->getJson('/api/paiements/lots/previsualiser?'.http_build_query($selection))
        ->assertJsonPath('data.nb_lignes', 0);

    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);
    $this->actingAs($this->finance)->getJson('/api/paiements/lots/previsualiser?'.http_build_query($selection))
        ->assertJsonPath('data.nb_lignes', 1)
        ->assertJsonPath('data.total', 30000)
        ->assertJsonPath('data.sans_preuve', 0);
});

it('laisse l’avance payable sans preuve', function () {
    Versement::factory()->create([
        'ordre_mission_id' => $this->om->id, 'type' => 'AVANCE', 'montant' => 70000,
        'operateur' => 'MTN', 'telephone' => $this->agent->telephone,
    ]);

    $this->actingAs($this->finance)->getJson('/api/paiements/lots/previsualiser?'.http_build_query([
        'mission_id' => $this->mission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN',
    ]))->assertJsonPath('data.nb_lignes', 1);
});

// ── État des reliquats ──

/** Mission à deux OM : état des avances validé, prête pour l'état des reliquats. */
function missionAvancesValidees(object $t): OrdreMission
{
    $second = OrdreMission::factory()->create([
        'mission_id' => $t->mission->id, 'statut' => 'IMPORTE',
        'montant_total' => 50000, 'avance' => 35000, 'reliquat' => 15000,
    ]);
    $t->om->update(['statut' => 'IMPORTE']);

    $t->actingAs($t->gestionnaire)->postJson("/api/missions/{$t->mission->id}/etat/recapituler")->assertOk();
    $etat = EtatPaiement::where('mission_id', $t->mission->id)->firstOrFail();
    $t->actingAs($t->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();
    $t->actingAs($t->daf)->postJson("/api/etats/{$etat->id}/viser")->assertOk();
    $t->actingAs($t->daf)->putJson("/api/etats/{$etat->id}/numero", ['numero' => 'AV-1'])->assertOk();
    $t->actingAs($t->dg)->postJson("/api/etats/{$etat->id}/approuver")->assertOk();

    return $second;
}

it('refuse l’état des reliquats tant qu’aucun bénéficiaire n’est justifié', function () {
    missionAvancesValidees($this);

    $this->actingAs($this->gestionnaire)
        ->postJson("/api/missions/{$this->mission->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])
        ->assertStatus(422)->assertJsonValidationErrors('etat');
});

it('n’inscrit à l’état des reliquats que les OM justifiés, les autres listés à part', function () {
    $second = missionAvancesValidees($this);
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id, 'reference' => 'PDM-A']);

    $etat = $this->actingAs($this->gestionnaire)
        ->postJson("/api/missions/{$this->mission->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])
        ->assertOk()
        ->assertJsonPath('data.nb_beneficiaires', 1)
        ->assertJsonPath('data.montant_total', 30000)
        ->assertJsonPath('data.exclus.0.numero', $second->reference_om)
        ->assertJsonPath('data.pieces.0.annexe', 'A-1')
        ->assertJsonPath('data.pieces.0.reference', 'PDM-A')
        ->json('data');

    // Une preuve acceptée ensuite recale le brouillon, sans clic.
    $preuve = OmPreuve::factory()->create(['ordre_mission_id' => $second->id]);
    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/accepter")->assertOk();

    $etat = EtatPaiement::findOrFail($etat['id']);
    expect($etat->nb_beneficiaires)->toBe(2)
        ->and($etat->montant_total)->toBe(45000)
        ->and($etat->exclus)->toBe([]);

    // Le PDF porte le bordereau des pièces jointes, numérotées dans l'ordre du tableau.
    $donnees = app(EtatPaiementPdf::class)->donnees($etat);
    expect(array_column($donnees['pieces'], 'annexe'))->toBe(['A-1', 'A-2']);
});

it('fige les preuves d’un état des reliquats signé', function () {
    missionAvancesValidees($this);
    $preuve = OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);

    $this->actingAs($this->gestionnaire)
        ->postJson("/api/missions/{$this->mission->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])->assertOk();
    $etat = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'RELIQUAT')->firstOrFail();
    $this->actingAs($this->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();

    $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/refuser", ['motif' => 'Changement d’avis tardif.'])
        ->assertStatus(422)->assertJsonValidationErrors('preuve');
    $this->actingAs($this->finance)->deleteJson("/api/preuves/{$preuve->id}")->assertStatus(422);
});

it('ne paie pas un OM justifié après la signature de l’état des reliquats', function () {
    $second = missionAvancesValidees($this);
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);

    // Versements tels que produits par la retranscription.
    foreach ([$this->om->fresh(), $second] as $om) {
        Versement::updateOrCreate(
            ['ordre_mission_id' => $om->id, 'type' => 'RELIQUAT'],
            ['montant' => $om->reliquat, 'operateur' => 'MTN', 'telephone' => '0190000000', 'statut' => 'EN_ATTENTE'],
        );
    }

    $this->actingAs($this->gestionnaire)
        ->postJson("/api/missions/{$this->mission->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])->assertOk();
    $etat = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'RELIQUAT')->firstOrFail();
    $this->actingAs($this->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();
    $this->actingAs($this->daf)->postJson("/api/etats/{$etat->id}/viser")->assertOk();
    $this->actingAs($this->daf)->putJson("/api/etats/{$etat->id}/numero", ['numero' => 'RL-1'])->assertOk();
    $this->actingAs($this->dg)->postJson("/api/etats/{$etat->id}/approuver")->assertOk();

    // Justifié trop tard : absent du document signé, donc non payé par lui.
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $second->id]);

    $beneficiaires = $this->actingAs($this->finance)->getJson('/api/paiements/lots/previsualiser?'.http_build_query([
        'mission_id' => $this->mission->id, 'tranche' => 'RELIQUAT', 'operateur' => 'MTN',
    ]))->assertOk()->json('data.beneficiaires');

    expect(collect($beneficiaires)->pluck('reference_om')->all())->toBe([$this->om->reference_om]);
});

// ── Étape exacte du reliquat sur le portail ──

function jetonPortail(object $t, OrdreMission $om): string
{
    return $t->postJson('/api/portail/acces', [
        'organisation' => 'org-test',
        'reference_om' => $om->reference_om, 'matricule' => $om->agent->matricule,
    ])->assertOk()->json('data.jeton');
}

function etapePortail(object $t, string $jeton): ?string
{
    return $t->withHeader('X-Jeton-Preuve', $jeton)->getJson('/api/portail/ordre')
        ->assertOk()->json('data.reliquat.etape');
}

it('suit sur le portail chaque étape de l’état des reliquats', function () {
    $second = missionAvancesValidees($this);
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);
    Versement::updateOrCreate(
        ['ordre_mission_id' => $this->om->id, 'type' => 'RELIQUAT'],
        ['montant' => $this->om->fresh()->reliquat, 'operateur' => 'MTN', 'telephone' => '0190000000', 'statut' => 'EN_ATTENTE'],
    );

    $jeton = jetonPortail($this, $this->om);
    $jetonSecond = jetonPortail($this, $second);

    // Pas encore justifié : aucune étape à montrer.
    expect(etapePortail($this, $jetonSecond))->toBeNull()
        ->and(etapePortail($this, $jeton))->toBe('EN_PREPARATION');

    $this->actingAs($this->gestionnaire)
        ->postJson("/api/missions/{$this->mission->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])->assertOk();
    $etat = EtatPaiement::where('mission_id', $this->mission->id)->where('tranche', 'RELIQUAT')->firstOrFail();
    expect(etapePortail($this, $jeton))->toBe('EN_PREPARATION');

    $this->actingAs($this->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();
    expect(etapePortail($this, $jeton))->toBe('CONTROLE');

    $this->actingAs($this->daf)->postJson("/api/etats/{$etat->id}/viser")->assertOk();
    expect(etapePortail($this, $jeton))->toBe('VISE_DAF');

    $this->actingAs($this->daf)->putJson("/api/etats/{$etat->id}/numero", ['numero' => 'RL-1'])->assertOk();
    $this->actingAs($this->dg)->postJson("/api/etats/{$etat->id}/approuver")->assertOk();
    expect(etapePortail($this, $jeton))->toBe('VALIDE');

    Versement::where('ordre_mission_id', $this->om->id)->where('type', 'RELIQUAT')->update(['statut' => 'GENERE']);
    expect(etapePortail($this, $jeton))->toBe('FICHIER_TRANSMIS');

    // Justifié après la signature : hors de l'état signé.
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $second->id]);
    expect(etapePortail($this, $jetonSecond))->toBe('HORS_ETAT');
});

it('suit le circuit par OM quand la mission n’a aucun état', function () {
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);
    $jeton = jetonPortail($this, $this->om);
    expect(etapePortail($this, $jeton))->toBe('VALIDE');

    $this->om->update(['statut' => 'IMPORTE']);
    expect(etapePortail($this, $jeton))->toBe('EN_PREPARATION');
});

// ── Ordre des tranches : avance versée avant le reliquat ──

it('ne paie le reliquat qu’une fois l’avance de l’OM versée', function () {
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);
    $avance = Versement::factory()->create([
        'ordre_mission_id' => $this->om->id, 'type' => 'AVANCE', 'montant' => 70000,
        'operateur' => 'MTN', 'statut' => 'EN_ATTENTE',
    ]);
    $apercu = fn () => $this->actingAs($this->finance)->getJson('/api/paiements/lots/previsualiser?'.http_build_query([
        'mission_id' => $this->mission->id, 'tranche' => 'RELIQUAT', 'operateur' => 'MTN',
    ]))->assertOk();

    $apercu()->assertJsonPath('data.nb_lignes', 0)
        ->assertJsonPath('data.avance_non_versee', 1)
        ->assertJsonPath('data.sans_preuve', 0);
    $jeton = jetonPortail($this, $this->om);
    expect(etapePortail($this, $jeton))->toBe('AVANCE_A_VERSER');

    // Un lot d'avance seulement généré ne suffit pas : il faut sa confirmation.
    $avance->update(['statut' => 'GENERE']);
    $apercu()->assertJsonPath('data.nb_lignes', 0);

    $avance->update(['statut' => 'CONFIRME']);
    $apercu()->assertJsonPath('data.nb_lignes', 1)->assertJsonPath('data.avance_non_versee', 0);
    expect(etapePortail($this, $jeton))->toBe('VALIDE');
});

it('ne retient pas le reliquat d’un OM sans avance (part d’avance à 0 %)', function () {
    OmPreuve::factory()->acceptee()->create(['ordre_mission_id' => $this->om->id]);
    Versement::factory()->create([
        'ordre_mission_id' => $this->om->id, 'type' => 'AVANCE', 'montant' => 0,
        'operateur' => 'MTN', 'statut' => 'EN_ATTENTE',
    ]);

    expect(Versement::eligiblesLot($this->mission->id, 'RELIQUAT', 'MTN')->count())->toBe(1);
});

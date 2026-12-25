<?php

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\User;

beforeEach(function () {
    $this->gestion = User::factory()->gestionnaireOm()->create();
});

it('crée un agent et déduit la catégorie depuis l’indice', function () {
    $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'ZANNOU', 'prenoms' => 'Armel', 'matricule' => 'EMP-1001',
        'telephone' => '0190000001', 'operateur' => 'MTN', 'indice' => 850,
    ])->assertStatus(201)
        ->assertJsonPath('data.categorie', 'INDICE_SUP_800');

    expect(Agent::where('matricule', 'EMP-1001')->value('categorie'))->toBe('INDICE_SUP_800');
});

it('déduit INDICE_INF_400 depuis le salaire brut', function () {
    $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'HOUNNOU', 'prenoms' => 'Gérard', 'matricule' => 'EMP-1002',
        'telephone' => '0140000002', 'operateur' => 'MOOV', 'salaire_brut' => 150000,
    ])->assertStatus(201)
        ->assertJsonPath('data.categorie', 'INDICE_INF_400');
});

it('refuse un téléphone au mauvais format', function () {
    $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'X', 'prenoms' => 'Y', 'matricule' => 'EMP-9',
        'telephone' => '12345', 'operateur' => 'MTN', 'indice' => 500,
    ])->assertStatus(422)->assertJsonValidationErrors(['telephone']);
});

it('refuse une incohérence numéro / opérateur', function () {
    // 014X -> Moov, mais opérateur déclaré MTN.
    $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'X', 'prenoms' => 'Y', 'matricule' => 'EMP-10',
        'telephone' => '0140000000', 'operateur' => 'MTN', 'indice' => 500,
    ])->assertStatus(422)->assertJsonValidationErrors(['telephone']);
});

it('exige l’indice ou le salaire brut', function () {
    $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'X', 'prenoms' => 'Y', 'matricule' => 'EMP-11',
        'telephone' => '0190000000', 'operateur' => 'MTN',
    ])->assertStatus(422);
});

it('motive le refus sans indice ni salaire par l’indice, pas par la catégorie', function () {
    // La catégorie se DÉDUIT de l'indice ou du salaire : le premier motif (celui que
    // la SPA affiche) doit dire quoi saisir, et non réclamer la catégorie (recette API).
    $reponse = $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'X', 'prenoms' => 'Y', 'matricule' => 'EMP-12',
        'telephone' => '0190000000', 'operateur' => 'MTN',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['indice'])
        ->assertJsonMissingValidationErrors(['categorie']);

    expect(collect($reponse->json('errors'))->flatten()->first())
        ->toBe("L'indice ou le salaire brut est requis pour déterminer la catégorie.");
});

it('recherche un agent par nom pour l’autocomplétion', function () {
    Agent::factory()->create(['nom' => 'KOUASSI', 'prenoms' => 'Jean', 'matricule' => 'EMP-K1']);

    $this->actingAs($this->gestion)->getJson('/api/agents/recherche?q=KOUASSI')
        ->assertOk()
        ->assertJsonPath('data.0.nom', 'KOUASSI');
});

it('met à jour un agent', function () {
    $agent = Agent::factory()->create();

    $this->actingAs($this->gestion)->putJson("/api/agents/{$agent->id}", ['grade' => 'Directeur'])
        ->assertOk()
        ->assertJsonPath('data.grade', 'Directeur');
});

it('désactive un agent', function () {
    $agent = Agent::factory()->create(['actif' => true]);

    $this->actingAs($this->gestion)->deleteJson("/api/agents/{$agent->id}")->assertOk();

    expect(Agent::find($agent->id)->actif)->toBeFalse();
});

it('filtre les agents par catégorie', function () {
    Agent::factory()->categorie('INDICE_SUP_800')->create();
    Agent::factory()->categorie('INDICE_INF_400')->create();

    $this->actingAs($this->gestion)->getJson('/api/agents?categorie=INDICE_SUP_800')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('trace au journal chaque création, modification et désactivation d’agent', function () {
    // Revue du 07/12/2026 : le numéro Mobile Money est recopié sur les versements
    // en attente (prochain fichier de paiement) ; son changement doit être tracé.
    $this->actingAs($this->gestion)->postJson('/api/agents', [
        'nom' => 'ZANNOU', 'prenoms' => 'Armel', 'matricule' => 'EMP-AUD',
        'telephone' => '0190000001', 'operateur' => 'MTN', 'indice' => 850,
    ])->assertStatus(201);
    $agent = Agent::where('matricule', 'EMP-AUD')->firstOrFail();

    $this->actingAs($this->gestion)->putJson("/api/agents/{$agent->id}", [
        'telephone' => '0190000099', 'operateur' => 'MTN',
    ])->assertOk();
    $this->actingAs($this->gestion)->deleteJson("/api/agents/{$agent->id}")->assertOk();

    $journal = AuditLog::where('entite', 'agent')->where('entite_id', $agent->id)->orderBy('id')->get();
    expect($journal->pluck('action')->all())->toBe(['CREATE_AGENT', 'UPDATE_AGENT', 'DEACTIVATE_AGENT'])
        ->and($journal->pluck('user_id')->unique()->all())->toBe([$this->gestion->id])
        ->and($journal[1]->donnees['changements']['telephone'])->toBe(['avant' => '0190000001', 'apres' => '0190000099']);
});

it('ne trace pas une modification sans changement', function () {
    $agent = Agent::factory()->create();

    $this->actingAs($this->gestion)->putJson("/api/agents/{$agent->id}", [
        'telephone' => $agent->telephone, 'operateur' => $agent->operateur,
    ])->assertOk();

    expect(AuditLog::where('action', 'UPDATE_AGENT')->count())->toBe(0);
});

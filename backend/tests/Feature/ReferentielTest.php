<?php

use App\Models\Agent;
use App\Models\Categorie;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use Tests\TestCase;

/* Listes de référence propres à chaque organisation. */

it('ajoute, modifie, désactive et supprime une entrée non employée', function () {
    $this->actingAs(User::factory()->gestionnaireOm()->create());
    $id = $this->postJson('/api/referentiels/projets', ['code' => 'EAU', 'libelle' => 'Eau potable', 'bailleur' => 'Fonds test'])->assertCreated()->json('data.id');
    $this->postJson('/api/referentiels/projets', ['code' => 'EAU', 'libelle' => 'Doublon'])->assertStatus(422);
    $this->putJson("/api/referentiels/projets/{$id}", ['code' => 'AUTRE', 'libelle' => 'Eau et assainissement', 'actif' => false])->assertOk()->assertJsonPath('data.code', 'EAU');
    $this->getJson('/api/referentiels')->assertOk()->assertJsonCount(0, 'data.projets');
    $this->getJson('/api/referentiels/projets')->assertJsonCount(1, 'data');
    $this->deleteJson("/api/referentiels/projets/{$id}")->assertOk();
    $this->getJson('/api/referentiels/inconnue')->assertNotFound();
    $this->postJson('/api/referentiels/categories', ['code' => 'avec espace', 'libelle' => 'X'])->assertStatus(422);
});

it('refuse de supprimer ce qu’un dossier emploie, et réserve l’écriture', function () {
    Agent::factory()->categorie('INDICE_SUP_800')->create();
    $id = Categorie::where('code', 'INDICE_SUP_800')->value('id');
    $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/referentiels/categories/{$id}")->assertStatus(422);
    $this->actingAs(User::factory()->daf()->create())->postJson('/api/referentiels/projets', ['code' => 'X', 'libelle' => 'X'])->assertForbidden();
    $this->getJson('/api/referentiels')->assertOk()->assertJsonPath('data.categorie_par_seuils', true);
});

it('déduit les zones et les catégories des listes de l’organisation', function () {
    $this->actingAs(User::factory()->gestionnaireOm()->create());
    $id = Categorie::where('code', 'INDICE_SUP_800')->value('id');
    $this->putJson("/api/referentiels/categories/{$id}", ['libelle' => 'Hors classe', 'indice_min' => 900])->assertOk();
    expect(Agent::determinerCategorie(850, null))->toBe('INDICE_400_799')->and(Agent::determinerCategorie(900, null))->toBe('INDICE_SUP_800');
});

it('laisse une organisation sans indice choisir la catégorie sur la fiche', function () {
    $pme = Contexte::plateforme(fn () => Organisation::create(['code' => 'pme', 'nom' => 'PME'])->refresh());
    Contexte::pour($pme->id, function () {
        TestCase::equiper('PME');
        $this->actingAs(User::factory()->superAdmin()->create());
        $fiche = ['nom' => 'A', 'prenoms' => 'B', 'matricule' => 'M1', 'telephone' => '0190000001', 'operateur' => 'MTN'];
        $this->postJson('/api/agents', $fiche)->assertStatus(422)->assertJsonValidationErrors('categorie');
        $this->postJson('/api/agents', $fiche + ['categorie' => 'INDICE_SUP_800'])->assertStatus(422);
        $this->postJson('/api/agents', $fiche + ['categorie' => 'CADRE'])->assertCreated()->assertJsonPath('data.categorie', 'CADRE');
        $this->getJson('/api/referentiels')->assertJsonPath('data.categorie_par_seuils', false);
        $this->postJson('/api/baremes', ['categorie' => 'CADRE', 'zone_code' => 'NATIONAL', 'type_prise_en_charge' => 'NUITEE', 'taux_journalier' => 20000])->assertCreated();
        $this->postJson('/api/baremes', ['categorie' => 'CADRE', 'zone_code' => 'INTERIEUR', 'type_prise_en_charge' => 'NUITEE', 'taux_journalier' => 20000])->assertStatus(422);
    });
});

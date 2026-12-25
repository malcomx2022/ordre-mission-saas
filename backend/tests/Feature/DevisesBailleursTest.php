<?php

use App\Models\Agent;
use App\Models\Bailleur;
use App\Models\Bareme;
use App\Models\Depense;
use App\Models\Livrable;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Organisation;
use App\Models\Projet;
use App\Models\Rapport;
use App\Models\User;
use App\Services\BailleurService;
use App\Support\Devise;
use App\Support\MontantEnLettres;
use App\Support\NotificationContenu;
use App\Support\Organisations\Contexte;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/* Dépenses en devise étrangère, converties à un cours figé, et ventilation par bailleur. */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-06-04 09:00:00');
    Bareme::factory()->create();
    $this->fiche = Agent::factory()->mtn()->create();
    $this->moi = User::factory()->missionnaire()->create(['agent_id' => $this->fiche->id]);
    $this->finance = User::factory()->agentFinancier()->create(['name' => 'Comptable']);
    $this->mission = Mission::factory()->create(['origine' => 'INTERNE', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03']);
    $this->ordre = OrdreMission::factory()->create(['mission_id' => $this->mission->id, 'agent_id' => $this->fiche->id]);
    $this->declarer = fn (array $x) => $this->actingAs($this->moi)->postJson("/api/carnet/{$this->mission->id}/depenses", $x + [
        'nature' => 'TRANSPORT', 'libelle' => 'Taxi', 'date_depense' => '2026-06-02', 'sans_justificatif' => 'Aucun reçu remis',
    ]);
});

it('arrondit selon le sens et le pas choisis', function (int $n, string $sens, int $pas, int $attendu) {
    expect(Devise::arrondir($n, 100, $sens, $pas))->toBe($attendu);
})->with([[1249, 'PROCHE', 1, 12], [1250, 'PROCHE', 1, 13], [1299, 'INFERIEUR', 1, 12], [1201, 'SUPERIEUR', 1, 13], [1200, 'SUPERIEUR', 1, 12], [101300, 'PROCHE', 5, 1015], [101200, 'PROCHE', 5, 1010], [100100, 'SUPERIEUR', 25, 1025]]);

it('convertit une dépense au dernier cours connu à sa date, et le fige', function () {
    ($this->declarer)(['devise' => 'USD', 'montant_origine' => '40.50'])->assertStatus(422)->assertJsonValidationErrors('devise');
    $this->actingAs($this->finance);
    foreach (['2026-05-30' => '600.5', '2026-06-03' => '700'] as $date => $taux) {
        $this->postJson('/api/taux-change', ['devise' => 'USD', 'taux' => $taux, 'date_effet' => $date, 'source' => 'Banque, bordereau'])->assertCreated();
    }
    $this->postJson('/api/taux-change', ['devise' => 'EUR', 'taux' => 650, 'date_effet' => '2026-06-01', 'source' => 'Banque'])->assertStatus(422)->assertJsonValidationErrors('devise');
    $this->postJson('/api/taux-change', ['devise' => 'USD', 'taux' => 1, 'date_effet' => '2026-06-05', 'source' => 'Banque'])->assertStatus(422);

    // 40,50 × 600,5 = 24 320,25
    ($this->declarer)(['devise' => 'USD', 'montant_origine' => '40.50'])->assertCreated()
        ->assertJsonPath('data.montant', 24320)->assertJsonPath('data.taux_date', '2026-05-30')->assertJsonPath('data.taux_source', 'Banque, bordereau');
    // Parité fixe : 10 € = 6 559,57
    ($this->declarer)(['devise' => 'EUR', 'montant_origine' => '10'])->assertCreated()->assertJsonPath('data.montant', 6560)->assertJsonPath('data.taux_source', 'Parité fixe');
    ($this->declarer)(['devise' => 'XAF', 'montant_origine' => '5000'])->assertCreated()->assertJsonPath('data.montant', 5000);
    ($this->declarer)(['montant' => 3000])->assertCreated()->assertJsonPath('data.devise_origine', null);
    ($this->declarer)(['devise' => 'USD', 'montant' => 3000])->assertStatus(422)->assertJsonValidationErrors('montant_origine');
    ($this->declarer)(['devise' => 'USD', 'montant_origine' => '1.234'])->assertStatus(422);
    ($this->declarer)(['devise' => 'USD', 'montant_origine' => '9999999999'])->assertStatus(422);

    // Un cours corrigé ne réécrit rien, et la dépense elle-même est verrouillée en base.
    $d = Depense::where('devise_origine', 'USD')->sole();
    $this->actingAs($this->finance)->postJson('/api/taux-change', ['devise' => 'USD', 'taux' => 610, 'date_effet' => '2026-05-30', 'source' => 'Correction'])->assertCreated();
    expect($d->refresh()->montant)->toBe(24320)->and(fn () => $d->update(['montant' => 1]))->toThrow(QueryException::class, 'Une dépense déclarée ne se réécrit pas');
});

it('applique la règle d’arrondi de l’organisation', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    $this->putJson('/api/admin/settings', ['arrondiPas' => 3])->assertStatus(422);
    $this->putJson('/api/admin/settings', ['arrondiSens' => 'SUPERIEUR', 'arrondiPas' => 25])->assertOk();
    ($this->declarer)(['devise' => 'EUR', 'montant_origine' => '10'])->assertJsonPath('data.montant', 6575);
});

it('réserve les cours à la comptabilité', function () {
    $this->actingAs($this->moi)->getJson('/api/taux-change')->assertForbidden();
    $this->actingAs($this->finance)->getJson('/api/taux-change')->assertOk()->assertJsonPath('data.devise', 'XOF');
});

it('écrit la devise de l’organisation, et non le franc CFA, dans ses messages et ses arrêtés', function () {
    $autre = Contexte::plateforme(fn () => Organisation::create(['code' => 'gn', 'nom' => 'Guinée', 'pays' => 'GN', 'devise' => 'GNF']));
    Contexte::pour($autre->id, function () {
        expect(MontantEnLettres::mention(2000))->toBe('Deux mille (2 000) FRANCS GUINÉENS')
            ->and(NotificationContenu::corps('om_valide', ['reference_om' => 'R', 'beneficiaire' => 'B', 'montant' => '10']))->toContain('10 GNF')->not->toContain('FCFA');
    });
    expect(Devise::montant(1500))->toBe('1 500 FCFA');
});

it('laisse à l’organisation ce que le bailleur ne finance pas, sans refuser la dépense', function () {
    $b = Bailleur::create(['code' => 'FONDS', 'libelle' => 'Fonds', 'natures' => ['TRANSPORT'], 'justificatif_obligatoire' => true]);
    $p = Projet::create(['code' => 'EAU', 'libelle' => 'Eau', 'bailleur_id' => $b->id, 'budget' => 100000, 'date_debut' => '2026-06-02']);
    $this->mission->update(['projet_id' => $p->id]);
    ($this->declarer)([])->assertStatus(422);
    $piece = fn (string $n) => ['fichier' => UploadedFile::fake()->createWithContent("{$n}.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==').$n), 'sans_justificatif' => null];
    $cas = [
        'financee' => [['montant' => 1000] + $piece('a'), 'BAILLEUR', null],
        'nature' => [['montant' => 2000, 'nature' => 'RESTAURATION'] + $piece('b'), 'ORGANISATION', 'Restauration'],
        'periode' => [['montant' => 3000, 'date_depense' => '2026-06-01'] + $piece('c'), 'ORGANISATION', 'période'],
        'piece' => [['montant' => 4000], 'ORGANISATION', 'pièce'],
    ];
    $this->mission->demandes()->create(['numero' => 'D1', 'type' => 'INITIALE', 'statut' => 'APPROUVEE', 'demandeur_nom' => 'X', 'objet' => 'x', 'destination' => 'x', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03', 'autres_frais' => 90000]);
    foreach ($cas as [$x, $charge, $raison]) {
        $id = ($this->declarer)($x)->assertCreated()->json('data.id');
        $r = $this->actingAs($this->finance)->postJson("/api/depenses/{$id}/verifier", ['accepte' => true])->assertOk()->assertJsonPath('data.statut', 'ACCEPTEE')->assertJsonPath('data.charge', $charge);
        $raison === null ? expect($r->json('data.charge_motif'))->toBeNull() : expect($r->json('data.charge_motif'))->toContain($raison);
    }
    // Le vérificateur écarte du financement, avec sa raison ; il ne peut pas l'imposer.
    $id = ($this->declarer)(['montant' => 500] + $piece('d'))->json('data.id');
    $this->actingAs($this->finance)->postJson("/api/depenses/{$id}/verifier", ['accepte' => true, 'hors_bailleur' => 'Trajet hors projet'])->assertJsonPath('data.charge', 'ORGANISATION')->assertJsonPath('data.charge_motif', 'Trajet hors projet');

    $daf = User::factory()->daf()->create();
    $this->actingAs($daf)->getJson('/api/rapports/bailleurs')->assertOk()->assertJsonPath('data.0.budget', 100000)->assertJsonPath('data.0.impute', 0)->assertJsonPath('data.0.missions', 1);
    $this->ordre->liquidations()->create(['mission_id' => $this->mission->id, 'statut' => 'VALIDEE', 'jours_prevus' => 3, 'jours_retenus' => 3, 'indemnites' => 30000, 'frais' => 10500, 'total' => 40500, 'avance' => 0, 'solde' => 40500, 'preparee_par_nom' => 'X', 'preparee_le' => now()]);
    $this->getJson('/api/rapports/bailleurs')->assertJsonPath('data.0.impute', 31000)->assertJsonPath('data.0.organisation', 9500)->assertJsonPath('data.0.reste', 69000)->assertJsonPath('data.0.en_cours', 0);
    $b->update(['indemnites' => false]);
    $this->getJson('/api/rapports/bailleurs')->assertJsonPath('data.0.impute', 1000)->assertJsonPath('data.0.organisation', 39500);
    $this->getJson("/api/rapports/bailleurs/{$b->id}?du=2026-06-02")->assertOk()->assertJsonCount(4, 'data.depenses');
    $this->get("/api/rapports/bailleurs/{$b->id}/export")->assertOk()->assertDownload('depenses-fonds.xlsx');
});

it('ajoute les pièces du bailleur aux livrables et les attend avant la clôture', function () {
    $b = Bailleur::create(['code' => 'FONDS', 'libelle' => 'Fonds', 'pieces' => ['Liste de présence', 'Rapport']]);
    $this->mission->update(['projet_id' => Projet::create(['code' => 'EAU', 'libelle' => 'Eau', 'bailleur_id' => $b->id])->id]);
    $prevu = Livrable::create(['mission_id' => $this->mission->id, 'intitule' => 'Rapport', 'statut' => 'PREVU']);
    app(BailleurService::class)->exigerPieces($this->mission->refresh());
    expect(Livrable::where('mission_id', $this->mission->id)->count())->toBe(2)->and($prevu->refresh()->exige_par)->toBe('Fonds');
    $restes = fn () => collect($this->actingAs(User::factory()->daf()->create())->getJson("/api/dossiers/{$this->mission->id}")->assertOk()->json('data.restes'))->filter(fn ($r) => str_contains($r, 'Fonds'))->count();
    expect($restes())->toBe(2);
    $prevu->update(['statut' => 'REMIS']);
    expect($restes())->toBe(1);

    // Rapport déjà validé : la pièce manquante se remet encore, une fois, et rien d'autre.
    Rapport::create(['mission_id' => $this->mission->id, 'auteur_id' => $this->moi->id, 'auteur_nom' => 'Moi', 'statut' => 'VALIDE']);
    $piece = Livrable::firstWhere('intitule', 'Liste de présence');
    $remettre = fn (array $x) => $this->actingAs($this->moi)->post("/api/carnet/{$this->mission->id}/livrables", $x + ['fichier' => UploadedFile::fake()->createWithContent('liste.pdf', '%PDF-1.4 x')], ['Accept' => 'application/json']);
    $remettre(['intitule' => 'Autre'])->assertStatus(422);
    $remettre(['livrable_id' => $piece->id])->assertOk();
    $remettre(['livrable_id' => $piece->id])->assertStatus(422);
    expect($restes())->toBe(0);
});

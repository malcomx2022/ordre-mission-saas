<?php

use App\Models\Agent;
use App\Models\Demande;
use App\Models\Depense;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Pointage;
use App\Models\QrCode;
use App\Models\Rapport;
use App\Models\User;
use Illuminate\Support\Str;

/* Saisies faites sans réseau, analyses et langues des documents. */

beforeEach(function () {
    $this->travelTo('2026-06-04 09:00:00');
    $this->fiche = Agent::factory()->mtn()->create();
    $this->moi = User::factory()->missionnaire()->create(['agent_id' => $this->fiche->id]);
    $this->mission = Mission::factory()->create(['origine' => 'INTERNE', 'destination' => 'Kandi', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03']);
    $this->ordre = OrdreMission::factory()->create(['mission_id' => $this->mission->id, 'agent_id' => $this->fiche->id]);
    $this->passage = fn (array $x = []) => $this->actingAs($this->moi)->postJson("/api/carnet/{$this->mission->id}/passages", $x + [
        'sens' => 'ARRIVEE', 'date' => '2026-06-01', 'cle_saisie' => (string) Str::uuid(), 'hors_connexion' => true, 'saisi_le' => '2026-06-01T08:30:00Z',
    ]);
});

it('garde l’heure déclarée à côté de l’heure de réception, et ne corrobore jamais', function () {
    $r = ($this->passage)()->assertCreated()->assertJsonPath('data.hors_connexion', true)->assertJsonPath('data.declare_le', '2026-06-01T08:30:00.000000Z')
        ->assertJsonPath('data.enregistre_le', now()->toISOString())->assertJsonPath('data.resultat', 'JUSTIFICATIF_REQUIS');
    expect($r->json('data.explication'))->toStartWith('Déclaré hors connexion');

    $qr = QrCode::create(['code' => 'ABCDEFGH23', 'mission_id' => $this->mission->id, 'lieu' => 'Kandi', 'expire_le' => '2026-06-01 20:00:00', 'cree_par_nom' => 'X']);
    $qr->forceFill(['created_at' => '2026-05-31 08:00:00'])->save();
    ($this->passage)(['code' => 'ABCD-EFGH-23'])->assertCreated()->assertJsonPath('data.methode', 'QR')->assertJsonPath('data.resultat', 'A_VERIFIER');
    // Le code n'était plus valable à l'heure déclarée : la déclaration reste, sans lui.
    ($this->passage)(['code' => 'ABCDEFGH23', 'saisi_le' => '2026-06-02T08:00:00Z'])->assertCreated()->assertJsonPath('data.resultat', 'JUSTIFICATIF_REQUIS');
    expect(Pointage::where('resultat', 'CORROBORE')->count())->toBe(0);
});

it('n’enregistre qu’une fois une saisie transmise deux fois', function () {
    $cle = (string) Str::uuid();
    $id = ($this->passage)(['cle_saisie' => $cle])->assertCreated()->json('data.id');
    $this->mission->update(['close_le' => now(), 'close_par_nom' => 'X', 'cloture_synthese' => [], 'cloture_sceau' => 'x']);
    ($this->passage)(['cle_saisie' => $cle])->assertCreated()->assertJsonPath('data.id', $id);
    expect(Pointage::count())->toBe(1);

    $corps = ['cle_saisie' => $cle, 'objet' => 'Brouillon', 'destination' => 'Kandi', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-07-01', 'date_retour' => '2026-07-02', 'participants' => [], 'etapes' => []];
    $id = $this->postJson('/api/demandes', $corps)->assertCreated()->json('data.id');
    $this->postJson('/api/demandes', $corps)->assertCreated()->assertJsonPath('data.id', $id);
    expect(Demande::count())->toBe(1);
});

it('refuse une heure déclarée invraisemblable ou absente', function () {
    ($this->passage)(['saisi_le' => '2026-06-04T12:00:00Z'])->assertStatus(422)->assertJsonValidationErrors('saisi_le');
    ($this->passage)(['saisi_le' => '2026-04-01T12:00:00Z'])->assertStatus(422);
    ($this->passage)(['saisi_le' => null])->assertStatus(422);
    ($this->passage)(['date' => null])->assertStatus(422)->assertJsonValidationErrors('date');
});

it('ne laisse pas un rapport écrit hors connexion en écraser un plus récent', function () {
    $url = "/api/carnet/{$this->mission->id}/rapport";
    $cle = (string) Str::uuid();
    $this->actingAs($this->moi)->putJson($url, ['activites' => 'En ligne', 'version' => 0])->assertOk()->assertJsonPath('data.rapport.version', 1);
    $envoi = ['activites' => 'Hors ligne', 'version' => 1, 'cle_saisie' => $cle, 'hors_connexion' => true, 'saisi_le' => '2026-06-03T10:00:00Z'];
    $this->putJson($url, $envoi)->assertOk()->assertJsonPath('data.rapport.version', 2)->assertJsonPath('data.rapport.hors_connexion', true);
    $this->putJson($url, $envoi)->assertOk()->assertJsonPath('data.rapport.version', 2);
    $this->putJson($url, ['cle_saisie' => (string) Str::uuid()] + $envoi)->assertStatus(409);
    expect(Rapport::sole()->activites)->toBe('Hors ligne');
    // Garder la sienne : renvoyée en connaissance de la version en vigueur.
    $this->putJson($url, ['cle_saisie' => (string) Str::uuid(), 'version' => 2] + $envoi)->assertOk();
});

it('compare le prévu et le réalisé des missions entièrement liquidées', function () {
    $daf = User::factory()->daf()->create();
    $this->mission->demandes()->create(['numero' => 'D1', 'type' => 'INITIALE', 'statut' => 'APPROUVEE', 'demandeur_nom' => 'X', 'objet' => 'x', 'destination' => 'x', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03', 'montant_estime' => 50000, 'autres_frais' => 5000, 'soumise_le' => '2026-05-20 08:00', 'decidee_le' => '2026-05-22 20:00']);
    $this->actingAs($daf)->getJson('/api/analyses')->assertOk()->assertJsonPath('data.missions', 1)->assertJsonPath('data.arretees', 0)->assertJsonPath('data.lignes.0.realise', null)->assertJsonPath('data.delais.approbation', 2.5);
    $this->ordre->liquidations()->create(['mission_id' => $this->mission->id, 'statut' => 'VALIDEE', 'jours_prevus' => 3, 'jours_retenus' => 2, 'indemnites' => 30000, 'frais' => 8000, 'total' => 38000, 'avance' => 0, 'solde' => 38000, 'preparee_par_nom' => 'X', 'preparee_le' => now(), 'decidee_le' => '2026-06-13 00:00']);
    $this->getJson('/api/analyses')->assertJsonPath('data.prevu', 50000)->assertJsonPath('data.realise', 38000)->assertJsonPath('data.frais', 8000);
    $this->getJson('/api/analyses?du=2025-01-01&au=2025-12-31')->assertJsonPath('data.missions', 0);
});

it('signale sans bloquer, et garde la conclusion de qui a regardé', function () {
    $depense = fn (array $x) => Depense::create($x + ['mission_id' => $this->mission->id, 'ordre_mission_id' => $this->ordre->id, 'nature' => 'TRANSPORT', 'libelle' => 'Taxi', 'date_depense' => '2026-06-02', 'montant' => 1000, 'statut' => 'ACCEPTEE', 'montant_retenu' => 1000, 'saisie_par_nom' => 'X']);
    foreach (range(1, 8) as $i) {
        $depense(['montant' => 1000 + $i]);
    }
    $depense(['montant' => 1001, 'libelle' => 'Taxi bis']);
    $depense(['montant' => 9000, 'libelle' => 'Cher']);
    $depense(['montant' => 1500, 'libelle' => 'Tôt', 'date_depense' => '2026-05-28']);
    $depense(['montant' => 1001, 'libelle' => 'Refusée', 'statut' => 'REFUSEE', 'montant_retenu' => 0]);
    Rapport::create(['mission_id' => $this->mission->id, 'auteur_nom' => 'X', 'statut' => 'SOUMIS', 'depart_reel' => '2026-06-02', 'retour_reel' => '2026-06-03']);
    Pointage::create(['mission_id' => $this->mission->id, 'ordre_mission_id' => $this->ordre->id, 'sens' => 'ARRIVEE', 'methode' => 'VISA', 'lieu' => 'Kandi', 'date_passage' => '2026-06-01', 'enregistre_le' => now(), 'enregistre_par_nom' => 'X', 'resultat' => 'CORROBORE', 'explication' => 'x']);

    $finance = User::factory()->agentFinancier()->create();
    $r = $this->actingAs($finance)->getJson('/api/analyses/signalements')->assertOk()->assertJsonCount(4, 'data');
    expect(collect($r->json('data'))->pluck('type')->sort()->values()->all())->toBe(['DATES', 'DOUBLON', 'MONTANT', 'RAPPORT']);
    $cle = collect($r->json('data'))->firstWhere('type', 'DOUBLON')['cle'];
    $this->postJson('/api/analyses/signalements/examiner', ['cle' => $cle, 'motif' => 'Deux trajets distincts'])->assertOk();
    $this->postJson('/api/analyses/signalements/examiner', ['cle' => 'DOUBLON:1-2-3', 'motif' => 'Inventé'])->assertNotFound();
    expect(collect($this->getJson('/api/analyses/signalements')->json('data'))->firstWhere('cle', $cle)['examen']['motif'])->toBe('Deux trajets distincts');

    $this->moi->update(['agent_id' => null]);
    $this->actingAs(User::factory()->agentFinancier()->create(['agent_id' => $this->fiche->id]))->postJson('/api/analyses/signalements/examiner', ['cle' => $cle, 'motif' => 'Ma propre mission'])->assertStatus(422);
});

it('traduit chaque texte des documents dans chaque langue', function () {
    $textes = collect(['ordre-emis', 'attestation-passage'])->flatMap(function (string $vue) {
        $source = file_get_contents(resource_path("views/pdf/{$vue}.blade.php"));
        preg_match_all("/\\\$t\('((?:[^'\\\\]|\\\\.)+)'/", $source, $m);
        preg_match_all("/'([A-ZÉÀ][^'=]+)' => (?:\\$|implode)/u", $source, $n);

        return [...$m[1], ...$n[1]];
    })->merge(['Tél :', 'Conducteur', 'Participant', 'Arrivée', 'Départ', 'Position', 'Code sur place', 'Visa d’accueil', 'Pièce examinée', 'Validation exceptionnelle'])->unique();
    expect($textes->count())->toBeGreaterThan(50);
    foreach (['en', 'pt'] as $langue) {
        $traductions = json_decode(file_get_contents(resource_path("lang/{$langue}.json")), true, 512, JSON_THROW_ON_ERROR);
        expect($textes->diff(array_keys($traductions))->values()->all())->toBe([], $langue);
    }
    expect(array_keys(json_decode(file_get_contents(resource_path('lang/en.json')), true)))->toBe(array_keys(json_decode(file_get_contents(resource_path('lang/pt.json')), true)));
});

it('imprime un modèle d’ordre dans la langue choisie', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    $contenu = ['langue' => 'pt', 'titre' => 'Ordem de missão', 'numerotation' => 'OM/{NUMERO}', 'blocs' => ['beneficiaire', 'mission'], 'champs_obligatoires' => []];
    $this->postJson('/api/modeles-om/apercu', ['contenu' => ['langue' => 'xx'] + $contenu])->assertStatus(422);
    $this->postJson('/api/modeles-om/apercu', ['contenu' => $contenu])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->moi)->get("/api/carnet/{$this->mission->id}/attestation-vierge?langue=en")->assertOk();
});

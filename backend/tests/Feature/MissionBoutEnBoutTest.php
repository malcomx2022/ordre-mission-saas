<?php

use App\Models\Agent;
use App\Models\Approbation;
use App\Models\AuditLog;
use App\Models\Bareme;
use App\Models\Circuit;
use App\Models\Delegation;
use App\Models\Demande;
use App\Models\DocumentEmis;
use App\Models\Mission;
use App\Models\Notification;
use App\Models\OrdreMission;
use App\Models\Projet;
use App\Models\User;
use App\Models\Versement;
use Database\Seeders\BaremeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * Lot 1 : une mission de la demande au rapport validé, et les règles qui la gardent.
 *
 * Circuit du modèle « administration béninoise » : responsable, puis DAF, puis DG.
 */

beforeEach(function () {
    $this->seed(BaremeSeeder::class);
    $this->ficheChef = Agent::factory()->categorie('INDICE_SUP_800')->mtn()->create(['nom' => 'CHEF']);
    $this->fiche = Agent::factory()->categorie('INDICE_400_799')->mtn()->create(['nom' => 'MISSION', 'responsable_id' => $this->ficheChef->id]);
    $this->chauffeur = Agent::factory()->categorie('INDICE_INF_400')->moov()->create(['nom' => 'VOLANT']);
    $this->moi = User::factory()->missionnaire()->create(['agent_id' => $this->fiche->id]);
    $this->chef = User::factory()->responsable()->create(['agent_id' => $this->ficheChef->id, 'name' => 'Chef Service']);
    $this->daf = User::factory()->daf()->create(['name' => 'Direction Financière']);
    $this->dg = User::factory()->dg()->create(['name' => 'Direction Générale']);
});

function saisie(object $t, array $x = []): array
{
    return $x + [
        'objet' => 'Suivi des chantiers', 'contexte' => 'Contrôle trimestriel', 'destination' => 'Bohicon', 'zone_code' => 'INTERIEUR',
        'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03', 'moyen_transport' => 'Véhicule de service',
        'participants' => [
            ['agent_id' => $t->fiche->id, 'role' => 'PARTICIPANT', 'type_prise_en_charge' => 'JOURNEE_COMPLETE'],
            ['agent_id' => $t->chauffeur->id, 'role' => 'CAV', 'type_prise_en_charge' => 'JOURNEE_COMPLETE'],
        ],
        'etapes' => [
            ['lieu' => 'Bohicon', 'date_arrivee' => '2026-06-01', 'date_depart' => '2026-06-02', 'activites' => 'Visite', 'contact_nom' => 'M. Accueil', 'contact_telephone' => '00'],
            ['lieu' => 'Abomey', 'date_arrivee' => '2026-06-03', 'date_depart' => '2026-06-03'],
        ],
        'livrables' => [['intitule' => 'Rapport photo', 'echeance' => '2026-06-10']],
    ];
}

function demander(object $t, array $x = [], ?User $par = null): Demande
{
    $id = $t->actingAs($par ?? $t->moi)->postJson('/api/demandes', saisie($t, $x))->assertCreated()->json('data.id');

    return Demande::findOrFail($id);
}

function soumise(object $t, array $x = []): Demande
{
    $d = demander($t, $x);
    $t->postJson("/api/demandes/{$d->id}/soumettre")->assertOk();

    return $d->refresh();
}

function decider(object $t, Demande $d, User $qui, string $decision = 'APPROUVEE', ?string $motif = null): TestResponse
{
    return $t->actingAs($qui)->postJson("/api/demandes/{$d->id}/decider", ['decision' => $decision, 'commentaire' => $motif]);
}

function approuvee(object $t, array $x = []): Demande
{
    $d = soumise($t, $x);
    foreach ([$t->chef, $t->daf, $t->dg] as $qui) {
        decider($t, $d, $qui)->assertOk();
    }

    return $d->refresh();
}

// ── Parcours complet ──

it('mène une mission de la demande au rapport validé', function () {
    $d = demander($this);
    expect($d->numero)->toBe('DEM-'.now()->year.'-0001')
        ->and($d->montant_estime)->toBe((int) (3 * (Bareme::taux('INDICE_400_799', 'INTERIEUR', 'JOURNEE_COMPLETE') + Bareme::taux('INDICE_INF_400', 'INTERIEUR', 'JOURNEE_COMPLETE'))));

    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertOk()->assertJsonPath('data.approbateurs', ['Chef Service']);
    expect(Notification::where('user_id', $this->chef->id)->value('type'))->toBe('demande_a_approuver');

    decider($this, $d, $this->chef)->assertOk()->assertJsonPath('data.etape_courante', 'Visa financier');
    decider($this, $d, $this->daf)->assertOk();
    expect(Mission::count())->toBe(0);   // rien n'existe avant la dernière approbation
    $ordres = decider($this, $d, $this->dg)->assertOk()->assertJsonPath('data.statut', 'APPROUVEE')->json('data.mission.ordres');

    $mission = Mission::sole();
    expect($ordres)->toHaveCount(2)
        ->and($mission->origine)->toBe('INTERNE')
        ->and($mission->etapes)->toHaveCount(2)
        ->and(OrdreMission::orderBy('id')->pluck('reference_om')->all())->toBe(['OM/ORG/'.now()->year.'/0001', 'OM/ORG/'.now()->year.'/0002'])
        ->and(OrdreMission::sum('montant_total'))->toEqual($d->refresh()->montant_estime)
        // Autoriser le déplacement n'autorise aucun paiement.
        ->and(OrdreMission::pluck('statut')->unique()->all())->toBe(['IMPORTE'])
        ->and(Versement::pluck('statut')->unique()->all())->toBe(['EN_ATTENTE']);

    // Carnet : l'ordre, son QR code, l'itinéraire, et aucun montant.
    $carnet = $this->actingAs($this->moi)->getJson("/api/carnet/{$mission->id}")->assertOk();
    $texte = $carnet->getContent();
    foreach (['montant', 'avance', 'reliquat', 'indemnit', (string) OrdreMission::first()->montant_total] as $interdit) {
        expect($texte)->not->toContain($interdit);
    }
    expect($carnet->json('data.ordre.qr'))->toStartWith('data:image/svg+xml;base64,')
        ->and($carnet->json('data.ordre.visas'))->toHaveCount(3)
        ->and($carnet->json('data.etapes.0.contact_nom'))->toBe('M. Accueil');

    // PDF : toujours le même fichier.
    $doc = $carnet->json('data.ordre.document_id');
    $pdf = $this->get("/api/documents/{$doc}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    $this->travel(5)->seconds();
    expect($pdf)->toStartWith('%PDF-')->and($this->get("/api/documents/{$doc}/pdf")->getContent())->toBe($pdf);

    // Rapport et livrable.
    $this->postJson("/api/carnet/{$mission->id}/rapport/soumettre")->assertStatus(422)->assertJsonValidationErrors(['activites', 'resultats', 'depart_reel']);
    $this->travelTo('2026-06-05');
    $this->putJson("/api/carnet/{$mission->id}/rapport", ['depart_reel' => '2026-06-01', 'retour_reel' => '2026-06-03', 'activites' => 'Visites faites', 'resultats' => 'Deux chantiers conformes'])->assertOk();
    $livrable = $mission->livrables()->sole();
    $this->post("/api/carnet/{$mission->id}/livrables", ['livrable_id' => $livrable->id, 'fichier' => UploadedFile::fake()->createWithContent('photos.pdf', '%PDF-1.4 x')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.livrables.0.statut', 'REMIS');
    $this->postJson("/api/carnet/{$mission->id}/rapport/soumettre")->assertOk()->assertJsonPath('data.rapport_ouvert', false);
    $this->putJson("/api/carnet/{$mission->id}/rapport", ['activites' => 'après coup'])->assertStatus(422);

    $rapport = $this->actingAs($this->chef)->getJson('/api/comptes-rendus')->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');
    $this->postJson("/api/comptes-rendus/{$rapport}/decider", ['decision' => 'A_COMPLETER'])->assertStatus(422);
    $this->postJson("/api/comptes-rendus/{$rapport}/decider", ['decision' => 'A_COMPLETER', 'commentaire' => 'Précisez les écarts'])->assertOk();
    $this->actingAs($this->moi)->putJson("/api/carnet/{$mission->id}/rapport", ['difficultes' => 'Pluie'])->assertOk();
    $this->postJson("/api/carnet/{$mission->id}/rapport/soumettre")->assertOk();
    $this->actingAs($this->chef)->postJson("/api/comptes-rendus/{$rapport}/decider", ['decision' => 'VALIDE'])->assertOk()->assertJsonPath('data.rapport.statut', 'VALIDE');
    $this->get("/api/livrables/{$livrable->id}/fichier")->assertOk()->assertDownload('photos.pdf');

    // Valider le travail ne paie pas non plus, et le rapport validé est figé jusque dans la base.
    expect(Versement::pluck('statut')->unique()->all())->toBe(['EN_ATTENTE'])
        ->and(fn () => DB::transaction(fn () => DB::table('rapports')->update(['resultats' => 'autre'])))->toThrow(QueryException::class, 'rapport validé')
        ->and(AuditLog::pluck('action')->all())->toContain('CREATE_DEMANDE', 'SUBMIT_DEMANDE', 'DECIDE_DEMANDE', 'IMPORT_OM', 'SUBMIT_RAPPORT', 'VALIDATE_RAPPORT');
    // Une mission close ne se modifie ni ne s'annule.
    $this->postJson("/api/missions/{$mission->id}/annuler", ['motif' => 'Trop tard'])->assertStatus(422);
});

// ── Circuit ──

it('refuse qu’une personne approuve sa propre mission, même par délégation', function () {
    // Le DAF part en mission : l'étape « visa financier » n'a plus personne.
    $ficheDaf = Agent::factory()->categorie('INDICE_SUP_800')->mtn()->create();
    $this->daf->forceFill(['agent_id' => $ficheDaf->id])->save();
    $participants = [['agent_id' => $this->fiche->id, 'type_prise_en_charge' => 'JOURNEE_COMPLETE'], ['agent_id' => $ficheDaf->id, 'type_prise_en_charge' => 'JOURNEE_COMPLETE']];
    Delegation::create(['delegant_id' => $this->daf->id, 'delegataire_id' => $this->dg->id, 'du' => today(), 'au' => today(), 'motif' => 'Mission']);
    $d = demander($this, ['participants' => $participants]);
    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertStatus(422)->assertJsonValidationErrors('circuit');
    expect($d->refresh()->statut)->toBe('BROUILLON')->and(Approbation::count())->toBe(0);

    // Un second DAF, qui ne part pas, peut décider ; celui qui part, non.
    $autre = User::factory()->daf()->create();
    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertOk();
    decider($this, $d, $this->chef)->assertOk();
    decider($this, $d, $this->daf)->assertForbidden();
    decider($this, $d, $this->dg)->assertForbidden();   // délégataire d'une personne intéressée
    decider($this, $d, $autre)->assertOk();
});

it('respecte l’ordre des étapes et n’accepte qu’une décision par étape', function () {
    $d = soumise($this);
    decider($this, $d, $this->dg)->assertForbidden();
    decider($this, $d, $this->moi)->assertForbidden();   // le demandeur n'a pas le droit d'approuver
    decider($this, $d, $this->chef)->assertOk();
    decider($this, $d, $this->chef)->assertForbidden();

    $etape = Approbation::where('statut', 'APPROUVEE')->sole();
    expect($etape->sceau)->toHaveLength(64)
        ->and(fn () => DB::transaction(fn () => DB::table('approbations')->where('id', $etape->id)->update(['statut' => 'REFUSEE'])))->toThrow(QueryException::class, 'décision rendue');
});

it('trace la délégation sur la décision et sur l’ordre', function () {
    $this->actingAs($this->chef)->postJson('/api/delegations', ['delegataire_id' => $this->daf->id, 'du' => today()->toDateString(), 'au' => today()->addDays(3)->toDateString(), 'motif' => 'Congé'])->assertCreated();
    $d = soumise($this);
    expect($this->actingAs($this->daf)->getJson('/api/demandes?vue=a_decider')->json('data.0.id'))->toBe($d->id);
    decider($this, $d, $this->daf)->assertOk();   // au nom du chef
    decider($this, $d, $this->daf)->assertOk();   // sa propre étape
    decider($this, $d, $this->dg)->assertOk();

    expect(Approbation::where('rang', 1)->sole()->pour_nom)->toBe('Chef Service')
        ->and(DocumentEmis::first()->donnees['visas'][0]['pour'])->toBe('Chef Service');
});

it('n’applique plus une délégation révoquée, terminée ou donnée à un compte sans droit', function () {
    $lecteur = User::factory()->lecteur()->create();
    $this->actingAs($this->chef)->postJson('/api/delegations', ['delegataire_id' => $lecteur->id, 'du' => today()->toDateString(), 'au' => today()->toDateString(), 'motif' => 'Congé'])->assertStatus(422);
    $id = $this->postJson('/api/delegations', ['delegataire_id' => $this->daf->id, 'du' => today()->toDateString(), 'au' => today()->toDateString(), 'motif' => 'Congé'])->json('data.id');
    $d = soumise($this);
    $this->actingAs($this->daf)->postJson("/api/delegations/{$id}/revoquer")->assertNotFound();   // seul le délégant révoque
    $this->actingAs($this->chef)->postJson("/api/delegations/{$id}/revoquer")->assertOk()->assertJsonPath('data.etat', 'REVOQUEE');
    decider($this, $d, $this->daf)->assertForbidden();

    Delegation::create(['delegant_id' => $this->chef->id, 'delegataire_id' => $this->daf->id, 'du' => today()->subDays(5), 'au' => today()->subDay(), 'motif' => 'Congé']);
    decider($this, $d, $this->daf)->assertForbidden();
});

it('renvoie en correction puis relance tout le circuit', function () {
    $d = soumise($this);
    decider($this, $d, $this->chef)->assertOk();
    decider($this, $d, $this->daf, 'CORRECTION')->assertStatus(422);   // motif obligatoire
    decider($this, $d, $this->daf, 'CORRECTION', 'Réduire la durée')->assertOk()->assertJsonPath('data.statut', 'A_CORRIGER');

    $this->actingAs($this->moi)->putJson("/api/demandes/{$d->id}", saisie($this, ['date_retour' => '2026-06-02', 'etapes' => []]))->assertOk();
    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertOk()->assertJsonPath('data.etape_courante', 'Avis du responsable hiérarchique');
    $this->putJson("/api/demandes/{$d->id}", saisie($this))->assertStatus(422);   // plus modifiable une fois envoyée
    expect($d->refresh()->tour)->toBe(2)->and($d->approbations()->where('tour', 1)->pluck('statut')->all())->toBe(['APPROUVEE', 'CORRECTION', 'SANS_OBJET']);
});

it('refuse une demande et la clôt', function () {
    $d = soumise($this);
    decider($this, $d, $this->chef, 'REFUSEE', 'Hors programme')->assertOk();
    $this->actingAs($this->moi)->postJson("/api/demandes/{$d->id}/soumettre")->assertStatus(422);
    $this->postJson("/api/demandes/{$d->id}/annuler")->assertStatus(422);
    expect(Notification::where('user_id', $this->moi->id)->value('type'))->toBe('demande_refusee')->and(Mission::count())->toBe(0);
});

it('applique les conditions de montant, de zone et de projet, et les simule avant publication', function () {
    $projet = Projet::create(['code' => 'EAU', 'libelle' => 'Eau potable']);
    $admin = User::factory()->superAdmin()->create();
    $etapes = [
        ['libelle' => 'Direction', 'approbateur' => 'ROLE', 'role' => 'DG'],
        ['libelle' => 'Gros montant', 'approbateur' => 'ROLE', 'role' => 'DAF', 'montant_min' => 1000000],
        ['libelle' => 'Étranger', 'approbateur' => 'ROLE', 'role' => 'CONTROLEUR', 'zones' => ['EXT_ZONE_I']],
        ['libelle' => 'Bailleur', 'approbateur' => 'UTILISATEUR', 'utilisateur_id' => $this->daf->id, 'projets' => [$projet->id]],
    ];
    $this->actingAs($admin)->putJson('/api/circuit', ['etapes' => $etapes])->assertOk();
    $essai = fn (int $montant, string $zone, ?int $p) => collect($this->postJson('/api/circuit/simuler', ['montant' => $montant, 'zone_code' => $zone, 'projet_id' => $p])->assertOk()->json('data.etapes'))->where('requise', true)->pluck('libelle')->all();
    expect($essai(1000, 'INTERIEUR', null))->toBe(['Direction'])
        ->and($essai(1000000, 'EXT_ZONE_I', null))->toBe(['Direction', 'Gros montant', 'Étranger'])
        ->and($essai(0, 'INTERIEUR', $projet->id))->toBe(['Direction', 'Bailleur']);

    // Aucun contrôleur : la publication le dit. Le circuit en vigueur ne bouge pas.
    $this->postJson('/api/circuit/publier')->assertStatus(422)->assertJsonPath('errors.circuit.0', fn ($m) => str_contains($m, 'Étranger'));
    expect(Circuit::where('statut', 'PUBLIE')->sole()->version)->toBe(1);
    User::factory()->controleur()->create();
    $this->postJson('/api/circuit/publier')->assertOk()->assertJsonPath('data.version', 2);

    $d = soumise($this, ['projet_id' => $projet->id]);
    expect($d->approbations()->pluck('libelle')->all())->toBe(['Direction', 'Bailleur']);
});

it('refuse de publier un circuit dont toutes les étapes sont conditionnelles', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->putJson('/api/circuit', ['etapes' => [['libelle' => 'X', 'approbateur' => 'ROLE', 'role' => 'DG', 'montant_min' => 5]]])->assertOk();
    $this->postJson('/api/circuit/publier')->assertStatus(422);
});

it('exige un responsable renseigné, un barème et les champs du modèle', function () {
    $this->fiche->update(['responsable_id' => null]);
    $d = demander($this);
    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertStatus(422)->assertJsonValidationErrors('circuit');
    $this->fiche->update(['responsable_id' => $this->ficheChef->id]);

    Bareme::query()->delete();
    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertStatus(422)->assertJsonValidationErrors('participants');
    $this->seed(BaremeSeeder::class);

    $admin = User::factory()->superAdmin()->create();
    $modele = $this->actingAs($admin)->getJson('/api/modeles-om')->json('data.modeles.0');
    $contenu = ['champs_obligatoires' => ['projet', 'contact']] + $modele['publiee']['contenu'];
    $this->putJson("/api/modeles-om/{$modele['id']}", ['nom' => $modele['nom'], 'contenu' => $contenu])->assertOk();
    $this->postJson("/api/modeles-om/{$modele['id']}/publier")->assertOk();
    $this->actingAs($this->moi)->postJson("/api/demandes/{$d->id}/soumettre")->assertStatus(422)->assertJsonValidationErrors(['projet', 'contact']);
});

it('n’engage pas un autre montant que celui approuvé', function () {
    $d = soumise($this);
    decider($this, $d, $this->chef)->assertOk();
    decider($this, $d, $this->daf)->assertOk();
    Bareme::query()->update(['taux_journalier' => 99999]);
    decider($this, $d, $this->dg)->assertStatus(422)->assertJsonValidationErrors('montant');
    expect($d->refresh()->statut)->toBe('SOUMISE')->and(Mission::count())->toBe(0);
    decider($this, $d, $this->dg, 'CORRECTION', 'Barème changé')->assertOk();
});

// ── Visibilité ──

it('ne montre une demande qu’à son auteur, à ses approbateurs et aux consultants', function () {
    $d = demander($this);
    $collegue = User::factory()->missionnaire()->create();
    foreach ([$collegue, $this->chef, $this->dg] as $autre) {
        $this->actingAs($autre)->getJson("/api/demandes/{$d->id}")->assertNotFound();   // brouillon
    }
    $this->actingAs($this->moi)->postJson("/api/demandes/{$d->id}/soumettre")->assertOk();
    $this->actingAs($this->dg)->getJson("/api/demandes/{$d->id}")->assertOk();
    $this->actingAs($collegue)->getJson("/api/demandes/{$d->id}")->assertNotFound();
    $this->getJson('/api/demandes?vue=toutes')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($this->dg)->putJson("/api/demandes/{$d->id}", saisie($this))->assertForbidden();
});

it('signale les chevauchements, sans en dire plus qu’il ne faut', function () {
    approuvee($this);
    $d = demander($this, ['date_depart' => '2026-06-03', 'date_retour' => '2026-06-05', 'etapes' => []]);
    $c = $this->actingAs($this->moi)->getJson("/api/demandes/{$d->id}")->json('data.chevauchements');
    expect($c)->toHaveCount(2)
        ->and(collect($c)->firstWhere('agent_id', $this->fiche->id))->toMatchArray(['destination' => 'Bohicon', 'jours_communs' => 1])
        ->and(collect($c)->firstWhere('agent_id', $this->chauffeur->id)['destination'])->toBeNull();

    $this->postJson('/api/demandes/chevauchements', ['agents' => [$this->fiche->id], 'date_depart' => '2026-06-04', 'date_retour' => '2026-06-05'])->assertOk()->assertJsonPath('data', []);
    // Alerte, pas interdiction.
    $this->postJson("/api/demandes/{$d->id}/soumettre")->assertOk();
});

it('ne montre le carnet et l’ordre qu’à leurs destinataires', function () {
    approuvee($this);
    $mission = Mission::sole();
    $document = DocumentEmis::first();
    $autre = User::factory()->missionnaire()->create(['agent_id' => Agent::factory()->create()->id]);
    $sansFiche = User::factory()->missionnaire()->create();
    foreach ([$autre, $sansFiche] as $u) {
        $this->actingAs($u)->getJson('/api/carnet')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/carnet/{$mission->id}")->assertNotFound();
        $this->getJson("/api/documents/{$document->id}/pdf")->assertNotFound();
    }
});

it('refuse que l’auteur ou un participant valide le rapport', function () {
    approuvee($this);
    $mission = Mission::sole();
    $this->travelTo('2026-06-10');
    $this->actingAs($this->moi)->putJson("/api/carnet/{$mission->id}/rapport", ['depart_reel' => '2026-06-01', 'retour_reel' => '2026-06-03', 'activites' => 'x', 'resultats' => 'y'])->assertOk();
    $this->postJson("/api/carnet/{$mission->id}/rapport/soumettre")->assertOk();
    $id = DB::table('rapports')->value('id');
    // Le conducteur de la mission a aussi le droit de valider des rapports : pas celui-ci.
    $juge = User::factory()->responsable()->create(['agent_id' => $this->chauffeur->id]);
    $this->actingAs($juge)->getJson("/api/comptes-rendus/{$id}")->assertOk()->assertJsonPath('data.peut_decider', false);
    $this->postJson("/api/comptes-rendus/{$id}/decider", ['decision' => 'VALIDE'])->assertStatus(422);
});

// ── Documents ──

it('vérifie publiquement un ordre sans rien révéler d’autre', function () {
    approuvee($this);
    $doc = DocumentEmis::first();
    $this->travelTo('2026-06-02');
    $r = $this->getJson("/api/verifier/org-test/{$doc->code}")->assertOk()->assertJsonPath('data.etat', 'VALIDE');
    expect(array_keys($r->json('data')))->toEqualCanonicalizing(['organisation', 'reference', 'version', 'etat', 'du', 'au', 'emis_le', 'retire_le'])
        ->and($r->getContent())->not->toContain('MISSION')->not->toContain('Bohicon');
    $this->getJson('/api/verifier/org-test/'.str_repeat('0', 20))->assertNotFound();
    $this->travelTo('2026-07-01');
    $this->getJson("/api/verifier/org-test/{$doc->code}")->assertJsonPath('data.etat', 'TERMINE');
});

it('fige un document émis et détecte une altération', function () {
    approuvee($this);
    $doc = DocumentEmis::first();
    $falsifier = fn () => DB::table('documents_emis')->where('id', $doc->id)->update(['donnees' => json_encode(['mission' => ['du' => 'x', 'au' => 'y'], 'reference' => 'FAUX', 'emis_le' => 'z'])]);
    expect(fn () => DB::transaction($falsifier))->toThrow(QueryException::class, 'document émis');

    // Même si un administrateur de la base neutralisait la protection, le scellé le dirait.
    DB::statement('alter table documents_emis disable trigger documents_emis_figer');
    $falsifier();
    $this->getJson("/api/verifier/org-test/{$doc->code}")->assertJsonPath('data.etat', 'NON_CONFORME');
    $this->actingAs($this->dg)->getJson("/api/documents/{$doc->id}/pdf")->assertStatus(409);
});

it('garde aux ordres émis la version de modèle qui les a produits', function () {
    approuvee($this);
    $avant = DocumentEmis::first();
    $admin = User::factory()->superAdmin()->create();
    $m = $this->actingAs($admin)->getJson('/api/modeles-om')->json('data.modeles.0');
    $contenu = ['titre' => 'Autre titre', 'numerotation' => '{SIGLE}-{NUMERO}'] + $m['publiee']['contenu'];
    $this->putJson("/api/modeles-om/{$m['id']}", ['nom' => $m['nom'], 'contenu' => $contenu])->assertOk()->assertJsonPath('data.publiee.version', 1);
    $this->postJson("/api/modeles-om/{$m['id']}/publier")->assertOk()->assertJsonPath('data.publiee.version', 2);
    expect($avant->fresh()->donnees['modele']['titre'])->toBe('Ordre de mission')
        ->and(fn () => DB::transaction(fn () => DB::table('modele_om_versions')->where('version', 1)->update(['contenu' => '{}'])))->toThrow(QueryException::class, 'version publiée');

    approuvee($this, ['date_depart' => '2026-08-01', 'date_retour' => '2026-08-02', 'etapes' => []]);
    expect(OrdreMission::latest('id')->value('reference_om'))->toBe('ORG-0002')
        ->and(DocumentEmis::latest('id')->first()->donnees['modele']['titre'])->toBe('Autre titre');
    $this->actingAs($admin)->postJson('/api/modeles-om/apercu', ['contenu' => $contenu])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->postJson('/api/modeles-om/apercu', ['contenu' => ['numerotation' => 'SANS-NUMERO'] + $contenu])->assertStatus(422);
});

// ── Avenant et annulation ──

it('modifie les dates et le lieu par un avenant approuvé, avance engagée figée', function () {
    approuvee($this);
    $mission = Mission::sole();
    $om = OrdreMission::where('agent_id', $this->fiche->id)->sole();
    $om->forceFill(['avance_engagee' => $om->avance])->save();
    [$avance, $total, $code] = [$om->avance, $om->montant_total, $om->documentValide->code];

    // La retranscription directe est fermée aux ordres émis ici.
    $this->actingAs(User::factory()->gestionnaireOm()->create())->postJson("/api/ordres/{$om->id}/amender", ['nb_jours' => 9, 'motif' => 'Contournement du circuit'])->assertStatus(422);

    $a = $this->actingAs($this->moi)->postJson("/api/missions/{$mission->id}/avenant")->assertCreated()->assertJsonPath('data.type', 'AVENANT')->json('data');
    $this->postJson("/api/missions/{$mission->id}/avenant")->assertStatus(422);   // un seul à la fois
    $corps = array_intersect_key($a, array_flip(['objet', 'participants'])) + saisie($this, ['date_retour' => '2026-06-05', 'destination' => 'Parakou', 'etapes' => [['lieu' => 'Parakou', 'date_arrivee' => '2026-06-01', 'date_depart' => '2026-06-05']]]);
    $this->putJson("/api/demandes/{$a['id']}", ['objet' => 'Objet détourné'] + $corps)->assertOk()->assertJsonPath('data.objet', 'Suivi des chantiers');
    $this->postJson("/api/demandes/{$a['id']}/soumettre")->assertStatus(422)->assertJsonValidationErrors('motif');
    $this->putJson("/api/demandes/{$a['id']}", ['motif' => 'Chantier supplémentaire'] + $corps)->assertOk();
    $this->postJson("/api/demandes/{$a['id']}/soumettre")->assertOk();
    expect($mission->refresh()->destination)->toBe('Bohicon');   // rien ne bouge avant la dernière signature

    foreach ([$this->chef, $this->daf, $this->dg] as $qui) {
        decider($this, Demande::find($a['id']), $qui)->assertOk();
    }
    $om->refresh();
    expect($mission->refresh()->destination)->toBe('Parakou')
        ->and($mission->date_retour->toDateString())->toBe('2026-06-05')
        ->and($mission->etapes()->pluck('lieu')->all())->toBe(['Parakou'])
        ->and($om->nb_jours)->toBe(5)
        ->and($om->avance)->toBe($avance)
        ->and($om->reliquat)->toBe($om->montant_total - $avance)
        ->and($om->montant_total)->toBe(intdiv($total, 3) * 5)
        ->and($om->amendements()->sole())->toMatchArray(['destination_avant' => 'Bohicon', 'destination_apres' => 'Parakou', 'motif' => 'Chantier supplémentaire'])
        ->and($om->documents()->pluck('statut', 'version')->all())->toBe([2 => 'VALIDE', 1 => 'REMPLACE']);
    $this->getJson("/api/verifier/org-test/{$code}")->assertJsonPath('data.etat', 'REMPLACE');
});

it('annule une mission et révoque ses ordres, sauf si l’argent est engagé', function () {
    approuvee($this);
    $mission = Mission::sole();
    $code = DocumentEmis::first()->code;
    $this->actingAs($this->moi)->postJson("/api/missions/{$mission->id}/annuler", ['motif' => 'Reportée'])->assertForbidden();

    Versement::first()->update(['statut' => 'CONFIRME']);
    $this->actingAs($this->dg)->postJson("/api/missions/{$mission->id}/annuler", ['motif' => 'Reportée'])->assertStatus(422);
    Versement::query()->update(['statut' => 'EN_ATTENTE']);
    $this->postJson("/api/missions/{$mission->id}/annuler", ['motif' => 'Reportée'])->assertOk();

    expect(OrdreMission::pluck('statut')->unique()->all())->toBe(['ANNULE'])->and(Versement::pluck('statut')->unique()->all())->toBe(['ANNULE']);
    $this->getJson("/api/verifier/org-test/{$code}")->assertJsonPath('data.etat', 'REVOQUE');
    $this->actingAs($this->moi)->getJson("/api/carnet/{$mission->id}")->assertOk()->assertJsonPath('data.annulee', true)->assertJsonPath('data.ordre', null);
    $this->postJson("/api/missions/{$mission->id}/avenant")->assertStatus(422);
});

it('répond 404, et non 500, à un identifiant qui n’est pas un nombre', function () {
    $this->actingAs($this->moi);
    foreach (['demandes/NaN', 'carnet/abc', 'documents/1x/pdf', 'comptes-rendus/99999999999999999999999'] as $chemin) {
        $this->getJson("/api/{$chemin}")->assertNotFound();
    }
});

it('fait tenir un ordre simple sur une page', function () {
    $s = saisie($this);
    $s['participants'] = [$s['participants'][0]];
    $id = $this->actingAs($this->moi)->postJson('/api/demandes', $s)->assertCreated()->json('data.id');
    $this->postJson("/api/demandes/{$id}/soumettre")->assertOk();
    foreach ([$this->chef, $this->daf, $this->dg] as $qui) {
        $this->actingAs($qui)->postJson("/api/demandes/{$id}/decider", ['decision' => 'APPROUVEE'])->assertOk();
    }
    $doc = $this->actingAs($this->moi)->getJson("/api/demandes/{$id}")->json('data.mission.ordres.0.documents.0.id');
    $pdf = $this->get("/api/documents/{$doc}/pdf")->assertOk()->getContent();
    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf))->toBe(1);
});

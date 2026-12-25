<?php

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Depense;
use App\Models\Liquidation;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\Pointage;
use App\Models\QrCode;
use App\Models\Site;
use App\Models\User;
use App\Models\Versement;
use App\Models\VisaAccueil;
use App\Services\PresenceService;
use App\Support\Organisations\Contexte;
use Database\Seeders\BaremeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Lot 2 : du passage signalé au dossier clos.
 *
 * Critère de sortie : « un dossier complet est clos, y compris sans GPS ni réseau sur place ».
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-05-20 09:00:00');
    $this->seed(BaremeSeeder::class);
    $ficheChef = Agent::factory()->categorie('INDICE_SUP_800')->mtn()->create(['nom' => 'CHEF']);
    $this->fiche = Agent::factory()->categorie('INDICE_400_799')->mtn()->create(['nom' => 'MISSION', 'responsable_id' => $ficheChef->id]);
    $this->chauffeur = Agent::factory()->categorie('INDICE_INF_400')->mtn()->create(['nom' => 'VOLANT']);
    $this->moi = User::factory()->missionnaire()->create(['agent_id' => $this->fiche->id]);
    $this->chef = User::factory()->responsable()->create(['agent_id' => $ficheChef->id, 'name' => 'Chef Service']);
    $this->finance = User::factory()->agentFinancier()->create(['name' => 'Comptable']);
    $this->daf = User::factory()->daf()->create(['name' => 'Direction Financière']);
    $this->dg = User::factory()->dg()->create(['name' => 'Direction Générale']);
    $this->admin = User::factory()->superAdmin()->create();
    $this->site = Site::create(['code' => 'BOH', 'libelle' => 'Antenne de Bohicon', 'latitude' => 7.178, 'longitude' => 2.066, 'rayon' => 300]);
});

/** Mission approuvée par le vrai circuit, du 1er au 3 juin 2026. */
function missionApprouvee(object $t, array $x = []): Mission
{
    $id = $t->actingAs($t->moi)->postJson('/api/demandes', $x + [
        'objet' => 'Suivi des chantiers', 'destination' => 'Bohicon', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-06-01', 'date_retour' => '2026-06-03',
        'moyen_transport' => 'Véhicule de service', 'autres_frais' => 20000,
        'participants' => [
            ['agent_id' => $t->fiche->id, 'role' => 'PARTICIPANT', 'type_prise_en_charge' => 'JOURNEE_COMPLETE'],
            ['agent_id' => $t->chauffeur->id, 'role' => 'CAV', 'type_prise_en_charge' => 'JOURNEE_COMPLETE'],
        ],
        'etapes' => [['lieu' => 'Bohicon', 'site_id' => $t->site->id, 'date_arrivee' => '2026-06-01', 'date_depart' => '2026-06-03', 'contact_nom' => 'M. Accueil']],
    ])->assertCreated()->json('data.id');
    $t->postJson("/api/demandes/{$id}/soumettre")->assertOk();
    foreach ([$t->chef, $t->daf, $t->dg] as $qui) {
        $t->actingAs($qui)->postJson("/api/demandes/{$id}/decider", ['decision' => 'APPROUVEE'])->assertOk();
    }
    $t->travelTo('2026-06-01 10:00:00');

    return Mission::latest('id')->first();
}

function ordreDe(Mission $m, Agent $a): OrdreMission
{
    return OrdreMission::where('mission_id', $m->id)->where('agent_id', $a->id)->sole();
}

/** État de paiement mené à ses trois signatures. */
function signerEtat(object $t, Mission $m, string $tranche): void
{
    $etat = $t->actingAs($t->admin)->postJson("/api/missions/{$m->id}/etat/recapituler", ['tranche' => $tranche])->assertSuccessful()->json('data.id');
    $t->postJson("/api/etats/{$etat}/controler")->assertOk();
    $t->actingAs($t->daf)->postJson("/api/etats/{$etat}/viser")->assertOk();
    $t->actingAs($t->dg)->putJson("/api/etats/{$etat}/numero", ['numero' => "{$m->id}-{$tranche}"])->assertOk();
    $t->postJson("/api/etats/{$etat}/approuver")->assertOk();
}

function genererLot(object $t, Mission $m, string $tranche): LotPaiement
{
    $t->actingAs($t->finance)->postJson('/api/paiements/lots/generer', ['mission_id' => $m->id, 'tranche' => $tranche, 'operateur' => 'MTN'])->assertSuccessful();

    return LotPaiement::where('mission_id', $m->id)->where('tranche', $tranche)->latest('id')->first();
}

function payer(object $t, Mission $m, string $tranche): void
{
    $lot = genererLot($t, $m, $tranche);
    $t->postJson("/api/paiements/lots/{$lot->id}/confirmer")->assertOk();
}

function validerRapport(object $t, Mission $m, string $retour = '2026-06-03'): void
{
    $t->travelTo('2026-06-05 09:00:00');
    $t->actingAs($t->moi)->putJson("/api/carnet/{$m->id}/rapport", ['depart_reel' => '2026-06-01', 'retour_reel' => $retour, 'activites' => 'Visites', 'resultats' => 'Conformes'])->assertOk();
    $t->postJson("/api/carnet/{$m->id}/rapport/soumettre")->assertOk();
    $t->actingAs($t->chef)->postJson("/api/comptes-rendus/{$m->rapport()->value('id')}/decider", ['decision' => 'VALIDE'])->assertOk();
}

function depenser(object $t, Mission $m, int $montant, string $contenu = 'recu'): int
{
    return $t->actingAs($t->moi)->post("/api/carnet/{$m->id}/depenses", [
        'nature' => 'CARBURANT', 'libelle' => 'Plein du véhicule', 'date_depense' => '2026-06-01', 'montant' => $montant,
        'fichier' => UploadedFile::fake()->createWithContent('recu.pdf', '%PDF-1.4 '.$contenu),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
}

function csv(string $contenu): UploadedFile
{
    return UploadedFile::fake()->createWithContent('releve.csv', $contenu);
}

// ── Critère de sortie ──

it('clôt un dossier complet sans GPS ni réseau sur place', function () {
    $m = missionApprouvee($this);
    [$a, $b] = [ordreDe($m, $this->fiche), ordreDe($m, $this->chauffeur)];
    signerEtat($this, $m, 'AVANCE');
    payer($this, $m, 'AVANCE');
    $avance = (int) $a->refresh()->avance_engagee;
    $indemnites = (int) $a->montant_total;

    // Attestation emportée sur papier, signée là où rien ne passe, puis jointe au retour.
    expect($this->actingAs($this->moi)->get("/api/carnet/{$m->id}/attestation-vierge")->assertOk()->getContent())->toStartWith('%PDF-');
    $this->travelTo('2026-06-04 08:00:00');
    $p = $this->postJson("/api/carnet/{$m->id}/passages", ['sens' => 'ARRIVEE', 'date' => '2026-06-01'])->assertCreated()
        ->assertJsonPath('data.resultat', 'JUSTIFICATIF_REQUIS')->assertJsonPath('data.date', '2026-06-01')->json('data.id');
    $this->post("/api/carnet/{$m->id}/passages/{$p}/piece", ['fichier' => UploadedFile::fake()->createWithContent('tampon.pdf', '%PDF-1.4 tampon')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.resultat', 'A_VERIFIER');
    $this->actingAs($this->chef)->postJson("/api/presences/{$p}/decider", ['confirme' => true, 'motif' => 'Tampon lisible de l’antenne'])->assertOk()->assertJsonPath('data.resultat', 'CORROBORE');
    // Le chauffeur n'a pas de compte : un responsable répond de sa présence.
    $this->postJson("/api/presences/ordres/{$b->id}/valider", ['sens' => 'ARRIVEE', 'date' => '2026-06-01', 'motif' => 'A conduit la mission, même tampon'])->assertCreated();
    foreach ([$a, $b] as $o) {
        $this->postJson("/api/presences/ordres/{$o->id}/attestation")->assertCreated()->assertJsonPath('data.statut', 'SOUMISE');
    }
    expect(Pointage::whereNotNull('latitude')->count())->toBe(0);

    // Constater l'arrivée ne paie rien : preuve, travail et compte se décident encore.
    expect(Versement::where('type', 'RELIQUAT')->pluck('statut')->unique()->all())->toBe(['EN_ATTENTE']);
    foreach (OmPreuve::all() as $preuve) {
        $this->actingAs($this->finance)->postJson("/api/preuves/{$preuve->id}/accepter")->assertOk();
    }
    $this->actingAs($this->finance)->postJson("/api/liquidations/ordres/{$a->id}")->assertStatus(422)->assertJsonPath('errors.liquidation.0', 'Le rapport de mission n’est pas encore validé.');

    $d = depenser($this, $m, 15000);
    validerRapport($this, $m);
    $this->actingAs($this->finance)->postJson("/api/liquidations/ordres/{$a->id}")->assertStatus(422);   // dépense à décider
    $this->postJson("/api/depenses/{$d}/verifier", ['accepte' => true, 'montant_retenu' => 12000, 'motif' => 'Un litre illisible'])->assertOk()->assertJsonPath('data.statut', 'ACCEPTEE');

    foreach ([$a, $b] as $o) {
        $l = $this->actingAs($this->finance)->postJson("/api/liquidations/ordres/{$o->id}")->assertCreated()->json('data.id');
        $this->actingAs($this->daf)->postJson("/api/liquidations/{$l}/decider", ['valide' => true])->assertOk()->assertJsonPath('data.intacte', true);
    }
    $a->refresh();
    expect($a->only(['montant_total', 'frais_retenus', 'avance', 'reliquat']))->toBe(['montant_total' => $indemnites + 12000, 'frais_retenus' => 12000, 'avance' => $avance, 'reliquat' => $indemnites + 12000 - $avance])
        ->and((int) $a->versements()->where('type', 'RELIQUAT')->value('montant'))->toBe($a->reliquat);

    $this->actingAs($this->daf)->getJson("/api/dossiers/{$m->id}")->assertOk()->assertJsonCount(2, 'data.restes');   // deux règlements
    $this->postJson("/api/dossiers/{$m->id}/clore")->assertStatus(422)->assertJsonValidationErrors('cloture');
    signerEtat($this, $m, 'RELIQUAT');
    payer($this, $m, 'RELIQUAT');

    $dossier = $this->actingAs($this->daf)->postJson("/api/dossiers/{$m->id}/clore")->assertOk()->assertJsonPath('data.cloture.intacte', true)->assertJsonPath('data.restes', [])->json('data');
    $total = (int) OrdreMission::where('mission_id', $m->id)->sum('montant_total');
    expect($dossier['synthese'])->toMatchArray(['frais' => 12000, 'regle' => $total, 'indemnites' => $total - 12000, 'jours_prevus' => 3, 'jours_realises' => 3])
        ->and($this->get("/api/dossiers/{$m->id}/pdf")->assertOk()->getContent())->toStartWith('%PDF-')
        ->and(AuditLog::pluck('action')->all())->toContain('RECORD_PASSAGE', 'CONFIRM_PASSAGE', 'CHECK_DEPENSE', 'VALIDATE_LIQUIDATION', 'CLOSE_DOSSIER');

    // Clos, il ne reçoit plus rien, ni par l'API, ni en base.
    $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/passages", ['sens' => 'DEPART', 'date' => '2026-06-03'])->assertStatus(422)->assertJsonValidationErrors('mission');
    $this->actingAs($this->daf)->postJson('/api/liquidations/'.Liquidation::first()->id.'/annuler', ['motif' => 'Trop tard pour cela'])->assertStatus(422);
    $this->actingAs($this->chef)->getJson("/api/dossiers/{$m->id}")->assertForbidden();
    expect(fn () => DB::transaction(fn () => DB::table('missions')->where('id', $m->id)->update(['objet' => 'autre'])))->toThrow(QueryException::class, 'clos');
});

// ── Présence ──

it('traite une position comme un indice, et seulement si l’organisation l’a activée', function () {
    $m = missionApprouvee($this);
    $pointer = fn (array $x) => $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/passages", $x + ['sens' => 'ARRIVEE']);
    $ici = ['latitude' => 7.1785, 'longitude' => 2.0665, 'precision' => 20];

    // Coupée par défaut : la position envoyée malgré tout n'est même pas enregistrée.
    $pointer($ici)->assertCreated()->assertJsonPath('data.methode', 'DECLARATION');
    expect(Pointage::sole()->latitude)->toBeNull();

    reglages(['presencePosition' => true]);
    $pointer(['precision' => 900] + $ici)->assertJsonPath('data.resultat', 'A_VERIFIER');            // trop imprécise
    $pointer(['latitude' => 6.36] + $ici)->assertJsonPath('data.resultat', 'A_VERIFIER');            // ailleurs
    $pointer(['date' => '2026-05-31'] + $ici)->assertJsonPath('data.methode', 'DECLARATION');        // après coup, elle ne dit rien
    $r = $pointer($ici)->assertJsonPath('data.resultat', 'CORROBORE')->assertJsonPath('data.explication', 'Position à 78 m du lieu prévu (± 20 m).');
    expect($r->getContent())->not->toContain('7.1785');
    $pointer($ici)->assertStatus(422)->assertJsonValidationErrors('sens');                         // déjà constaté
    $pointer(['date' => '2026-06-02'])->assertStatus(422)->assertJsonValidationErrors('date');      // à venir

    // Coordonnées : ni au carnet, ni au journal ; réservées à qui constate, puis effacées.
    expect($this->getJson("/api/carnet/{$m->id}")->assertOk()->assertJsonCount(5, 'data.passages')->getContent())->not->toContain('latitude')->not->toContain('7.1785')
        ->and(AuditLog::where('action', 'RECORD_PASSAGE')->get()->toJson())->not->toContain('7.1785')
        ->and($this->actingAs($this->chef)->getJson('/api/presences?resultat=CORROBORE')->json('data.0.position.latitude'))->toBe(7.1785);
    $this->travel(91)->days();
    $this->artisan('presence:effacer-positions')->assertSuccessful();
    expect(Pointage::whereNotNull('latitude')->count())->toBe(0)->and(Pointage::where('resultat', 'CORROBORE')->sole()->distance_m)->toBe(78);
});

it('accepte un code affiché sur place, le jour même et pour ce lieu seulement', function () {
    $m = missionApprouvee($this);
    $ailleurs = Site::create(['code' => 'PAR', 'libelle' => 'Parakou']);
    $creer = fn (int $site) => $this->actingAs($this->chef)->postJson('/api/presences/qr', ['site_id' => $site, 'heures' => 2])->assertCreated()->json('data');
    $bon = $creer($this->site->id);
    $faux = $creer($ailleurs->id);
    $pointer = fn (string $code, array $x = []) => $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/passages", $x + ['sens' => 'ARRIVEE', 'code' => $code]);

    $pointer($faux['code'])->assertStatus(422)->assertJsonValidationErrors('code');
    $pointer($bon['code'], ['date' => '2026-05-31'])->assertStatus(422);
    $pointer(strtolower(chunk_split($bon['code'], 5, ' ')))->assertCreated()->assertJsonPath('data.resultat', 'CORROBORE')->assertJsonPath('data.methode', 'QR');
    $this->travel(3)->hours();
    $pointer($bon['code'], ['sens' => 'DEPART'])->assertStatus(422)->assertJsonPath('errors.code.0', 'Ce code a expiré : demandez-en un nouveau sur place.');
    $this->actingAs($this->chef)->deleteJson("/api/presences/qr/{$faux['id']}")->assertOk();
    expect(QrCode::find($faux['id'])->revoque_le)->not->toBeNull();
});

it('laisse l’hôte attester une arrivée puis un départ, sans rien voir d’autre', function () {
    $m = missionApprouvee($this);
    $code = DB::table('organisations')->where('id', Contexte::id())->value('code');
    $lien = $this->actingAs($this->chef)->postJson("/api/presences/missions/{$m->id}/visas", ['contact_nom' => 'Mme Hôte'])->assertCreated()->json('data.lien');
    $jeton = explode('#', $lien)[1];
    expect($lien)->toContain("/accueil/{$code}#")->and(VisaAccueil::sole()->jeton_hash)->not->toContain($jeton);
    $public = fn (string $r, array $x = [], ?string $j = null) => $this->postJson("/api/accueil/{$r}", $x + ['organisation' => $code, 'jeton' => $j ?? $jeton]);

    auth()->forgetGuards();
    $vue = $public('lire')->assertOk()->assertJsonPath('data.contact', 'Mme Hôte')->assertJsonCount(2, 'data.personnes');
    foreach (['montant', 'avance', 'reliquat', 'indemnit', 'telephone', 'matricule'] as $interdit) {
        expect($vue->getContent())->not->toContain($interdit);
    }
    $public('lire', [], 'inconnu')->assertNotFound();
    $public('attestation')->assertNotFound();
    $a = ordreDe($m, $this->fiche);
    $signature = ['nom' => 'Mme Hôte', 'fonction' => 'Cheffe d’antenne', 'ordres' => [$a->id], 'arrivee' => '2026-06-01', 'certification' => true];
    $public('signer', ['ordres' => []] + $signature)->assertStatus(422);
    $public('signer', ['ordres' => [999999]] + $signature)->assertStatus(422);
    $public('signer', ['certification' => false] + $signature)->assertStatus(422);
    $public('signer', $signature)->assertOk()->assertJsonPath('data.signature.depart', null);
    $public('signer', $signature)->assertStatus(422);
    $this->travelTo('2026-06-03 17:00:00');
    $public('signer', ['depart' => '2026-06-03', 'observation' => 'RAS', 'certification' => true])->assertOk()->assertJsonPath('data.signature.depart', '2026-06-03');
    expect($public('attestation')->assertOk()->getContent())->toStartWith('%PDF-')
        ->and(Pointage::orderBy('id')->get(['ordre_mission_id', 'sens', 'resultat'])->toArray())->toBe([
            ['ordre_mission_id' => $a->id, 'sens' => 'ARRIVEE', 'resultat' => 'CORROBORE'], ['ordre_mission_id' => $a->id, 'sens' => 'DEPART', 'resultat' => 'CORROBORE'],
        ])
        ->and($this->actingAs($this->chef)->getJson("/api/presences/missions/{$m->id}")->json('data.visas.0'))->toMatchArray(['etat' => 'SIGNE', 'intact' => true])
        ->and(fn () => DB::transaction(fn () => DB::table('visas_accueil')->update(['signataire_nom' => 'autre'])))->toThrow(QueryException::class, 'signé');

    $this->deleteJson('/api/presences/visas/'.VisaAccueil::sole()->id)->assertOk();
    auth()->forgetGuards();
    $public('lire')->assertNotFound();
});

it('laisse à vérifier un visa dont la personne en mission a remis le lien', function () {
    $m = missionApprouvee($this);
    // Elle ne choisit pas l'hôte : seul le contact approuvé avec la demande.
    $lien = $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/visas", ['contact_nom' => 'Mon cousin'])->assertCreated()->assertJsonPath('data.contact', 'M. Accueil')->json('data.lien');
    $visa = app(PresenceService::class)->visaParJeton(explode('#', $lien)[1]);
    app(PresenceService::class)->signerVisa($visa, ['ordres' => [ordreDe($m, $this->fiche)->id], 'nom' => 'M. Accueil', 'fonction' => 'Gardien', 'arrivee' => '2026-06-01']);
    expect(Pointage::sole()->resultat)->toBe('A_VERIFIER');
});

it('retire de la file un signalement déjà constaté autrement', function () {
    $m = missionApprouvee($this);
    $file = fn () => $this->actingAs($this->chef)->getJson('/api/presences')->assertOk()->json('data');
    $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/passages", ['sens' => 'ARRIVEE'])->assertCreated();
    expect($file())->toHaveCount(1);
    // Constater le chauffeur ne dit rien de cette personne ; la constater, si.
    foreach ([[$this->chauffeur, 1], [$this->fiche, 0]] as [$agent, $restants]) {
        $this->postJson('/api/presences/ordres/'.ordreDe($m, $agent)->id.'/valider', ['sens' => 'ARRIVEE', 'date' => '2026-06-01', 'motif' => 'Vu sur place'])->assertCreated();
        expect($file())->toHaveCount($restants);
    }
});

it('refuse qu’une personne constate sa propre présence, et lui laisse contester', function () {
    $m = missionApprouvee($this);
    // Le DAF part aussi : il constate les présences des autres missions, pas de la sienne.
    $this->daf->forceFill(['agent_id' => $this->chauffeur->id])->save();
    $p = $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/passages", ['sens' => 'ARRIVEE'])->assertCreated()->json('data.id');
    $this->postJson("/api/presences/{$p}/decider", ['confirme' => true, 'motif' => 'Je confirme'])->assertForbidden();
    $this->actingAs($this->daf->fresh())->postJson("/api/presences/{$p}/decider", ['confirme' => true, 'motif' => 'Je confirme'])->assertStatus(422)->assertJsonValidationErrors('responsable');
    $this->postJson('/api/presences/ordres/'.ordreDe($m, $this->chauffeur)->id.'/valider', ['sens' => 'ARRIVEE', 'date' => '2026-06-01', 'motif' => 'Pour moi-même'])->assertStatus(422);

    $this->actingAs($this->chef)->postJson("/api/presences/{$p}/decider", ['confirme' => false, 'motif' => 'Vu au bureau ce jour-là'])->assertOk()->assertJsonPath('data.resultat', 'ECARTE');
    $this->postJson('/api/presences/ordres/'.ordreDe($m, $this->fiche)->id.'/attestation')->assertStatus(422);
    $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/passages/{$p}/contester", ['motif' => 'J’étais parti à 6 h'])->assertOk()->assertJsonPath('data.resultat', 'A_VERIFIER');
    expect(fn () => DB::transaction(fn () => DB::table('pointages')->update(['date_passage' => '2026-06-02'])))->toThrow(QueryException::class, 'ne se réécrit pas');
});

// ── Dépenses et liquidation ──

it('fait autoriser un dépassement de budget par une autre personne', function () {
    $m = missionApprouvee($this);   // 20 000 F de frais approuvés
    $d1 = depenser($this, $m, 15000, 'un');
    $this->post("/api/carnet/{$m->id}/depenses", ['nature' => 'AUTRE', 'libelle' => 'Même reçu', 'date_depense' => '2026-06-01', 'montant' => 10, 'fichier' => UploadedFile::fake()->createWithContent('b.pdf', '%PDF-1.4 un')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('errors.fichier.0', 'Cette pièce justifie déjà une autre dépense.');
    $this->postJson("/api/carnet/{$m->id}/depenses", ['nature' => 'AUTRE', 'libelle' => 'Bac', 'date_depense' => '2026-06-01', 'montant' => 500])->assertStatus(422)->assertJsonValidationErrors('fichier');
    $d2 = depenser($this, $m, 9000, 'deux');
    $this->postJson("/api/depenses/{$d1}/verifier", ['accepte' => true])->assertForbidden();

    $verifier = fn (int $d, array $x = []) => $this->actingAs($this->finance)->postJson("/api/depenses/{$d}/verifier", $x + ['accepte' => true]);
    $verifier($d1, ['montant_retenu' => 16000])->assertStatus(422);
    $verifier($d1, ['montant_retenu' => 100])->assertStatus(422)->assertJsonValidationErrors('motif');
    $verifier($d1)->assertOk()->assertJsonPath('data.statut', 'ACCEPTEE');
    $verifier($d2)->assertOk()->assertJsonPath('data.statut', 'A_AUTORISER');
    $this->postJson("/api/depenses/{$d2}/autoriser", ['accorde' => true, 'motif' => 'Piste coupée'])->assertForbidden();
    $this->actingAs($this->daf)->postJson("/api/depenses/{$d2}/autoriser", ['accorde' => true, 'motif' => 'Piste coupée, détour'])->assertOk()->assertJsonPath('data.statut', 'ACCEPTEE');
    // Un administrateur a tous les droits, pas celui de se contrôler lui-même.
    $d3 = depenser($this, $m, 1000, 'trois');
    $this->actingAs($this->admin)->postJson("/api/depenses/{$d3}/verifier", ['accepte' => true])->assertJsonPath('data.statut', 'A_AUTORISER');
    $this->postJson("/api/depenses/{$d3}/autoriser", ['accorde' => true, 'motif' => 'Moi-même'])->assertStatus(422)->assertJsonValidationErrors('valideur');

    // Décidée, elle reste ; à examiner, elle se retire.
    $d4 = depenser($this, $m, 700, 'quatre');
    $this->deleteJson("/api/carnet/{$m->id}/depenses/{$d1}")->assertStatus(422);
    $this->deleteJson("/api/carnet/{$m->id}/depenses/{$d4}")->assertOk();
    expect(Depense::count())->toBe(3)->and(count(Storage::disk('local')->allFiles('depenses')))->toBe(3);
});

it('sépare préparation et validation, et ne valide que ce qui a été préparé', function () {
    $m = missionApprouvee($this);
    $a = ordreDe($m, $this->fiche);
    signerEtat($this, $m, 'AVANCE');
    validerRapport($this, $m, '2026-06-02');
    $preparer = fn (array $x = []) => $this->actingAs($this->finance)->postJson("/api/liquidations/ordres/{$a->id}", $x);
    $preparer()->assertStatus(422)->assertJsonPath('errors.liquidation.0', 'L’avance n’est pas encore réglée : validez l’état des avances et confirmez son paiement.');
    payer($this, $m, 'AVANCE');
    // Rentré un jour plus tôt : le jour en moins n'est pas dû ; l'ordre n'autorise pas davantage.
    $this->getJson("/api/liquidations/ordres/{$a->id}")->assertOk()->assertJsonPath('data.compte.jours_proposes', 2)->assertJsonPath('data.compte.jours_prevus', 3);
    $preparer(['jours_retenus' => 4, 'observation' => 'plus'])->assertStatus(422)->assertJsonValidationErrors('jours_retenus');
    $preparer(['jours_retenus' => 3])->assertStatus(422)->assertJsonValidationErrors('observation');
    $l = $preparer(['jours_retenus' => 3, 'observation' => 'Retour de nuit'])->assertCreated()->json('data.id');
    $preparer(['observation' => 'encore'])->assertStatus(422);
    $this->actingAs($this->moi)->postJson("/api/carnet/{$m->id}/depenses", ['nature' => 'AUTRE', 'libelle' => 'Tard', 'date_depense' => '2026-06-01', 'montant' => 5, 'sans_justificatif' => 'Reçu perdu'])->assertStatus(422);
    $decider = fn (User $qui, int $id, array $x) => $this->actingAs($qui)->postJson("/api/liquidations/{$id}/decider", $x);
    $decider($this->finance, $l, ['valide' => true])->assertForbidden();
    $decider($this->daf, $l, ['valide' => false])->assertStatus(422)->assertJsonValidationErrors('commentaire');

    $decider($this->daf, $l, ['valide' => false, 'commentaire' => 'Deux jours seulement'])->assertOk()->assertJsonPath('data.statut', 'RENVOYEE');

    // Le barème change : l'ordre signé garde ses taux.
    $avant = $a->refresh()->only(['montant_total', 'nb_jours', 'lignes_per_diem']);
    DB::table('baremes')->update(['taux_journalier' => 1]);
    $l = $this->actingAs($this->admin)->postJson("/api/liquidations/ordres/{$a->id}")->assertCreated()->json('data.id');
    $decider($this->admin, $l, ['valide' => true])->assertStatus(422)->assertJsonValidationErrors('valideur');
    $decider($this->daf, $l, ['valide' => true])->assertOk()->assertJsonPath('data.jours_retenus', 2);
    $du = (int) round($avant['montant_total'] * 2 / 3);
    expect($a->refresh()->only(['montant_total', 'nb_jours', 'reliquat']))->toBe(['montant_total' => $du, 'nb_jours' => 2, 'reliquat' => $du - $a->avance_engagee])
        ->and($a->reliquat)->toBeLessThan(0)   // l'avance dépasse le dû : trop-perçu
        ->and($a->versements()->where('type', 'RELIQUAT')->value('statut'))->toBe('A_RECOUVRER')
        ->and(fn () => DB::transaction(fn () => DB::table('liquidations')->where('id', $l)->update(['solde' => 1])))->toThrow(QueryException::class, 'décidée');

    // L'état des reliquats attend que chaque ordre soit liquidé et prouvé.
    $this->actingAs($this->admin)->postJson("/api/missions/{$m->id}/etat/recapituler", ['tranche' => 'RELIQUAT'])->assertStatus(422)->assertJsonValidationErrors('etat');
    $this->actingAs($this->dg)->postJson("/api/liquidations/{$l}/annuler", ['motif' => 'Pièce retrouvée'])->assertOk()->assertJsonPath('data.statut', 'ANNULEE');
    expect($a->refresh()->only(['montant_total', 'nb_jours', 'lignes_per_diem']))->toEqual($avant)->and($a->versements()->where('type', 'RELIQUAT')->value('statut'))->toBe('EN_ATTENTE');
});

// ── Rapprochement ──

it('propose à partir du relevé, et n’applique que ce qu’une personne confirme', function () {
    $m = missionApprouvee($this);
    signerEtat($this, $m, 'AVANCE');
    $lot = genererLot($this, $m, 'AVANCE');
    [$va, $vb] = [$this->fiche, $this->chauffeur];
    [$v1, $v2] = array_map(fn ($f) => Versement::where('lot_id', $lot->id)->whereHas('ordreMission', fn ($q) => $q->where('agent_id', $f->id))->sole(), [$va, $vb]);
    $envoyer = function (string $c, array $x = []) use (&$lot) {
        return $this->actingAs($this->finance)->post("/api/paiements/lots/{$lot->id}/releve", $x + ['fichier' => csv($c)], ['Accept' => 'application/json']);
    };

    // Intitulés inconnus : la personne désigne les colonnes.
    $envoyer("A;B;C\n229{$v1->telephone};{$v1->montant};Successful\n")->assertOk()->assertJsonPath('data.colonnes_a_designer', true)->assertJsonPath('data.entetes', ['A', 'B', 'C']);
    $envoyer("A;B;C\n229{$v1->telephone};{$v1->montant};Successful\n", ['colonnes' => ['telephone' => 0, 'montant' => 1, 'statut' => 2]])->assertOk()->assertJsonPath('data.versements.0.proposition', 'PAYE');

    $r = $envoyer("Transaction ID,Receiver MSISDN,Amount,Status\nTX1,229{$v1->telephone},\"".number_format($v1->montant, 2, '.', ',')."\",Successful\nTX2,229{$v2->telephone},{$v2->montant},Unsuccessful\nTX3,22901999999999,5,Successful\n,TOTAL,99,\n")
        ->assertOk()->assertJsonCount(1, 'data.inconnues')->json('data');
    expect(collect($r['versements'])->pluck('proposition', 'versement_id')->all())->toBe([$v1->id => 'PAYE', $v2->id => 'ECHEC'])
        ->and(Versement::where('lot_id', $lot->id)->pluck('statut')->unique()->all())->toBe(['GENERE']);   // rien n'est encore payé

    $appliquer = fn (array $d, array $x = []) => $this->postJson("/api/paiements/lots/{$lot->id}/rapprocher", $x + ['releve_id' => $r['releve']['id'], 'decisions' => $d]);
    $appliquer([['versement_id' => $v1->id, 'paye' => true]])->assertStatus(422)->assertJsonValidationErrors('decisions');
    $appliquer([['versement_id' => $v1->id, 'paye' => true], ['versement_id' => $v2->id, 'paye' => true]])->assertStatus(422)->assertJsonValidationErrors('motif');
    $appliquer([['versement_id' => $v1->id, 'paye' => true], ['versement_id' => $v2->id, 'paye' => false]])->assertOk()->assertJsonPath('data.lot.statut', 'CONFIRME');
    expect($v1->refresh()->only(['statut', 'reference_operateur']))->toBe(['statut' => 'CONFIRME', 'reference_operateur' => 'TX1'])
        ->and($v2->refresh()->only(['statut', 'lot_id']))->toBe(['statut' => 'EN_ATTENTE', 'lot_id' => null]);
    $this->travel(2)->minutes();
    $appliquer([['versement_id' => $v1->id, 'paye' => true]])->assertStatus(422);

    // L'échec repart dans un lot complémentaire ; une transaction déjà employée ne le règle pas.
    $lot = genererLot($this, $m, 'AVANCE');
    expect($lot->sequence)->toBe(2)->and($v2->refresh()->lot_id)->toBe($lot->id);
    $envoyer("Reference;Telephone;Montant;Statut\nTX1;{$v2->telephone};{$v2->montant};Succès\n")->assertOk()->assertJsonPath('data.versements.0.proposition', 'A_DECIDER');
    $envoyer("Reference;Telephone;Montant;Statut\nTX9;{$v2->telephone};1;Succès\n")->assertJsonPath('data.versements.0.proposition', 'A_DECIDER');
    $envoyer("Reference;Telephone;Montant;Statut\nTX9;".substr($v2->telephone, -8).";{$v2->montant};Succès\n")->assertJsonPath('data.versements.0.proposition', 'PAYE');
});

it('montre au responsable les missions dont l’arrivée manque, même sans aucun signalement', function () {
    $m = missionApprouvee($this);
    $lire = fn (string $q = '') => $this->actingAs($this->chef)->getJson("/api/presences/missions{$q}")->assertOk()->json('data');

    expect($lire('?manque=1'))->toHaveCount(1)->and($lire()[0])->toMatchArray(['id' => $m->id, 'ordres' => 2, 'sans_arrivee' => 2])
        ->and($lire('?search=bohicon'))->toHaveCount(1)->and($lire('?search=100%25'))->toBe([])
        ->and($this->getJson('/api/presences')->json('data'))->toBe([]);

    foreach ([$this->fiche, $this->chauffeur] as $a) {
        $this->postJson('/api/presences/ordres/'.ordreDe($m, $a)->id.'/valider', ['sens' => 'ARRIVEE', 'date' => '2026-06-01', 'motif' => 'Appel du chef d’antenne'])->assertCreated();
    }
    expect($lire('?manque=1'))->toBe([])->and($lire()[0]['sans_arrivee'])->toBe(0);

    $this->travelTo('2026-05-31 08:00:00');
    expect($lire())->toBe([]);
    $this->actingAs($this->finance)->getJson('/api/presences/missions')->assertForbidden();
});

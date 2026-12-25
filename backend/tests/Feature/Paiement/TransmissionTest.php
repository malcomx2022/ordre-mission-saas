<?php

use App\Jobs\ExecuterInstructionJob;
use App\Jobs\SuivreInstructionJob;
use App\Models\Agent;
use App\Models\ConnexionPaiement;
use App\Models\EvenementPaiement;
use App\Models\InstructionPaiement;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Versement;
use App\Services\Paiement\Prestataires\SignatureHorodatee;
use App\Services\TransmissionService;
use App\Support\Organisations\Contexte;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FedaPayFictif;

/*
 * Critère de sortie du lot 3 : « un appel répété ou un délai dépassé ne paie jamais deux fois ».
 */

beforeEach(function () {
    Storage::fake('local');
    $this->finance = User::factory()->agentFinancier()->create(['name' => 'Agent Un']);
    $this->finance2 = User::factory()->agentFinancier()->create(['name' => 'Agent Deux']);
    $this->admin = User::factory()->superAdmin()->create();
    $this->mission = Mission::factory()->create();
    $this->feda = FedaPayFictif::installer();
    $this->connexion = ConnexionPaiement::create([
        'prestataire' => 'FEDAPAY', 'environnement' => 'TEST', 'cle_api' => 'sk_sandbox_bonne', 'secret_webhook' => 'wh_secret', 'operateurs' => ['MTN', 'MOOV'], 'actif' => true,
    ])->refresh();
    $this->suivi = app(TransmissionService::class);
});

/** Lot généré de n versements de 1 000, 2 000… aux numéros 0190000001, 0190000002… */
function lotGenere(object $t, int $n = 1, string $prefixe = '019000000'): LotPaiement
{
    for ($k = 1; $k <= $n; $k++) {
        $agent = Agent::factory()->mtn()->create(['telephone' => $prefixe.$k]);
        $om = OrdreMission::factory()->create(['mission_id' => $t->mission->id, 'agent_id' => $agent->id, 'statut' => 'VALIDE', 'montant_total' => 3000 * $k, 'avance' => 1000 * $k, 'reliquat' => 2000 * $k]);
        Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => 'AVANCE', 'montant' => 1000 * $k, 'operateur' => 'MTN', 'telephone' => $agent->telephone]);
    }

    return regenerer($t);
}

function regenerer(object $t): LotPaiement
{
    $t->actingAs($t->finance)->postJson('/api/paiements/lots/generer', ['mission_id' => $t->mission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN'])->assertSuccessful();

    return LotPaiement::latest('id')->first();
}

function transmettre(object $t, LotPaiement $lot): InstructionPaiement
{
    $t->actingAs($t->finance2)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertOk();

    return InstructionPaiement::where('lot_id', $lot->id)->latest('id')->first();
}

function notifier(object $t, string $corps, string $signature, string $organisation = 'org-test', string $prestataire = 'fedapay')
{
    return $t->call('POST', "/api/webhooks/paiements/{$organisation}/{$prestataire}", server: ['HTTP_X_FEDAPAY_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $corps);
}

// ── Critère de sortie ──

it('paie chaque versement une fois et clôt le lot avec la référence du prestataire', function () {
    $lot = lotGenere($this, 2);
    $r = $this->actingAs($this->finance2)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertOk();

    expect($r->json('data.instructions'))->toHaveCount(2)
        ->and($lot->refresh()->statut)->toBe('CONFIRME')
        ->and($lot->transmis_par_nom)->toBe('Agent Deux')
        ->and(Versement::pluck('statut')->unique()->all())->toBe(['CONFIRME'])
        ->and(Versement::pluck('reference_operateur')->sort()->values()->all())->toBe(['FEDAPAY-FP1', 'FEDAPAY-FP2'])
        ->and(array_column($this->feda->sorties, 'montant'))->toEqualCanonicalizing([1000, 2000])
        ->and($this->feda->depots[1]['telephone'])->toBe('+2290190000001')
        ->and($this->feda->depots[1]['mode'])->toBe('momo_test');   // seul mode du bac à sable
});

it('emploie le mode de l’opérateur en réel', function () {
    $this->connexion->update(['environnement' => 'REEL', 'cle_api' => 'sk_live_x']);
    Http::swap(new HttpFactory);
    Http::fake([
        '*/merchant/*' => Http::response([], 404),
        '*/v1/payouts/start' => Http::response([['id' => 7, 'status' => 'sent', 'amount' => 1000, 'reference' => 'R7']]),
        '*/v1/payouts' => Http::response(['id' => 7, 'status' => 'pending', 'amount' => 1000], 201),
    ]);
    expect(transmettre($this, lotGenere($this))->statut)->toBe('REUSSIE');   // réponses sans enveloppe
    Http::assertSent(fn ($r) => $r->url() === 'https://api.fedapay.com/v1/payouts' && $r['mode'] === 'mtn_open');
});

it('ne paie pas deux fois quand l’appel est répété', function () {
    Queue::fake();
    $lot = lotGenere($this);
    transmettre($this, $lot);
    $this->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertOk()->assertJsonPath('message', 'Ce lot est déjà transmis : rien n’a été envoyé de nouveau.');
    Queue::assertPushed(ExecuterInstructionJob::class, 1);

    // La même tâche rejouée par la file, trois fois.
    $id = InstructionPaiement::sole()->id;
    foreach (range(1, 3) as $_) {
        (new ExecuterInstructionJob($id))->handle($this->suivi);
        (new SuivreInstructionJob($id))->handle($this->suivi);
    }
    $this->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertUnprocessable();
    expect($this->feda->total('0190000001'))->toBe(1000)->and($lot->refresh()->statut)->toBe('CONFIRME');
});

it('ne paie pas deux fois quand la réponse à l’ordre se perd', function () {
    $this->feda->pannes = ['envoyer' => ['apres'], 'lire' => ['404', 'avant', '503']];
    $lot = lotGenere($this);
    $i = transmettre($this, $lot);
    // Payé chez le prestataire, inconnu ici : ni payé, ni échoué.
    expect($i->statut)->toBe('INCERTAINE')->and(Versement::sole()->statut)->toBe('GENERE')->and($lot->refresh()->statut)->toBe('TRANSMIS');

    // Rien d'autre ne peut payer ce versement pendant ce temps.
    $this->actingAs($this->finance)->postJson("/api/paiements/lots/{$lot->id}/confirmer")->assertUnprocessable();
    $this->postJson("/api/paiements/lots/{$lot->id}/erreur")->assertUnprocessable();
    $this->postJson('/api/paiements/lots/generer', ['mission_id' => $this->mission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN'])->assertUnprocessable();
    $this->post("/api/paiements/lots/{$lot->id}/releve", [], ['Accept' => 'application/json'])->assertUnprocessable();

    foreach ([2, 5, 10] as $minutes) {
        $this->travel($minutes)->minutes();
        $this->artisan('paiements:suivre')->assertSuccessful();
    }
    expect($i->refresh()->statut)->toBe('REUSSIE')->and($lot->refresh()->statut)->toBe('CONFIRME')
        ->and(collect($this->feda->appels)->filter(fn ($a) => $a === 'PUT /v1/payouts/start'))->toHaveCount(1)
        ->and($this->feda->total('0190000001'))->toBe(1000);
});

it('reprend une création dont la réponse s’est perdue sans créer un second dépôt', function () {
    $this->feda->pannes = ['creer' => ['apres']];
    $lot = lotGenere($this);
    $i = transmettre($this, $lot);
    expect($i->statut)->toBe('PREPAREE')->and($this->feda->sorties)->toBe([]);

    $this->travel(2)->minutes();
    $this->artisan('paiements:suivre')->assertSuccessful();
    expect($this->feda->depots)->toHaveCount(1)->and($i->refresh()->statut)->toBe('REUSSIE')->and($this->feda->total('0190000001'))->toBe(1000);
});

it('ne redonne jamais l’ordre après une coupure du serveur', function () {
    Queue::fake();
    $lot = lotGenere($this);
    $i = transmettre($this, $lot);
    // Coupure juste après l'ordre : l'heure est écrite, la réponse n'est jamais traitée.
    $this->feda->depots[1] = ['id' => 1, 'reference' => 'FP1', 'status' => 'sent', 'amount' => 1000, 'telephone' => '+2290190000001', 'merchant_reference' => $i->reference];
    $i->update(['statut' => 'TRANSMISE', 'tentative' => 1, 'transmise_le' => now(), 'ordonnee_le' => now(), 'reference_prestataire' => '1', 'prochaine_verif_le' => now()->addMinute()]);
    $this->suivi->executer($i->refresh());
    $this->travel(30)->minutes();
    $this->suivi->reprendre();
    Queue::assertPushed(ExecuterInstructionJob::class, 1);     // celle de la transmission, aucune autre
    Queue::assertPushed(SuivreInstructionJob::class, 1);
    $this->suivi->suivre($i->refresh());
    expect($i->refresh()->statut)->toBe('REUSSIE')->and($this->feda->appels)->not->toContain('PUT /v1/payouts/start');

    // La base elle-même refuse de réécrire l'heure d'un ordre, ou de défaire une réussite.
    expect(fn () => DB::transaction(fn () => $i->update(['ordonnee_le' => null])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $i->refresh()->update(['statut' => 'ECHOUEE'])))->toThrow(QueryException::class);
});

it('reprend un échange coupé avant l’ordre', function () {
    Queue::fake();
    $i = transmettre($this, lotGenere($this));
    $i->update(['statut' => 'TRANSMISE', 'tentative' => 1, 'transmise_le' => now()]);
    $this->travel(11)->minutes();
    $this->suivi->reprendre();
    expect($i->refresh()->statut)->toBe('PREPAREE');
    Queue::assertPushed(ExecuterInstructionJob::class, 2);
    $this->suivi->executer($i);
    expect($i->refresh()->statut)->toBe('REUSSIE');
});

it('refuse en base une seconde instruction vivante pour le même versement', function () {
    Queue::fake();
    $i = transmettre($this, lotGenere($this));
    $copie = $i->replicate()->forceFill(['reference' => 'PAY-AUTRE', 'cle_idempotence' => (string) Str::uuid()]);
    expect(fn () => DB::transaction(fn () => $copie->save()))->toThrow(QueryException::class, 'instructions_paiement_une_par_versement');
});

// ── Échecs et reprises ──

it('rend payable un versement refusé, sans toucher à ceux qui sont payés', function () {
    Queue::fake();
    $lot = lotGenere($this, 2);
    $this->actingAs($this->finance2)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertOk();
    [$a, $b] = InstructionPaiement::orderBy('id')->get()->all();
    $this->suivi->executer($a);
    $this->feda->issue = 'failed';
    $this->suivi->executer($b);

    expect($b->refresh()->statut)->toBe('ECHOUEE')->and($b->motif)->toBe('Compte inactif')
        ->and($lot->refresh()->statut)->toBe('CONFIRME')
        ->and(Versement::orderBy('id')->pluck('statut')->all())->toBe(['CONFIRME', 'EN_ATTENTE']);

    // Le numéro corrigé repart dans un lot complémentaire, et lui seul.
    $this->feda->issue = 'sent';
    $lot2 = regenerer($this);
    expect($lot2->sequence)->toBe(2)->and($lot2->nb_lignes)->toBe(1);
    $c = transmettre($this, $lot2);
    $this->suivi->executer($c);
    expect($c->refresh()->statut)->toBe('REUSSIE')->and($this->feda->total('0190000001'))->toBe(1000)->and($this->feda->total('0190000002'))->toBe(2000);
});

it('ne réécrit jamais un lot passé chez le prestataire, même clos en erreur', function () {
    $this->feda->issue = 'failed';
    $lot = lotGenere($this);
    transmettre($this, $lot);
    expect($lot->refresh()->statut)->toBe('ERREUR');
    $lot2 = regenerer($this);
    expect($lot2->id)->not->toBe($lot->id)->and($lot2->sequence)->toBe(2);
});

it('ne laisse plus télécharger le fichier d’un lot transmis : déposé chez l’opérateur, il paierait une seconde fois', function () {
    $lot = lotGenere($this);
    $this->actingAs($this->finance)->get("/api/paiements/lots/{$lot->id}/download")->assertOk();
    transmettre($this, $lot);
    $this->actingAs($this->finance)->getJson("/api/paiements/lots/{$lot->id}/download")->assertUnprocessable();
    expect($this->feda->total('0190000001'))->toBe(1000);
});

it('relit l’instruction précédente avant de payer de nouveau', function () {
    $this->feda->issue = 'failed';
    $lot = lotGenere($this);
    $a = transmettre($this, $lot);
    $lot2 = regenerer($this);
    // Le prestataire change d'avis : le premier dépôt est finalement passé.
    $this->feda->depots[1]['status'] = 'sent';
    $this->feda->sorties[] = ['telephone' => '+2290190000001', 'montant' => 1000];
    $this->feda->issue = 'sent';
    $b = transmettre($this, $lot2);

    expect($a->refresh()->statut)->toBe('REUSSIE')->and($b->refresh()->statut)->toBe('ANNULEE')
        ->and($lot->refresh()->statut)->toBe('CONFIRME')->and($lot2->refresh()->statut)->toBe('ERREUR')
        ->and(Versement::sole()->statut)->toBe('CONFIRME')->and($this->feda->total('0190000001'))->toBe(1000);
});

it('attend, sans payer, quand l’instruction précédente ne peut pas être relue', function () {
    $this->feda->issue = 'failed';
    transmettre($this, lotGenere($this));
    $this->feda->issue = 'sent';
    $this->feda->pannes = ['lire' => ['avant']];
    $b = transmettre($this, regenerer($this));
    expect($b->statut)->toBe('PREPAREE')->and($this->feda->sorties)->toBe([]);
    $this->travel(5)->minutes();
    $this->artisan('paiements:suivre');
    expect($b->refresh()->statut)->toBe('REUSSIE')->and($this->feda->total('0190000001'))->toBe(1000);
});

it('alerte d’un double paiement possible quand le versement est reparti ailleurs', function () {
    $this->feda->issue = 'failed';
    $lot = lotGenere($this);
    $i = transmettre($this, $lot);
    $lot2 = regenerer($this);
    $this->postJson("/api/paiements/lots/{$lot2->id}/confirmer")->assertOk();      // payé par dépôt manuel
    $this->feda->depots[1]['status'] = 'sent';
    $this->actingAs($this->finance2)->postJson("/api/paiements/instructions/{$i->id}/actualiser")->assertOk();
    expect($i->refresh()->statut)->toBe('ECHOUEE')->and($i->alerte)->toContain('double paiement')
        ->and(Versement::sole()->lot_id)->toBe($lot2->id);
    $this->getJson('/api/paiements/instructions')->assertOk()->assertJsonPath('data.0.id', $i->id);
});

it('n’enregistre pas un montant différent de celui de l’instruction', function () {
    Queue::fake();
    $i = transmettre($this, lotGenere($this));
    $this->feda->pannes = ['envoyer' => ['apres']];
    $this->suivi->executer($i);
    $this->feda->depots[1]['amount'] = 9000;
    $this->suivi->suivre($i->refresh());
    expect($i->refresh()->statut)->toBe('INCERTAINE')->and($i->alerte)->toContain('9000')->and(Versement::sole()->statut)->toBe('GENERE');
});

// ── Abandon ──

it('n’abandonne une instruction que si le prestataire confirme que rien n’est parti', function () {
    $this->feda->pannes = ['envoyer' => ['avant']];
    $i = transmettre($this, lotGenere($this));
    expect($i->statut)->toBe('INCERTAINE');
    $abandon = fn () => $this->actingAs($this->finance2)->postJson("/api/paiements/instructions/{$i->id}/abandonner", ['motif' => 'Sans réponse depuis une heure']);
    $abandon()->assertUnprocessable();                                       // trop tôt
    $this->travel(20)->minutes();
    $this->feda->pannes = ['lire' => ['avant']];
    $abandon()->assertUnprocessable();                                       // injoignable : on ne sait pas
    expect($i->refresh()->statut)->toBe('INCERTAINE');
    $abandon()->assertOk();
    expect($i->refresh()->statut)->toBe('ECHOUEE')->and($this->feda->depots)->toBe([])->and(Versement::sole()->statut)->toBe('EN_ATTENTE');
});

it('constate le paiement au lieu de l’abandonner s’il a abouti', function () {
    $this->feda->pannes = ['envoyer' => ['apres'], 'lire' => ['404', 'avant']];
    $i = transmettre($this, lotGenere($this));
    $this->travel(20)->minutes();
    $this->actingAs($this->finance2)->postJson("/api/paiements/instructions/{$i->id}/abandonner", ['motif' => 'Sans réponse'])->assertOk()->assertJsonPath('data.statut', 'REUSSIE');
    expect(Versement::sole()->statut)->toBe('CONFIRME');
});

// ── Notifications ──

it('traite une notification signée une seule fois et relit l’état chez le prestataire', function () {
    $this->feda->issue = 'processing';
    $lot = lotGenere($this);
    $i = transmettre($this, $lot);
    expect($i->statut)->toBe('EN_COURS');

    // Une notification qui ment (« payé » alors que le prestataire dit le contraire) ne paie rien.
    [$corps, $s] = $this->feda->notification('evt_1', ['status' => 'sent'] + $this->feda->depots[1], 'wh_secret');
    notifier($this, $corps, $s)->assertOk()->assertJsonPath('data.nouvelle', true);
    expect($i->refresh()->statut)->toBe('EN_COURS');

    $this->feda->depots[1]['status'] = 'sent';
    $lectures = count($this->feda->appels);
    notifier($this, $corps, $s)->assertOk()->assertJsonPath('data.nouvelle', false);      // doublon : rien n'est relu
    expect($this->feda->appels)->toHaveCount($lectures);

    [$corps, $s] = $this->feda->notification('evt_2', $this->feda->depots[1], 'wh_secret');
    notifier($this, $corps, $s)->assertOk();
    expect($i->refresh()->statut)->toBe('REUSSIE')->and($lot->refresh()->statut)->toBe('CONFIRME')
        ->and(EvenementPaiement::where('source', 'NOTIFICATION')->whereNotNull('evenement')->count())->toBe(2);
});

it('refuse toute notification mal signée, périmée ou d’une organisation inconnue', function () {
    [$corps, $s] = $this->feda->notification('evt_1', ['id' => 1], 'wh_secret');
    [, $faux] = $this->feda->notification('evt_1', ['id' => 1], 'autre_secret');
    notifier($this, $corps, $faux)->assertUnauthorized();
    notifier($this, $corps.' ', $s)->assertUnauthorized();
    notifier($this, $corps, '')->assertUnauthorized();
    notifier($this, $corps, 't=abc,s=')->assertUnauthorized();
    notifier($this, $corps, $s, 'inconnue')->assertUnauthorized();
    notifier($this, $corps, $s, 'org-test', 'autre')->assertUnauthorized();
    // Sans secret enregistré, une signature faite avec un secret vide ne passe pas.
    $this->connexion->update(['secret_webhook' => null]);
    notifier($this, $corps, 't='.now()->timestamp.',s='.hash_hmac('sha256', now()->timestamp.'.'.$corps, ''))->assertUnauthorized();
    $this->connexion->update(['secret_webhook' => 'wh_secret']);
    $this->travel(6)->minutes();
    notifier($this, $corps, $s)->assertUnauthorized();
    expect(EvenementPaiement::count())->toBe(0);
});

it('suit les paiements d’une organisation suspendue', function () {
    $this->feda->issue = 'processing';
    $i = transmettre($this, lotGenere($this));
    Contexte::plateforme(fn () => Organisation::where('code', 'org-test')->update(['actif' => false]));
    $this->feda->depots[1]['status'] = 'sent';
    [$corps, $s] = $this->feda->notification('evt_9', $this->feda->depots[1], 'wh_secret');
    notifier($this, $corps, $s)->assertOk();
    expect($i->refresh()->statut)->toBe('REUSSIE');
});

it('garde le journal des paiements en ajout seul', function () {
    transmettre($this, lotGenere($this));
    $e = EvenementPaiement::first();
    expect(fn () => DB::transaction(fn () => $e->update(['nom' => 'autre'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $e->delete()))->toThrow(QueryException::class);
});

// ── Qui transmet, et quoi ──

it('exige une autre personne que celle qui a généré, jamais un bénéficiaire', function () {
    $lot = lotGenere($this);
    $this->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertUnprocessable()->assertJsonValidationErrorFor('payeur');
    $this->finance2->update(['agent_id' => OrdreMission::sole()->agent_id]);
    $this->actingAs($this->finance2)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertUnprocessable()->assertJsonValidationErrorFor('payeur');
    $this->actingAs(User::factory()->daf()->create())->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertForbidden();
    expect(InstructionPaiement::count())->toBe(0);

    $this->connexion->update(['double_controle' => false]);
    $this->actingAs($this->finance)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertOk();
});

it('ne transmet pas un lot dont le contenu a changé, ni sans prestataire', function () {
    $lot = lotGenere($this, 2);
    Versement::orderBy('id')->first()->update(['montant' => 5000]);
    $this->actingAs($this->finance2)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertUnprocessable()->assertJsonValidationErrorFor('lot');
    $this->connexion->update(['actif' => false]);
    $this->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertUnprocessable()->assertJsonValidationErrorFor('prestataire');
    $this->connexion->update(['actif' => true]);
    config(['paiement.tests_autorises' => false]);
    $this->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertUnprocessable()->assertJsonValidationErrorFor('prestataire');
    expect($this->feda->appels)->toBe([])->and($lot->refresh()->statut)->toBe('GENERE');
});

// ── Connexion ──

it('garde les clés chiffrées, ne les renvoie jamais et vérifie avant d’activer', function () {
    $this->connexion->delete();
    $envoi = fn (array $x) => $this->actingAs($this->admin)->putJson('/api/admin/paiement/connexions/FEDAPAY', $x + [
        'environnement' => 'TEST', 'operateurs' => ['MTN'], 'actif' => true, 'double_controle' => true, 'cle_api' => 'sk_sandbox_bonne', 'secret_webhook' => 'wh_secret',
    ]);
    $envoi(['cle_api' => 'sk_sandbox_fausse'])->assertUnprocessable()->assertJsonValidationErrorFor('cle_api');
    $envoi(['cle_api' => 'sk_live_x'])->assertUnprocessable()->assertJsonValidationErrorFor('cle_api');
    $envoi(['environnement' => 'REEL'])->assertUnprocessable()->assertJsonValidationErrorFor('cle_api');
    $envoi(['secret_webhook' => null])->assertUnprocessable()->assertJsonValidationErrorFor('secret_webhook');
    $r = $envoi([])->assertOk();
    expect($r->getContent())->not->toContain('sk_sandbox_bonne')->not->toContain('wh_secret')
        ->and($r->json('data.cle_api_definie'))->toBeTrue()
        ->and($r->json('data.adresse_notifications'))->toEndWith('/api/webhooks/paiements/org-test/fedapay')
        ->and(DB::table('connexions_paiement')->value('cle_api'))->not->toContain('sk_sandbox');
    // Laissé vide, le secret reste.
    $envoi(['cle_api' => null, 'secret_webhook' => null])->assertOk();
    expect(ConnexionPaiement::sole()->cle_api)->toBe('sk_sandbox_bonne');
    // Un opérateur n'a qu'un prestataire actif.
    $this->putJson('/api/admin/paiement/connexions/SIMULATION', ['environnement' => 'TEST', 'operateurs' => ['MTN'], 'actif' => true, 'double_controle' => true])->assertUnprocessable();
    config(['paiement.tests_autorises' => false]);
    $envoi([])->assertUnprocessable()->assertJsonValidationErrorFor('environnement');
    $this->putJson('/api/admin/paiement/connexions/SIMULATION', [])->assertNotFound();
    $this->actingAs($this->finance)->getJson('/api/admin/paiement/connexions')->assertForbidden();
});

it('refuse de changer de compte tant que des paiements y sont en suspens', function () {
    $this->feda->issue = 'processing';
    transmettre($this, lotGenere($this));
    $envoi = fn (array $x) => $this->actingAs($this->admin)->putJson('/api/admin/paiement/connexions/FEDAPAY', $x + ['environnement' => 'TEST', 'operateurs' => ['MTN'], 'actif' => true, 'double_controle' => true]);
    $envoi(['environnement' => 'REEL', 'cle_api' => 'sk_live_x'])->assertUnprocessable()->assertJsonValidationErrorFor('environnement');
    $envoi(['cle_api' => 'sk_sandbox_autre'])->assertUnprocessable()->assertJsonValidationErrorFor('cle_api');
    $envoi(['actif' => false])->assertOk();        // coupe les nouvelles transmissions, pas le suivi
    $this->feda->depots[1]['status'] = 'sent';
    $this->travel(5)->minutes();
    $this->artisan('paiements:suivre');
    expect(InstructionPaiement::sole()->statut)->toBe('REUSSIE');
});

// ── Simulation ──

it('simule chaque issue sans jamais payer deux fois', function () {
    $this->connexion->update(['actif' => false]);
    ConnexionPaiement::create(['prestataire' => 'SIMULATION', 'environnement' => 'TEST', 'operateurs' => ['MTN'], 'actif' => true]);
    $lot = lotGenere($this, 5, '019000009');           // …91 à …95
    $this->actingAs($this->finance2)->postJson("/api/paiements/lots/{$lot->id}/transmettre")->assertOk();
    foreach (range(1, 6) as $_) {
        $this->travel(15)->minutes();
        $this->artisan('paiements:suivre');
    }
    expect(InstructionPaiement::orderBy('id')->pluck('statut')->all())->toBe(['REUSSIE', 'INCERTAINE', 'REUSSIE', 'REUSSIE', 'REUSSIE']);
    $perdue = InstructionPaiement::where('statut', 'INCERTAINE')->sole();
    $this->postJson("/api/paiements/instructions/{$perdue->id}/abandonner", ['motif' => 'Demande perdue'])->assertOk();
    expect($lot->refresh()->statut)->toBe('CONFIRME')->and(Versement::where('statut', 'EN_ATTENTE')->count())->toBe(1);

    $corps = json_encode(['id' => 'e1', 'name' => 'test', 'reference' => $perdue->reference]);
    $this->call('POST', '/api/webhooks/paiements/org-test/simulation', server: ['HTTP_X_SIMULATION_SIGNATURE' => SignatureHorodatee::signer($corps, 'x')], content: $corps)->assertUnauthorized();
});

it('signale à la mise en ligne que les paiements d’essai sont restés autorisés', function () {
    config(['paiement.tests_autorises' => true]);
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('plateforme:verifier')->expectsOutputToContain('PAIEMENT_TESTS=false');
    config(['paiement.tests_autorises' => false]);
    $this->artisan('plateforme:verifier')->doesntExpectOutputToContain('PAIEMENT_TESTS');
});

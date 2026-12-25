<?php

use App\Models\Abonnement;
use App\Models\Agent;
use App\Models\EcheanceAbonnement;
use App\Models\Mission;
use App\Models\Offre;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Organisations\Contexte;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/* Abonnements : l'exploitant tient les offres et les règlements ; une limite n'arrête que le nouveau. */

beforeEach(function () {
    $this->travelTo('2026-01-31 10:00:00');
    $this->orgId = Contexte::exiger();
    $this->admin = User::factory()->superAdmin()->create();
    $this->exploitant = exploitant();
});

function commePlateforme(object $t): object
{
    return $t->actingAs($t->exploitant);
}

function offre(object $t, array $x = []): int
{
    return commePlateforme($t)->postJson('/api/plateforme/offres', $x + [
        'code' => 'essentiel', 'nom' => 'Essentiel', 'prix_mensuel' => 30000, 'prix_annuel' => 300000, 'max_utilisateurs' => 2, 'max_missions' => 1, 'modules' => [], 'actif' => true,
    ])->assertCreated()->json('data.id');
}

function abonner(object $t, int $offre, array $x = []): array
{
    return commePlateforme($t)->postJson("/api/plateforme/organisations/{$t->orgId}/abonnement", $x + ['offre_id' => $offre, 'periodicite' => 'MENSUEL'])->assertOk()->json('data');
}

it('souscrit, règle une fois chaque période et calcule le revenu mensuel', function () {
    $a = abonner($this, offre($this));
    expect($a['etat'])->toBe('EN_RETARD')->and($a['echeances'])->toHaveCount(1)
        ->and($a['echeances'][0])->toMatchArray(['du' => '2026-01-31', 'au' => '2026-02-27', 'montant' => 30000, 'statut' => 'A_REGLER']);
    $regler = fn () => $this->postJson("/api/plateforme/echeances/{$a['echeances'][0]['id']}/regler", ['reglee_le' => '2026-01-31', 'reference' => 'VIR-1']);
    $regler()->assertOk()->assertJsonPath('data.fin', '2026-02-27')->assertJsonPath('data.etat', 'A_JOUR');
    $regler()->assertUnprocessable();
    $this->getJson('/api/plateforme/abonnements')->assertOk()->assertJsonPath('data.revenu_mensuel', 30000);

    // Deuxième organisation à l'année : un douzième.
    $b = Contexte::plateforme(fn () => Organisation::factory()->create())->id;
    $r = $this->postJson("/api/plateforme/organisations/{$b}/abonnement", ['offre_id' => Offre::first()->id, 'periodicite' => 'ANNUEL'])->json('data');
    $this->postJson("/api/plateforme/echeances/{$r['echeances'][0]['id']}/regler", ['reglee_le' => '2026-01-31', 'reference' => 'VIR-2'])->assertOk()->assertJsonPath('data.fin', '2027-01-30');
    $this->getJson('/api/plateforme/abonnements')->assertJsonPath('data.revenu_mensuel', 55000);
    expect(journalPlateforme('REGLER_ECHEANCE')->donnees['reference'])->toBe('VIR-2');

    // L'échéance suivante se prépare quinze jours avant, une seule fois.
    $this->travelTo('2026-02-14 10:00:00');
    $this->artisan('abonnements:echeances');
    $this->artisan('abonnements:echeances');
    $suivantes = Contexte::avecPlateformeSeule(fn () => EcheanceAbonnement::where('statut', 'A_REGLER')->get());
    expect($suivantes)->toHaveCount(1)->and($suivantes[0]->du->toDateString())->toBe('2026-02-28')->and($suivantes[0]->au->toDateString())->toBe('2026-03-27');
});

it('bloque les nouveaux comptes et missions, jamais les dossiers en cours', function () {
    $creerCompte = fn (string $e) => $this->actingAs($this->admin)->postJson('/api/admin/users', ['name' => 'N', 'email' => $e, 'password' => 'Motdepasse!2026x', 'password_confirmation' => 'Motdepasse!2026x', 'role' => 'LECTEUR']);
    abonner($this, offre($this), ['essai_jours' => 30]);
    $creerCompte('a@demo.test')->assertCreated();
    $creerCompte('b@demo.test')->assertUnprocessable()->assertJsonValidationErrorFor('abonnement');
    $this->postJson('/api/admin/invitations', ['email' => 'c@demo.test', 'role' => 'LECTEUR'])->assertUnprocessable()->assertJsonValidationErrorFor('abonnement');
    $a = User::where('email', 'a@demo.test')->sole();
    $this->postJson("/api/admin/users/{$a->id}/statut", ['actif' => false])->assertOk();
    $creerCompte('b@demo.test')->assertCreated();
    $this->postJson("/api/admin/users/{$a->id}/statut", ['actif' => true])->assertUnprocessable();

    $mission = Mission::factory()->create();
    $demande = ['objet' => 'Suivi', 'destination' => 'Bohicon', 'zone_code' => 'INTERIEUR', 'date_depart' => '2026-02-10', 'date_retour' => '2026-02-12', 'etapes' => [], 'participants' => [['agent_id' => Agent::factory()->create()->id, 'role' => 'PARTICIPANT', 'type_prise_en_charge' => 'JOURNEE_COMPLETE']]];
    $this->postJson('/api/demandes', $demande)->assertUnprocessable()->assertJsonValidationErrorFor('abonnement');
    $this->travelTo('2026-02-01 08:00:00');                       // nouveau mois
    $this->postJson('/api/demandes', $demande)->assertJsonMissingValidationErrors('abonnement');

    // Échu, délai de grâce compris.
    $this->travelTo('2026-03-10 08:00:00');
    $this->getJson('/api/admin/parametres/application')->assertJsonPath('data.abonnement.etat', 'EN_RETARD');
    $this->travelTo('2026-03-25 08:00:00');
    $this->getJson('/api/admin/parametres/application')->assertJsonPath('data.abonnement.etat', 'ECHU');
    $this->postJson('/api/demandes', $demande)->assertUnprocessable()->assertJsonValidationErrorFor('abonnement');
    $this->getJson('/api/missions')->assertOk()->assertJsonPath('data.0.id', $mission->id);
    $this->getJson('/api/admin/abonnement')->assertOk()->assertJsonPath('data.abonnement.etat', 'ECHU')->assertJsonPath('data.usage.missions', 0);
});

it('ouvre les fonctions de l’offre et garde les conditions convenues', function () {
    $offre = offre($this);
    abonner($this, $offre, ['essai_jours' => 30]);
    $finance = User::factory()->agentFinancier()->create();
    $this->actingAs($finance)->postJson('/api/comptabilite/exports', ['jusqu_au' => '2026-01-31'])->assertUnprocessable()->assertJsonValidationErrorFor('abonnement');
    $this->getJson('/api/comptabilite')->assertOk();
    $this->actingAs($this->admin)->putJson('/api/admin/paiement/connexions/SIMULATION', ['environnement' => 'TEST', 'operateurs' => ['MTN'], 'actif' => true, 'double_controle' => true])
        ->assertUnprocessable()->assertJsonValidationErrorFor('abonnement');

    // L'offre change : l'abonnement en cours, non.
    commePlateforme($this)->putJson("/api/plateforme/offres/{$offre}", ['nom' => 'Essentiel', 'prix_mensuel' => 99000, 'prix_annuel' => 1, 'modules' => ['EXPORT_COMPTABLE'], 'actif' => true])->assertOk();
    $a = Contexte::avecPlateformeSeule(fn () => Abonnement::sole());
    expect($a->prix)->toBe(30000)->and($a->modules)->toBe([]);
    // Repris aux nouvelles conditions : l'essai déjà accordé reste.
    expect(abonner($this, $offre))->toMatchArray(['prix' => 99000, 'fin' => '2026-03-01', 'statut' => 'ESSAI']);
    $this->actingAs($finance)->postJson('/api/comptabilite/exports', ['jusqu_au' => '2026-01-31'])->assertJsonMissingValidationErrors('abonnement');

    commePlateforme($this)->postJson("/api/plateforme/organisations/{$this->orgId}/abonnement/resilier", ['motif' => 'Fin du pilote'])->assertOk();
    $this->actingAs($this->admin)->getJson('/api/admin/abonnement')->assertJsonPath('data.abonnement', null);
});

it('laisse l’organisation lire son abonnement sans pouvoir l’écrire, ni voir celui des autres', function () {
    $offre = offre($this);
    abonner($this, $offre);
    $b = Contexte::plateforme(fn () => Organisation::factory()->create())->id;
    commePlateforme($this)->postJson("/api/plateforme/organisations/{$b}/abonnement", ['offre_id' => $offre, 'periodicite' => 'ANNUEL'])->assertOk();

    expect(Abonnement::pluck('organisation_id')->all())->toBe([$this->orgId])
        ->and(EcheanceAbonnement::count())->toBe(1)
        ->and(Abonnement::query()->update(['prix' => 0]))->toBe(0)
        ->and(EcheanceAbonnement::query()->delete())->toBe(0)
        ->and(fn () => DB::transaction(fn () => Offre::create(['code' => 'X', 'nom' => 'X', 'prix_mensuel' => 0, 'prix_annuel' => 0, 'modules' => []])))->toThrow(QueryException::class);
    foreach ([['getJson', '/api/plateforme/abonnements'], ['postJson', '/api/plateforme/offres']] as [$m, $u]) {
        $this->actingAs($this->admin)->{$m}($u)->assertForbidden();
    }
    commePlateforme($this)->getJson('/api/admin/abonnement')->assertForbidden();
});

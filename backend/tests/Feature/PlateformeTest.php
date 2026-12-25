<?php

use App\Models\Agent;
use App\Models\Bareme;
use App\Models\Organisation;
use App\Models\User;
use App\Models\ZoneGeographique;
use App\Support\Messagerie;
use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\Process;

/*
 * Espace de l'exploitant : il tient les organisations et les sauvegardes, sans
 * accéder à leurs données ; un super administrateur ne sort pas de la sienne.
 */

beforeEach(function () {
    $this->exploitant = exploitant();
    $this->demande = ['code' => 'Agence-Nord', 'nom' => 'Agence Nord', 'admin_name' => 'Première Admin', 'admin_email' => 'Admin.Nord@demo.test'];
});

it('crée une organisation prête à l’emploi, avec son premier super administrateur', function () {
    $r = $this->actingAs($this->exploitant)->postJson('/api/plateforme/organisations', $this->demande)
        ->assertCreated()->assertJsonPath('data.organisation.code', 'agence-nord');
    $org = $r->json('data.organisation.id');

    Contexte::pour($org, function () {
        $admin = User::sole();
        expect($admin->role)->toBe('SUPER_ADMIN')
            ->and($admin->must_change_password)->toBeTrue()
            ->and($admin->email)->toBe('admin.nord@demo.test')
            ->and(ZoneGeographique::count())->toBe(4)
            ->and(Bareme::count())->toBe(0);   // jamais de montant par défaut sans demande
    });
    expect(journalPlateforme('CREATE_ORGANISATION')->donnees['code'])->toBe('agence-nord');

    $this->postJson('/api/auth/login', ['email' => 'admin.nord@DEMO.test', 'password' => $r->json('data.mot_de_passe')])
        ->assertOk()->assertJsonPath('data.user.organisation_id', $org);
});

it('installe le barème modèle sur demande', function () {
    $org = $this->actingAs($this->exploitant)->postJson('/api/plateforme/organisations', $this->demande + ['bareme_modele' => true])
        ->assertCreated()->json('data.organisation.id');

    expect(Contexte::pour($org, fn () => Bareme::count()))->toBeGreaterThan(0)->and(Bareme::count())->toBe(0);
});

it('n’enregistre rien si la création est refusée', function () {
    User::factory()->create(['email' => 'prise@demo.test']);
    $envoyer = fn (array $x) => $this->actingAs($this->exploitant)->postJson('/api/plateforme/organisations', $x + $this->demande)->assertStatus(422);

    $envoyer(['admin_email' => 'PRISE@demo.test'])->assertJsonValidationErrors('admin_email');
    $envoyer(['code' => 'org-test'])->assertJsonValidationErrors('code');
    $envoyer(['code' => 'Code invalide !'])->assertJsonValidationErrors('code');
    expect(Contexte::plateforme(fn () => Organisation::count()))->toBe(1);
});

it('suspend une organisation : sessions fermées, connexion refusée, données gardées', function () {
    Agent::factory()->create();
    $user = User::factory()->admin()->create(['password' => 'MotDePasse9@']);
    $jeton = $user->createToken('t')->plainTextToken;
    $id = $this->organisation->id;

    $this->actingAs($this->exploitant)->postJson("/api/plateforme/organisations/{$id}/suspendre")->assertOk()->assertJsonPath('data.actif', false);
    app('auth')->forgetGuards();
    $this->withToken($jeton)->getJson('/api/agents')->assertUnauthorized();
    $neuf = $user->createToken('t2')->plainTextToken;
    $this->withToken($neuf)->getJson('/api/agents')->assertForbidden()->assertJsonPath('code', 'ORGANISATION_SUSPENDUE');
    expect(Agent::count())->toBe(1);

    app('auth')->forgetGuards();
    $this->actingAs($this->exploitant)->postJson("/api/plateforme/organisations/{$id}/reactiver")->assertOk();
    $this->actingAs($user)->getJson('/api/agents')->assertOk();
});

it('ferme les données métier à l’exploitant', function () {
    $agent = Agent::factory()->create();
    $this->actingAs($this->exploitant);

    foreach (['agents', 'ordres', 'missions', 'paiements/lots', 'rapports/agents', 'admin/users', 'admin/settings', 'audit', 'notifications', "agents/{$agent->id}"] as $uri) {
        expect($this->getJson("/api/$uri")->status())->toBeIn([403, 404], $uri);
    }
    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.role', 'EXPLOITANT');
});

it('ferme la plateforme à toute organisation, super administrateur compris', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    foreach (['organisations', 'backups', 'journal'] as $uri) {
        $this->getJson("/api/plateforme/$uri")->assertForbidden();
    }
    $this->postJson('/api/plateforme/organisations', $this->demande)->assertForbidden();
    // Le profil exploitant ne s'attribue pas depuis une organisation.
    $this->postJson('/api/admin/users', ['name' => 'X', 'email' => 'x@demo.test', 'password' => 'MotDePasse9@x', 'role' => 'EXPLOITANT'])
        ->assertStatus(422)->assertJsonValidationErrors('role');
});

it('installe le compte exploitant une seule fois', function () {
    Contexte::avecPlateformeSeule(fn () => $this->exploitant->delete());
    config(['plateforme.exploitant' => ['name' => 'Exploitant', 'email' => 'ops@demo.test', 'password' => null]]);

    $this->artisan('plateforme:installer')->expectsOutputToContain('Mot de passe temporaire')->assertSuccessful();
    $this->artisan('plateforme:installer')->expectsOutputToContain('existe déjà')->assertSuccessful();
});

it('refuse un serveur SMTP du réseau interne de la plateforme', function (string $hote) {
    config(['plateforme.smtp_interne_autorise' => false]);

    expect(Messagerie::hoteInterne($hote))->toBeTrue();
    $this->actingAs(User::factory()->superAdmin()->create())->putJson('/api/admin/settings', ['smtpHost' => $hote])
        ->assertStatus(422)->assertJsonValidationErrors('smtpHost');
})->with(['127.0.0.1', '10.0.0.5', '192.168.1.10', '169.254.169.254', '::1', 'localhost']);

it('sauvegarde avec le compte dédié, sans exposer son mot de passe', function () {
    // L'aller-retour réel est rejoué par l'intégration continue (scripts/recette/sauvegarde.sh).
    $sauvegarde = config('database.connections.pgsql');
    config(['database.connections.sauvegarde' => ['sslmode' => 'prefer', 'port' => 5432] + $sauvegarde]);
    Process::fake();

    config(['database.connections.sauvegarde.username' => null]);
    $this->artisan('db:backup')->assertFailed();   // jamais avec le compte applicatif
    Process::assertNothingRan();

    config(['database.connections.sauvegarde.username' => 'om_sauvegarde']);
    $this->artisan('db:backup')->run();
    Process::assertRan(fn ($p) => $p->command[0] === 'pg_dump'
        && in_array('--clean', $p->command, true)
        && ! str_contains(implode(' ', $p->command), 'PGPASSWORD')
        && $p->environment['PGPASSWORD'] === $sauvegarde['password']);
});

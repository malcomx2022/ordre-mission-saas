<?php

use App\Console\Commands\VerifierPlateforme;
use App\Models\User;
use App\Support\Sante;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

const REGLAGES_SAINS = [
    'app.debug' => false, 'app.url' => 'https://om.exemple.tld', 'app.frontend_url' => 'https://om.exemple.tld',
    'plateforme.forcer_https' => true, 'plateforme.cookie.securise' => true, 'plateforme.mfa_obligatoire' => true,
    'workflow.separation_des_taches' => true, 'workflow.validation_par_om' => false, 'paiement.tests_autorises' => false, 'paiement.mtn.compte' => null,
    'database.connections.sauvegarde.username' => 'sauvegarde', 'mail.default' => 'smtp', 'queue.default' => 'database',
];

it('accepte des réglages de production sains et refuse chaque écart', function () {
    config(REGLAGES_SAINS);
    expect(VerifierPlateforme::reglages())->toBe([]);

    foreach (['app.debug' => true, 'app.url' => 'http://x', 'plateforme.forcer_https' => false, 'plateforme.cookie.securise' => false, 'plateforme.mfa_obligatoire' => false,
        'workflow.separation_des_taches' => false, 'workflow.validation_par_om' => true, 'paiement.tests_autorises' => true, 'paiement.mtn.compte' => 'X',
        'database.connections.sauvegarde.username' => null, 'mail.default' => 'log', 'queue.default' => 'sync'] as $cle => $mauvais) {
        config([...REGLAGES_SAINS, $cle => $mauvais]);
        expect(VerifierPlateforme::reglages())->toHaveCount(1, $cle);
    }

    config(REGLAGES_SAINS);
    User::factory()->create(['email' => 'daf@demo.test']);
    expect(VerifierPlateforme::reglages())->toHaveCount(1);
});

it('dit sur /up que le planificateur ou la file s’est arrêté, sans détail', function () {
    config(['app.debug' => false]);
    app()->detectEnvironment(fn () => 'production');
    $this->get('/up')->assertStatus(500)->assertDontSee('planificateur');

    Sante::battre('planificateur');
    Sante::battre('file');
    $this->get('/up')->assertOk();

    $this->travel(20)->minutes();
    Sante::battre('planificateur');
    expect(array_keys(Sante::arrets()))->toBe(['file']);
    $this->get('/up')->assertStatus(500);
});

it('prévient l’exploitant une fois par jour, et recommence si l’anomalie dure', function () {
    exploitant();
    Mail::shouldReceive('raw')->twice();
    File::ensureDirectoryExists(storage_path('app/backups'));
    Sante::battre('planificateur');
    Sante::battre('file');

    $this->artisan('plateforme:sante --alerter')->expectsOutputToContain('Aucune sauvegarde')->assertFailed();
    $this->artisan('plateforme:sante --alerter');
    $this->travel(25)->hours();
    Sante::battre('planificateur');
    Sante::battre('file');
    $this->artisan('plateforme:sante --alerter');

    File::put(storage_path('app/backups/backup_essai.sql'), 'x');
    touch(storage_path('app/backups/backup_essai.sql'), now()->timestamp);
    $this->artisan('plateforme:sante')->assertSuccessful();
});

it('ne croit l’adresse et le HTTPS annoncés que par un proxy déclaré', function () {
    config(['plateforme.forcer_https' => true]);
    $appel = fn () => $this->call('POST', 'http://localhost/api/auth/login', server: ['REMOTE_ADDR' => '10.0.0.9', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_ACCEPT' => 'application/json']);
    expect($appel()->status())->toBe(403);

    TrustProxies::at(['10.0.0.9']);
    expect($appel()->status())->toBe(422);
    TrustProxies::flushState();
});

it('laisse tout un bureau se connecter à la même minute, sans relâcher la limite par compte', function () {
    config(['plateforme.tentatives_connexion' => 5, 'plateforme.tentatives_par_adresse' => 60]);
    $essai = fn (string $email) => $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'faux'])->status();
    foreach (range(1, 12) as $n) {
        expect($essai("agent{$n}@bureau.test"))->toBe(422);
    }
    foreach (range(1, 5) as $_) {
        $essai('daf@bureau.test');
    }
    expect($essai('daf@bureau.test'))->toBe(429);

    config(['plateforme.tentatives_par_adresse' => 3]);
    expect($essai('autre@bureau.test'))->toBe(429);
});

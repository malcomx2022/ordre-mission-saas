<?php

use App\Jobs\SendNotification;
use App\Models\Notification;
use App\Models\OrdreMission;
use App\Models\User;
use App\Support\Messagerie;
use App\Support\Parametres;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

/*
 * Configuration SMTP de l'écran Messagerie (/admin/email), appliquée à l'envoi.
 *
 * Jusqu'au 28/10/2026 elle était « indicative » (l'envoi suivait le .env seul).
 * Serveur renseigné : il remplace le transport MAIL_* ; expéditeur renseigné : il
 * remplace MAIL_FROM_*. Rien de réglé : le .env s'applique, comme avant.
 */

function dernierMessage(): Email
{
    return app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
}

beforeEach(function () {
    reglages([]);
    Parametres::invalidateReglages();
    $this->superAdmin = User::factory()->superAdmin()->create(['email' => 'sa.mail@demo.test']);
});

afterEach(function () {
    reglages([]);
    Parametres::invalidateReglages();
    Messagerie::appliquer();
});

it('garde le transport et l’expéditeur du .env tant que rien n’est réglé', function () {
    Messagerie::appliquer();

    expect(config('mail.default'))->toBe('array')
        ->and(Parametres::smtp())->toBeNull()
        ->and(Parametres::expediteur())->toBe([]);
});

it('remplace le transport du .env par le serveur SMTP enregistré', function () {
    $this->actingAs($this->superAdmin)->putJson('/api/admin/settings', [
        'smtpHost' => 'mail.demo.test', 'smtpPort' => 587, 'smtpUser' => 'noreply@demo.test',
        'smtpPassword' => 's3cret!', 'smtpEncryption' => 'TLS',
    ])->assertOk()->assertJsonPath('data.smtpPassword', '********');

    Messagerie::appliquer();

    expect(config('mail.default'))->toBe('smtp');
    $transport = Mail::mailer()->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(EsmtpTransport::class)
        ->and((string) $transport)->toBe('smtp://mail.demo.test:587')
        ->and($transport->getUsername())->toBe('noreply@demo.test')
        ->and($transport->getPassword())->toBe('s3cret!') // déchiffré à l'envoi seulement
        ->and($transport->isTlsRequired())->toBeTrue();
});

it('traduit le chiffrement choisi : SSL implicite, ou aucun', function () {
    reglages(['smtpHost' => 'mail.demo.test', 'smtpPort' => 465, 'smtpEncryption' => 'SSL']);
    Messagerie::appliquer();
    $ssl = Mail::mailer()->getSymfonyTransport();
    expect($ssl->getStream()->isTLS())->toBeTrue();

    reglages(['smtpHost' => 'relais.local', 'smtpPort' => 2525, 'smtpEncryption' => 'Aucun']);
    Messagerie::appliquer();
    $clair = Mail::mailer()->getSymfonyTransport();
    expect((string) $clair)->toBe('smtp://relais.local:2525')
        ->and($clair->getStream()->isTLS())->toBeFalse()
        ->and($clair->isAutoTls())->toBeFalse()
        ->and($clair->isTlsRequired())->toBeFalse();
});

it('revient au .env quand le serveur est effacé (worker de longue durée)', function () {
    reglages(['smtpHost' => 'mail.demo.test']);
    Messagerie::appliquer();
    expect(config('mail.default'))->toBe('smtp');

    reglages(['smtpHost' => '']);
    Messagerie::appliquer();
    expect(config('mail.default'))->toBe('array')
        ->and(Mail::mailer()->getSymfonyTransport())->not->toBeInstanceOf(EsmtpTransport::class);
});

it('envoie les notifications sous l’expéditeur réglé', function () {
    reglages(['fromAddress' => 'missions@demo.test', 'fromName' => 'Ordres de mission']);
    $user = User::factory()->agentFinancier()->create();

    (new SendNotification($user->id, 'om_rejete', ['reference_om' => 'OM-1', 'motif' => 'x']))->handle();

    $from = dernierMessage()->getFrom()[0];
    expect($from->getAddress())->toBe('missions@demo.test')
        ->and($from->getName())->toBe('Ordres de mission');
});

it('envoie le lien de réinitialisation sous l’expéditeur réglé', function () {
    reglages(['fromAddress' => 'missions@demo.test']);

    $this->postJson('/api/auth/mot-de-passe/email', ['email' => 'sa.mail@demo.test'])->assertOk();

    expect(dernierMessage()->getFrom()[0]->getAddress())->toBe('missions@demo.test')
        ->and(dernierMessage()->getTo()[0]->getAddress())->toBe('sa.mail@demo.test');
});

it('refuse une configuration de messagerie invalide', function (string $cle, mixed $valeur) {
    $this->actingAs($this->superAdmin)->putJson('/api/admin/settings', [$cle => $valeur])
        ->assertStatus(422)
        ->assertJsonValidationErrors($cle);
})->with([
    'serveur avec espace' => ['smtpHost', 'mail demo.test'],
    'serveur non textuel' => ['smtpHost', 12],
    'port nul' => ['smtpPort', 0],
    'port trop grand' => ['smtpPort', 65536],
    'port non numérique' => ['smtpPort', 'abc'],
    'chiffrement inconnu' => ['smtpEncryption', 'STARTTLS'],
    'adresse invalide' => ['fromAddress', 'pas-une-adresse'],
    'nom trop long' => ['fromName', str_repeat('a', 101)],
]);

it('accepte un serveur vide (retour au .env) et normalise le port', function () {
    $this->actingAs($this->superAdmin)->putJson('/api/admin/settings', [
        'smtpHost' => '  ', 'smtpPort' => '2525', 'fromAddress' => '',
    ])->assertOk()
        ->assertJsonPath('data.smtpHost', '')
        ->assertJsonPath('data.smtpPort', 2525);

    expect(Parametres::smtp())->toBeNull();
});

it('envoie un e-mail de test au super administrateur avec la configuration enregistrée', function () {
    reglages(['appName' => 'Ordres de mission', 'fromAddress' => 'missions@demo.test']);

    $this->actingAs($this->superAdmin)->postJson('/api/admin/settings/test-email')
        ->assertOk()
        ->assertJsonPath('data.destinataire', 'sa.mail@demo.test')
        ->assertJsonPath('data.transport', 'array');

    expect(dernierMessage()->getSubject())->toBe('[Ordres de mission] Test de la configuration e-mail')
        ->and(dernierMessage()->getFrom()[0]->getAddress())->toBe('missions@demo.test');
});

it('rend compte d’un échec d’envoi au lieu de le taire', function () {
    reglages(['smtpHost' => '127.0.0.1', 'smtpPort' => 1, 'smtpEncryption' => 'Aucun']);

    $this->actingAs($this->superAdmin)->postJson('/api/admin/settings/test-email')
        ->assertStatus(422)
        ->assertJsonValidationErrors('smtpHost');
});

it('réserve l’e-mail de test au super administrateur', function () {
    $this->actingAs(User::factory()->admin()->create())->postJson('/api/admin/settings/test-email')
        ->assertForbidden();
});

it('ne fait pas échouer une signature quand l’e-mail ne part pas (file sync)', function () {
    // Production mutualisée : QUEUE_CONNECTION=sync, l'e-mail part pendant la requête qui notifie.
    config(['queue.default' => 'sync']);
    reglages(['smtpHost' => '127.0.0.1', 'smtpPort' => 2, 'smtpEncryption' => 'Aucun']);
    $financiers = User::factory()->agentFinancier()->count(2)->create();
    $controleur = User::factory()->controleur()->create();
    $om = OrdreMission::factory()->create(['statut' => 'IMPORTE']);

    $this->actingAs($controleur)->postJson("/api/ordres/{$om->id}/valider")->assertOk();

    expect($om->fresh()->statut)->toBe('VALIDE');
    // Chaque destinataire garde sa notification dans la cloche, l'échec du premier e-mail n'arrête pas la boucle.
    foreach ($financiers as $f) {
        expect(Notification::pour($f->id)->where('type', 'om_valide')->count())->toBe(1);
    }
});

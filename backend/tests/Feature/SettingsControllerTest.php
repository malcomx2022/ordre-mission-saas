<?php

use App\Models\User;
use App\Support\Parametres;
use Illuminate\Support\Facades\Crypt;

/*
 * Paramètres système (SettingsController) : liste blanche d'écriture, secret SMTP
 * chiffré au repos et jamais renvoyé, fusion partielle avec l'existant, validation
 * du pourcentage d'avance. Le gating par permission est couvert par RoleMiddlewareTest.
 */

beforeEach(function () {
    $this->su = User::factory()->superAdmin()->create();
});

it('masque le secret SMTP en lecture', function () {
    reglages(['smtpPassword' => Crypt::encryptString('s3cret'), 'appName' => 'Ordres de mission']);

    $this->actingAs($this->su)->getJson('/api/admin/settings')
        ->assertOk()
        ->assertJsonPath('data.smtpPassword', '********')
        ->assertJsonPath('data.appName', 'Ordres de mission');
});

it('n’écrit que les clés de la liste blanche', function () {
    $this->actingAs($this->su)->putJson('/api/admin/settings', [
        'appName' => 'Ordres de mission',
        'cleInconnue' => 'valeur pirate',
    ])->assertOk();

    $ecrit = reglagesEnregistres();
    expect($ecrit)->toHaveKey('appName')
        ->and($ecrit)->not->toHaveKey('cleInconnue');
});

it('refuse un pourcentage d’avance hors bornes', function () {
    $this->actingAs($this->su)->putJson('/api/admin/settings', ['partAvance' => 150])
        ->assertStatus(422)
        ->assertJsonValidationErrors('partAvance');
});

it('refuse un pourcentage d’avance non entier', function () {
    $this->actingAs($this->su)->putJson('/api/admin/settings', ['partAvance' => 'beaucoup'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('partAvance');
});

it('chiffre le secret SMTP au repos et le masque en réponse', function () {
    $this->actingAs($this->su)->putJson('/api/admin/settings', ['smtpPassword' => 'motdepasse'])
        ->assertOk()
        ->assertJsonPath('data.smtpPassword', '********');

    $ecrit = reglagesEnregistres();
    expect($ecrit['smtpPassword'])->not->toBe('motdepasse')
        ->and(Crypt::decryptString($ecrit['smtpPassword']))->toBe('motdepasse');
});

it('conserve le secret SMTP existant quand le masque est renvoyé', function () {
    $chiffre = Crypt::encryptString('conserve-moi');
    reglages(['smtpPassword' => $chiffre]);

    $this->actingAs($this->su)->putJson('/api/admin/settings', [
        'smtpPassword' => '********', 'appName' => 'X',
    ])->assertOk();

    $ecrit = reglagesEnregistres();
    expect($ecrit['smtpPassword'])->toBe($chiffre)
        ->and(Crypt::decryptString($ecrit['smtpPassword']))->toBe('conserve-moi');
});

it('fusionne sans effacer les clés existantes', function () {
    reglages(['smtpHost' => 'mail.example.org', 'appName' => 'Ancien']);

    $this->actingAs($this->su)->putJson('/api/admin/settings', ['appName' => 'Nouveau'])->assertOk();

    $ecrit = reglagesEnregistres();
    expect($ecrit['appName'])->toBe('Nouveau')
        ->and($ecrit['smtpHost'])->toBe('mail.example.org');
});

it('invalide le cache de la part d’avance après écriture', function () {
    reglages(['partAvance' => 70]);
    Parametres::invalidateCache();
    expect(Parametres::partAvance())->toBe(70);

    $this->actingAs($this->su)->putJson('/api/admin/settings', ['partAvance' => 60])->assertOk();

    expect(Parametres::partAvance())->toBe(60);
});

it('renvoie un objet JSON, et non un tableau, quand aucun réglage n’est enregistré', function () {
    // docs/openapi.yaml décrit `data` comme un objet : un tableau PHP vide sortait en `[]`.
    reglages([]);

    $lecture = $this->actingAs($this->su)->getJson('/api/admin/settings')->assertOk();
    expect(json_decode($lecture->getContent())->data)->toBeObject();

    // Une écriture sans clé autorisée ne fait rien de plus, et ne doit pas en écrire un.
    $ecriture = $this->actingAs($this->su)->putJson('/api/admin/settings', ['inconnue' => 1])->assertOk();
    expect(json_decode($ecriture->getContent())->data)->toBeObject();
});

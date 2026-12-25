<?php

use App\Models\InstructionPaiement;
use Tests\Support\FedaPayFictif;

afterEach(fn () => putenv('FEDAPAY_CLE_ESSAI'));

it('déroule l’homologation sans rien écrire en base', function () {
    $feda = FedaPayFictif::installer();
    putenv('FEDAPAY_CLE_ESSAI=sk_sandbox_bonne');

    $this->artisan('paiement:homologuer', ['--attente' => 0])->doesntExpectOutputToContain('ÉCART')->assertSuccessful();

    expect(InstructionPaiement::count())->toBe(0)->and(array_column($feda->depots, 'mode'))->each->toBe('momo_test');
});

it('signale un écart quand un dépôt n’aboutit pas', function () {
    FedaPayFictif::installer()->issue = 'processing';
    putenv('FEDAPAY_CLE_ESSAI=sk_sandbox_bonne');

    $this->artisan('paiement:homologuer', ['--attente' => 0])->expectsOutputToContain('ne payez pas en réel')->assertFailed();
});

it('refuse une clé réelle ou absente sans joindre FedaPay', function (string $cle) {
    $feda = FedaPayFictif::installer();
    putenv("FEDAPAY_CLE_ESSAI={$cle}");

    $this->artisan('paiement:homologuer')->assertFailed();
    expect($feda->appels)->toBe([]);
})->with(['sk_live_x', '']);

<?php

use App\Models\Agent;
use App\Models\Circuit;
use App\Models\Invitation;
use App\Models\ModeleOm;
use App\Models\Organisation;
use App\Models\User;
use App\Models\ZoneGeographique;
use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/* Inscription d'une organisation et invitation de ses membres, par des liens reçus par e-mail. */

beforeEach(function () {
    config(['mail.default' => 'array']);
    Mail::purge('array');
    config(['plateforme.tentatives_connexion' => 1000]);
});

/** Texte du dernier e-mail envoyé, et le jeton de son lien. */
function dernierEmail(): array
{
    $m = app('mailer')->getSymfonyTransport()->messages()->last();
    $texte = $m?->getOriginalMessage()->getTextBody() ?? '';
    preg_match('/#(\S+)/', $texte, $jeton);

    return ['a' => $m?->getOriginalMessage()->getTo()[0]->getAddress(), 'texte' => $texte, 'jeton' => $jeton[1] ?? null];
}

const INSCRIPTION = ['organisation' => 'Bureau Horizon', 'sigle' => 'BHZ', 'modele' => 'BUREAU_ETUDES', 'nom' => 'Première Personne', 'email' => 'Contact@Horizon.test'];
const SECRET = ['password' => 'MotDePasse9@x', 'password_confirmation' => 'MotDePasse9@x'];

it('ouvre une organisation équipée de son modèle, une fois l’adresse prouvée', function () {
    $reponse = $this->postJson('/api/inscription', INSCRIPTION)->assertOk()->json();
    expect(Contexte::plateforme(fn () => Organisation::count()))->toBe(1);   // rien avant le lien
    $mail = dernierEmail();
    expect($mail['a'])->toBe('contact@horizon.test');

    $this->postJson('/api/inscription/lire', ['jeton' => $mail['jeton']])->assertOk()->assertJsonPath('data.organisation', 'Bureau Horizon');
    $this->postJson('/api/inscription/confirmer', ['jeton' => $mail['jeton'], 'password' => 'court', 'password_confirmation' => 'court'])->assertStatus(422);
    $this->postJson('/api/inscription/confirmer', ['jeton' => $mail['jeton']] + SECRET)->assertCreated()->assertJsonPath('data.code', 'bhz');
    $this->postJson('/api/inscription/confirmer', ['jeton' => $mail['jeton']] + SECRET)->assertStatus(422);   // une seule fois

    $org = Contexte::plateforme(fn () => Organisation::where('code', 'bhz')->sole());
    Contexte::pour($org->id, function () {
        $admin = User::sole();
        expect($admin->role)->toBe('SUPER_ADMIN')->and($admin->must_change_password)->toBeFalse()
            ->and(ZoneGeographique::orderBy('rang')->pluck('code')->all())->toBe(['NATIONAL', 'INTERNATIONAL'])
            ->and(Circuit::sole()->etapes()->sole()->role)->toBe('DG')
            ->and(ModeleOm::sole()->publiee->contenu['champs_obligatoires'])->toBe(['centre_cout']);
    });
    $this->postJson('/api/auth/login', ['email' => 'contact@horizon.test', 'password' => SECRET['password']])->assertOk();

    // Adresse déjà connue : même réponse à l'écran, autre message dans la boîte.
    expect($this->postJson('/api/inscription', INSCRIPTION)->assertOk()->json())->toBe($reponse)
        ->and(dernierEmail()['jeton'])->toBeNull();
    // Même sigle : code voisin.
    $this->postJson('/api/inscription', ['email' => 'autre@horizon.test'] + INSCRIPTION);
    $this->postJson('/api/inscription/confirmer', ['jeton' => dernierEmail()['jeton']] + SECRET)->assertJsonPath('data.code', 'bhz-2');
});

it('refuse un lien périmé, altéré ou d’un autre usage, et du texte piégé dans l’e-mail', function () {
    $this->postJson('/api/inscription', INSCRIPTION);
    $jeton = dernierEmail()['jeton'];
    $this->postJson('/api/invitation/lire', ['jeton' => $jeton])->assertStatus(422);
    $this->postJson('/api/inscription/lire', ['jeton' => substr($jeton, 0, -6).'AAAAAA'])->assertStatus(422);
    $this->travel(49)->hours();
    $this->postJson('/api/inscription/confirmer', ['jeton' => $jeton] + SECRET)->assertStatus(422);
    foreach (['Gagnez https://piege.test', "Ligne\nSuite", 'www.piege.test'] as $nom) {
        $this->postJson('/api/inscription', ['nom' => $nom] + INSCRIPTION)->assertStatus(422);
    }
});

it('ferme les inscriptions sur décision de l’exploitant', function () {
    $this->postJson('/api/inscription', INSCRIPTION);
    config(['plateforme.inscription_ouverte' => false]);
    $this->getJson('/api/inscription/modeles')->assertJsonPath('data.ouverte', false);
    $this->postJson('/api/inscription', INSCRIPTION)->assertForbidden();
    $this->postJson('/api/inscription/confirmer', ['jeton' => dernierEmail()['jeton']] + SECRET)->assertForbidden();
});

it('invite un membre, qui choisit son mot de passe', function () {
    $admin = User::factory()->admin()->create();
    $fiche = Agent::factory()->create();
    $this->actingAs($admin)->postJson('/api/admin/invitations', ['email' => 'Nouveau@demo.test', 'role' => 'MISSIONNAIRE', 'agent_id' => $fiche->id])
        ->assertCreated()->assertJsonMissingPath('data.secret');
    $jeton = dernierEmail()['jeton'];
    expect(Invitation::sole()->secret)->toHaveLength(64)->and(json_encode($this->getJson('/api/admin/invitations')->json()))->not->toContain(Invitation::sole()->secret);

    app('auth')->forgetGuards();
    Contexte::definir(null);
    $this->postJson('/api/invitation/lire', ['jeton' => $jeton])->assertOk()->assertJsonPath('data.email', 'nouveau@demo.test')->assertJsonPath('data.profil', 'Missionnaire');
    $this->postJson('/api/invitation/accepter', ['jeton' => $jeton, 'nom' => 'Nouveau Membre'] + SECRET)->assertCreated();
    $this->postJson('/api/invitation/accepter', ['jeton' => $jeton, 'nom' => 'Encore'] + SECRET)->assertStatus(422);
    Contexte::definir($this->organisation->id);

    $u = User::where('email', 'nouveau@demo.test')->sole();
    expect($u->role)->toBe('MISSIONNAIRE')->and($u->agent_id)->toBe($fiche->id)->and($u->organisation_id)->toBe($this->organisation->id);
});

it('annule un lien révoqué, remplacé, périmé ou d’une organisation suspendue', function () {
    $admin = User::factory()->admin()->create();
    $inviter = function () use ($admin) {
        Cache::flush();
        $this->actingAs($admin)->postJson('/api/admin/invitations', ['email' => 'x@demo.test', 'role' => 'LECTEUR'])->assertCreated();

        return dernierEmail()['jeton'];
    };
    $refuse = fn (string $j) => $this->postJson('/api/invitation/lire', ['jeton' => $j])->assertStatus(422);

    $premier = $inviter();
    $second = $inviter();
    $refuse($premier);
    $this->postJson('/api/invitation/lire', ['jeton' => $second])->assertOk();
    $this->postJson('/api/admin/invitations/'.Invitation::latest('id')->value('id').'/revoquer')->assertOk()->assertJsonPath('data.etat', 'REVOQUEE');
    $refuse($second);

    $troisieme = $inviter();
    Contexte::plateforme(fn () => $this->organisation->forceFill(['actif' => false])->save());
    $refuse($troisieme);
    Contexte::plateforme(fn () => $this->organisation->forceFill(['actif' => true])->save());
    $this->travel(8)->days();
    $refuse($troisieme);
});

it('réserve l’invitation d’un super administrateur à un super administrateur', function () {
    $this->actingAs(User::factory()->admin()->create())->postJson('/api/admin/invitations', ['email' => 'x@demo.test', 'role' => 'SUPER_ADMIN'])->assertForbidden();
    $this->actingAs(User::factory()->superAdmin()->create())->postJson('/api/admin/invitations', ['email' => 'x@demo.test', 'role' => 'SUPER_ADMIN'])->assertCreated();
});

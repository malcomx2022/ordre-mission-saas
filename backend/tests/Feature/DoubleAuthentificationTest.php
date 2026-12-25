<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Mfa;
use App\Support\Organisations\Contexte;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/* Double authentification des profils sensibles et session portée par un cookie HttpOnly. */

beforeEach(function () {
    config(['plateforme.mfa_obligatoire' => true]);
    $this->daf = User::factory()->daf()->create(['password' => 'MotDePasse9@']);
    $this->connexion = fn (array $x = []) => $this->postJson('/api/auth/login', $x + ['email' => $this->daf->email, 'password' => 'MotDePasse9@']);
    // Enrôle le compte et renvoie [secret, codes de secours] ; recule le dernier code utilisé.
    $this->enroler = function (): array {
        $secret = Mfa::preparer($this->daf)['secret'];
        $codes = Mfa::activer($this->daf->fresh(), (new Google2FA)->getCurrentOtp($secret));
        User::whereKey($this->daf->id)->update(['mfa_dernier_pas' => 0]);

        return [$secret, $codes];
    };
});

it('bloque un profil sensible tant que la double authentification n’est pas activée', function () {
    $this->actingAs($this->daf)->getJson('/api/agents')->assertStatus(423)->assertJsonPath('code', 'MFA_REQUISE');
    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.mfa_active', false);

    $secret = $this->postJson('/api/auth/mfa/preparer')->assertOk()->json('data.secret');
    $this->postJson('/api/auth/mfa/activer', ['code' => '000000'])->assertStatus(422);
    $this->getJson('/api/agents')->assertStatus(423);   // préparée n'est pas activée

    $this->postJson('/api/auth/mfa/activer', ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertOk()->assertJsonCount(8, 'data.codes_secours');
    $this->actingAs($this->daf->fresh())->getJson('/api/agents')->assertOk();
    // Une session volée ne peut pas remplacer le second facteur en place.
    $this->postJson('/api/auth/mfa/preparer')->assertStatus(409);
    expect(AuditLog::where('action', 'MFA_ACTIVATION')->exists())->toBeTrue();
});

it('n’exige rien d’un profil de lecture, et suit les permissions et non le nom du rôle', function () {
    $lecteur = User::factory()->lecteur()->create();
    $this->actingAs($lecteur)->getJson('/api/ordres')->assertOk();

    DB::table('user_permissions')->insert(['user_id' => $lecteur->id, 'permission' => 'paiements.generer', 'granted' => true]);
    $this->actingAs($lecteur->fresh())->getJson('/api/ordres')->assertStatus(423);
    expect(Mfa::exigeePour(exploitant()))->toBeTrue();
});

it('demande le code après le mot de passe, sans ouvrir de session avant', function () {
    [$secret] = ($this->enroler)();
    $r = ($this->connexion)()->assertOk()->assertJsonPath('data.mfa_requise', true)->assertJsonMissingPath('data.user');
    expect($r->headers->getCookies())->toBe([])->and($this->daf->tokens()->count())->toBe(0);
    $defi = $r->json('data.defi');

    $this->postJson('/api/auth/mfa/verifier', ['defi' => $defi, 'code' => '000000'])->assertStatus(422);
    $code = (new Google2FA)->getCurrentOtp($secret);
    $this->postJson('/api/auth/mfa/verifier', ['defi' => $defi, 'code' => $code])->assertOk()
        ->assertJsonPath('data.user.email', $this->daf->email)->assertJsonMissingPath('data.token');
    // Le même code ne ressert pas.
    $this->postJson('/api/auth/mfa/verifier', ['defi' => $defi, 'code' => $code])->assertStatus(422);
});

it('accepte chaque code de secours une seule fois', function () {
    [, $codes] = ($this->enroler)();
    $defi = ($this->connexion)()->json('data.defi');
    $verifier = fn () => $this->postJson('/api/auth/mfa/verifier', ['defi' => $defi, 'code' => strtolower($codes[0])]);

    $verifier()->assertOk();
    $verifier()->assertStatus(422);
    expect(DB::table('users')->where('id', $this->daf->id)->value('mfa_secret'))->not->toBeNull()
        ->and($this->daf->fresh()->mfa_codes)->toHaveCount(7);
});

it('refuse un défi périmé, falsifié ou antérieur à un changement de mot de passe', function () {
    [$secret] = ($this->enroler)();
    $essayer = fn (string $defi) => $this->postJson('/api/auth/mfa/verifier', ['defi' => $defi, 'code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertStatus(422)->assertJsonValidationErrors('defi');

    $essayer('faux');
    $defi = ($this->connexion)()->json('data.defi');
    $this->daf->fresh()->update(['password' => 'AutreMotDePasse9@']);
    $essayer($defi);
    $defi = Mfa::defi($this->daf->fresh());
    $this->travel(6)->minutes();
    $essayer($defi);
});

it('borne les essais de code par compte', function () {
    ($this->enroler)();
    $defi = ($this->connexion)()->json('data.defi');
    $essai = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/mfa/verifier', ['defi' => $defi, 'code' => '000000']);

    foreach (range(1, 5) as $i) {
        $essai("10.0.0.$i")->assertStatus(422);
    }
    $essai('10.0.0.99')->assertStatus(429);
});

it('laisse un administrateur réinitialiser la double authentification d’un autre, pas la sienne', function () {
    config(['plateforme.mfa_obligatoire' => false]);
    ($this->enroler)();
    $admin = User::factory()->superAdmin()->create();
    $this->daf->createToken('t');

    $this->actingAs($admin)->postJson("/api/admin/users/{$this->daf->id}/mfa/reinitialiser")->assertOk()->assertJsonPath('data.mfa_active', false);
    $this->postJson("/api/admin/users/{$admin->id}/mfa/reinitialiser")->assertStatus(422);
    expect($this->daf->tokens()->count())->toBe(0)
        ->and(AuditLog::where('action', 'MFA_REINITIALISATION')->exists())->toBeTrue();
});

// ── Cookie de session ────────────────────────────────────────────────────────

it('ouvre une session par cookie HttpOnly et refuse une écriture sans en-tête de l’interface', function () {
    config(['plateforme.mfa_obligatoire' => false]);
    $cookie = collect(($this->connexion)()->assertOk()->headers->getCookies())->sole();
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getSameSite())->toBe('lax')->and($cookie->getName())->toBe('om_session');

    $appel = fn (string $m, string $u, array $h = []) => $this->call($m, $u, [], ['om_session' => $cookie->getValue()], [], $this->transformHeadersToServerVars($h + ['Accept' => 'application/json']));
    app('auth')->forgetGuards();
    $appel('GET', '/api/auth/me')->assertOk()->assertJsonPath('data.email', $this->daf->email);
    $appel('POST', '/api/auth/logout')->assertForbidden();
    $fin = $appel('POST', '/api/auth/logout', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    expect(collect($fin->headers->getCookies())->sole()->isCleared())->toBeTrue();

    app('auth')->forgetGuards();
    $appel('GET', '/api/auth/me')->assertUnauthorized();
});

it('connecte un compte d’une autre organisation sans contexte préalable', function () {
    config(['plateforme.mfa_obligatoire' => false]);
    $org = $this->organisation->id;
    Contexte::definir(null);   // comme au tout début d'une requête réelle

    $jeton = ($this->connexion)(['jeton' => true])->assertOk()->json('data.token');
    app('auth')->forgetGuards();
    $this->withToken($jeton)->getJson('/api/agents')->assertOk();
    expect(Contexte::id())->toBeNull();
    Contexte::definir($org);
});

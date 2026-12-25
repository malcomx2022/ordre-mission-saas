<?php

use App\Models\Agent;
use App\Models\ConnexionPaiement;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Organisation;
use App\Models\User;
use App\Models\Versement;
use App\Models\ZoneGeographique;
use App\Services\ComptabiliteService;
use App\Services\OrganisationService;
use App\Services\Paiement\Prestataires\Prestataires;
use App\Services\ReferentielService;
use App\Support\Organisations\Contexte;
use App\Support\Pays;
use App\Support\Telephone;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

/* Un deuxième pays : ouvert après des analyses tracées, il apporte ses numéros, ses opérateurs, sa devise et son heure. */

const ANALYSES = [
    'juridique_par' => 'Cabinet fictif', 'juridique_le' => '2026-06-01', 'juridique_reference' => 'AVIS-TG-01', 'securite_par' => 'Auditrice fictive', 'securite_le' => '2026-06-02',
    'conclusions' => 'Déclaration préalable, hébergement et conservation à respecter.',
];

function organisationDe(string $pays): Organisation
{
    $o = Contexte::plateforme(fn () => Organisation::create(['code' => 'org-'.strtolower($pays), 'nom' => "Organisation {$pays}", 'sigle' => 'ETR', 'pays' => $pays, 'devise' => config("pays.{$pays}.devise")])->refresh());
    Contexte::definir($o->id);
    app(ReferentielService::class)->installer('PME');
    app(OrganisationService::class)->equiper('PME');

    return $o;
}

it('décrit chaque pays complètement, sans centimes', function (string $code) {
    $p = config("pays.{$code}");
    expect($p['telephone']['exemple'])->toMatch($p['telephone']['regex'])
        ->and(in_array($p['fuseau'], timezone_identifiers_list(), true))->toBeTrue()
        ->and($p['devise'])->toBeIn(['XOF', 'XAF', 'GNF'])
        ->and($p['operateurs'])->not->toBeEmpty()->and($p['villes'])->not->toBeEmpty();
})->with(fn () => array_keys(require __DIR__.'/../../config/pays.php'));

it('n’ouvre un pays qu’avec ses deux analyses, et garde la trace de l’ouverture', function () {
    $this->actingAs(exploitant());
    $etat = fn () => collect($this->getJson('/api/plateforme/pays')->assertOk()->json('data'))->keyBy('code');
    expect($etat()['BJ']['ouvert'])->toBeTrue()->and($etat()['BJ']['origine'])->toBeTrue()->and($etat()['TG']['ouvert'])->toBeFalse();

    foreach (array_keys(ANALYSES) as $champ) {
        $this->postJson('/api/plateforme/pays/TG/ouvrir', array_diff_key(ANALYSES, [$champ => 1]))->assertUnprocessable()->assertJsonValidationErrors($champ);
    }
    $this->postJson('/api/plateforme/pays/TG/ouvrir', ['juridique_le' => today()->addDay()->toDateString()] + ANALYSES)->assertUnprocessable();
    $this->postJson('/api/plateforme/pays/ZZ/ouvrir', ANALYSES)->assertNotFound();
    $this->postJson('/api/plateforme/pays/TG/ouvrir', ANALYSES)->assertOk();
    $this->postJson('/api/plateforme/pays/TG/ouvrir', ANALYSES)->assertUnprocessable();
    $this->postJson('/api/plateforme/pays/BJ/ouvrir', ANALYSES)->assertUnprocessable();
    expect($etat()['TG']['ouvert'])->toBeTrue()->and($etat()['TG']['historique'][0]['juridique_reference'])->toBe('AVIS-TG-01')
        ->and(journalPlateforme('OUVRIR_PAYS')->donnees['pays'])->toBe('TG');

    $this->postJson('/api/plateforme/pays/TG/fermer', ['motif' => 'Avis juridique périmé'])->assertOk();
    $this->postJson('/api/plateforme/pays/BJ/fermer', ['motif' => 'Le pays d’origine reste ouvert'])->assertUnprocessable();
    expect($etat()['TG']['ouvert'])->toBeFalse()->and($etat()['TG']['historique'])->toHaveCount(1);
});

it('refuse une organisation dans un pays fermé ou avec le modèle d’un autre pays', function () {
    $this->actingAs(exploitant());
    $demande = ['code' => 'ong-togo', 'nom' => 'ONG Togo', 'pays' => 'TG', 'modele' => 'ONG', 'admin_name' => 'Admin', 'admin_email' => 'admin@togo.test'];
    $this->postJson('/api/plateforme/organisations', $demande)->assertUnprocessable()->assertJsonValidationErrors('pays');
    $this->postJson('/api/inscription', ['organisation' => 'ONG Togo', 'modele' => 'ONG', 'nom' => 'Admin', 'email' => 'admin@togo.test', 'pays' => 'TG'])->assertUnprocessable()->assertJsonValidationErrors('pays');

    $this->postJson('/api/plateforme/pays/TG/ouvrir', ANALYSES)->assertOk();
    expect($this->getJson('/api/inscription/modeles')->json('data.pays.*.code'))->toBe(['BJ', 'TG']);
    $this->postJson('/api/plateforme/organisations', ['modele' => 'ADMINISTRATION_BJ'] + $demande)->assertUnprocessable()->assertJsonValidationErrors('modele');
    $id = $this->postJson('/api/plateforme/organisations', $demande)->assertCreated()->assertJsonPath('data.organisation.pays', 'TG')->assertJsonPath('data.organisation.devise', 'XOF')->json('data.organisation.id');
    Contexte::pour($id, fn () => expect(ZoneGeographique::where('code', 'NATIONAL')->value('mots_cles'))->toContain('LOME')->not->toContain('COTONOU'));
});

it('fige le pays et la devise d’une organisation', function () {
    expect(fn () => DB::transaction(fn () => Contexte::plateforme(fn () => $this->organisation->update(['devise' => 'GNF']))))->toThrow(QueryException::class, 'ne changent pas');
});

it('contrôle les numéros selon le pays, et l’opérateur là où le numéro le désigne', function () {
    expect(Telephone::operateurPour('0197000000'))->toBe('MTN')->and(Telephone::incoherence('0197000000', 'MOOV'))->toContain('MTN');

    organisationDe('CI');
    expect(Telephone::estValide('0197000000'))->toBeTrue()->and(Telephone::operateurPour('0700000000'))->toBe('ORANGE')
        ->and(Telephone::incoherence('0700000000', 'MOOV'))->toContain('ORANGE')
        ->and(Telephone::incoherence('0700000000', 'WAVE'))->toBeNull();   // Wave paie sur le numéro de tout opérateur

    organisationDe('SN');
    expect(Telephone::estValide('0197000000'))->toBeFalse()->and(Telephone::incoherence('770000000', 'YAS'))->toBeNull();
    $this->actingAs(User::factory()->admin()->create());
    $agent = ['nom' => 'NDIAYE', 'prenoms' => 'Test', 'matricule' => 'SN-1', 'categorie' => 'CADRE', 'telephone' => '770000000', 'operateur' => 'WAVE'];
    $this->postJson('/api/agents', ['operateur' => 'MTN'] + $agent)->assertUnprocessable()->assertJsonValidationErrors('operateur');
    $this->postJson('/api/agents', ['telephone' => '0197000000'] + $agent)->assertUnprocessable()->assertJsonPath('errors.telephone.0', config('pays.SN.telephone.regle'));
    $this->postJson('/api/agents', $agent)->assertCreated();
    expect($this->getJson('/api/agents/stats')->json('data'))->toMatchArray(['total' => 1, 'wave' => 1, 'orange' => 0])->not->toHaveKey('mtn');
});

it('donne à l’interface le profil du pays, et à la comptabilité un compte par opérateur', function () {
    organisationDe('CM');
    $this->actingAs(User::factory()->superAdmin()->create());
    $this->putJson('/api/admin/settings', ['orangeEnabled' => false])->assertOk();
    $r = $this->getJson('/api/admin/parametres/application')->assertOk()->assertJsonPath('data.pays.devise', 'XAF')->assertJsonPath('data.pays.indicatif', '237');
    expect($r->json('data.operateurs'))->toBe(['MTN' => true, 'ORANGE' => false])
        ->and($r->json('data.pays.operateurs.0.extension'))->toBe('xlsx')   // le .txt de MTN n'est validé qu'au Bénin
        ->and(array_slice(array_keys(ComptabiliteService::propose()), 0, 2))->toBe(['compte_mtn', 'compte_orange']);
});

it('ne propose FedaPay que là où ses dépôts sont documentés', function () {
    expect(Prestataires::operateurs('FEDAPAY'))->toBe(['MTN' => 'mtn_open', 'MOOV' => 'moov']);
    organisationDe('TG');
    expect(Prestataires::operateurs('FEDAPAY'))->toEqual(['MOOV' => 'moov_tg', 'YAS' => 'togocel']);
    organisationDe('SN');
    expect(Prestataires::codes())->toBe(['SIMULATION']);
    $this->actingAs(User::factory()->superAdmin()->create());
    $this->putJson('/api/admin/paiement/connexions/FEDAPAY', ['environnement' => 'TEST', 'operateurs' => ['ORANGE'], 'actif' => false, 'double_controle' => true])->assertNotFound();
    expect(ConnexionPaiement::count())->toBe(0);
});

it('produit une liste de paiement neutre pour un opérateur sans format validé dans le pays', function () {
    organisationDe('SN');
    $agent = Agent::factory()->create(['categorie' => 'CADRE', 'telephone' => '770000000', 'operateur' => 'WAVE']);
    $mission = Mission::factory()->create(['zone_code' => 'NATIONAL', 'objet' => '=Visite, chantier']);
    $ordre = OrdreMission::factory()->create(['mission_id' => $mission->id, 'agent_id' => $agent->id, 'statut' => 'VALIDE', 'categorie' => 'CADRE', 'zone_code' => 'NATIONAL']);
    Versement::where('ordre_mission_id', $ordre->id)->delete();
    Versement::create(['ordre_mission_id' => $ordre->id, 'type' => 'AVANCE', 'montant' => 25000, 'operateur' => 'WAVE', 'telephone' => '770000000', 'statut' => 'EN_ATTENTE']);
    $this->actingAs(User::factory()->agentFinancier()->create());
    $this->postJson('/api/paiements/lots/generer', ['mission_id' => $mission->id, 'tranche' => 'AVANCE', 'operateur' => 'WAVE'])->assertOk();

    $lot = LotPaiement::sole();
    $feuille = IOFactory::load(Storage::disk('local')->path($lot->nom_fichier))->getActiveSheet()->toArray();
    expect($lot->montant_total)->toEqual(25000)->and($feuille[1][0])->toBe('221770000000')->and($feuille[1][4])->toBe('XOF')
        ->and($feuille[1][5])->toBe('MISSION =VISITE CHANTIER')->and((int) str_replace(',', '', (string) $feuille[1][3]))->toBe(25000);
});

it('affiche l’heure du pays sans toucher aux horodatages', function () {
    $midi = Carbon::parse('2026-06-01 12:00', 'UTC');
    expect(Pays::heure($midi))->toBe('01/06/2026 13:00');
    organisationDe('SN');
    expect(Pays::heure($midi))->toBe('01/06/2026 12:00')->and($midi->format('H:i'))->toBe('12:00');
});

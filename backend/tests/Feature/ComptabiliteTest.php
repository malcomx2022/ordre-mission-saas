<?php

use App\Models\Agent;
use App\Models\ExportComptable;
use App\Models\Liquidation;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\PieceComptable;
use App\Models\User;
use App\Models\Versement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

/* Export comptable : écritures équilibrées, chaque fait une seule fois, rien ne disparaît des livres. */

const PLAN = [
    'journal_paiement' => 'MM', 'journal_operations' => 'OD', 'compte_mtn' => '5521', 'compte_moov' => '5522', 'compte_personnel' => '421',
    'compte_indemnites' => '6384', 'compte_frais' => '6181', 'compte_retenue' => '422', 'depuis' => '2026-01-01',
];

beforeEach(function () {
    $this->travelTo('2026-06-30 10:00:00');
    $this->finance = User::factory()->agentFinancier()->create(['name' => 'Comptable']);
    $this->mission = Mission::factory()->create();
    $this->actingAs($this->finance);
});

function ordreRegle(object $t, array $versements, string $statut = 'VALIDE', string $nom = 'ALPHA'): OrdreMission
{
    $om = OrdreMission::factory()->create(['mission_id' => $t->mission->id, 'agent_id' => Agent::factory()->mtn()->create(['nom' => $nom, 'matricule' => 'M-'.$nom])->id, 'statut' => $statut]);
    foreach ($versements as $type => [$montant, $etat, $le]) {
        Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => $type, 'montant' => $montant, 'statut' => $etat, 'date_paiement' => $le, 'operateur' => 'MTN']);
    }

    return $om;
}

function liquider(OrdreMission $om, int $indemnites, int $frais): Liquidation
{
    return Liquidation::create([
        'mission_id' => $om->mission_id, 'ordre_mission_id' => $om->id, 'statut' => 'VALIDEE', 'jours_prevus' => 3, 'jours_retenus' => 3, 'indemnites' => $indemnites, 'frais' => $frais,
        'total' => $indemnites + $frais, 'avance' => 0, 'solde' => 0, 'preparee_par_nom' => 'x', 'preparee_le' => now(), 'decidee_par_nom' => 'y', 'decidee_le' => '2026-06-20 09:00:00',
    ]);
}

function exporter(object $t, string $au = '2026-06-30'): TestResponse
{
    return $t->postJson('/api/comptabilite/exports', ['jusqu_au' => $au]);
}

/** Solde de chaque compte, écritures en vigueur et contre-passations comprises. */
function soldes(): array
{
    $s = [];
    foreach (PieceComptable::where('annulee', false)->get() as $p) {
        foreach ($p->lignes as $l) {
            $s[$l['compte']] = ($s[$l['compte']] ?? 0) + $l['debit'] - $l['credit'];
        }
    }

    return $s;
}

it('n’exporte rien tant que l’organisation n’a pas validé ses comptes', function () {
    ordreRegle($this, ['AVANCE' => [70000, 'CONFIRME', '2026-06-02']]);
    $this->getJson('/api/comptabilite')->assertOk()->assertJsonPath('data.plan_enregistre', false)->assertJsonPath('data.plan.compte_personnel', '421');
    exporter($this)->assertUnprocessable()->assertJsonValidationErrorFor('plan');
    $this->putJson('/api/comptabilite/plan', ['compte_mtn' => '=1+1'] + PLAN)->assertUnprocessable();
    $this->putJson('/api/comptabilite/plan', PLAN)->assertOk();
    $this->getJson('/api/comptabilite')->assertJsonPath('data.apercu.nb_pieces', 1);
});

it('solde le compte du personnel quand le dossier est réglé, et ne sort chaque fait qu’une fois', function () {
    $this->putJson('/api/comptabilite/plan', PLAN)->assertOk();
    $om = ordreRegle($this, ['AVANCE' => [70000, 'CONFIRME', '2026-06-02'], 'RELIQUAT' => [45000, 'CONFIRME', '2026-06-25']], 'SOLDE');
    liquider($om, 100000, 15000);
    $repris = ordreRegle($this, ['AVANCE' => [50000, 'CONFIRME', '2026-06-03'], 'RELIQUAT' => [-10000, 'RECOUVRE', '2026-06-28']], 'SOLDE', 'BETA');

    exporter($this, '2026-06-10')->assertCreated()->assertJsonPath('data.nb_pieces', 2);      // les deux avances
    exporter($this, '2026-06-10')->assertUnprocessable();
    exporter($this)->assertCreated()->assertJsonPath('data.numero', 2)->assertJsonPath('data.nb_pieces', 4);
    exporter($this)->assertUnprocessable();

    expect(soldes())->toBe(['421' => 0, '5521' => -165000, '6384' => 140000, '6181' => 15000, '422' => 10000])
        ->and(PieceComptable::where('source', "CHARGE:{$repris->id}")->sole()->montant)->toBe(40000);
    // La base refuse la même pièce deux fois.
    $p = PieceComptable::first()->replicate();
    expect(fn () => DB::transaction(fn () => $p->save()))->toThrow(QueryException::class, 'pieces_comptables_une_sortie');
});

it('contre-passe une liquidation annulée après son export', function () {
    $this->putJson('/api/comptabilite/plan', PLAN);
    $om = ordreRegle($this, ['AVANCE' => [70000, 'CONFIRME', '2026-06-02']]);
    $l = liquider($om, 100000, 0);
    exporter($this)->assertCreated();
    $l->update(['statut' => 'ANNULEE']);
    $this->travelTo('2026-07-05 09:00:00');
    $this->getJson('/api/comptabilite')->assertJsonPath('data.apercu.contrepassations', 1);
    exporter($this, '2026-07-05')->assertCreated()->assertJsonPath('data.nb_pieces', 1);
    expect(soldes())->toBe(['421' => 70000, '5521' => -70000, '6384' => 0])
        ->and(PieceComptable::where('source', 'like', 'CONTREPASSATION:%')->sole()->date_piece->toDateString())->toBe('2026-07-05');
    exporter($this, '2026-07-05')->assertUnprocessable();

    // Refaite, elle sort de nouveau : les livres disent la vérité du jour.
    liquider($om, 90000, 0)->update(['decidee_par_nom' => 'y']);
    exporter($this, '2026-07-05')->assertCreated();
    expect(soldes()['6384'])->toBe(90000);
});

it('annule le dernier export, avec un motif, et ressort ses écritures', function () {
    $this->putJson('/api/comptabilite/plan', PLAN);
    ordreRegle($this, ['AVANCE' => [70000, 'CONFIRME', '2026-06-02'], 'RELIQUAT' => [30000, 'CONFIRME', '2026-06-20']]);
    $a = exporter($this, '2026-06-10')->json('data.id');
    $b = exporter($this)->json('data.id');
    $this->postJson("/api/comptabilite/exports/{$a}/annuler", ['motif' => 'Mauvais compte'])->assertUnprocessable();
    $this->postJson("/api/comptabilite/exports/{$b}/annuler", ['motif' => ''])->assertUnprocessable();
    $this->postJson("/api/comptabilite/exports/{$b}/annuler", ['motif' => 'Mauvais compte'])->assertOk();
    $this->get("/api/comptabilite/exports/{$b}/fichier?format=csv", ['Accept' => 'application/json'])->assertUnprocessable();
    exporter($this)->assertCreated()->assertJsonPath('data.numero', 3)->assertJsonPath('data.nb_pieces', 1);
    expect(fn () => DB::transaction(fn () => ExportComptable::first()->update(['total' => 1])))->toThrow(QueryException::class);
});

it('remet un fichier CSV et Excel équilibré, sans formule', function () {
    $this->putJson('/api/comptabilite/plan', PLAN);
    ordreRegle($this, ['AVANCE' => [70000, 'CONFIRME', '2026-06-02']], 'VALIDE', '=HYPERLINK');
    $id = exporter($this)->json('data.id');
    $csv = $this->get("/api/comptabilite/exports/{$id}/fichier?format=csv")->assertOk()->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBFJournal;Date;")->and(substr_count($csv, "\r\n"))->toBe(3)->and($csv)->toContain('MM;02/06/2026;OM00001-0001;421;M-=HYPERLINK;')->toContain(';70000;;');

    $chemin = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
    file_put_contents($chemin, file_get_contents($this->get("/api/comptabilite/exports/{$id}/fichier?format=xlsx")->assertOk()->baseResponse->getFile()->getPathname()));
    $lignes = IOFactory::load($chemin)->getActiveSheet()->toArray(null, false);
    unlink($chemin);
    expect($lignes)->toHaveCount(3)->and(array_sum(array_column(array_slice($lignes, 1), 6)))->toBe(array_sum(array_column(array_slice($lignes, 1), 7)));

    $this->actingAs(User::factory()->gestionnaireOm()->create())->getJson('/api/comptabilite')->assertForbidden();
});

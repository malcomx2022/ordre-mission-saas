<?php

use App\Models\Agent;
use App\Models\EtatPaiement;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use Illuminate\Support\Facades\Storage;

/*
 * Signataire non bénéficiaire : on ne contrôle, ne vise ni ne valide un état
 * dont on est bénéficiaire, et l'on ne valide pas son propre OM (circuit par
 * OM). Pendant côté paiement : l'agent financier ne génère ni ne confirme un
 * lot où il est payé, ni ne constate le recouvrement de son propre trop-perçu.
 * La personne est reconnue par la fiche agent rattachée à son compte.
 */

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->gestionnaire = User::factory()->gestionnaireOm()->create();
    $this->controleur = User::factory()->controleur()->create();
    $this->daf = User::factory()->daf()->create();
    $this->dg = User::factory()->dg()->create(['name' => 'Armel ZANNOU']);

    $this->mission = Mission::factory()->create();
    $this->agentDg = Agent::factory()->create(['nom' => 'ZANNOU', 'prenoms' => 'Armel']);
    $this->omDg = OrdreMission::factory()->create([
        'mission_id' => $this->mission->id, 'agent_id' => $this->agentDg->id, 'statut' => 'IMPORTE',
        'montant_total' => 135000, 'avance' => 94500, 'reliquat' => 40500,
    ]);
    OrdreMission::factory()->create([
        'mission_id' => $this->mission->id, 'statut' => 'IMPORTE',
        'montant_total' => 90000, 'avance' => 63000, 'reliquat' => 27000,
    ]);
});

/** Récapitule l'état des avances et le mène jusqu'à l'étape voulue. */
function etatAvances(object $t, string $jusqua): EtatPaiement
{
    $t->actingAs($t->gestionnaire)->postJson("/api/missions/{$t->mission->id}/etat/recapituler")->assertOk();
    $etat = EtatPaiement::where('mission_id', $t->mission->id)->firstOrFail();
    if (in_array($jusqua, ['CONTROLE', 'VISA_DAF'], true)) {
        $t->actingAs($t->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();
    }
    if ($jusqua === 'VISA_DAF') {
        $t->actingAs($t->daf)->postJson("/api/etats/{$etat->id}/viser")->assertOk();
        $t->actingAs($t->daf)->putJson("/api/etats/{$etat->id}/numero", ['numero' => 'AV-1'])->assertOk();
    }

    return $etat->fresh();
}

it('refuse la validation finale au DG bénéficiaire de l’état', function () {
    $this->dg->update(['agent_id' => $this->agentDg->id]);
    $etat = etatAvances($this, 'VISA_DAF');

    $this->actingAs($this->dg)->postJson("/api/etats/{$etat->id}/approuver")
        ->assertStatus(422)
        ->assertJsonPath('errors.signataire.0', "Vous êtes bénéficiaire de cet état (OM {$this->omDg->reference_om}) : sa signature revient à une autre personne.");
    expect($etat->fresh()->statut)->toBe('VISA_DAF');

    // Un autre DG, sans lien avec les bénéficiaires, valide.
    $autreDg = User::factory()->dg()->create();
    $this->actingAs($autreDg)->postJson("/api/etats/{$etat->id}/approuver")->assertOk();
});

it('refuse le contrôle et le visa à un signataire bénéficiaire', function () {
    $this->controleur->update(['agent_id' => $this->agentDg->id]);
    $etat = etatAvances($this, 'BROUILLON');
    $this->actingAs($this->controleur)->postJson("/api/etats/{$etat->id}/controler")
        ->assertStatus(422)->assertJsonValidationErrors('signataire');

    $this->controleur->update(['agent_id' => null]);
    $this->daf->update(['agent_id' => $this->agentDg->id]);
    $this->actingAs($this->controleur)->postJson("/api/etats/{$etat->id}/controler")->assertOk();
    $this->actingAs($this->daf)->postJson("/api/etats/{$etat->id}/viser")
        ->assertStatus(422)->assertJsonValidationErrors('signataire');
});

it('laisse signer un état dont on n’est pas bénéficiaire, même rattaché à une fiche', function () {
    $this->dg->update(['agent_id' => Agent::factory()->create()->id]);
    $etat = etatAvances($this, 'VISA_DAF');

    $this->actingAs($this->dg)->postJson("/api/etats/{$etat->id}/approuver")->assertOk();
});

it('refuse de valider son propre OM sur le circuit par OM', function () {
    $this->controleur->update(['agent_id' => $this->agentDg->id]);

    $this->actingAs($this->controleur)->postJson("/api/ordres/{$this->omDg->id}/valider")
        ->assertStatus(422)->assertJsonValidationErrors('signataire');
    expect($this->omDg->fresh()->statut)->toBe('IMPORTE');

    $autre = OrdreMission::where('mission_id', $this->mission->id)->where('id', '!=', $this->omDg->id)->firstOrFail();
    $this->actingAs($this->controleur)->postJson("/api/ordres/{$autre->id}/valider")->assertOk();
});

it('rattache une fiche agent à un compte, une seule fois', function () {
    $this->actingAs($this->admin)->putJson("/api/admin/users/{$this->dg->id}", ['agent_id' => $this->agentDg->id])
        ->assertOk()
        ->assertJsonPath('data.agent_id', $this->agentDg->id)
        ->assertJsonPath('data.agent.matricule', $this->agentDg->matricule);

    $this->actingAs($this->admin)->putJson("/api/admin/users/{$this->daf->id}", ['agent_id' => $this->agentDg->id])
        ->assertStatus(422)
        ->assertJsonPath('errors.agent_id.0', 'Cette fiche agent est déjà rattachée à un autre compte.');

    // Détacher la fiche.
    $this->actingAs($this->admin)->putJson("/api/admin/users/{$this->dg->id}", ['agent_id' => null])
        ->assertOk()->assertJsonPath('data.agent_id', null);
});

// ── Payeur non bénéficiaire (agent financier) ──

it('refuse à l’agent financier bénéficiaire de générer ou confirmer son propre lot', function () {
    // Mission sans état (circuit par OM) : OM validés, avances payables.
    OrdreMission::where('mission_id', $this->mission->id)->update(['statut' => 'VALIDE']);
    foreach (OrdreMission::where('mission_id', $this->mission->id)->get() as $om) {
        Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => 'AVANCE', 'montant' => $om->avance,
            'operateur' => 'MTN', 'telephone' => '0190000000', 'statut' => 'EN_ATTENTE']);
    }
    $payeur = User::factory()->agentFinancier()->create(['agent_id' => $this->agentDg->id]);
    $autre = User::factory()->agentFinancier()->create();
    $selection = ['mission_id' => $this->mission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN'];

    $this->actingAs($payeur)->getJson('/api/paiements/lots/previsualiser?'.http_build_query($selection))
        ->assertOk()->assertJsonPath('data.vous_beneficiaire', $this->omDg->reference_om);
    $this->actingAs($autre)->getJson('/api/paiements/lots/previsualiser?'.http_build_query($selection))
        ->assertOk()->assertJsonPath('data.vous_beneficiaire', null);

    $this->actingAs($payeur)->postJson('/api/paiements/lots/generer', $selection)
        ->assertStatus(422)
        ->assertJsonPath('errors.payeur.0', "Vous êtes bénéficiaire de ce paiement (OM {$this->omDg->reference_om}) : sa génération revient à une autre personne.");
    expect(LotPaiement::count())->toBe(0);

    $this->actingAs($autre)->post('/api/paiements/lots/generer', $selection)->assertOk();
    $lot = LotPaiement::firstOrFail();

    $this->actingAs($payeur)->postJson("/api/paiements/lots/{$lot->id}/confirmer")
        ->assertStatus(422)->assertJsonValidationErrors('payeur');
    expect($lot->fresh()->statut)->toBe('GENERE');

    $this->actingAs($autre)->postJson("/api/paiements/lots/{$lot->id}/confirmer")->assertOk();
});

it('laisse l’agent financier traiter un lot où il ne figure pas', function () {
    $autreMission = Mission::factory()->create();
    $om = OrdreMission::factory()->create(['mission_id' => $autreMission->id, 'statut' => 'VALIDE', 'avance' => 50000]);
    Versement::factory()->create(['ordre_mission_id' => $om->id, 'type' => 'AVANCE', 'montant' => 50000,
        'operateur' => 'MTN', 'telephone' => '0190000000', 'statut' => 'EN_ATTENTE']);
    $payeur = User::factory()->agentFinancier()->create(['agent_id' => $this->agentDg->id]);

    $this->actingAs($payeur)->post('/api/paiements/lots/generer', [
        'mission_id' => $autreMission->id, 'tranche' => 'AVANCE', 'operateur' => 'MTN',
    ])->assertOk();
});

it('refuse à l’agent financier de vérifier la preuve de son propre OM', function () {
    Storage::fake('local');
    $preuve = OmPreuve::factory()->create(['ordre_mission_id' => $this->omDg->id]);
    $verificateur = User::factory()->agentFinancier()->create(['agent_id' => $this->agentDg->id]);
    $motif = fn (string $action) => "Vous êtes bénéficiaire de cet ordre de mission (OM {$this->omDg->reference_om}) : {$action} de sa preuve revient à une autre personne.";

    $this->actingAs($verificateur)->postJson("/api/preuves/{$preuve->id}/accepter")
        ->assertStatus(422)->assertJsonPath('errors.verificateur.0', $motif('l’acceptation'));
    $this->actingAs($verificateur)->postJson("/api/preuves/{$preuve->id}/refuser", ['motif' => 'Attestation illisible.'])
        ->assertStatus(422)->assertJsonPath('errors.verificateur.0', $motif('le refus'));
    $this->actingAs($verificateur)->deleteJson("/api/preuves/{$preuve->id}")
        ->assertStatus(422)->assertJsonPath('errors.verificateur.0', $motif('la suppression'));
    expect($preuve->fresh()->statut)->toBe(OmPreuve::SOUMISE);

    $this->actingAs(User::factory()->agentFinancier()->create())
        ->postJson("/api/preuves/{$preuve->id}/accepter")->assertOk();
});

it('refuse de constater le recouvrement de son propre trop-perçu', function () {
    $trop = Versement::factory()->create(['ordre_mission_id' => $this->omDg->id, 'type' => 'RELIQUAT',
        'montant' => -12000, 'operateur' => 'MTN', 'telephone' => '0190000000', 'statut' => 'A_RECOUVRER']);
    $payeur = User::factory()->agentFinancier()->create(['agent_id' => $this->agentDg->id]);

    $this->actingAs($payeur)->postJson("/api/paiements/regularisations/{$trop->id}/recouvrer")
        ->assertStatus(422)->assertJsonValidationErrors('payeur');
    expect($trop->fresh()->statut)->toBe('A_RECOUVRER');

    $this->actingAs(User::factory()->agentFinancier()->create())
        ->postJson("/api/paiements/regularisations/{$trop->id}/recouvrer")->assertOk();
});

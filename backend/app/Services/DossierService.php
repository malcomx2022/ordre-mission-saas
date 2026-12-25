<?php

namespace App\Services;

use App\Models\Mission;
use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\Pointage;
use App\Models\User;
use App\Support\Parametres;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dossier de mission : l'autorisation, l'ordre signé, les passages, le travail rendu, les frais
 * et les règlements réunis. Il se clôt quand plus rien n'attend, et se fige alors.
 *
 * Aucune position GPS n'est jamais exigée : un visa, un code, une attestation examinée ou la
 * validation motivée d'un responsable constatent tout autant l'arrivée.
 */
class DossierService
{
    public function __construct(private readonly LiquidationService $liquidations) {}

    /** @return array<string,mixed> */
    public function presenter(Mission $mission): array
    {
        $mission->load([
            'ordresActifs' => fn ($q) => $q->with(['agent', 'documentValide', 'passages', 'depenses', 'liquidation', 'versements', 'preuves']),
            'demandes.approbations', 'rapport', 'livrables', 'projet.bailleur', 'centreCout',
        ]);
        $mission->ordresActifs->each->setRelation('mission', $mission);
        $iso = fn ($d) => $d?->toISOString();

        return [
            'mission' => $mission->only(['id', 'objet', 'destination', 'origine']) + [
                'date_depart' => $mission->date_depart->toDateString(), 'date_retour' => $mission->date_retour->toDateString(),
                'projet' => $mission->projet?->libelle, 'bailleur' => $mission->projet?->bailleur?->libelle, 'centre_cout' => $mission->centreCout?->libelle, 'annulee' => $mission->annulee_le !== null,
            ],
            'autorisations' => $mission->demandes->where('statut', 'APPROUVEE')->map(fn ($d) => [
                'id' => $d->id, 'numero' => $d->numero, 'type' => $d->type, 'decidee_le' => $iso($d->decidee_le),
                'visas' => $d->approbations->where('tour', $d->tour)->where('statut', 'APPROUVEE')->map(fn ($a) => ['libelle' => $a->libelle, 'nom' => $a->decidee_par_nom, 'le' => $iso($a->decidee_le)])->values(),
            ])->values(),
            'rapport' => $mission->rapport ? [
                'statut' => $mission->rapport->statut, 'auteur' => $mission->rapport->auteur_nom, 'decide_par' => $mission->rapport->decide_par_nom, 'decide_le' => $iso($mission->rapport->decide_le),
                'depart_reel' => $mission->rapport->depart_reel?->toDateString(), 'retour_reel' => $mission->rapport->retour_reel?->toDateString(),
            ] : null,
            'livrables' => $mission->livrables->map(fn ($l) => $l->only(['id', 'intitule', 'statut', 'exige_par']) + ['fichier' => $l->nom_original]),
            'ordres' => $mission->ordresActifs->map(fn (OrdreMission $o) => [
                'id' => $o->id, 'reference' => $o->reference_om, 'beneficiaire' => $o->agent->nom_complet, 'statut' => $o->statut,
                'document_id' => $o->documentValide?->id, 'version' => $o->documentValide?->version,
                'passages' => $o->passages->map(fn (Pointage $p) => $p->only(['id', 'sens', 'methode', 'lieu', 'resultat', 'explication']) + ['date' => $p->date_passage->toDateString()]),
                'preuves' => $o->preuves->map(fn (OmPreuve $p) => $p->only(['id', 'source', 'statut']) + ['nom' => $p->nom_original]),
                'depenses' => $o->depenses->map(fn ($d) => $d->only(['id', 'libelle', 'nature', 'montant', 'montant_retenu', 'statut', 'charge'])),
                'liquidation' => $o->liquidation?->only(['id', 'statut', 'jours_prevus', 'jours_retenus', 'indemnites', 'frais', 'total', 'avance', 'solde', 'preparee_par_nom', 'decidee_par_nom']),
                'versements' => $o->versements->where('montant', '!=', 0)->map(fn ($v) => $v->only(['type', 'montant', 'operateur', 'statut', 'reference_operateur']) + ['le' => $iso($v->date_paiement)])->values(),
            ]),
            'synthese' => $mission->cloture_synthese ?? $this->synthese($mission),
            'restes' => $mission->close_le ? [] : $this->restes($mission),
            'cloture' => $mission->close_le ? ['le' => $iso($mission->close_le), 'par' => $mission->close_par_nom, 'intacte' => $this->intacte($mission)] : null,
        ];
    }

    /**
     * Ce qui empêche encore de clore, en clair. Suppose les relations de presenter() chargées.
     *
     * @return list<string>
     */
    public function restes(Mission $mission): array
    {
        if ($mission->annulee_le !== null) {
            return ['La mission est annulée : elle n’a pas de dossier à clore.'];
        }
        if (! $mission->estInterne()) {
            return ['Cette mission est reprise d’un système externe : son dossier se clôt dans ce système.'];
        }
        $restes = $mission->rapport?->statut === 'VALIDE' ? [] : ['Le rapport de mission n’est pas validé.'];
        foreach ($mission->livrables->whereNotNull('exige_par')->where('statut', '!=', 'REMIS') as $l) {
            $restes[] = "Pièce exigée par {$l->exige_par} non remise : {$l->intitule}.";
        }
        $presence = Parametres::presence();
        foreach ($mission->ordresActifs as $o) {
            $qui = "{$o->agent->nom_complet} ({$o->reference_om})";
            $constate = fn (string $sens) => $o->passages->where('sens', $sens)->contains('resultat', 'CORROBORE');
            foreach (array_filter([
                $presence['active'] && ! $constate('ARRIVEE') ? 'arrivée non constatée' : null,
                $presence['active'] && $presence['depart'] && ! $constate('DEPART') ? 'départ non constaté' : null,
                $o->passages->contains(fn ($p) => $p->conteste_le !== null && $p->resultat === 'A_VERIFIER') ? 'contestation sans réponse' : null,
                $o->liquidation?->statut !== 'VALIDEE' ? 'liquidation non validée' : null,
                $o->preuves->contains('statut', OmPreuve::SOUMISE) ? 'preuve de mission à examiner' : null,
                $o->statut !== 'SOLDE' ? 'règlement non soldé' : null,
            ]) as $manque) {
                $restes[] = "{$qui} : {$manque}.";
            }
        }

        return $restes;
    }

    public function clore(Mission $mission, User $user): Mission
    {
        return DB::transaction(function () use ($mission, $user) {
            $mission = Mission::lockForUpdate()->findOrFail($mission->id);
            $mission->exigerEnVigueur();
            if ($mission->comprend($user)) {
                throw ValidationException::withMessages(['cloture' => ['Vous avez pris part à cette mission : la clôture de son dossier revient à une autre personne.']]);
            }
            $this->presenter($mission);   // charge le dossier
            $restes = $this->restes($mission);
            if ($restes !== []) {
                throw ValidationException::withMessages(['cloture' => $restes]);
            }
            $synthese = $this->synthese($mission);
            $le = now()->startOfSecond();
            $mission->update([
                'close_le' => $le, 'close_par_nom' => $user->name, 'cloture_synthese' => $synthese,
                'cloture_sceau' => $this->sceller($mission->id, $le->toISOString(), $user->name, $synthese),
            ]);
            AuditService::log($user, 'CLOSE_DOSSIER', 'mission', $mission->id, ['objet' => $mission->objet] + $synthese);

            return $mission;
        });
    }

    public function intacte(Mission $m): bool
    {
        return hash_equals((string) $m->cloture_sceau, $this->sceller($m->id, $m->close_le->toISOString(), $m->close_par_nom, $m->cloture_synthese));
    }

    /** Prévu contre réalisé. */
    private function synthese(Mission $mission): array
    {
        $ordres = $mission->ordresActifs;
        $demande = $mission->demandes->where('statut', 'APPROUVEE')->last();
        $rapport = $mission->rapport;
        $jours = app(CalculIndemniteService::class);

        return [
            'budget_prevu' => (int) $demande?->montant_estime, 'dont_frais_prevus' => (int) $demande?->autres_frais,
            'indemnites' => (int) $ordres->sum(fn ($o) => $o->montant_total - $o->frais_retenus),
            'frais' => $this->liquidations->fraisMission($mission),
            'regle' => (int) $ordres->flatMap->versements->where('statut', 'CONFIRME')->sum('montant'),
            'recouvre' => (int) abs($ordres->flatMap->versements->where('statut', 'RECOUVRE')->sum('montant')),
            'jours_prevus' => $jours->nbJours($mission->date_depart, $mission->date_retour),
            'jours_realises' => $rapport?->depart_reel && $rapport->retour_reel ? $jours->nbJours($rapport->depart_reel, $rapport->retour_reel) : null,
        ];
    }

    private function sceller(int $mission, string $le, string $par, array $synthese): string
    {
        // jsonb ne garde pas l'ordre des clés.
        ksort($synthese);
        $ordres = OrdreMission::where('mission_id', $mission)->whereNotIn('statut', ['REJETE', 'ANNULE'])->orderBy('id')->get(['id', 'reference_om', 'montant_total'])->map(fn ($o) => "{$o->id}:{$o->reference_om}:{$o->montant_total}")->implode(',');

        return hash_hmac('sha256', implode('|', [$mission, $le, $par, json_encode($synthese), $ordres]), (string) config('app.key'));
    }
}

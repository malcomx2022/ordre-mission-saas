<?php

namespace App\Services;

use App\Models\Bailleur;
use App\Models\Depense;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\Projet;
use Illuminate\Support\Collection;

/**
 * Règles des bailleurs, et qui supporte chaque montant.
 *
 * Une dépense hors des règles n'est pas refusée à la personne qui l'a engagée : elle reste à la
 * charge de l'organisation. Rembourser et imputer sont deux décisions distinctes.
 */
class BailleurService
{
    /** Ce qui écarte la dépense du financement, ou null. */
    public function obstacle(Depense $d, ?Projet $projet): ?string
    {
        $b = $projet?->bailleur;

        return match (true) {
            $b === null => null,
            $b->natures !== [] && ! in_array($d->nature, $b->natures, true) => "{$b->libelle} ne finance pas la nature « ".(Depense::NATURES[$d->nature] ?? $d->nature).' ».',
            $projet->date_debut !== null && $d->date_depense->lt($projet->date_debut), $projet->date_fin !== null && $d->date_depense->gt($projet->date_fin) => 'La dépense est hors de la période du projet.',
            $b->justificatif_obligatoire && $d->empreinte === null => "{$b->libelle} exige une pièce justificative.",
            default => null,
        };
    }

    /** Charge d'une dépense retenue. Le vérificateur peut l'écarter du financement, jamais l'y forcer. @return array{charge:?string, charge_motif:?string} */
    public function charge(Depense $d, ?string $ecartee): array
    {
        $projet = $d->mission->projet;
        if ($projet?->bailleur === null) {
            return ['charge' => null, 'charge_motif' => null];
        }
        $motif = $this->obstacle($d, $projet) ?? $ecartee;

        return ['charge' => $motif === null ? 'BAILLEUR' : 'ORGANISATION', 'charge_motif' => $motif];
    }

    /** Pièces exigées, ajoutées aux livrables de la mission à son autorisation. */
    public function exigerPieces(Mission $mission): void
    {
        $b = $mission->projet?->bailleur;
        foreach ($b?->pieces ?? [] as $piece) {
            $mission->livrables()->firstOrCreate(['intitule' => $piece], ['statut' => 'PREVU'])->update(['exige_par' => $b->libelle]);
        }
    }

    /**
     * Ventilation par projet financé : indemnités et frais arrêtés par les liquidations validées,
     * montants encore en cours à part.
     *
     * @return Collection<int,array<string,mixed>>
     */
    public function ventilation(): Collection
    {
        $lignes = OrdreMission::query()->join('missions as m', 'm.id', '=', 'ordre_missions.mission_id')->join('projets as p', 'p.id', '=', 'm.projet_id')
            ->leftJoin('liquidations as l', fn ($j) => $j->on('l.ordre_mission_id', '=', 'ordre_missions.id')->where('l.statut', 'VALIDEE'))
            ->whereNotNull('p.bailleur_id')->whereNull('m.annulee_le')->whereNotIn('ordre_missions.statut', ['REJETE', 'ANNULE'])
            ->groupBy('p.id')->selectRaw('p.id, count(distinct m.id) missions, count(*) ordres, coalesce(sum(l.indemnites), 0) indemnites, coalesce(sum(case when l.id is null then ordre_missions.montant_total else 0 end), 0) en_cours')
            ->toBase()->get()->keyBy('id');
        $frais = Depense::query()->join('missions as m', 'm.id', '=', 'depenses.mission_id')->join('liquidations as l', fn ($j) => $j->on('l.ordre_mission_id', '=', 'depenses.ordre_mission_id')->where('l.statut', 'VALIDEE'))
            ->where('depenses.statut', 'ACCEPTEE')->whereNotNull('m.projet_id')->groupBy('m.projet_id', 'depenses.charge')
            ->selectRaw('m.projet_id, depenses.charge, sum(depenses.montant_retenu) total')->toBase()->get();

        return Projet::with('bailleur')->whereNotNull('bailleur_id')->orderBy('code')->get()->map(function (Projet $p) use ($lignes, $frais) {
            $l = $lignes->get($p->id);
            // Sans charge fixée (dépense antérieure aux règles), la prudence la laisse à l'organisation.
            $finances = (int) $frais->where('projet_id', $p->id)->where('charge', 'BAILLEUR')->sum('total');
            $indemnites = (int) ($l->indemnites ?? 0);
            $supporte = (int) $frais->where('projet_id', $p->id)->where('charge', '!=', 'BAILLEUR')->sum('total') + ($p->bailleur->indemnites ? 0 : $indemnites);
            $impute = $finances + ($p->bailleur->indemnites ? $indemnites : 0);

            return [
                'bailleur_id' => $p->bailleur_id, 'bailleur' => $p->bailleur->libelle, 'projet_id' => $p->id, 'projet_code' => $p->code, 'projet' => $p->libelle,
                'budget' => $p->budget, 'missions' => (int) ($l->missions ?? 0), 'indemnites' => $p->bailleur->indemnites ? $indemnites : 0, 'frais' => $finances,
                'impute' => $impute, 'organisation' => $supporte, 'en_cours' => (int) ($l->en_cours ?? 0), 'reste' => $p->budget === null ? null : $p->budget - $impute,
            ];
        });
    }

    /** Dépenses d'un bailleur, avec leur pièce et la raison d'un écart : le relevé de justificatifs. */
    public function depenses(Bailleur $bailleur, ?string $du = null, ?string $au = null): Collection
    {
        return Depense::with(['mission.projet', 'ordreMission.agent'])->where('statut', 'ACCEPTEE')
            ->whereHas('mission.projet', fn ($p) => $p->where('bailleur_id', $bailleur->id))
            ->when($du, fn ($q) => $q->where('date_depense', '>=', $du))->when($au, fn ($q) => $q->where('date_depense', '<=', $au))
            ->orderBy('date_depense')->orderBy('id')->get()->map(fn (Depense $d) => [
                'id' => $d->id, 'date' => $d->date_depense->toDateString(), 'projet' => $d->mission->projet->code, 'reference_om' => $d->ordreMission->reference_om, 'agent' => $d->ordreMission->agent->nom_complet,
                'nature' => Depense::NATURES[$d->nature] ?? $d->nature, 'libelle' => $d->libelle, 'montant' => $d->montant_retenu, 'devise_origine' => $d->devise_origine, 'montant_origine' => $d->montant_origine, 'taux' => $d->taux,
                'charge' => $d->charge ?? 'ORGANISATION', 'charge_motif' => $d->charge_motif, 'piece' => $d->nom_original, 'sans_justificatif' => $d->sans_justificatif,
            ]);
    }
}

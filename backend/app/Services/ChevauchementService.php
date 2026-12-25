<?php

namespace App\Services;

use App\Models\DemandeParticipant;
use App\Models\OrdreMission;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Missions incompatibles : une même personne attendue à deux endroits, donc aussi des
 * indemnités en double. C'est une ALERTE, montrée au demandeur et aux approbateurs : la
 * décision reste humaine (deux missions peuvent se suivre dans la même journée).
 */
class ChevauchementService
{
    /**
     * @param  list<int>  $agents
     * @return list<array{agent_id:int, agent:string, nature:string, reference:string, destination:string, du:string, au:string, jours_communs:int}>
     */
    public function detecter(array $agents, CarbonInterface|string $depart, CarbonInterface|string $retour, ?int $saufMission = null, ?int $saufDemande = null): array
    {
        [$depart, $retour] = [Carbon::parse($depart)->startOfDay(), Carbon::parse($retour)->startOfDay()];
        $periode = fn ($q) => $q->whereDate('date_depart', '<=', $retour)->whereDate('date_retour', '>=', $depart);

        $ordres = OrdreMission::with(['mission', 'agent'])
            ->whereIn('agent_id', $agents)
            ->whereNotIn('statut', ['REJETE', 'ANNULE'])
            ->when($saufMission, fn ($q) => $q->where('mission_id', '!=', $saufMission))
            ->whereHas('mission', $periode)
            ->get()
            ->map(fn (OrdreMission $o) => ['agent' => $o->agent, 'nature' => 'MISSION', 'reference' => $o->reference_om, 'periode' => $o->mission]);

        $demandes = DemandeParticipant::query()
            ->whereIn('agent_id', $agents)
            ->join('demandes', 'demandes.id', '=', 'demande_participants.demande_id')
            ->where('demandes.statut', 'SOUMISE')->where('demandes.type', 'INITIALE')
            ->when($saufDemande, fn ($q) => $q->where('demandes.id', '!=', $saufDemande))
            ->whereDate('demandes.date_depart', '<=', $retour)->whereDate('demandes.date_retour', '>=', $depart)
            ->with(['agent', 'demande'])->select('demande_participants.*')->get()
            ->map(fn (DemandeParticipant $p) => ['agent' => $p->agent, 'nature' => 'DEMANDE', 'reference' => $p->demande->numero, 'periode' => $p->demande]);

        return $ordres->concat($demandes)->map(fn (array $c) => [
            'agent_id' => $c['agent']->id,
            'agent' => $c['agent']->nom_complet,
            'nature' => $c['nature'],
            'reference' => $c['reference'],
            'destination' => $c['periode']->destination,
            'du' => $c['periode']->date_depart->toDateString(),
            'au' => $c['periode']->date_retour->toDateString(),
            'jours_communs' => (int) $depart->max($c['periode']->date_depart)->diffInDays($retour->min($c['periode']->date_retour)) + 1,
        ])->sortBy('du')->values()->all();
    }
}

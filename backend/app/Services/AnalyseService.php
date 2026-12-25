<?php

namespace App\Services;

use App\Models\Demande;
use App\Models\Depense;
use App\Models\Mission;
use App\Models\Rapport;
use App\Models\SignalementExamine;
use App\Models\User;
use App\Support\Devise;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prévu contre réalisé, délais, et points à regarder.
 *
 * Un signalement est une question posée à une personne, pas une accusation ni un blocage : il
 * n'empêche aucune décision. Des règles simples et explicables, sans calcul opaque.
 */
class AnalyseService
{
    /** Un montant étonne au-delà de ce multiple de la médiane de sa nature… */
    public const FACTEUR = 3;

    /** … dès qu'il y a assez de dépenses pour qu'une médiane ait un sens. */
    public const MINIMUM_CAS = 8;

    public function __construct(private readonly CalculIndemniteService $calcul) {}

    /** @return array<string,mixed> */
    public function realise(string $du, string $au): array
    {
        $missions = $this->missions($du, $au)->with(['rapport', 'demandes' => fn ($q) => $q->where('statut', 'APPROUVEE')->orderBy('id'), 'ordresActifs.liquidation'])->orderByDesc('date_depart')->get();
        $lignes = $missions->map(function (Mission $m) {
            $prevu = $m->demandes->last();
            $liquidations = $m->ordresActifs->pluck('liquidation')->filter(fn ($l) => $l?->statut === 'VALIDEE');
            // Le réalisé ne se compare que complet : un ordre encore à liquider le fausserait.
            $complet = $m->ordresActifs->isNotEmpty() && $liquidations->count() === $m->ordresActifs->count();
            $r = $m->rapport;

            return [
                'mission_id' => $m->id, 'objet' => $m->objet, 'destination' => $m->destination, 'date_depart' => $m->date_depart->toDateString(), 'date_retour' => $m->date_retour->toDateString(),
                'jours_prevus' => $this->calcul->nbJours($m->date_depart, $m->date_retour),
                'jours_realises' => $r?->depart_reel && $r->retour_reel ? $this->calcul->nbJours($r->depart_reel, $r->retour_reel) : null,
                'prevu' => (int) $prevu?->montant_estime, 'frais_prevus' => (int) $prevu?->autres_frais,
                'realise' => $complet ? (int) $liquidations->sum('total') : null, 'frais' => $complet ? (int) $liquidations->sum('frais') : null,
            ];
        });
        $arretees = $lignes->whereNotNull('realise');
        $ids = $missions->pluck('id');

        return [
            'missions' => $lignes->count(), 'arretees' => $arretees->count(),
            'prevu' => (int) $arretees->sum('prevu'), 'realise' => (int) $arretees->sum('realise'), 'frais_prevus' => (int) $arretees->sum('frais_prevus'), 'frais' => (int) $arretees->sum('frais'),
            'delais' => $this->delais($ids),
            'natures' => Depense::where('statut', 'ACCEPTEE')->whereIn('mission_id', $ids)->groupBy('nature')->selectRaw('nature, count(*) nombre, sum(montant_retenu) total')->orderByDesc('total')->toBase()->get()
                ->map(fn ($n) => ['nature' => Depense::NATURES[$n->nature] ?? $n->nature, 'nombre' => (int) $n->nombre, 'total' => (int) $n->total])->all(),
            'lignes' => $lignes->take(200)->values()->all(),
        ];
    }

    /** Délais médians, en jours : une valeur isolée ne les déforme pas. @return array<string,?float> */
    private function delais(Collection $missions): array
    {
        $mediane = fn ($requete, string $debut, string $fin) => ($v = $requete->whereNotNull(DB::raw($debut))->whereNotNull(DB::raw($fin))
            ->selectRaw("percentile_cont(0.5) within group (order by extract(epoch from ({$fin} - {$debut})) / 86400) v")->toBase()->value('v')) === null ? null : round(max(0, (float) $v), 1);

        return [
            'approbation' => $mediane(Demande::whereIn('mission_id', $missions)->where('demandes.statut', 'APPROUVEE')->where('type', 'INITIALE'), 'demandes.soumise_le', 'demandes.decidee_le'),
            'rapport' => $mediane(Rapport::whereIn('mission_id', $missions)->join('missions as m', 'm.id', '=', 'rapports.mission_id'), 'm.date_retour::timestamp', 'rapports.soumis_le'),
            'liquidation' => $mediane(Mission::whereIn('missions.id', $missions)->join('liquidations as l', fn ($j) => $j->on('l.mission_id', '=', 'missions.id')->where('l.statut', 'VALIDEE')), 'missions.date_retour::timestamp', 'l.decidee_le'),
        ];
    }

    /** Points à regarder dans les missions de la période, examinés compris. @return Collection<int,array<string,mixed>> */
    public function signalements(string $du, string $au): Collection
    {
        $depenses = Depense::with(['mission', 'ordreMission.agent'])->where('depenses.statut', '!=', 'REFUSEE')->whereIn('mission_id', $this->missions($du, $au)->select('id'))->orderBy('id')->get();
        $medianes = Depense::where('statut', 'ACCEPTEE')->groupBy('nature')->havingRaw('count(*) >= ?', [self::MINIMUM_CAS])
            ->selectRaw('nature, percentile_cont(0.5) within group (order by montant) mediane')->toBase()->pluck('mediane', 'nature');
        $f = fn (int $n) => Devise::montant($n);
        $point = fn (string $type, string $cle, Depense $d, string $detail) => [
            'cle' => "{$type}:{$cle}", 'type' => $type, 'mission_id' => $d->mission_id, 'objet' => $d->mission->objet, 'ordre_id' => $d->ordre_mission_id, 'agent' => $d->ordreMission->agent->nom_complet, 'detail' => $detail,
        ];

        $points = collect();
        foreach ($depenses->groupBy(fn (Depense $d) => "{$d->nature}|{$d->date_depense->toDateString()}|{$d->montant}") as $semblables) {
            $premiere = $semblables->first();
            foreach ($semblables->skip(1) as $d) {
                $points->push($point('DOUBLON', "{$premiere->id}-{$d->id}", $d, "« {$d->libelle} », {$f($d->montant)} le {$d->date_depense->format('d/m/Y')}, ressemble à « {$premiere->libelle} » de {$premiere->ordreMission->agent->nom_complet} : même nature, même date, même montant."));
            }
        }
        foreach ($depenses as $d) {
            $mediane = (float) ($medianes[$d->nature] ?? 0);
            if ($mediane > 0 && $d->montant > self::FACTEUR * $mediane) {
                $points->push($point('MONTANT', (string) $d->id, $d, "« {$d->libelle} », {$f($d->montant)} : plus de ".self::FACTEUR.' fois le montant courant de cette nature ('.$f((int) round($mediane)).').'));
            }
            if ($d->date_depense->lt($d->mission->date_depart) || $d->date_depense->gt($d->mission->date_retour)) {
                $points->push($point('DATES', (string) $d->id, $d, "« {$d->libelle} », le {$d->date_depense->format('d/m/Y')}, est hors des dates de la mission (du {$d->mission->date_depart->format('d/m/Y')} au {$d->mission->date_retour->format('d/m/Y')})."));
            }
        }
        $points = $points->concat($this->incoherences($du, $au));

        $examines = SignalementExamine::whereIn('cle', $points->pluck('cle'))->get()->keyBy('cle');

        return $points->map(fn (array $p) => $p + ['examen' => ($e = $examines->get($p['cle'])) ? ['motif' => $e->motif, 'par' => $e->examine_par_nom, 'le' => $e->examine_le->toISOString()] : null])
            ->sortBy(fn (array $p) => $p['examen'] === null ? 0 : 1)->values();
    }

    /** Dates du rapport contredites par un passage constaté. */
    private function incoherences(string $du, string $au): Collection
    {
        return Rapport::with(['mission.ordresActifs' => fn ($q) => $q->with(['agent', 'passages'])])->whereIn('statut', ['SOUMIS', 'VALIDE'])->whereIn('mission_id', $this->missions($du, $au)->select('id'))
            ->whereNotNull('depart_reel')->whereNotNull('retour_reel')->get()
            ->flatMap(fn (Rapport $r) => $r->mission->ordresActifs->map(function ($o) use ($r) {
                $p = $o->passages->where('resultat', 'CORROBORE')->first(fn ($p) => $p->date_passage->lt($r->depart_reel) || $p->date_passage->gt($r->retour_reel));

                return $p === null ? null : [
                    'cle' => "RAPPORT:{$r->id}-{$p->id}", 'type' => 'RAPPORT', 'mission_id' => $r->mission_id, 'objet' => $r->mission->objet, 'ordre_id' => $o->id, 'agent' => $o->agent->nom_complet,
                    'detail' => "Passage constaté le {$p->date_passage->format('d/m/Y')} à {$p->lieu}, alors que le rapport situe la mission du {$r->depart_reel->format('d/m/Y')} au {$r->retour_reel->format('d/m/Y')}.",
                ];
            })->filter()->values());
    }

    /** Conclusion écrite de la personne qui a regardé. Elle ne change ni la dépense, ni le rapport. */
    public function examiner(array $signalement, string $motif, User $user): void
    {
        if (Mission::findOrFail($signalement['mission_id'])->comprend($user)) {
            throw ValidationException::withMessages(['signalement' => ['Vous prenez part à cette mission : cet examen revient à une autre personne.']]);
        }
        SignalementExamine::updateOrCreate(['cle' => $signalement['cle']], ['motif' => $motif, 'examine_par' => $user->id, 'examine_par_nom' => $user->name, 'examine_le' => now()]);
        AuditService::log($user, 'EXAMINE_SIGNALEMENT', 'mission', $signalement['mission_id'], ['signalement' => $signalement['cle'], 'motif' => $motif]);
    }

    private function missions(string $du, string $au)
    {
        return Mission::where('origine', 'INTERNE')->whereNull('annulee_le')->whereBetween('date_depart', [$du, $au]);
    }
}

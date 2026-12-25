<?php

namespace App\Services;

use App\Models\ExportComptable;
use App\Models\InstructionPaiement;
use App\Models\Liquidation;
use App\Models\OrdreMission;
use App\Models\Organisation;
use App\Models\PieceComptable;
use App\Models\User;
use App\Models\Versement;
use App\Support\Compteur;
use App\Support\Organisations\Contexte;
use App\Support\Parametres;
use App\Support\Pays;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Traduit les faits de l'application en écritures équilibrées, par le compte du personnel :
 *
 *   paiement confirmé       débit personnel              crédit trésorerie de l'opérateur
 *   liquidation validée     débit indemnités et frais    crédit personnel
 *   ordre soldé sans liquidation (repris ou créé hors du circuit)
 *                           débit indemnités             crédit personnel
 *   trop-perçu recouvré     débit retenue                crédit personnel
 *
 * Une fois l'ordre réglé, le compte du personnel est à zéro. Chaque fait sort UNE fois. Un fait
 * déjà exporté puis défait (liquidation annulée, par exemple) sort en contre-passation : une
 * écriture remise au comptable ne disparaît jamais.
 */
class ComptabiliteService
{
    public const ENTETES = ['Journal', 'Date', 'Pièce', 'Compte', 'Tiers', 'Libellé', 'Débit', 'Crédit', 'Centre de coût', 'Projet', 'Référence'];

    /** @return array<string,string> comptes et journaux proposés, dont un compte par opérateur du pays */
    public static function propose(): array
    {
        $operateurs = collect(Pays::operateurs())->mapWithKeys(fn ($o, string $code) => ['compte_'.strtolower($code) => config('comptabilite.compte_operateur')])->all();

        return $operateurs + config('comptabilite.propose');
    }

    /** @return array<string,string>|null plan enregistré par l'organisation */
    public function plan(): ?array
    {
        return Parametres::charger()['comptabilite'] ?? null;
    }

    /** @param  array<string,string>  $plan */
    public function enregistrerPlan(array $plan, User $user): void
    {
        $avant = $this->plan();
        Parametres::enregistrer(['comptabilite' => $plan]);
        AuditService::log($user, 'UPDATE_PLAN_COMPTABLE', 'comptabilite', null, ['avant' => $avant, 'apres' => $plan]);
    }

    /** Ce que contiendrait un export jusqu'à cette date. */
    public function apercu(string $au): array
    {
        $plan = $this->plan();
        if ($plan === null) {
            return ['nb_pieces' => 0, 'total' => 0, 'contrepassations' => 0, 'essais' => 0];
        }
        [$nouvelles, $aContrepasser] = $this->ecart($plan, $au);
        $versements = $nouvelles->where('type', 'VERSEMENT')->pluck('id');

        return [
            'nb_pieces' => $nouvelles->count() + $aContrepasser->count(),
            'total' => (int) $nouvelles->sum(fn ($p) => array_sum($p['montants'])) + (int) $aContrepasser->sum('montant'),
            'contrepassations' => $aContrepasser->count(),
            // Plateforme d'essai : ces paiements n'ont versé aucun argent.
            'essais' => InstructionPaiement::whereIn('versement_id', $versements)->where('statut', 'REUSSIE')->where('environnement', 'TEST')->count(),
        ];
    }

    public function exporter(string $au, User $user): ExportComptable
    {
        return DB::transaction(function () use ($au, $user) {
            // Deux exports demandés en même temps : le second voit les pièces du premier.
            Organisation::whereKey(Contexte::exiger())->lockForUpdate()->firstOrFail();
            $plan = $this->plan() ?? throw ValidationException::withMessages(['plan' => ['Vérifiez et enregistrez d’abord les comptes et les journaux.']]);
            [$nouvelles, $aContrepasser] = $this->ecart($plan, $au);
            if ($nouvelles->isEmpty() && $aContrepasser->isEmpty()) {
                throw ValidationException::withMessages(['jusqu_au' => ['Rien à exporter : tout ce qui est réglé jusqu’à cette date l’a déjà été.']]);
            }

            $pieces = $aContrepasser->map(fn (PieceComptable $p) => [
                'source' => "CONTREPASSATION:{$p->id}", 'date_piece' => $au, 'libelle' => Str::limit("Annulation — {$p->libelle}", 190), 'montant' => $p->montant,
                'lignes' => array_map(fn ($l) => ['debit' => $l['credit'], 'credit' => $l['debit']] + $l, $p->lignes),
            ])->values()->concat($this->ecrire($nouvelles, $plan))->sortBy([['date_piece', 'asc'], ['source', 'asc']])->values();

            foreach ($pieces as $p) {
                if (array_sum(array_column($p['lignes'], 'debit')) !== array_sum(array_column($p['lignes'], 'credit'))) {
                    throw new \LogicException("Écriture déséquilibrée : {$p['source']}");
                }
            }

            $export = ExportComptable::create([
                'numero' => Compteur::suivant('export_comptable'), 'jusqu_au' => $au, 'nb_pieces' => $pieces->count(), 'total' => $pieces->sum('montant'),
                'plan' => $plan, 'exporte_par_nom' => $user->name, 'exporte_le' => now(),
            ]);
            PieceComptable::whereKey($aContrepasser->pluck('id'))->update(['contrepassee_par' => $export->id]);
            foreach ($pieces as $rang => $p) {
                PieceComptable::create($p + ['export_id' => $export->id, 'rang' => $rang + 1]);
            }
            AuditService::log($user, 'EXPORT_COMPTABLE', 'export_comptable', $export->id, $export->only(['numero', 'nb_pieces', 'total']) + ['jusqu_au' => $au]);

            return $export;
        });
    }

    /** Fichier non importé par le comptable : ses pièces ressortiront. Le dernier export seulement. */
    public function annuler(ExportComptable $export, string $motif, User $user): ExportComptable
    {
        return DB::transaction(function () use ($export, $motif, $user) {
            Organisation::whereKey(Contexte::exiger())->lockForUpdate()->firstOrFail();
            $export->refresh();
            if ($export->annule_le !== null) {
                throw ValidationException::withMessages(['export' => ['Cet export est déjà annulé.']]);
            }
            if (ExportComptable::whereNull('annule_le')->where('numero', '>', $export->numero)->exists()) {
                throw ValidationException::withMessages(['export' => ['Seul le dernier export s’annule.']]);
            }
            $export->pieces()->update(['annulee' => true]);
            PieceComptable::where('contrepassee_par', $export->id)->update(['contrepassee_par' => null]);
            $export->update(['annule_le' => now(), 'annule_par_nom' => $user->name, 'motif_annulation' => $motif]);
            AuditService::log($user, 'CANCEL_EXPORT_COMPTABLE', 'export_comptable', $export->id, ['numero' => $export->numero, 'motif' => $motif]);

            return $export;
        });
    }

    /**
     * Lignes du fichier, dans l'ordre de ENTETES.
     *
     * @return list<list<string|int|null>>
     */
    public function lignes(ExportComptable $export): array
    {
        $lignes = [];
        foreach ($export->pieces as $p) {
            foreach ($p->lignes as $l) {
                $lignes[] = [
                    $l['journal'], $p->date_piece->format('d/m/Y'), sprintf('OM%05d-%04d', $export->numero, $p->rang), $l['compte'], self::texte($l['tiers']), self::texte($p->libelle),
                    $l['debit'] ?: null, $l['credit'] ?: null, self::texte($l['centre_cout']), self::texte($l['projet']), self::texte($l['reference']),
                ];
            }
        }

        return $lignes;
    }

    /** Une valeur saisie ne doit pas devenir une formule dans le tableur du comptable. */
    private static function texte(?string $v): ?string
    {
        $v = $v === null ? null : preg_replace('/[\r\n\t;]+/', ' ', $v);

        return $v !== null && $v !== '' && str_contains('=+-@', $v[0]) ? "'".$v : $v;
    }

    /**
     * Différence entre les faits d'aujourd'hui et les écritures en vigueur.
     *
     * @param  array<string,string>  $plan
     * @return array{0:Collection<string,array<string,mixed>>, 1:Collection<int,PieceComptable>} faits à sortir, écritures à contre-passer
     */
    private function ecart(array $plan, string $au): array
    {
        $tous = $this->faits();
        $faits = $tous->filter(fn ($f) => $f['date'] >= $plan['depuis']);
        $sorties = PieceComptable::enVigueur()->where('source', 'not like', 'CONTREPASSATION:%')->get(['id', 'source', 'libelle', 'montant', 'lignes'])->keyBy('source');
        $perimees = $sorties->reject(fn (PieceComptable $p) => isset($faits[$p->source]) && array_sum($faits[$p->source]['montants']) === $p->montant)
            // Date de reprise repoussée : ce qui est sorti avant elle reste sorti.
            ->reject(fn (PieceComptable $p) => ! isset($faits[$p->source]) && isset($tous[$p->source]));

        return [
            $faits->filter(fn ($f, $source) => $f['date'] <= $au && (! $sorties->has($source) || $perimees->has($source))),
            $perimees->values(),
        ];
    }

    /**
     * Tout ce que les livres doivent contenir aujourd'hui, sans le détail.
     *
     * @return Collection<string,array{type:string,id:int,date:string,montants:array<string,int>}>
     */
    private function faits(): Collection
    {
        $fait = fn (string $type, int $id, $date, array $montants) => ["{$type}:{$id}" => ['type' => $type, 'id' => $id, 'date' => Carbon::parse($date)->toDateString(), 'montants' => $montants]];

        $versements = Versement::whereIn('statut', ['CONFIRME', 'RECOUVRE'])->where('montant', '!=', 0)->get(['id', 'ordre_mission_id', 'statut', 'montant', 'date_paiement', 'updated_at'])->toBase();
        $faits = $versements->flatMap(fn (Versement $v) => $fait($v->statut === 'CONFIRME' ? 'VERSEMENT' : 'RECOUVREMENT', $v->id, $v->date_paiement ?? $v->updated_at, ['total' => abs((int) $v->montant)]));

        $liquidations = Liquidation::where('statut', 'VALIDEE')->get(['id', 'ordre_mission_id', 'indemnites', 'frais', 'decidee_le'])->toBase();
        $faits = $faits->union($liquidations->filter(fn (Liquidation $l) => $l->indemnites + $l->frais > 0)
            ->flatMap(fn (Liquidation $l) => $fait('LIQUIDATION', $l->id, $l->decidee_le, ['indemnites' => (int) $l->indemnites, 'frais' => (int) $l->frais])));

        // Soldé sans liquidation : la charge est ce qui a été versé, moins ce qui a été recouvré.
        $soldes = OrdreMission::where('statut', 'SOLDE')->whereDoesntHave('liquidations', fn ($l) => $l->where('statut', 'VALIDEE'))->pluck('id')->flip();
        $faits = $faits->union($versements->filter(fn (Versement $v) => $soldes->has($v->ordre_mission_id))->groupBy('ordre_mission_id')
            ->filter(fn (Collection $vs) => $vs->sum('montant') > 0)
            ->flatMap(fn (Collection $vs, int $om) => $fait('CHARGE', $om, $vs->max(fn (Versement $v) => $v->date_paiement ?? $v->updated_at), ['total' => (int) $vs->sum('montant')])));

        return $faits;
    }

    /**
     * @param  Collection<string,array<string,mixed>>  $faits
     * @param  array<string,string>  $plan
     * @return Collection<int,array<string,mixed>>
     */
    private function ecrire(Collection $faits, array $plan): Collection
    {
        $avec = ['agent', 'mission.centreCout', 'mission.projet'];
        $ids = fn (string ...$types) => $faits->whereIn('type', $types)->pluck('id');
        $versements = Versement::with(array_map(fn ($r) => "ordreMission.{$r}", $avec))->findMany($ids('VERSEMENT', 'RECOUVREMENT'))->keyBy('id');
        $liquidations = Liquidation::with(array_map(fn ($r) => "ordreMission.{$r}", $avec))->findMany($ids('LIQUIDATION'))->keyBy('id');
        $ordres = OrdreMission::with($avec)->findMany($ids('CHARGE'))->keyBy('id');

        return $faits->map(function (array $f, string $source) use ($versements, $liquidations, $ordres, $plan) {
            $v = in_array($f['type'], ['VERSEMENT', 'RECOUVREMENT'], true) ? $versements[$f['id']] : null;
            $om = $v?->ordreMission ?? ($f['type'] === 'LIQUIDATION' ? $liquidations[$f['id']]->ordreMission : $ordres[$f['id']]);
            $total = array_sum($f['montants']);
            [$journal, $libelle, $debits, $credit] = match ($f['type']) {
                'VERSEMENT' => [$plan['journal_paiement'], $v->type === 'AVANCE' ? 'Avance' : 'Solde', [$plan['compte_personnel'] => $total], $plan['compte_'.strtolower($v->operateur)] ?? throw ValidationException::withMessages(['plan' => ["Indiquez le compte de trésorerie {$v->operateur}, puis enregistrez les comptes."]])],
                'RECOUVREMENT' => [$plan['journal_operations'], 'Trop-perçu recouvré', [$plan['compte_retenue'] => $total], $plan['compte_personnel']],
                'LIQUIDATION' => [$plan['journal_operations'], 'Liquidation', $this->charges($plan, $f['montants']), $plan['compte_personnel']],
                default => [$plan['journal_operations'], 'Indemnités de mission', [$plan['compte_indemnites'] => $total], $plan['compte_personnel']],
            };
            $commun = [
                'journal' => $journal, 'tiers' => $om->agent->matricule ?? $om->agent->nom_complet, 'centre_cout' => $om->mission?->centreCout?->code, 'projet' => $om->mission?->projet?->code,
                'reference' => $v?->reference_operateur ?? $om->reference_om,
            ];
            $lignes = [];
            foreach ($debits as $compte => $montant) {
                $lignes[] = $commun + ['compte' => (string) $compte, 'debit' => $montant, 'credit' => 0];
            }
            $lignes[] = $commun + ['compte' => (string) $credit, 'debit' => 0, 'credit' => $total];

            return ['source' => $source, 'date_piece' => $f['date'], 'libelle' => Str::limit("{$libelle} {$om->reference_om} {$om->agent->nom_complet}", 190), 'montant' => $total, 'lignes' => $lignes];
        })->values();
    }

    /** Indemnités et frais, regroupés s'ils partagent un compte. */
    private function charges(array $plan, array $montants): array
    {
        $lignes = [];
        foreach (['indemnites' => 'compte_indemnites', 'frais' => 'compte_frais'] as $m => $compte) {
            if ($montants[$m] > 0) {
                $lignes[$plan[$compte]] = ($lignes[$plan[$compte]] ?? 0) + $montants[$m];
            }
        }

        return $lignes;
    }
}

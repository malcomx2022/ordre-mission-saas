<?php

namespace App\Services;

use App\Models\OmPreuve;
use App\Models\OrdreMission;
use App\Models\TypePriseEnCharge;
use App\Support\CategorieIndice;
use Illuminate\Support\Collection;

/**
 * Lignes du tableau de l'état de paiement, telles qu'elles sont imprimées.
 *
 * Cette construction sert deux fois, et c'est le point : le récapitulatif
 * l'exécute pour FIGER le tableau dans l'état (colonne `lignes`), et le
 * générateur de PDF ne fait ensuite que relire cet instantané. Le document
 * signé ne peut donc plus diverger de ce qui a été présenté au signataire.
 *
 * Elle reste appelable à la volée pour les états antérieurs à l'instantané,
 * qui n'en portent pas.
 */
class LignesEtatPaiement
{
    /** Formulations de la colonne MOTIF de l'état officiel ; à défaut, le libellé de l'organisation. */
    private const MOTIFS = [
        'UN_REPAS' => 'Mission à 1 repas',
        'DEUX_REPAS' => 'Mission à 2 repas',
        'JOURNEE_COMPLETE' => 'Mission complète',
    ];

    /**
     * Le tableau des bénéficiaires de la mission, prêt à l'impression.
     *
     * @return list<array<string,mixed>>
     */
    public static function pourMission(int $missionId): array
    {
        $ordres = OrdreMission::with('agent')
            ->where('mission_id', $missionId)
            ->whereNotIn('statut', ['REJETE', 'ANNULE'])
            ->orderBy('id')
            ->get();

        return $ordres->map(fn (OrdreMission $om) => self::ligne($om))->values()->all();
    }

    /**
     * Le tableau d'une sélection d'OM (état des reliquats : les OM justifiés),
     * chaque ligne portant ses preuves ACCEPTÉES (référence, date, empreinte du
     * fichier) : la pièce jointe à l'état est identifiée dans le document figé.
     *
     * @param  Collection<int,OrdreMission>  $ordres
     * @return list<array<string,mixed>>
     */
    public static function pourOrdres(Collection $ordres, bool $avecPreuves = false): array
    {
        $ordres = $ordres->sortBy('id')->values();
        $ordres->loadMissing($avecPreuves ? ['agent', 'preuves'] : ['agent']);

        return $ordres->map(function (OrdreMission $om) use ($avecPreuves) {
            $ligne = self::ligne($om);

            if ($avecPreuves) {
                $ligne['preuves'] = $om->preuves
                    ->where('statut', OmPreuve::ACCEPTEE)
                    ->sortBy('id')
                    ->map(fn (OmPreuve $p) => [
                        'id' => $p->id,
                        'reference' => $p->reference,
                        'date_realisation' => $p->date_realisation?->format('Y-m-d'),
                        'mime' => $p->mime,
                        'nom' => $p->nom_original,
                        'empreinte' => $p->empreinte,
                    ])->values()->all();
            }

            return $ligne;
        })->all();
    }

    /**
     * Bénéficiaire écarté de l'état des reliquats faute de preuve acceptée.
     *
     * @return array<string,mixed>
     */
    public static function exclu(OrdreMission $om): array
    {
        $agent = $om->agent;

        return [
            'numero' => $om->reference_om,
            'beneficiaire' => $agent ? trim("{$agent->nom} {$agent->prenoms}") : '—',
            'reliquat' => self::fmt((int) $om->reliquat),
            'reliquat_brut' => (int) $om->reliquat,
        ];
    }

    /** @return array<string,mixed> */
    private static function ligne(OrdreMission $om): array
    {
        $agent = $om->agent;

        return [
            'numero' => $om->reference_om,
            // Un agent supprimé de la base ne doit pas faire échouer l'édition
            // de l'état : la ligne reste, l'identité manquante est signalée.
            'beneficiaire' => $agent ? trim("{$agent->nom} {$agent->prenoms}") : '—',
            'structure' => 'Ordres de mission',
            'grade_indice' => self::grade($om->categorie, $agent?->indice),
            'detail' => self::detail($om),
            'total' => self::fmt((int) $om->montant_total),
            'avance' => self::fmt((int) $om->avance),
            'reliquat' => self::fmt((int) $om->reliquat),
            'contact' => self::telephone($agent?->telephone),
            // Valeurs brutes : elles permettent de recouper l'instantané avec
            // les totaux scellés sans avoir à reparser les chaînes formatées.
            'montant_total_brut' => (int) $om->montant_total,
            'avance_brut' => (int) $om->avance,
            'reliquat_brut' => (int) $om->reliquat,
        ];
    }

    /**
     * Sous-lignes par type de prise en charge (colonnes MOTIF / TAUX-JOUR /
     * NBRE DE JOURS / TOTAL PARTIEL).
     *
     * @return list<array<string,mixed>>
     */
    private static function detail(OrdreMission $om): array
    {
        $detail = collect($om->lignes_per_diem ?? [])->map(fn (array $l) => [
            'motif' => self::motif($l['type']),
            'taux' => self::fmt((int) $l['taux']),
            'nb_jours' => (int) $l['nb_jours'],
            'partiel' => self::fmt((int) $l['montant']),
        ])->values()->all();

        $frais = (int) $om->frais_retenus;
        if ($frais > 0) {
            $detail[] = ['motif' => 'Frais justifiés', 'taux' => '-', 'nb_jours' => '-', 'partiel' => self::fmt($frais)];
        }

        if ($detail !== []) {
            return $detail;
        }

        // Per diem non détaillé : une seule sous-ligne, taux reconstitué.
        return [[
            'motif' => self::motif($om->type_prise_en_charge),
            'taux' => self::fmt($om->nb_jours > 0 ? intdiv((int) $om->montant_total, $om->nb_jours) : 0),
            'nb_jours' => (int) $om->nb_jours,
            'partiel' => self::fmt((int) $om->montant_total),
        ]];
    }

    private static function motif(?string $type): string
    {
        return self::MOTIFS[$type] ?? TypePriseEnCharge::where('code', $type)->value('libelle') ?? (string) $type;
    }

    /** Colonne GRADE/INDICE de l'état : « ≥ 800 » / « 400-799 » / « < 400 ». */
    private static function grade(string $categorie, ?int $indice): string
    {
        return CategorieIndice::plage($categorie, $indice);
    }

    /** Téléphone en groupes de 2, comme sur l'état officiel (01 90 00 00 01). */
    private static function telephone(?string $numero): string
    {
        if (empty($numero)) {
            return '—';
        }

        return trim(implode(' ', str_split((string) preg_replace('/\D/', '', $numero), 2)));
    }

    /** Un montant nul s'imprime « - », comme sur l'état de référence. */
    public static function fmt(int $n): string
    {
        return $n === 0 ? '-' : number_format($n, 0, ',', ' ');
    }
}

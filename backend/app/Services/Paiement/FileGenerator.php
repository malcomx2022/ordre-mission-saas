<?php

namespace App\Services\Paiement;

use App\Models\EtatPaiement;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\User;
use App\Models\Versement;
use App\Services\AuditService;
use App\Services\Paiement\Concerns\NormaliseBeneficiaire;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Base des générateurs de fichiers de paiement (mode GÉNÉRATION).
 *
 * Pilote, dans une transaction, tout le flux de génération d'un lot :
 *   1. sélection du périmètre (mission × tranche × opérateur, statut != CONFIRME) ;
 *   2. construction du fichier au format opérateur (délégué à la sous-classe) ;
 *   3. création/maj du lot en statut GENERE ;
 *   4. passage des versements inclus au statut GENERE ;
 *   5. journalisation d'audit.
 *
 * Idempotence : un lot CONFIRME ne peut pas être régénéré (anti-double-paiement).
 */
abstract class FileGenerator
{
    use NormaliseBeneficiaire;

    /** Opérateur traité par le générateur ('MTN' | 'MOOV'). */
    abstract protected function operateur(): string;

    /** Séquence du lot en cours de génération (1 = initial, 2.. = complémentaire). */
    protected int $sequence = 1;

    /**
     * Refuse de produire un fichier de paiement tant que l'état DE LA TRANCHE
     * visée n'est pas définitivement validé par le Directeur Général.
     *
     * Le périmètre payable est déjà borné en amont — scopeEligiblesLot n'accepte
     * que des OM VALIDE avec l'état de leur tranche validé. Ce contrôle est une
     * SECONDE barrière, posée juste avant l'écriture du fichier : c'est le point
     * où une erreur devient un virement, et il ne doit pas dépendre d'une seule
     * règle, fût-elle correcte.
     *
     * Une mission sans AUCUN état relève d'une reprise de données : on laisse
     * alors le périmètre par OM faire foi, comme avant l'introduction des états.
     */
    private function exigerEtatValide(Mission $mission, string $tranche): void
    {
        if (! EtatPaiement::where('mission_id', $mission->id)->exists()) {
            return;
        }

        $etat = EtatPaiement::where('mission_id', $mission->id)
            ->where('tranche', $tranche)
            ->first();

        if (! $etat?->estValide()) {
            $libelle = $tranche === 'AVANCE' ? 'des avances' : 'des reliquats';
            $statut = $etat?->statut ?? 'non établi';

            throw ValidationException::withMessages([
                'etat' => [
                    "L'état de paiement {$libelle} de cette mission est « {$statut} » : "
                    .'la génération des fichiers exige sa validation finale par le Directeur Général.',
                ],
            ]);
        }
    }

    /**
     * Construit le fichier sur le disque et renvoie ses métadonnées.
     *
     * @param  Collection<int,Versement>  $versements
     * @return array{chemin:string, nom_fichier:string, nb_lignes:int, montant_total:int}
     */
    abstract protected function construireFichier(Mission $mission, string $tranche, Collection $versements): array;

    /**
     * Génère (ou régénère) le lot de la mission/tranche pour cet opérateur.
     *
     * @return array{lot:LotPaiement, chemin:string}
     */
    public function generer(int $missionId, string $tranche, User $user): array
    {
        return DB::transaction(function () use ($missionId, $tranche, $user) {
            // Verrou de la MISSION avant toute lecture. Sous InnoDB (REPEATABLE READ), la
            // première lecture simple fige l'instantané de la transaction : une lecture
            // non verrouillante ici laisserait eligiblesLot voir des versements GENERE
            // qu'une confirmation concurrente vient de passer CONFIRME (double paiement).
            // Verrouiller la mission sérialise aussi les générations concurrentes, même
            // quand aucun lot n'existe encore.
            $mission = Mission::lockForUpdate()->findOrFail($missionId);

            // Dernier lot de la clé (mission, tranche, opérateur).
            $lot = LotPaiement::where('mission_id', $missionId)
                ->where('tranche', $tranche)
                ->where('operateur', $this->operateur())
                ->orderByDesc('sequence')
                ->lockForUpdate()
                ->first();

            $this->exigerEtatValide($mission, $tranche);

            // Idempotence : les versements CONFIRME sont exclus du périmètre.
            // Lecture VERROUILLANTE : elle lit la dernière version validée des versements et
            // les retient jusqu'à la fin de la génération (un amendement concurrent attend).
            $versements = Versement::eligiblesLot($missionId, $tranche, $this->operateur())->lockForUpdate()->get();

            if ($versements->isEmpty()) {
                throw ValidationException::withMessages([
                    'lot' => [$lot?->statut === 'TRANSMIS'
                        ? 'Ce lot est chez le prestataire de paiement : attendez ses réponses.'
                        : ($lot?->statut === 'CONFIRME'
                        ? 'Ce lot est déjà confirmé et aucun nouveau versement n\'est payable : régénération interdite (anti-double-paiement).'
                        : 'Aucun versement éligible (non confirmé) pour ce lot.')],
                ]);
            }

            // Un lot CONFIRME ou TRANSMIS n'est jamais réécrit : les versements devenus payables
            // depuis partent dans un lot COMPLÉMENTAIRE (séquence suivante). Un lot
            // GENERE ou ERREUR, lui, est régénéré sur place.
            $this->sequence = $lot === null ? 1 : ($lot->fige() ? $lot->sequence + 1 : $lot->sequence);

            $meta = $this->construireFichier($mission, $tranche, $versements);

            $lot = LotPaiement::updateOrCreate(
                ['mission_id' => $missionId, 'tranche' => $tranche, 'operateur' => $this->operateur(), 'sequence' => $this->sequence],
                [
                    'statut' => 'GENERE',
                    'nom_fichier' => $meta['chemin'],
                    'nb_lignes' => $meta['nb_lignes'],
                    'montant_total' => $meta['montant_total'],
                    'genere_le' => now(),
                    'genere_par' => $user->id,
                    'confirme_le' => null,
                    'confirme_par' => null,
                ],
            );

            // Un versement rattaché à ce lot mais absent du nouveau fichier (opérateur
            // changé, trop-perçu…) est détaché : sinon la confirmation du lot le rendrait
            // inéligible à vie (seconde barrière de scopeEligiblesLot).
            Versement::where('lot_id', $lot->id)
                ->whereNotIn('id', $versements->pluck('id'))
                ->where('statut', '!=', 'CONFIRME')
                ->update([
                    'lot_id' => null,
                    'statut' => DB::raw("CASE WHEN statut = 'GENERE' THEN 'EN_ATTENTE' ELSE statut END"),
                ]);

            // Seconde barrière : un versement CONFIRME n'est jamais rattaché à un autre lot.
            $rattaches = Versement::whereIn('id', $versements->pluck('id'))
                ->whereNotIn('statut', ['CONFIRME', 'ANNULE', 'A_RECOUVRER', 'RECOUVRE'])
                ->update(['lot_id' => $lot->id, 'statut' => 'GENERE']);

            if ($rattaches !== $versements->count()) {
                throw ValidationException::withMessages([
                    'lot' => ['Des versements ont changé de statut pendant la génération : relancez-la.'],
                ]);
            }

            AuditService::log($user, 'GENERATE_LOT', 'lot_paiement', $lot->id, [
                'mission' => $mission->destination,
                'tranche' => $tranche,
                'operateur' => $this->operateur(),
                'sequence' => $this->sequence,
                'nb_lignes' => $meta['nb_lignes'],
                'montant_total' => $meta['montant_total'],
                'fichier' => $meta['chemin'],
            ]);

            return ['lot' => $lot, 'chemin' => $meta['chemin']];
        });
    }
}

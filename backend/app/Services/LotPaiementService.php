<?php

namespace App\Services;

use App\Models\EtatPaiement;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\OrdreMission;
use App\Models\User;
use App\Models\Versement;
use App\Services\Paiement\ListeFileGenerator;
use App\Services\Paiement\MoovFileGenerator;
use App\Services\Paiement\MtnFileGenerator;
use App\Support\Parametres;
use App\Support\Pays;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des lots de paiement : génération du fichier, puis dépôt et confirmation manuels.
 * Un lot généré peut aussi être TRANSMIS à un prestataire de paiement (TransmissionService) :
 * il ne se régénère, ne se confirme et ne se marque alors plus à la main.
 *
 * Un lot = 1 mission × 1 tranche [AVANCE|RELIQUAT] × 1 opérateur du pays.
 * Idempotence : un versement CONFIRME n'est jamais réinclus dans un nouveau fichier.
 */
class LotPaiementService
{
    public function __construct(
        private readonly MtnFileGenerator $mtnGenerator,
        private readonly MoovFileGenerator $moovGenerator,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Bénéficiaires éligibles d'un lot : versements de la tranche/opérateur au statut
     * != CONFIRME, dont l'OM n'est ni rejeté ni annulé.
     */
    public function previsualiser(int $missionId, string $tranche, string $operateur, ?User $payeur = null): array
    {
        $mission = Mission::findOrFail($missionId);
        $versements = Versement::eligiblesLot($missionId, $tranche, $operateur)->get();

        $lignes = $versements->map(fn (Versement $v) => [
            'versement_id' => $v->id,
            'reference_om' => $v->ordreMission->reference_om,
            'beneficiaire' => $v->ordreMission->agent->nom_complet,
            'telephone' => $v->telephone,
            'montant' => $v->montant,
        ])->values();

        return [
            'mission_id' => $mission->id,
            'mission' => $mission->objet.' — '.$mission->destination,
            'tranche' => $tranche,
            'operateur' => $operateur,
            // Part d'avance réelle de la mission (et non le réglage courant).
            'part_avance' => $mission->partAvanceReelle(),
            // Opérateur désactivé dans Paramètres › Paiements : aperçu possible, génération refusée.
            'operateur_actif' => Parametres::operateurActif($operateur),
            'nb_lignes' => $lignes->count(),
            'total' => (int) $lignes->sum('montant'),
            // Reliquats retenus faute de preuve de mission acceptée (ou acceptée
            // après la signature de l'état des reliquats). Cf. docs/preuves-mission.md.
            'sans_preuve' => $tranche === 'RELIQUAT' ? $this->reliquatsSansPreuve($missionId, $operateur) : 0,
            // Reliquats justifiés retenus parce que l'avance de l'OM n'est pas encore versée.
            'avance_non_versee' => $tranche === 'RELIQUAT' ? $this->reliquatsAvanceNonVersee($missionId, $operateur) : 0,
            // Payeur non bénéficiaire : référence de l'OM du compte courant dans ce lot (génération refusée).
            'vous_beneficiaire' => $this->omDuPayeur($versements, $payeur),
            'beneficiaires' => $lignes,
        ];
    }

    /**
     * Reliquats à payer de la mission × opérateur que le verrou des preuves
     * retient : OM vivant, reliquat positif non réglé, mais non justifié.
     */
    private function reliquatsSansPreuve(int $missionId, string $operateur): int
    {
        $etat = EtatPaiement::where('mission_id', $missionId)
            ->where('tranche', EtatPaiement::TRANCHE_RELIQUAT)
            ->first();
        $references = $etat?->referencesOm();

        return Versement::where('type', 'RELIQUAT')
            ->where('operateur', $operateur)
            ->whereIn('statut', ['EN_ATTENTE', 'GENERE'])
            ->where('montant', '>', 0)
            ->whereHas('ordreMission', fn ($q) => $q->where('mission_id', $missionId)
                ->whereNotIn('statut', ['REJETE', 'ANNULE'])
                ->where(fn ($qq) => $qq
                    ->whereNot(fn ($j) => $j->justifies())
                    ->when($references !== null, fn ($w) => $w->orWhereNotIn('reference_om', $references))))
            ->count();
    }

    /**
     * Reliquats justifiés (hors verrou des preuves) que retient le seul ordre
     * des tranches : l'avance de l'OM n'est pas encore confirmée.
     */
    private function reliquatsAvanceNonVersee(int $missionId, string $operateur): int
    {
        return Versement::where('type', 'RELIQUAT')
            ->where('operateur', $operateur)
            ->whereIn('statut', ['EN_ATTENTE', 'GENERE'])
            ->where('montant', '>', 0)
            ->whereHas('ordreMission', fn ($q) => $q->where('mission_id', $missionId)
                ->whereNotIn('statut', ['REJETE', 'ANNULE'])
                ->justifies()
                ->whereNot(fn ($qq) => $qq->avanceReglee()))
            ->count();
    }

    /**
     * Génère (ou régénère) le fichier d'un lot en déléguant au générateur autonome
     * de l'opérateur (qui pilote périmètre, lot GENERE, statuts versements, idempotence).
     *
     * @return array{lot:LotPaiement, chemin:string}
     */
    public function generer(int $missionId, string $tranche, string $operateur, User $user): array
    {
        self::exigerOperateurActif($operateur);
        $this->exigerPayeurNonBeneficiaire(
            Versement::eligiblesLot($missionId, $tranche, $operateur)->get(), $user, 'sa génération',
        );

        // Le format validé d'un opérateur ne vaut que dans le pays où il l'a été.
        $generateur = match (Pays::operateurs()[$operateur]['format']) {
            'MTN' => $this->mtnGenerator,
            'MOOV' => $this->moovGenerator,
            default => new ListeFileGenerator($operateur),
        };

        return $generateur->generer($missionId, $tranche, $user);
    }

    /**
     * Payeur non bénéficiaire (pendant de la règle des signataires, cf.
     * EtatPaiementService) : on ne génère ni ne confirme un lot où l'on est soi-même
     * payé, et l'on ne constate pas le recouvrement de son propre trop-perçu. La
     * personne est reconnue par la fiche agent de son compte (`users.agent_id`).
     *
     * @param  iterable<Versement>  $versements
     */
    public function exigerPayeurNonBeneficiaire(iterable $versements, User $user, string $action): void
    {
        $reference = $this->omDuPayeur($versements, $user);
        if ($reference !== null) {
            throw ValidationException::withMessages([
                'payeur' => ["Vous êtes bénéficiaire de ce paiement (OM {$reference}) : {$action} revient à une autre personne."],
            ]);
        }
    }

    /**
     * Référence de l'OM du compte parmi ces versements, s'il y figure.
     *
     * @param  iterable<Versement>  $versements
     */
    private function omDuPayeur(iterable $versements, ?User $user): ?string
    {
        if ($user?->agent_id === null) {
            return null;
        }
        foreach ($versements as $v) {
            $om = $v->ordreMission;
            if ($om !== null && (int) $om->agent_id === (int) $user->agent_id) {
                return $om->reference_om;
            }
        }

        return null;
    }

    /**
     * Paramètres › Paiements : un opérateur désactivé n'est plus ouvert à la
     * génération (lots déjà générés : confirmation et passage en erreur restent possibles).
     */
    public static function exigerOperateurActif(string $operateur): void
    {
        if (! Parametres::operateurActif($operateur)) {
            throw ValidationException::withMessages([
                'operateur' => "Les paiements {$operateur} sont désactivés dans les Paramètres : aucun fichier ne peut être généré.",
            ]);
        }
    }

    /**
     * Confirmation manuelle après dépôt réussi sur la plateforme opérateur.
     * Lot + versements -> CONFIRME, date_paiement renseignée.
     *
     * Rapprochement d'un relevé (RapprochementService) : les versements en échec sortent du lot
     * et redeviennent payables dans un lot complémentaire ; les autres portent la référence de
     * l'opérateur.
     *
     * @param  list<int>  $echecs  versements que l'opérateur n'a pas payés
     * @param  array<int,string>  $references  versement => transaction de l'opérateur
     */
    public function confirmer(LotPaiement $lot, User $user, array $echecs = [], array $references = []): LotPaiement
    {
        $lot = DB::transaction(function () use ($lot, $user, $echecs, $references) {
            $lot = LotPaiement::lockForUpdate()->findOrFail($lot->id);

            // Seul un lot GÉNÉRÉ se confirme : un lot déjà confirmé (anti-double-
            // paiement) comme un lot en erreur (dépôt échoué → régénérer d'abord)
            // sont refusés. La confirmation atteste d'un dépôt réussi du fichier courant.
            if ($lot->statut !== 'GENERE') {
                throw ValidationException::withMessages([
                    'lot' => ["Ce lot est au statut « {$lot->statut} » : seul un lot généré peut être confirmé (régénérez-le si nécessaire)."],
                ]);
            }

            $this->exigerPayeurNonBeneficiaire(
                Versement::with('ordreMission')->where('lot_id', $lot->id)->where('statut', 'GENERE')->get(),
                $user, 'sa confirmation',
            );

            $now = now();

            Versement::with('ordreMission.agent')->where('lot_id', $lot->id)->where('statut', 'GENERE')->whereIn('id', $echecs)->get()
                ->each(fn (Versement $v) => $this->remettreAPayer($v, ['lot_id' => null]));
            foreach ($references as $id => $reference) {
                Versement::where('lot_id', $lot->id)->where('statut', 'GENERE')->whereKey($id)->update(['reference_operateur' => $reference]);
            }

            // OM concernés par ce lot, avant la mise à jour des statuts.
            $omIds = Versement::where('lot_id', $lot->id)->pluck('ordre_mission_id')->unique();

            // Seuls les versements GENERE figurent dans le fichier déposé : un versement
            // remis EN_ATTENTE (lot passé en erreur, opérateur changé) ou passé en
            // A_RECOUVRER depuis n'a pas été payé et ne doit pas être confirmé.
            Versement::where('lot_id', $lot->id)
                ->where('statut', 'GENERE')
                ->update(['statut' => 'CONFIRME', 'date_paiement' => $now]);

            foreach ($omIds as $omId) {
                OrdreMission::solderSiRegle($omId);
            }

            $lot->update([
                'statut' => 'CONFIRME',
                'confirme_le' => $now,
                'confirme_par' => $user->id,
            ]);

            AuditService::log($user, 'CONFIRM_LOT', 'lot_paiement', $lot->id, [
                'tranche' => $lot->tranche,
                'operateur' => $lot->operateur,
                'montant_total' => $lot->montant_total,
                'date_paiement' => $now->toISOString(),
            ] + ($echecs === [] ? [] : ['nb_echecs' => count($echecs)]));

            return $lot->fresh();
        });

        // Notification hors transaction (sync queue) : le lot est définitivement confirmé.
        $this->notifications->lotConfirme($lot->load('mission'));

        return $lot;
    }

    /** Non payé : le versement attend de nouveau, avec les coordonnées COURANTES de l'agent. */
    public function remettreAPayer(Versement $v, array $champs = []): void
    {
        $agent = $v->ordreMission?->agent;
        $v->update($champs + [
            'statut' => 'EN_ATTENTE',
            'telephone' => $agent->telephone ?? $v->telephone,
            'operateur' => $agent->operateur ?? $v->operateur,
        ]);
    }

    /** Marque un lot en ERREUR (autorise une régénération ultérieure). */
    public function marquerErreur(LotPaiement $lot, User $user): LotPaiement
    {
        $lot = DB::transaction(function () use ($lot) {
            // Garde relue sous verrou, comme confirmer() : l'instance reçue peut être
            // périmée (lot confirmé entre-temps par un autre agent) ; écrire ERREUR
            // sur un lot CONFIRME rouvrirait un paiement déjà effectué.
            $lot = LotPaiement::lockForUpdate()->findOrFail($lot->id);

            if ($lot->statut === 'CONFIRME') {
                throw ValidationException::withMessages([
                    'lot' => ['Un lot confirmé ne peut pas être marqué en erreur.'],
                ]);
            }
            // Des paiements sont peut-être partis : seules les réponses du prestataire tranchent.
            if ($lot->statut === 'TRANSMIS') {
                throw ValidationException::withMessages([
                    'lot' => ['Ce lot est chez le prestataire de paiement : suivez ses instructions une par une.'],
                ]);
            }

            $lot->update(['statut' => 'ERREUR']);

            // Le dépôt a échoué : rien n'a été payé. Les versements du lot redeviennent
            // EN_ATTENTE (amendables, mis à jour par le référentiel agent) et reprennent
            // les coordonnées COURANTES de l'agent — un numéro corrigé après l'échec
            // part ainsi dans le fichier régénéré.
            Versement::with('ordreMission.agent')
                ->where('lot_id', $lot->id)
                ->where('statut', 'GENERE')
                ->get()
                ->each(fn (Versement $v) => $this->remettreAPayer($v));

            return $lot;
        });

        AuditService::log($user, 'ERROR_LOT', 'lot_paiement', $lot->id, [
            'tranche' => $lot->tranche,
            'operateur' => $lot->operateur,
        ]);

        return $lot->fresh();
    }

    /**
     * Régularisations : versements de reliquat basculés en A_RECOUVRER (trop-perçu
     * après amendement) ou déjà RECOUVRE. Le montant à récupérer est la valeur
     * absolue du reliquat négatif. Cf. docs/amendement-om.md.
     *
     * @param  array<string,mixed>  $filtres
     * @return array<int,array<string,mixed>>
     */
    public function regularisations(array $filtres = [], int $perPage = 20): array
    {
        // Périmètre commun (mission + recherche), avant le filtre par statut :
        // le « reste à recouvrer » doit rester global à ce périmètre, quel que
        // soit l'onglet (à recouvrer / recouvrés) affiché.
        $base = Versement::query()->whereIn('statut', ['A_RECOUVRER', 'RECOUVRE']);

        if (! empty($filtres['mission_id'])) {
            $base->whereHas('ordreMission', fn ($o) => $o->where('mission_id', (int) $filtres['mission_id']));
        }
        if (! empty($filtres['search'])) {
            $terme = '%'.$filtres['search'].'%';
            $base->whereHas('ordreMission', fn ($o) => $o
                ->where('reference_om', 'ilike', $terme)
                ->orWhereHas('agent', fn ($a) => $a->where('nom', 'ilike', $terme)->orWhere('prenoms', 'ilike', $terme))
                ->orWhereHas('mission', fn ($m) => $m->where('objet', 'ilike', $terme)->orWhere('destination', 'ilike', $terme)));
        }

        // montant d'un A_RECOUVRER est négatif : la somme l'est aussi → valeur absolue.
        $totalARecouvrer = abs((int) (clone $base)->where('statut', 'A_RECOUVRER')->sum('montant'));

        $liste = clone $base;
        if (! empty($filtres['statut']) && in_array($filtres['statut'], ['A_RECOUVRER', 'RECOUVRE'], true)) {
            $liste->where('statut', $filtres['statut']);
        }

        $page = $liste->with(['ordreMission.agent', 'ordreMission.mission'])
            ->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Versement $v) => [
                'versement_id' => $v->id,
                'ordre_mission_id' => $v->ordre_mission_id,
                'reference_om' => $v->ordreMission->reference_om,
                'beneficiaire' => $v->ordreMission->agent->nom_complet,
                'mission' => $v->ordreMission->mission->objet.' — '.$v->ordreMission->mission->destination,
                'operateur' => $v->operateur,
                'telephone' => $v->telephone,
                'montant_a_recouvrer' => abs((int) $v->montant),
                'statut' => $v->statut,
                'date_regularisation' => $v->date_paiement?->toISOString(),
            ]);

        // Paginateur « à plat » (data + current_page/last_page/total…) + le total global.
        return $page->toArray() + ['total_a_recouvrer' => $totalARecouvrer];
    }

    /**
     * Marque une régularisation comme recouvrée (retenue appliquée par la RH).
     * Constat manuel : l'application ne réalise pas la retenue sur salaire.
     */
    public function marquerRecouvre(Versement $versement, User $user): Versement
    {
        if ($versement->statut !== 'A_RECOUVRER') {
            throw ValidationException::withMessages([
                'versement' => ["Ce versement est au statut « {$versement->statut} » : seule une régularisation « à recouvrer » peut être marquée recouvrée."],
            ]);
        }

        $this->exigerPayeurNonBeneficiaire([$versement->loadMissing('ordreMission')], $user, 'le constat de son recouvrement');

        DB::transaction(function () use ($versement) {
            $versement->update(['statut' => 'RECOUVRE', 'date_paiement' => now()]);
            OrdreMission::solderSiRegle($versement->ordre_mission_id);
        });

        AuditService::log($user, 'RECOUVRER_VERSEMENT', 'versement', $versement->id, [
            'montant_recouvre' => abs((int) $versement->montant),
            'ordre_mission_id' => $versement->ordre_mission_id,
        ]);

        return $versement->fresh();
    }
}

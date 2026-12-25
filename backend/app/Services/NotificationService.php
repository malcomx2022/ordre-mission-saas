<?php

namespace App\Services;

use App\Jobs\SendNotification;
use App\Models\Approbation;
use App\Models\Demande;
use App\Models\Depense;
use App\Models\EtatPaiement;
use App\Models\InstructionPaiement;
use App\Models\Liquidation;
use App\Models\LotPaiement;
use App\Models\Mission;
use App\Models\Notification;
use App\Models\OrdreMission;
use App\Models\Pointage;
use App\Models\Rapport;
use App\Models\User;
use App\Support\NotificationContenu;
use App\Support\Parametres;
use App\Support\Permissions;

/**
 * Notifications e-mail des handoffs internes du workflow.
 *
 * Note : dans le nouveau modèle, les agents (bénéficiaires) ne sont PAS des comptes
 * utilisateurs et n'ont pas d'e-mail. Les notifications ciblent donc les utilisateurs
 * applicatifs selon la permission qui les rend responsables de l'étape suivante
 * (paiements.generer, om.retranscrire, om.valider / om.viser / om.approuver…).
 */
class NotificationService
{
    /** Signature attendue d'un rôle du circuit → permission qui la porte. */
    private const SIGNATURE_PAR_ROLE = [
        User::ROLE_CONTROLEUR => 'om.valider',
        User::ROLE_DAF => 'om.viser',
        User::ROLE_DG => 'om.approuver',
    ];

    /** OM validé : l'agent financier peut préparer le paiement. */
    public function omValide(OrdreMission $ordre): void
    {
        $this->notifier(['paiements.generer'], 'om_valide', [
            'reference_om' => $ordre->reference_om,
            'beneficiaire' => $ordre->agent?->nom_complet ?? '—',
            'montant' => number_format($ordre->montant_total, 0, ',', ' '),
        ]);
    }

    /** OM rejeté : le gestionnaire OM est informé. */
    public function omRejete(OrdreMission $ordre): void
    {
        $this->notifier(['om.retranscrire'], 'om_rejete', [
            'reference_om' => $ordre->reference_om,
            'motif' => $ordre->commentaire_rejet ?? '—',
        ]);
    }

    /** Lot de paiement confirmé : gestionnaire OM et administration sont informés. */
    public function lotConfirme(LotPaiement $lot): void
    {
        $this->notifier(['om.retranscrire', 'utilisateurs.gerer'], 'lot_confirme', [
            'mission' => $lot->mission?->destination ?? '—',
            'tranche' => $lot->tranche,
            'operateur' => $lot->operateur,
            'montant' => number_format($lot->montant_total, 0, ',', ' '),
        ]);
    }

    /** Versements que le prestataire n'a pas payés : ils attendent un nouveau lot. */
    public function paiementsEchoues(LotPaiement $lot, int $nombre): void
    {
        $this->notifier([Permissions::PAIEMENTS_GENERER, Permissions::PAIEMENTS_TRANSMETTRE], 'paiement_echoue', [
            'mission' => $lot->mission?->objet ?? '—', 'tranche' => $lot->tranche, 'operateur' => $lot->operateur, 'nombre' => $nombre,
        ]);
    }

    public function paiementAVerifier(InstructionPaiement $i): void
    {
        $this->notifier([Permissions::PAIEMENTS_TRANSMETTRE], 'paiement_a_verifier', ['reference' => $i->reference, 'alerte' => (string) $i->alerte]);
    }

    /**
     * Un état de paiement attend la signature d'un rôle du circuit :
     * le récapitulatif appelle le contrôleur, le contrôle appelle le DAF,
     * le visa appelle le DG. Chacun est prévenu à son tour, jamais avant.
     */
    public function etatAttendSignature(EtatPaiement $etat, string $role): void
    {
        $this->notifier([self::SIGNATURE_PAR_ROLE[$role]], 'etat_attend_signature', [
            'mission' => $etat->mission?->objet ?? '—',
            'destination' => $etat->mission?->destination ?? '—',
            'numero' => $etat->numero ?? '—',
            'tranche' => $etat->libelleTranche(),
            'montant' => number_format((int) $etat->montant_total, 0, ',', ' '),
        ]);
    }

    /** État validé par le DG : l'agent financier peut générer les fichiers de paiement. */
    public function etatValide(EtatPaiement $etat): void
    {
        $this->notifier(['paiements.generer'], 'etat_valide', [
            'mission' => $etat->mission?->objet ?? '—',
            'numero' => $etat->numero ?? '—',
            'tranche' => $etat->libelleTranche(),
            'montant' => number_format((int) $etat->montant_total, 0, ',', ' '),
        ]);
    }

    /**
     * Un amendement a produit un TROP-PERÇU (reliquat négatif) : l'agent financier
     * est prévenu qu'une régularisation (retenue sur salaire, hors Mobile Money)
     * l'attend sur l'écran Régularisations. Cf. docs/amendement-om.md.
     */
    public function tropPercuCree(OrdreMission $ordre, int $montantARecouvrer): void
    {
        $this->notifier(['paiements.confirmer'], 'trop_percu_cree', [
            'reference_om' => $ordre->reference_om,
            'beneficiaire' => $ordre->agent?->nom_complet ?? '—',
            'montant' => number_format($montantARecouvrer, 0, ',', ' '),
        ]);
    }

    /** État rejeté : le gestionnaire OM est informé, avec le motif, pour correction. */
    public function etatRejete(EtatPaiement $etat, string $motif): void
    {
        $this->notifier(['om.retranscrire'], 'etat_rejete', [
            'mission' => $etat->mission?->objet ?? '—',
            'numero' => $etat->numero ?? '—',
            'tranche' => $etat->libelleTranche(),
            'motif' => $motif,
        ]);
    }

    /**
     * Notifie les utilisateurs ACTIFS qui détiennent, dans leurs droits EFFECTIFS
     * (profil, rôle personnalisé, accords et retraits individuels), au moins une des
     * permissions de l'action : la notification suit l'autorisation (décision D1,
     * docs/rbac-flexible.md). Le SUPER_ADMIN, dont l'accès implicite n'est pas une
     * responsabilité du circuit, n'est pas visé ; un compte désactivé ne reçoit rien.
     * Chaque destinataire reçoit une seule notification in-app (feed de la cloche)
     * et un seul e-mail, qui partagent le même sujet/corps (NotificationContenu).
     *
     * @param  string[]  $permissions
     * @param  array<string,mixed>  $data
     */
    private function notifier(array $permissions, string $type, array $data): void
    {
        // Notification coupée dans Paramètres › Notifications : ni cloche, ni e-mail.
        if (! Parametres::notificationActive($type)) {
            return;
        }

        User::where('actif', true)
            ->where('role', '!=', User::ROLE_SUPER_ADMIN)
            ->with('permissionOverrides')
            ->get()
            ->filter(fn (User $u) => array_intersect($permissions, $u->permissions()) !== [])
            ->each(fn (User $u) => $this->envoyer($u, $type, $data));
    }

    // ── Demandes de mission et rapports : des personnes désignées, pas une permission ──

    /** @param  iterable<User>  $approbateurs */
    public function demandeAApprouver(Demande $demande, Approbation $etape, iterable $approbateurs): void
    {
        $this->prevenir($approbateurs, 'demande_a_approuver', $this->resumeDemande($demande) + ['etape' => $etape->libelle]);
    }

    public function demandeDecidee(Demande $demande, string $type, ?string $commentaire = null): void
    {
        $this->prevenir([$demande->demandeur], $type, $this->resumeDemande($demande) + ['motif' => $commentaire ?: '—']);
    }

    /** L'ordre est émis : chaque personne en mission disposant d'un compte retrouve son carnet. */
    public function ordresEmis(Mission $mission): void
    {
        $agents = $mission->ordresMission()->whereNotIn('statut', ['REJETE', 'ANNULE'])->pluck('agent_id');
        $this->prevenir(User::whereIn('agent_id', $agents)->get(), 'ordre_emis', [
            'mission' => $mission->objet, 'destination' => $mission->destination, 'depart' => $mission->date_depart->format('d/m/Y'),
        ]);
    }

    public function rapportSoumis(Rapport $rapport): void
    {
        $this->notifier(['comptes_rendus.valider'], 'rapport_soumis', ['mission' => $rapport->mission->objet, 'auteur' => $rapport->auteur_nom]);
    }

    public function rapportDecide(Rapport $rapport): void
    {
        $this->prevenir([User::find($rapport->auteur_id)], $rapport->statut === 'VALIDE' ? 'rapport_valide' : 'rapport_a_completer', [
            'mission' => $rapport->mission->objet, 'motif' => $rapport->commentaire ?: '—',
        ]);
    }

    // ── Terrain, dépenses et liquidation (aucun montant : la cloche se lit aussi sur le téléphone) ──

    /** Le responsable hiérarchique s'il peut constater ; à défaut, toute personne habilitée. */
    public function passageSignale(Pointage $p): void
    {
        $type = $p->resultat === 'CORROBORE' ? 'arrivee_signalee' : 'passage_a_verifier';
        $responsable = $p->ordreMission->agent->responsable;
        $compte = $responsable ? User::where('agent_id', $responsable->id)->where('actif', true)->first() : null;
        $compte !== null && $compte->hasPermission(Permissions::PRESENCES_VALIDER) && ! $p->mission->comprend($compte)
            ? $this->prevenir([$compte], $type, $this->resumePassage($p))
            : $this->notifier([Permissions::PRESENCES_VALIDER], $type, $this->resumePassage($p));
    }

    public function passageDecide(Pointage $p): void
    {
        $this->prevenirAgent($p->ordreMission, 'passage_decide', $this->resumePassage($p) + ['motif' => $p->motif ?: '—']);
    }

    public function depenseDeclaree(Depense $d): void
    {
        $this->notifier([Permissions::DEPENSES_VERIFIER], 'depense_a_verifier', $this->resumeOrdre($d->ordreMission));
    }

    public function depassementAAutoriser(Depense $d): void
    {
        $this->notifier([Permissions::LIQUIDATIONS_VALIDER], 'depassement_a_autoriser', $this->resumeOrdre($d->ordreMission) + ['libelle' => $d->libelle]);
    }

    public function depenseDecidee(Depense $d): void
    {
        $this->prevenirAgent($d->ordreMission, 'depense_decidee', $this->resumeOrdre($d->ordreMission) + [
            'libelle' => $d->libelle, 'issue' => $d->statut === 'ACCEPTEE' ? 'acceptée' : 'refusée', 'motif' => (string) ($d->motif_autorisation ?? $d->motif),
        ]);
    }

    public function liquidationAValider(Liquidation $l): void
    {
        $this->notifier([Permissions::LIQUIDATIONS_VALIDER], 'liquidation_a_valider', $this->resumeOrdre($l->ordreMission));
    }

    /** La personne qui l'a préparée ; validée, la personne en mission aussi. */
    public function liquidationDecidee(Liquidation $l): void
    {
        $donnees = $this->resumeOrdre($l->ordreMission) + ['issue' => $l->statut === 'VALIDEE' ? 'validée' : 'renvoyée', 'motif' => (string) $l->commentaire];
        $this->prevenir([User::find($l->preparee_par)], 'liquidation_decidee', $donnees);
        if ($l->statut === 'VALIDEE') {
            $this->prevenirAgent($l->ordreMission, 'liquidation_decidee', $donnees);
        }
    }

    private function prevenirAgent(OrdreMission $ordre, string $type, array $donnees): void
    {
        $this->prevenir(User::where('agent_id', $ordre->agent_id)->get(), $type, $donnees);
    }

    /** @return array<string,mixed> */
    private function resumePassage(Pointage $p): array
    {
        return $this->resumeOrdre($p->ordreMission) + [
            'passage' => ($p->sens === 'ARRIVEE' ? 'arrivée' : 'départ').($p->lieu ? " à {$p->lieu}" : '').' le '.$p->date_passage->format('d/m/Y'), 'explication' => $p->explication,
        ];
    }

    /** @return array<string,mixed> */
    private function resumeOrdre(OrdreMission $o): array
    {
        return ['reference_om' => $o->reference_om, 'agent' => $o->agent->nom_complet, 'mission' => $o->mission->objet];
    }

    /** @return array<string,mixed> */
    private function resumeDemande(Demande $demande): array
    {
        return ['numero' => $demande->numero, 'mission' => $demande->objet, 'destination' => $demande->destination, 'demandeur' => $demande->demandeur_nom];
    }

    /** @param  iterable<User|null>  $comptes */
    private function prevenir(iterable $comptes, string $type, array $data): void
    {
        if (! Parametres::notificationActive($type)) {
            return;
        }
        foreach ($comptes as $compte) {
            if ($compte?->actif) {
                $this->envoyer($compte, $type, $data);
            }
        }
    }

    private function envoyer(User $u, string $type, array $data): void
    {
        Notification::create([
            'user_id' => $u->id,
            'type' => $type,
            'titre' => NotificationContenu::sujet($type, $data),
            'message' => NotificationContenu::corps($type, $data),
            'data' => $data,
        ]);

        // Après l'écriture seulement : aucun e-mail pour une décision finalement annulée.
        SendNotification::dispatch($u->id, $type, $data)->afterCommit();
    }
}

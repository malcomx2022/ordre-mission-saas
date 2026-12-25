<?php

namespace App\Support;

/**
 * Sujet et corps d'une notification, partagés par l'e-mail (job SendNotification)
 * et le feed in-app (persistance NotificationService). Source unique de vérité
 * pour que la cloche et l'e-mail disent exactement la même chose.
 *
 * @phpstan-type Donnees array<string,mixed>
 */
final class NotificationContenu
{
    /** Types émis par NotificationService (bascules de Paramètres › Notifications). */
    public const TYPES = [
        'etat_attend_signature', 'etat_valide', 'etat_rejete',
        'om_valide', 'om_rejete', 'lot_confirme', 'trop_percu_cree',
        'demande_a_approuver', 'demande_approuvee', 'demande_a_corriger', 'demande_refusee', 'ordre_emis',
        'rapport_soumis', 'rapport_a_completer', 'rapport_valide',
        'arrivee_signalee', 'passage_a_verifier', 'passage_decide',
        'depense_a_verifier', 'depense_decidee', 'depassement_a_autoriser', 'liquidation_a_valider', 'liquidation_decidee',
        'paiement_echoue', 'paiement_a_verifier',
    ];

    /** @param  array<string,mixed>  $data */
    public static function sujet(string $type, array $data): string
    {
        return match ($type) {
            'om_valide' => "OM {$data['reference_om']} validé — paiement préparable",
            'om_rejete' => "OM {$data['reference_om']} rejeté",
            'lot_confirme' => "Lot {$data['tranche']} {$data['operateur']} confirmé",
            'etat_attend_signature' => "État de paiement {$data['numero']} — signature attendue",
            'etat_valide' => "État de paiement {$data['numero']} validé — fichiers générables",
            'etat_rejete' => "État de paiement {$data['numero']} rejeté",
            'trop_percu_cree' => "Trop-perçu sur OM {$data['reference_om']} — régularisation à traiter",
            'demande_a_approuver' => "Demande {$data['numero']} — votre décision est attendue",
            'demande_approuvee' => "Demande {$data['numero']} approuvée",
            'demande_a_corriger' => "Demande {$data['numero']} à corriger",
            'demande_refusee' => "Demande {$data['numero']} refusée",
            'ordre_emis' => "Ordre de mission disponible — {$data['destination']}",
            'rapport_soumis' => "Rapport de mission à valider — {$data['mission']}",
            'rapport_a_completer' => "Rapport de mission à compléter — {$data['mission']}",
            'rapport_valide' => "Rapport de mission validé — {$data['mission']}",
            'arrivee_signalee' => "Passage constaté — {$data['agent']}",
            'passage_a_verifier' => "Passage à vérifier — {$data['agent']}",
            'passage_decide' => "Passage examiné — {$data['mission']}",
            'depense_a_verifier' => "Dépense à vérifier — {$data['agent']}",
            'depense_decidee' => "Dépense examinée — {$data['mission']}",
            'depassement_a_autoriser' => "Dépassement de budget à autoriser — {$data['mission']}",
            'liquidation_a_valider' => "Liquidation à valider — {$data['reference_om']}",
            'liquidation_decidee' => "Liquidation {$data['issue']} — {$data['reference_om']}",
            'paiement_echoue' => "Paiements non aboutis — {$data['mission']}",
            'paiement_a_verifier' => "Paiement à vérifier — {$data['reference']}",
            default => 'Notification',
        };
    }

    /** @param  array<string,mixed>  $data */
    public static function corps(string $type, array $data): string
    {
        $devise = Devise::symbole();

        return match ($type) {
            'om_valide' => "L'ordre de mission {$data['reference_om']} ({$data['beneficiaire']}, {$data['montant']} {$devise}) a été validé. Le fichier de paiement peut être généré.",
            'om_rejete' => "L'ordre de mission {$data['reference_om']} a été rejeté. Motif : {$data['motif']}",
            'lot_confirme' => "Le lot {$data['tranche']} / {$data['operateur']} (mission {$data['mission']}, {$data['montant']} {$devise}) a été confirmé : versements soldés et horodatés.",
            'etat_attend_signature' => "L'état de paiement {$data['tranche']} {$data['numero']} de la mission « {$data['mission']} » ({$data['montant']} {$devise}) attend votre intervention dans le circuit de validation.",
            'etat_valide' => "L'état de paiement {$data['tranche']} {$data['numero']} de la mission « {$data['mission']} » ({$data['montant']} {$devise}) a été validé par le Directeur Général : les fichiers de paiement de cette tranche peuvent être générés.",
            'etat_rejete' => "L'état de paiement {$data['tranche']} {$data['numero']} de la mission « {$data['mission']} » a été rejeté. Motif : {$data['motif']}",
            'trop_percu_cree' => "L'amendement de l'OM {$data['reference_om']} ({$data['beneficiaire']}) a produit un trop-perçu de {$data['montant']} {$devise}. À récupérer par retenue sur salaire depuis l'écran Régularisations (le versement ne part pas en Mobile Money).",
            'demande_a_approuver' => "La demande {$data['numero']} de {$data['demandeur']} (« {$data['mission']} », {$data['destination']}) attend votre décision : {$data['etape']}.",
            'demande_approuvee' => "Votre demande {$data['numero']} (« {$data['mission']} », {$data['destination']}) est approuvée.",
            'demande_a_corriger' => "Votre demande {$data['numero']} (« {$data['mission']} ») vous est renvoyée pour correction. Motif : {$data['motif']}",
            'demande_refusee' => "Votre demande {$data['numero']} (« {$data['mission']} ») est refusée. Motif : {$data['motif']}",
            'ordre_emis' => "Votre ordre de mission « {$data['mission']} » ({$data['destination']}, départ le {$data['depart']}) est à jour dans votre carnet.",
            'rapport_soumis' => "{$data['auteur']} a rendu le rapport de la mission « {$data['mission']} ». Il attend une validation.",
            'rapport_a_completer' => "Le rapport de la mission « {$data['mission']} » vous est renvoyé. À compléter : {$data['motif']}",
            'rapport_valide' => "Le rapport de la mission « {$data['mission']} » est validé.",
            'arrivee_signalee' => "{$data['agent']}, mission « {$data['mission']} » : {$data['passage']}. {$data['explication']}",
            'passage_a_verifier' => "{$data['agent']}, mission « {$data['mission']} » : {$data['passage']}. {$data['explication']} Ouvrez l’écran Présences pour décider.",
            'passage_decide' => "Mission « {$data['mission']} » : {$data['passage']}. {$data['explication']} Motif : {$data['motif']}",
            'depense_a_verifier' => "{$data['agent']} a déclaré une dépense pour la mission « {$data['mission']} ».",
            'depense_decidee' => "Votre dépense « {$data['libelle']} » (mission « {$data['mission']} ») est {$data['issue']}. {$data['motif']}",
            'depassement_a_autoriser' => "La dépense « {$data['libelle']} » de {$data['agent']} dépasse le budget approuvé de la mission « {$data['mission']} ». Elle attend votre autorisation.",
            'liquidation_a_valider' => "La liquidation de l’ordre {$data['reference_om']} ({$data['agent']}, mission « {$data['mission']} ») attend votre validation.",
            'liquidation_decidee' => "La liquidation de l’ordre {$data['reference_om']} ({$data['agent']}, mission « {$data['mission']} ») est {$data['issue']}. {$data['motif']}",
            'paiement_echoue' => "{$data['nombre']} versement(s) {$data['tranche']} {$data['operateur']} de la mission « {$data['mission']} » n’ont pas été payés par le prestataire. Ils attendent de nouveau : corrigez le numéro si besoin, puis générez un nouveau lot.",
            'paiement_a_verifier' => "Instruction {$data['reference']} : {$data['alerte']}",
            default => 'Notification du système Ordres de mission.',
        };
    }
}

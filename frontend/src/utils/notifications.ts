/**
 * Notifications réellement envoyées (cloche + e-mail). Miroir de
 * backend/app/Support/NotificationContenu.php — verrouillé par
 * tests/Feature/NotificationModelesEcranTest.php. Destinataires : comptes actifs
 * détenant la permission indiquée (NotificationService::notifier, SUPER_ADMIN exclu).
 * Source unique des écrans Configuration e-mail et Paramètres › Notifications.
 */
export interface NotificationCircuit {
  id: number
  name: string
  subject: string
  type: string
  destinataires: string
}

export const NOTIFICATIONS_CIRCUIT: NotificationCircuit[] = [
  { id: 1, name: 'État à signer', subject: 'État de paiement {numero} — signature attendue', type: 'etat_attend_signature', destinataires: 'om.valider, puis om.viser, puis om.approuver (étape suivante du circuit)' },
  { id: 2, name: 'État validé', subject: 'État de paiement {numero} validé — fichiers générables', type: 'etat_valide', destinataires: 'paiements.generer' },
  { id: 3, name: 'État rejeté', subject: 'État de paiement {numero} rejeté', type: 'etat_rejete', destinataires: 'om.retranscrire' },
  { id: 4, name: 'OM validé (circuit par OM)', subject: 'OM {reference_om} validé — paiement préparable', type: 'om_valide', destinataires: 'paiements.generer' },
  { id: 5, name: 'OM rejeté (circuit par OM)', subject: 'OM {reference_om} rejeté', type: 'om_rejete', destinataires: 'om.retranscrire' },
  { id: 6, name: 'Lot confirmé', subject: 'Lot {tranche} {operateur} confirmé', type: 'lot_confirme', destinataires: 'om.retranscrire ou utilisateurs.gerer' },
  { id: 7, name: 'Trop-perçu créé', subject: 'Trop-perçu sur OM {reference_om} — régularisation à traiter', type: 'trop_percu_cree', destinataires: 'paiements.confirmer' },
  { id: 8, name: 'Demande à approuver', subject: 'Demande {numero} — votre décision est attendue', type: 'demande_a_approuver', destinataires: 'approbateurs de l’étape en cours et leurs délégataires' },
  { id: 9, name: 'Demande approuvée', subject: 'Demande {numero} approuvée', type: 'demande_approuvee', destinataires: 'demandeur' },
  { id: 10, name: 'Demande à corriger', subject: 'Demande {numero} à corriger', type: 'demande_a_corriger', destinataires: 'demandeur' },
  { id: 11, name: 'Demande refusée', subject: 'Demande {numero} refusée', type: 'demande_refusee', destinataires: 'demandeur' },
  { id: 12, name: 'Ordre disponible', subject: 'Ordre de mission disponible — {destination}', type: 'ordre_emis', destinataires: 'missionnaires qui ont un compte' },
  { id: 13, name: 'Rapport à valider', subject: 'Rapport de mission à valider — {mission}', type: 'rapport_soumis', destinataires: 'comptes_rendus.valider, hors participants' },
  { id: 14, name: 'Rapport à compléter', subject: 'Rapport de mission à compléter — {mission}', type: 'rapport_a_completer', destinataires: 'participants' },
  { id: 15, name: 'Rapport validé', subject: 'Rapport de mission validé — {mission}', type: 'rapport_valide', destinataires: 'participants' },
  { id: 16, name: 'Passage constaté', subject: 'Passage constaté — {agent}', type: 'arrivee_signalee', destinataires: 'responsable hiérarchique, à défaut presences.valider' },
  { id: 17, name: 'Passage à vérifier', subject: 'Passage à vérifier — {agent}', type: 'passage_a_verifier', destinataires: 'responsable hiérarchique, à défaut presences.valider' },
  { id: 18, name: 'Passage examiné', subject: 'Passage examiné — {mission}', type: 'passage_decide', destinataires: 'personne en mission' },
  { id: 19, name: 'Dépense à vérifier', subject: 'Dépense à vérifier — {agent}', type: 'depense_a_verifier', destinataires: 'depenses.verifier' },
  { id: 20, name: 'Dépense examinée', subject: 'Dépense examinée — {mission}', type: 'depense_decidee', destinataires: 'personne en mission' },
  { id: 21, name: 'Dépassement à autoriser', subject: 'Dépassement de budget à autoriser — {mission}', type: 'depassement_a_autoriser', destinataires: 'liquidations.valider' },
  { id: 22, name: 'Liquidation à valider', subject: 'Liquidation à valider — {reference_om}', type: 'liquidation_a_valider', destinataires: 'liquidations.valider' },
  { id: 23, name: 'Liquidation décidée', subject: 'Liquidation {issue} — {reference_om}', type: 'liquidation_decidee', destinataires: 'préparateur ; personne en mission si elle est validée' },
  { id: 24, name: 'Paiements non aboutis', subject: 'Paiements non aboutis — {mission}', type: 'paiement_echoue', destinataires: 'paiements.generer ou paiements.transmettre' },
  { id: 25, name: 'Paiement à vérifier', subject: 'Paiement à vérifier — {reference}', type: 'paiement_a_verifier', destinataires: 'paiements.transmettre' },
]

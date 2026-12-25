/** Réponses de l'API pour les écrans du lot 3 (forme du contrat OpenAPI), libellés longs. */
const OBJET = 'Supervision des chantiers d’adduction d’eau potable des communes du Nord'
const LE = '2026-12-20T08:00:00Z'

export const INSTRUCTION = {
  id: 31, lot_id: 4, reference: 'PAY-20261220-K7QM2XPA9RTB', statut: 'INCERTAINE', environnement: 'TEST', prestataire: 'FEDAPAY',
  reference_om: 'N° 0009/ADN/2026', mission: OBJET, beneficiaire: 'HOUNSOU Bienvenue Marie-Madeleine', telephone: '0100000001', operateur: 'MTN', montant: 875000,
  motif: 'Le prestataire n’a pas répondu à temps.', alerte: 'Sans réponse depuis plus d’une journée : appelez le prestataire.', reference_operateur: null, reference_prestataire: '981', transmis_par: 'Amina BELLO',
  transmise_le: LE, terminee_le: null, abandon_possible: true,
  journal: [
    { source: 'DECISION', nom: 'transmission', statut: 'PREPAREE', detail: null, par: 'Amina BELLO', le: LE },
    { source: 'CONSULTATION', nom: 'sans réponse', statut: 'INCERTAINE', detail: 'Le prestataire n’a pas répondu à temps.', par: null, le: LE },
  ],
}
export const LOT = {
  id: 4, mission_id: 9, mission: { id: 9, objet: OBJET, destination: 'Parakou' }, tranche: 'AVANCE', operateur: 'MTN', sequence: 1, statut: 'TRANSMIS', nom_fichier: 'lot.txt', nb_lignes: 2, montant_total: 1750000,
  genere_le: LE, genere_par: 2, transmis_le: LE, transmis_par: 'Amina BELLO', prestataire: 'FEDAPAY',
}
export const SUIVI = { lot: LOT, instructions: [INSTRUCTION, { ...INSTRUCTION, id: 32, statut: 'REUSSIE', beneficiaire: 'ZANNOU Armel', motif: null, alerte: null, reference_operateur: 'FP-2026-00000000000000981', terminee_le: LE, abandon_possible: false }] }
export const LOT_A_TRANSMETTRE = { lot: { ...LOT, statut: 'GENERE', transmis_le: null, transmis_par: null, prestataire: null }, instructions: [] }
export const PRESTATAIRE_ACTIF = { prestataire: 'FEDAPAY', libelle: 'FedaPay', environnement: 'TEST', operateurs: ['MTN'], double_controle: true }

const CONNEXION = { operateurs_possibles: ['MTN', 'MOOV'], environnement: 'TEST', operateurs: ['MTN'], actif: true, double_controle: true, verifiee_le: LE, en_suspens: 0, adresse_notifications: 'https://api.exemple.test/api/webhooks/paiements/agence-de-demonstration-nord/fedapay' }
export const CONNEXIONS = { tests_autorises: true, prestataires: [
  { ...CONNEXION, prestataire: 'FEDAPAY', libelle: 'FedaPay', cle_api_definie: true, secret_webhook_defini: true, en_suspens: 2 },
  { ...CONNEXION, prestataire: 'SIMULATION', libelle: 'Simulation (aucun argent versé)', cle_api_definie: false, secret_webhook_defini: false, actif: false, operateurs: [], verifiee_le: null },
] }

const EXPORT = { id: 7, numero: 7, jusqu_au: '2026-12-20', nb_pieces: 42, total: 18250000, par: 'Amina BELLO', le: LE, annule_le: null, annule_par: null, motif_annulation: null }
export const COMPTABILITE = {
  plan: { journal_paiement: 'MM', journal_operations: 'OD', compte_mtn: '5521', compte_moov: '5522', compte_personnel: '421', compte_indemnites: '6384', compte_frais: '6384', compte_retenue: '422', depuis: '2026-01-01' },
  plan_enregistre: true, jusqu_au: '2026-12-25', apercu: { nb_pieces: 12, total: 4125000, contrepassations: 1, essais: 2 },
  exports: [EXPORT, { ...EXPORT, id: 6, numero: 6 }, { ...EXPORT, id: 5, numero: 5, annule_le: LE, annule_par: 'Rachidath LAWANI', motif_annulation: 'Fichier produit avant la clôture du mois.' }],
}

export const OFFRE = { id: 3, code: 'STANDARD', nom: 'Offre standard pour organisations de taille moyenne', description: 'Demandes, ordres, présence et paiements.', prix_mensuel: 1000, prix_annuel: 10000, max_utilisateurs: 25, max_missions: null, modules: ['EXPORT_COMPTABLE'], actif: true }
const ECHEANCE = { id: 51, du: '2026-12-15', au: '2027-01-14', montant: 1000, statut: 'A_REGLER', reglee_le: null, reference: null }
export const ABONNEMENT = {
  id: 8, offre_id: 3, offre: OFFRE.nom, statut: 'ACTIF', periodicite: 'MENSUEL', prix: 1000, devise: 'XOF', max_utilisateurs: 25, max_missions: null, modules: OFFRE.modules,
  debut: '2026-11-15', etat: 'EN_RETARD', fin: '2026-12-14', limite_grace: '2026-12-29',
  echeances: [ECHEANCE, { ...ECHEANCE, id: 50, du: '2026-11-15', au: '2026-12-14', statut: 'REGLEE', reglee_le: '2026-11-15', reference: 'VIREMENT-2026-11-0000000000000981' }],
}
const USAGE = { utilisateurs: 11, missions: 8 }
export const ABONNEMENTS = {
  revenu_mensuel: 1000, devise: 'XOF', offres: [OFFRE, { ...OFFRE, id: 4, code: 'ANCIENNE', nom: 'Ancienne offre', modules: [], actif: false }],
  modules: { PAIEMENT_PRESTATAIRE: 'Paiement par un prestataire', EXPORT_COMPTABLE: 'Export comptable' },
  organisations: [
    { id: 1, nom: 'Agence de Démonstration du Nord', code: 'demo-nord', actif: true, usage: USAGE, abonnement: ABONNEMENT },
    { id: 2, nom: 'Office du Sud', code: 'office-sud', actif: true, usage: USAGE, abonnement: null },
  ],
}

export const REPONSES_FINANCE: Record<string, unknown> = {
  '/api/admin/paiement/connexions': { data: CONNEXIONS },
  '/api/paiements/connexions': { data: [PRESTATAIRE_ACTIF] },
  '/api/paiements/instructions': { data: [INSTRUCTION], meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 } },
  '/api/paiements/lots/4/instructions': { data: SUIVI },
  '/api/paiements/lots/5/instructions': { data: LOT_A_TRANSMETTRE },
  '/api/comptabilite': { data: COMPTABILITE },
  '/api/admin/abonnement': { data: { abonnement: ABONNEMENT, usage: USAGE } },
  '/api/plateforme/abonnements': { data: ABONNEMENTS },
}

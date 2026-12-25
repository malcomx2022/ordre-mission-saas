import { REPONSES_FINANCE } from './donnees-finance'
import { REPONSES_PAYS } from './donnees-pays'
import { PASSAGES_CARNET, PRESENCE_CARNET, REPONSES_TERRAIN } from './donnees-terrain'

/** Réponses de l'API pour les écrans du lot 1 : libellés longs, afin d'éprouver la mise en page. */
const QR = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMCAxMCI+PHJlY3Qgd2lkdGg9IjEwIiBoZWlnaHQ9IjEwIi8+PC9zdmc+'
const OBJET = 'Supervision des chantiers d’adduction d’eau potable des communes du Nord'
const ref = (id: number, code: string, libelle: string, plus = {}) => ({ id, code, libelle, libelle_court: null, rang: id, actif: true, ...plus })

export const REFERENTIELS = {
  categories: [ref(1, 'CADRE', 'Cadre supérieur', { indice_min: null, salaire_min: null }), ref(2, 'AGENT', 'Agent', { indice_min: null, salaire_min: null })],
  zones: [ref(1, 'NATIONAL', 'Territoire national', { portee: 'INTERIEUR', mots_cles: [] }), ref(2, 'ETRANGER', 'Étranger', { portee: 'EXTERIEUR', mots_cles: [] })],
  types: [ref(1, 'JOURNEE_COMPLETE', 'Journée complète', { portee: 'TOUTES' })],
  centres: [ref(1, 'DAF-2027', 'Direction administrative et financière')],
  projets: [ref(1, 'EAU-2', 'Eau potable rurale, phase 2', { bailleur_id: 1, bailleur: null, budget: 25000000, date_debut: null, date_fin: null })],
  bailleurs: [ref(1, 'FIEA', 'Fonds international pour l’eau et l’assainissement', { natures: ['CARBURANT'], justificatif_obligatoire: true, consignes: null, rapports: [] })],
  sites: [ref(1, 'ANT-PKO', 'Antenne de Parakou', { adresse: null, contact_nom: null, contact_telephone: null, latitude: null, longitude: null, rayon: null })],
  vehicules: [ref(1, 'BX-1234-RB', 'Pick-up double cabine', { places: 5 })],
  modeles_om: [{ id: 1, nom: 'Ordre de mission', par_defaut: true, champs_obligatoires: ['contexte', 'activites'] }],
}

const PARTICIPANTS = [
  { agent_id: 1, nom: 'HOUNSOU Bienvenue Marie-Madeleine', matricule: 'MAT-0001', role: 'PARTICIPANT', type_prise_en_charge: 'JOURNEE_COMPLETE', nb_jours: null, montant_transport: 0, montant_estime: 125000 },
  { agent_id: 2, nom: 'ZANNOU Armel', matricule: 'MAT-0002', role: 'CAV', type_prise_en_charge: 'JOURNEE_COMPLETE', nb_jours: 2, montant_transport: 15000, montant_estime: null },
]
const ETAPES = [{ lieu: 'Antenne de Parakou', site_id: 1, date_arrivee: '2027-02-01', date_depart: '2027-02-03', activites: 'Visite des forages et relevé des débits.', contact_nom: 'Chef d’antenne', contact_telephone: '+229 01 00 00 00 00' }]
const LIVRABLES = [{ intitule: 'Compte rendu de visite de chantier', echeance: '2027-02-10' }]
const approbation = (id: number, statut: string, plus = {}) => ({
  id, tour: 1, rang: id, libelle: 'Accord du responsable hiérarchique', statut, par: null, fonction: null, pour: null, commentaire: null, le: null, ...plus,
})

const DEMANDE = {
  id: 5, numero: 'DM-2027-0005', type: 'INITIALE', statut: 'SOUMISE', demandeur_nom: 'Bienvenue HOUNSOU', est_demandeur: true, modifiable: false,
  mission_id: 3, objet: OBJET, contexte: 'Programme annuel de supervision.', destination: 'Parakou, Natitingou et Kandi', zone_code: 'NATIONAL',
  date_depart: '2027-02-01', date_retour: '2027-02-05', projet_id: 1, centre_cout_id: 1, vehicule_id: 1, modele_om_id: null,
  moyen_transport: 'Véhicule de service', prise_en_charge_tiers: false, autres_frais: 20000, montant_estime: 160000, motif: null,
  soumise_le: '2027-01-10T08:00:00Z', decidee_le: null, etape_courante: 'Accord du responsable hiérarchique',
}
const DETAIL = {
  ...DEMANDE, participants: PARTICIPANTS, etapes: ETAPES, livrables: LIVRABLES, a_decider: true, approbateurs: ['Rachidath LAWANI'],
  approbations: [approbation(1, 'CORRECTION', { par: 'Rachidath LAWANI', fonction: 'Directrice technique', pour: 'Moussa TCHABI', commentaire: 'Préciser les villages visités.', le: '2027-01-11T08:00:00Z' }), approbation(2, 'EN_ATTENTE', { tour: 2 })],
  chevauchements: [{ agent_id: 1, agent: 'HOUNSOU Bienvenue', nature: 'MISSION', reference: 'N° 0003/ADN/2027', destination: 'Bohicon', du: '2027-02-04', au: '2027-02-08', jours_communs: 2 }],
  mission: {
    id: 3, annulee_le: null, motif_annulation: null, rapport: 'SOUMIS', peut_annuler: true, peut_avenant: true,
    ordres: [{ id: 9, reference: 'N° 0009/ADN/2027', agent: 'HOUNSOU Bienvenue', statut: 'VALIDE', documents: [{ id: 1, version: 1, statut: 'REMPLACE', emis_le: '2027-01-12' }, { id: 2, version: 2, statut: 'VALIDE', emis_le: '2027-01-15' }] }],
  },
}

const LIVRABLES_REMIS = [
  { id: 1, intitule: 'Compte rendu de visite de chantier', echeance: '2027-02-10', statut: 'PREVU', exige_par: 'Fonds international pour l’eau et l’assainissement', fichier: null, depose_par: null, depose_le: null },
  { id: 2, intitule: 'Relevé des débits', echeance: null, statut: 'REMIS', exige_par: null, fichier: 'releve-des-debits-du-mois-de-fevrier-2027.pdf', depose_par: 'Armel ZANNOU', depose_le: '2027-02-04T08:00:00Z' },
]
const RAPPORT = {
  statut: 'SOUMIS', auteur: 'Bienvenue HOUNSOU', depart_reel: '2026-12-01', retour_reel: '2026-12-05', activites: 'Visite de douze forages.', resultats: 'Dix forages réceptionnés.',
  difficultes: null, recommandations: 'Reprendre deux forages.', soumis_le: '2026-12-06T08:00:00Z', decide_par: null, decide_le: null, commentaire: null,
}
export const CARNET_RESUME = { id: 9, objet: OBJET, destination: 'Parakou', date_depart: '2026-12-01', date_retour: '2026-12-05', reference: 'N° 0009/ADN/2026', annulee: false, rapport: 'A_COMPLETER' }
export const CARNET = {
  ...CARNET_RESUME, role: 'PARTICIPANT', motif_annulation: null, participants: PARTICIPANTS.map(({ nom, role }) => ({ nom, role })), moyen_transport: 'Véhicule de service',
  vehicule: 'Pick-up double cabine (BX-1234-RB)', projet: 'Eau potable rurale, phase 2',
  ordre: { document_id: 2, version: 2, emis_le: '15/11/2026', visas: [{ libelle: 'Accord du responsable', nom: 'Rachidath LAWANI', fonction: 'Directrice technique', le: '12/11/2026 à 09:00' }], verification: 'https://exemple.test/verifier/adn/abc', qr: QR },
  etapes: ETAPES.map((e, i) => ({ ...e, id: i + 1 })), passages: PASSAGES_CARNET, presence: PRESENCE_CARNET, livrables: LIVRABLES_REMIS, rapport: { ...RAPPORT, statut: 'A_COMPLETER', decide_par: 'Rachidath LAWANI', commentaire: 'Joindre le compte rendu de visite.' }, rapport_ouvert: true,
}
const RESUME_CR = { id: 4, objet: OBJET, destination: 'Parakou', date_retour: '2026-12-05', auteur: 'Bienvenue HOUNSOU', soumis_le: '2026-12-06T08:00:00Z', statut: 'SOUMIS' }

const CIRCUIT_ETAPES = [
  { rang: 1, libelle: 'Accord du responsable', approbateur: 'RESPONSABLE', role: null, utilisateur_id: null, montant_min: null, zones: [], projets: [], sur_projet: false },
  { rang: 2, libelle: 'Accord du chef de projet', approbateur: 'UTILISATEUR', role: null, utilisateur_id: 4, montant_min: 500000, zones: ['ETRANGER'], projets: [1], sur_projet: true },
  { rang: 3, libelle: 'Autorisation de la direction', approbateur: 'ROLE', role: 'DG', utilisateur_id: null, montant_min: null, zones: [], projets: [], sur_projet: false },
]
const CONTENU = { titre: 'ORDRE DE MISSION', numerotation: 'N° {NUMERO}/{SIGLE}/{ANNEE}', blocs: ['mission', 'missionnaire'], champs_obligatoires: ['contexte'], mentions: null }

export const REPONSES_MISSION: Record<string, unknown> = {
  ...REPONSES_TERRAIN, ...REPONSES_FINANCE, ...REPONSES_PAYS,
  '/api/referentiels': { data: REFERENTIELS },
  '/api/referentiels/categories': { data: REFERENTIELS.categories },
  '/api/demandes': { data: [DEMANDE, { ...DEMANDE, id: 6, type: 'AVENANT', statut: 'A_CORRIGER', etape_courante: null }], meta: { current_page: 1, last_page: 3, per_page: 20, total: 42 } },
  '/api/demandes/5': { data: DETAIL },
  '/api/demandes/7': { data: { ...DETAIL, id: 7, statut: 'A_CORRIGER', modifiable: true, a_decider: false, mission: null } },
  '/api/demandes/chevauchements': { data: DETAIL.chevauchements },
  '/api/delegations': { data: {
    delegations: [{ id: 1, de: 'Rachidath LAWANI', a: 'Moussa TCHABI', du: '2027-01-01', au: '2027-01-15', motif: 'Congés annuels', donnee: true, etat: 'EN_COURS' }],
    delegataires: [{ id: 2, nom: 'Moussa TCHABI' }],
  } },
  '/api/carnet': { data: [CARNET_RESUME, { ...CARNET_RESUME, id: 10, annulee: true, rapport: null }] },
  '/api/carnet/9': { data: CARNET },
  '/api/comptes-rendus': { data: [RESUME_CR] },
  '/api/comptes-rendus/4': { data: { id: 4, mission: { id: 9, objet: OBJET, destination: 'Parakou', date_depart: '2026-12-01', date_retour: '2026-12-05', participants: CARNET.participants }, rapport: RAPPORT, livrables: LIVRABLES_REMIS, peut_decider: true } },
  '/api/circuit': { data: {
    publie: { version: 2, statut: 'PUBLIE', publie_le: '2026-12-01T08:00:00Z', publie_par: 'Administrateur', anomalies: [], etapes: CIRCUIT_ETAPES },
    brouillon: { version: 3, statut: 'BROUILLON', publie_le: null, publie_par: null, anomalies: ['Étape « Accord du chef de projet » : le compte désigné est désactivé.'], etapes: CIRCUIT_ETAPES },
    profils: [{ code: 'DG', libelle: 'Direction générale' }], comptes: [{ id: 4, nom: 'Moussa TCHABI', profil: 'Responsable' }],
  } },
  '/api/modeles-om': { data: {
    modeles: [
      { id: 1, nom: 'Ordre de mission', par_defaut: true, actif: true, publiee: { version: 1, contenu: CONTENU, publie_le: '2026-12-01T08:00:00Z', publie_par: null }, brouillon: null },
      { id: 2, nom: 'Mission à l’étranger', par_defaut: false, actif: true, publiee: null, brouillon: { version: 1, contenu: CONTENU, publie_le: null, publie_par: null } },
    ],
    blocs: [{ code: 'mission', libelle: 'Objet, destination et dates' }, { code: 'missionnaire', libelle: 'Personne en mission' }, { code: 'itineraire', libelle: 'Itinéraire' }],
    champs: [{ code: 'contexte', libelle: 'Contexte et justification' }, { code: 'livrables', libelle: 'Livrables attendus' }],
  } },
  '/api/admin/invitations': { data: [{ id: 1, email: 'prenom.nom-compose@organisation-de-demonstration.test', role: 'RESPONSABLE', role_libelle: 'Responsable', invitee_par: 'Administrateur', expire_le: '2027-01-15T08:00:00Z', created_at: '2027-01-08T08:00:00Z', etat: 'EN_ATTENTE' }] },
  '/api/inscription/modeles': { data: { ouverte: true, modeles: [
    { code: 'ADMINISTRATION_BJ', libelle: 'Administration béninoise', description: 'Catégories par indice, zones et barème des indemnités de mission de l’État.', pays: ['BJ'] },
    { code: 'ENTREPRISE', libelle: 'Entreprise', description: 'Cadres et agents, accord du responsable puis de la direction.', pays: null },
  ], pays: [{ code: 'BJ', nom: 'Bénin', devise: 'XOF' }, { code: 'CI', nom: 'Côte d’Ivoire', devise: 'XOF' }], pays_defaut: 'BJ' } },
  '/api/invitation/lire': { data: { organisation: 'Agence de Démonstration du Nord', email: 'invitee@demo.test', profil: 'Responsable' } },
  '/api/inscription/lire': { data: { organisation: 'Agence de Démonstration du Nord', email: 'admin@demo.test', nom: 'Bienvenue HOUNSOU' } },
  '/api/verifier/adn/abc': { data: { organisation: 'Agence de Démonstration du Nord', reference: 'N° 0009/ADN/2027', version: 2, etat: 'VALIDE', du: '01/02/2027', au: '05/02/2027', emis_le: '15/01/2027', retire_le: null } },
}

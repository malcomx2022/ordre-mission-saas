import { BAILLEUR, DEVISES } from './donnees-pays'

/** Réponses de l'API pour les écrans du lot 2 : libellés longs, afin d'éprouver la mise en page. */
const QR = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMCAxMCI+PHJlY3Qgd2lkdGg9IjEwIiBoZWlnaHQ9IjEwIi8+PC9zdmc+'
const OBJET = 'Supervision des chantiers d’adduction d’eau potable des communes du Nord'
const AGENT = 'HOUNSOU Bienvenue Marie-Madeleine'
const REF = 'N° 0009/ADN/2026'

const passage = (id: number, plus = {}) => ({
  id, etape_id: 1, sens: 'ARRIVEE', methode: 'DECLARATION', lieu: 'Antenne de Parakou', date: '2026-12-01', enregistre_le: '2026-12-06T08:00:00Z', enregistre_par: 'Bienvenue HOUNSOU',
  resultat: 'JUSTIFICATIF_REQUIS', explication: 'Signalé après coup, sans position ni code : une attestation, un visa ou une validation est attendu.', note: 'Aucun réseau sur place.',
  piece: null, motif: null, decide_par: null, decide_le: null, contestation: null, ...plus,
})
const CONSTATE = passage(2, {
  hors_connexion: true, declare_le: '2026-12-01T09:30:00Z',
  resultat: 'CORROBORE', methode: 'EXCEPTION', explication: 'Validation exceptionnelle d’un responsable.', note: null, motif: 'Confirmé par téléphone avec le chef d’antenne.', decide_par: 'Rachidath LAWANI', decide_le: '2026-12-07T08:00:00Z',
})
export const PASSAGES_CARNET = [passage(1), CONSTATE]
export const PRESENCE_CARNET = { active: true, position: true, depart: true, conservation: 90, ouverte: true }

const depense = (id: number, plus = {}) => ({
  devise_origine: null, montant_origine: null, taux: null, taux_date: null, taux_source: null, charge: null, charge_motif: null,
  id, nature: 'CARBURANT', nature_libelle: 'Carburant et péage', libelle: 'Plein de gasoil à la station de Natitingou, aller et retour', montant: 40500, montant_retenu: null, statut: 'SOUMISE',
  motif: null, motif_autorisation: null, sans_justificatif: null, date_depense: '2026-12-02', piece: 'facture-station-service-de-natitingou-decembre-2026.pdf', saisie_par: 'Bienvenue HOUNSOU', verifiee_par: null, autorisee_par: null, ...plus,
})
const DEPENSES = [
  depense(1), depense(2, { statut: 'A_AUTORISER', montant_retenu: 40500, verifiee_par: 'Amina BELLO' }),
  depense(3, { statut: 'ACCEPTEE', montant_retenu: 30000, motif: 'Une nuitée est déjà couverte par l’indemnité.', verifiee_par: 'Amina BELLO', piece: null, sans_justificatif: 'Reçu perdu lors du trajet.' }),
]
const NATURES = { TRANSPORT: 'Transport', CARBURANT: 'Carburant et péage', AUTRE: 'Autre' }
const LIQUIDATION = {
  id: 1, statut: 'A_VALIDER', jours_prevus: 5, jours_realises: 4, jours_retenus: 4, indemnites: 1250000, frais: 70500, total: 1320500, avance: 875000, solde: 445500, observation: 'Retour anticipé d’un jour, comme indiqué au rapport.',
  commentaire: null, preparee_par: 'Amina BELLO', preparee_le: '2026-12-10T08:00:00Z', decidee_par: null, decidee_le: null, intacte: null,
}
const ORDRE = (id: number, plus = {}) => ({
  ordre: { id, reference_om: REF, agent: AGENT, statut: 'VALIDE' }, mission: { id: 9, objet: OBJET, close: false }, concerne: false, compte: {
    jours_prevus: 5, jours_realises: 4, jours_proposes: 4, jours_retenus: 4, duree_prevue: 5, indemnites: 1250000, frais: 70500, total: 1320500, avance: 1400000, solde: -79500, budget: 100000, frais_mission: 70500, obstacles: [],
  }, natures: NATURES, devises: DEVISES, bailleur: BAILLEUR, depenses: DEPENSES, liquidations: [], ...plus,
})
const MISSION = { id: 9, objet: OBJET, destination: 'Parakou, Natitingou et Kandi', date_depart: '2026-12-01', date_retour: '2026-12-05' }
const CODE = { id: 1, code: 'K7QM2XPA', lieu: 'Antenne de Parakou', expire_le: '2026-12-31T18:00:00Z', actif: true, qr: QR }
const VISA = { id: 1, lieu: 'Antenne de Parakou', contact: 'Chef d’antenne', emis_par: 'Rachidath LAWANI', expire_le: '2027-01-05T08:00:00Z', etat: 'EN_ATTENTE', signataire: null, signataire_fonction: null, arrivee: null, depart: null, observation: null, intact: null }
export const LOT = { id: 4, mission_id: 9, mission: { id: 9, objet: OBJET, destination: 'Parakou' }, tranche: 'AVANCE', operateur: 'MTN', sequence: 1, statut: 'GENERE', nom_fichier: 'virement-mtn-avance-mission-9-lot-0004.txt', nb_lignes: 2, montant_total: 1750000, genere_le: '2026-12-01T08:00:00Z' }

export const ACCUEIL = {
  objet: OBJET, lieu: 'Antenne de Parakou', contact: 'Chef d’antenne', contact_fonction: null, date_arrivee: '2026-12-01', date_depart: '2026-12-05', expire_le: '2027-01-05T08:00:00Z', close: false, signature: null,
  personnes: [{ id: 12, nom: AGENT, reference: REF }, { id: 13, nom: 'ZANNOU Armel', reference: 'N° 0010/ADN/2026' }],
}
export const RAPPROCHEMENT = {
  lot: LOT, releve: { id: 6, nom: 'releve-mtn-du-02-12-2026.csv', nb_lignes: 3, importe_par: 'Amina BELLO', importe_le: '2026-12-02T08:00:00Z', applique_par: null, applique_le: null, decisions: null },
  versements: [
    { versement_id: 21, reference_om: REF, beneficiaire: AGENT, telephone: '22901000000001', montant: 875000, proposition: 'PAYE', explication: 'L’opérateur annonce « Successful ».', reference: 'TX-2026-00000981', lignes: [] },
    { versement_id: 22, reference_om: 'N° 0010/ADN/2026', beneficiaire: 'ZANNOU Armel', telephone: '22901000000002', montant: 875000, proposition: 'A_DECIDER', explication: 'Absent du relevé.', reference: null, lignes: [] },
  ],
  inconnues: [{ telephone: '22901000000099', montant: 5000, statut: 'Successful', reference: null }],
}

export const REPONSES_TERRAIN: Record<string, unknown> = {
  '/api/carnet/9/depenses': { data: { natures: NATURES, devises: DEVISES, bailleur: BAILLEUR, ouvert: true, depenses: DEPENSES, liquidation: null } },
  '/api/presences': { data: [
    { ...passage(1, { piece: 'attestation-signee-et-tamponnee-antenne-de-parakou.jpg' }), mission_id: 9, objet: OBJET, agent: AGENT, reference_om: REF, position: { latitude: 9.337, longitude: 2.6303, precision: 35 }, position_effacee: false },
  ] },
  '/api/presences/missions': { data: [{ ...MISSION, ordres: 2, sans_arrivee: 1 }] },
  '/api/presences/missions/9': { data: {
    ...MISSION, close: false, concerne: false, etapes: [{ id: 1, lieu: 'Antenne de Parakou', contact_nom: 'Chef d’antenne', date_arrivee: '2026-12-01' }, { id: 2, lieu: 'Kandi', contact_nom: null, date_arrivee: '2026-12-03' }],
    ordres: [{ id: 12, reference: REF, agent: AGENT, passages: PASSAGES_CARNET, attestation_versee: false }, { id: 13, reference: 'N° 0010/ADN/2026', agent: 'ZANNOU Armel', passages: [], attestation_versee: false }],
    qr: [CODE], visas: [VISA, { ...VISA, id: 2, etat: 'SIGNE', signataire: 'Moussa TCHABI', signataire_fonction: 'Chef d’antenne', arrivee: '2026-12-01', depart: '2026-12-05', observation: 'Équipe reçue et chantiers visités.', intact: true }],
  } },
  '/api/presences/qr': { data: { codes: [CODE], sites: [{ id: 1, libelle: 'Antenne de Parakou' }] } },
  '/api/accueil/lire': { data: ACCUEIL },
  '/api/depenses': { data: DEPENSES.slice(0, 1).map((d) => ({ ...d, ordre_id: 12, mission_id: 9, objet: OBJET, agent: AGENT, reference_om: REF })) },
  '/api/liquidations': { data: [{ ordre_id: 12, reference_om: REF, agent: AGENT, mission_id: 9, objet: OBJET, date_retour: '2026-12-05', solde: -79500, preparee_par: 'Amina BELLO' }] },
  '/api/liquidations/ordres/12': { data: ORDRE(12) },
  '/api/liquidations/ordres/13': { data: ORDRE(13, { liquidations: [LIQUIDATION, { ...LIQUIDATION, id: 2, statut: 'RENVOYEE', commentaire: 'Le péage est compté deux fois.' }] }) },
  '/api/dossiers': { data: { dossiers: [{ ...MISSION, ordres: 2, restes: 2, close_le: null }, { ...MISSION, id: 10, ordres: 1, restes: 0, close_le: '2026-12-20T08:00:00Z' }], page: 1, pages: 3, total: 42 } },
  '/api/dossiers/9': { data: {
    mission: { ...MISSION, origine: 'INTERNE', projet: 'Eau potable rurale, phase 2', bailleur: BAILLEUR.libelle, centre_cout: 'Direction administrative et financière', annulee: false },
    autorisations: [{ id: 5, numero: 'DM-2026-0005', type: 'INITIALE', decidee_le: '2026-11-15T08:00:00Z', visas: [{ libelle: 'Accord du responsable hiérarchique', nom: 'Rachidath LAWANI', le: '2026-11-14T08:00:00Z' }] }],
    rapport: { statut: 'VALIDE', auteur: 'Bienvenue HOUNSOU', decide_par: 'Rachidath LAWANI', decide_le: '2026-12-08T08:00:00Z', depart_reel: '2026-12-01', retour_reel: '2026-12-04' },
    livrables: [{ id: 1, intitule: 'Compte rendu de visite de chantier', statut: 'REMIS', fichier: 'compte-rendu.pdf', exige_par: BAILLEUR.libelle }],
    ordres: [{
      id: 12, reference: REF, beneficiaire: AGENT, statut: 'VALIDE', document_id: 2, version: 2, passages: PASSAGES_CARNET, preuves: [{ id: 3, source: 'TERRAIN', statut: 'SOUMISE', nom: 'attestation-de-passage-ordre-0009.pdf' }],
      depenses: DEPENSES, liquidation: { ...LIQUIDATION, preparee_par_nom: 'Amina BELLO', decidee_par_nom: null },
      versements: [{ type: 'AVANCE', montant: 875000, operateur: 'MTN', statut: 'CONFIRME', reference_operateur: 'TX-2026-00000981', le: '2026-12-02T08:00:00Z' }],
    }],
    synthese: { budget_prevu: 1350000, dont_frais_prevus: 100000, indemnites: 1250000, frais: 70500, regle: 875000, recouvre: 0, jours_prevus: 5, jours_realises: 4 },
    restes: [`${AGENT} (${REF}) : liquidation non validée.`, `${AGENT} (${REF}) : règlement non soldé.`], cloture: null,
  } },
  '/api/paiements/lots/4/releve': { data: RAPPROCHEMENT },
}

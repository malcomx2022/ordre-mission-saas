/** Pays, devises, bailleurs et analyses (lot 4) : formes du contrat OpenAPI, libellés longs. */
import type { PaysPlateforme } from '../src/services/plateforme'
import type { Pays } from '../src/types'

const LE = '2026-12-20T08:00:00Z'
const OBJET = 'Supervision des chantiers d’adduction d’eau potable des communes du Nord'

/** Profil rendu par l'API pour une organisation du Bénin (config/pays.php). */
export const BENIN: Pays = {
  code: 'BJ', nom: 'Bénin', devise: 'XOF', symbole: 'FCFA', indicatif: '229', fuseau: 'Africa/Porto-Novo',
  telephone: { motif: '^01\\d{8}$', exemple: '0197000000', regle: 'Le téléphone doit comporter 10 chiffres et débuter par 01.' },
  operateurs: [
    { code: 'MTN', libelle: 'MTN', prefixes: ['0151', '0190', '0191', '0196', '0197'], extension: 'txt', actif: true },
    { code: 'MOOV', libelle: 'Moov', prefixes: ['0145', '0160', '0164', '0165', '0168'], extension: 'xlsx', actif: true },
  ],
}
export const APPLICATION = { nom: 'Ordres de mission', operateurs: { MTN: true, MOOV: true }, pays: BENIN }

export const DEVISES = [
  { code: 'EUR', nom: 'Euro', taux: '655.957', date: null, source: 'Parité fixe' },
  { code: 'USD', nom: 'Dollar des États-Unis', taux: '605.25', date: '2026-12-01', source: 'BCEAO, cours moyen' },
]
export const BAILLEUR = { libelle: 'Fonds international pour l’eau et l’assainissement', natures: ['CARBURANT'], justificatif_obligatoire: true, consignes: 'Factures au nom du projet, originaux conservés dix ans.' }

const FICHE = { devise: 'XOF', indicatif: '225', operateurs: ['Orange', 'MTN', 'Moov', 'Wave'], nb_organisations: 0, origine: false, ouvert: false, historique: [] }
const OUVERTURE = {
  id: 1, juridique_par: 'Cabinet d’avocats associés du Golfe', juridique_le: '2026-12-01', juridique_reference: 'AVIS-2026-0117', securite_par: 'Audit et conformité numérique', securite_le: '2026-12-05',
  conclusions: 'Déclaration à l’autorité de protection des données faite avant toute inscription.', ouvert_par_nom: 'Exploitant', ouvert_le: LE, ferme_le: null, ferme_par_nom: null, motif_fermeture: null,
}
export const PAYS: PaysPlateforme[] = [
  { ...FICHE, code: 'BJ', nom: 'Bénin', indicatif: '229', operateurs: ['MTN', 'Moov'], nb_organisations: 3, origine: true, ouvert: true },
  { ...FICHE, code: 'CI', nom: 'Côte d’Ivoire', nb_organisations: 1, ouvert: true, historique: [OUVERTURE] },
  { ...FICHE, code: 'TG', nom: 'Togo' },
]

export const REPONSES_PAYS: Record<string, unknown> = {
  '/api/taux-change': { data: { devise: 'XOF', devises: [{ code: 'EUR', nom: 'Euro', parite: '655.957' }, { code: 'USD', nom: 'Dollar des États-Unis', parite: null }], cours: [{ id: 1, devise: 'USD', taux: '605.25', source: 'BCEAO, cours moyen du premier jour ouvré du mois', date_effet: '2026-12-01', saisi_par: 'Amina BELLO' }] } },
  '/api/rapports/bailleurs': { data: [
    { bailleur_id: 1, bailleur: BAILLEUR.libelle, projet_id: 1, projet_code: 'EAU-2', projet: 'Eau potable rurale, phase 2', budget: 25000000, missions: 4, indemnites: 4250000, frais: 370500, impute: 4620500, organisation: 45000, en_cours: 1250000, reste: 19129500 },
    { bailleur_id: 1, bailleur: BAILLEUR.libelle, projet_id: 2, projet_code: 'EAU-3', projet: 'Eau potable rurale, phase 3', budget: null, missions: 0, indemnites: 0, frais: 0, impute: 0, organisation: 0, en_cours: 0, reste: null },
  ] },
  '/api/analyses': { data: {
    du: '2026-01-01', au: '2026-12-31', missions: 12, arretees: 1, prevu: 18250000, realise: 16900000, frais_prevus: 900000, frais: 870500, delais: { approbation: 2.5, rapport: 4, liquidation: null },
    natures: [{ nature: 'CARBURANT', nombre: 9, total: 640500 }, { nature: 'AUTRE', nombre: 2, total: 230000 }],
    lignes: [{ mission_id: 9, objet: OBJET, destination: 'Parakou, Natitingou et Kandi', date_depart: '2026-12-01', date_retour: '2026-12-05', jours_prevus: 5, jours_realises: 4, prevu: 1350000, realise: 1320500 }, { mission_id: 10, objet: 'Mission courte', destination: 'Bohicon', date_depart: '2026-12-10', date_retour: '2026-12-11', jours_prevus: 2, jours_realises: null, prevu: 100000, realise: null }],
  } },
  '/api/analyses/signalements': { data: [
    { cle: 'DOUBLON-1-2', type: 'DOUBLON', mission_id: 9, objet: OBJET, ordre_id: 12, agent: 'HOUNSOU Bienvenue Marie-Madeleine', detail: 'Deux dépenses de même nature, même montant et même jour.', examen: null },
    { cle: 'DATES-3', type: 'DATES', mission_id: 9, objet: OBJET, ordre_id: 12, agent: 'ZANNOU Armel', detail: 'Dépense datée hors de la mission.', examen: { motif: 'Péage réglé la veille du départ.', par: 'Amina BELLO', le: LE } },
  ] },
  '/api/plateforme/pays': { data: PAYS },
}

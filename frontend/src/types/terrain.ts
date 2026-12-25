/** Lot 2 : passages sur le terrain, dépenses, liquidation, dossier, rapprochement. */
import type { LotPaiement } from './paiement'

export type SensPassage = 'ARRIVEE' | 'DEPART'
export type ResultatPassage = 'CORROBORE' | 'A_VERIFIER' | 'JUSTIFICATIF_REQUIS' | 'ECARTE'
export type MethodePassage = 'POSITION' | 'QR' | 'VISA' | 'DECLARATION' | 'EXCEPTION'

/** Sans coordonnées ni montant : cette forme va dans le carnet, que le téléphone conserve. */
export interface Passage {
  id: number
  etape_id: number | null
  sens: SensPassage
  methode: MethodePassage
  lieu: string | null
  date: string
  enregistre_le: string
  enregistre_par: string
  resultat: ResultatPassage
  explication: string
  note: string | null
  piece: string | null
  motif: string | null
  decide_par: string | null
  decide_le: string | null
  contestation: string | null
  /** Saisi sans réseau : `declare_le` est l'heure du téléphone, `enregistre_le` celle de la réception. */
  hors_connexion?: boolean
  declare_le?: string | null
}

export interface PassageSaisie {
  sens: SensPassage
  etape_id: number | null
  date: string
  latitude?: number
  longitude?: number
  precision?: number
  code?: string
  note?: string
  cle_saisie?: string
}

/** Ce que l'organisation a réglé, et ce que le téléphone peut donc proposer. */
export interface PresenceCarnet {
  active: boolean
  position: boolean
  depart: boolean
  conservation: number
  ouverte: boolean
}

export interface PassageATraiter extends Passage {
  mission_id: number
  objet: string
  agent: string
  reference_om: string
  position: { latitude: number; longitude: number; precision: number | null } | null
  position_effacee: boolean
}

export interface MissionAConstater {
  id: number
  objet: string
  destination: string
  date_depart: string
  date_retour: string
  ordres: number
  sans_arrivee: number
}

export interface CodeTerrain { id: number; code: string; lieu: string; expire_le: string; actif: boolean; qr: string }

export interface VisaAccueil {
  id: number
  lieu: string
  contact: string | null
  emis_par: string
  expire_le: string
  etat: 'EN_ATTENTE' | 'SIGNE' | 'EXPIRE' | 'RETIRE'
  signataire: string | null
  signataire_fonction: string | null
  arrivee: string | null
  depart: string | null
  observation: string | null
  intact: boolean | null
  /** Rendu une seule fois, à la création. */
  lien?: string
}

export interface PresenceMission {
  id: number
  objet: string
  destination: string
  close: boolean
  date_depart: string
  date_retour: string
  concerne: boolean
  ordres: { id: number; reference: string; agent: string; passages: Passage[]; attestation_versee: boolean }[]
  etapes: { id: number; lieu: string; contact_nom: string | null; date_arrivee: string }[]
  qr: CodeTerrain[]
  visas: VisaAccueil[]
}

/** Page de la personne qui reçoit la mission (sans compte). */
export interface Accueil {
  objet: string
  lieu: string
  contact: string | null
  contact_fonction: string | null
  date_arrivee: string
  date_depart: string
  personnes: { id: number; nom: string; reference: string }[]
  expire_le: string
  close: boolean
  signature: { nom: string; fonction: string; le: string; ordres: number[]; arrivee: string; depart: string | null; observation: string | null } | null
}

export interface AccueilSaisie {
  nom?: string
  fonction?: string
  ordres?: number[]
  arrivee?: string
  depart: string | null
  observation: string | null
  certification: boolean
}

// ── Dépenses et liquidation ──

export type StatutDepense = 'SOUMISE' | 'A_AUTORISER' | 'ACCEPTEE' | 'REFUSEE'

export interface Depense {
  id: number
  nature: string
  nature_libelle: string
  libelle: string
  montant: number
  montant_retenu: number | null
  statut: StatutDepense
  motif: string | null
  motif_autorisation: string | null
  sans_justificatif: string | null
  date_depense: string
  piece: string | null
  devise_origine: string | null
  montant_origine: string | null
  taux: string | null
  taux_date: string | null
  taux_source: string | null
  /** Qui supporte la dépense retenue ; null hors projet financé. */
  charge: 'BAILLEUR' | 'ORGANISATION' | null
  charge_motif: string | null
  saisie_par: string
  verifiee_par: string | null
  autorisee_par: string | null
}

/** Devise dans laquelle une dépense peut être déclarée, avec le cours en vigueur. */
export interface DeviseUtilisable { code: string; nom: string; taux: string; date: string | null; source: string }
/** Règles du financeur, montrées avant la dépense. */
export interface BailleurMission { libelle: string; natures: string[]; justificatif_obligatoire: boolean; consignes: string | null }

export interface DepenseAVerifier extends Depense {
  ordre_id: number
  mission_id: number
  objet: string
  agent: string
  reference_om: string
}

export interface DepenseSaisie {
  nature: string
  libelle: string
  date_depense: string
  montant: number
  devise?: string | null
  montant_origine?: string | null
  fichier: File | null
  sans_justificatif: string | null
}

export interface Liquidation {
  id: number
  statut: 'A_VALIDER' | 'VALIDEE' | 'RENVOYEE' | 'ANNULEE'
  jours_prevus: number
  jours_realises: number | null
  jours_retenus: number
  indemnites: number
  frais: number
  total: number
  avance: number
  solde: number
  observation: string | null
  commentaire: string | null
  preparee_par: string
  preparee_le: string
  decidee_par: string | null
  decidee_le: string | null
  intacte: boolean | null
}

export interface MesDepenses { natures: Record<string, string>; devises: DeviseUtilisable[]; bailleur: BailleurMission | null; ouvert: boolean; depenses: Depense[]; liquidation: Liquidation | null }

export type VueLiquidations = 'A_PREPARER' | 'A_VALIDER' | 'VALIDEE'

export interface LiquidationResume {
  ordre_id: number
  reference_om: string
  agent: string
  mission_id: number
  objet: string
  date_retour: string
  solde: number | null
  preparee_par: string | null
}

export interface CompteOrdre {
  jours_prevus: number
  jours_realises: number | null
  jours_proposes: number
  jours_retenus: number
  duree_prevue: number
  indemnites: number
  frais: number
  total: number
  avance: number
  solde: number
  budget: number
  frais_mission: number
  obstacles: string[]
}

export interface LiquidationOrdre {
  ordre: { id: number; reference_om: string; agent: string; statut: string }
  mission: { id: number; objet: string; close: boolean }
  concerne: boolean
  compte: CompteOrdre | null
  natures: Record<string, string>
  devises: DeviseUtilisable[]
  bailleur: BailleurMission | null
  depenses: Depense[]
  liquidations: Liquidation[]
}

// ── Devises, bailleurs, analyses (lot 4) ──

export interface CoursDevise { id: number; devise: string; taux: string; source: string; date_effet: string; saisi_par: string }
export interface EtatChange { devise: string; devises: { code: string; nom: string; parite: string | null }[]; cours: CoursDevise[] }

export interface VentilationProjet {
  bailleur_id: number; bailleur: string; projet_id: number; projet_code: string; projet: string; budget: number | null; missions: number
  indemnites: number; frais: number; impute: number; organisation: number; en_cours: number; reste: number | null
}
export interface DepenseBailleur {
  id: number; date: string; projet: string; reference_om: string; agent: string; nature: string; libelle: string; montant: number
  devise_origine: string | null; montant_origine: string | null; charge: 'BAILLEUR' | 'ORGANISATION'; charge_motif: string | null; piece: string | null; sans_justificatif: string | null
}

export interface Analyse {
  du: string; au: string; missions: number; arretees: number; prevu: number; realise: number; frais_prevus: number; frais: number
  delais: { approbation: number | null; rapport: number | null; liquidation: number | null }
  natures: { nature: string; nombre: number; total: number }[]
  lignes: { mission_id: number; objet: string; destination: string; date_depart: string; date_retour: string; jours_prevus: number; jours_realises: number | null; prevu: number; realise: number | null }[]
}
export interface Signalement {
  cle: string; type: 'DOUBLON' | 'MONTANT' | 'DATES' | 'RAPPORT'; mission_id: number; objet: string; ordre_id: number; agent: string; detail: string
  examen: { motif: string; par: string; le: string } | null
}

// ── Dossier de mission ──

export interface DossierResume {
  id: number
  objet: string
  destination: string
  date_depart: string
  date_retour: string
  ordres: number
  restes: number
  close_le: string | null
}

export interface Dossier {
  mission: { id: number; objet: string; destination: string; origine: string; date_depart: string; date_retour: string; projet: string | null; bailleur: string | null; centre_cout: string | null; annulee: boolean }
  autorisations: { id: number; numero: string; type: string; decidee_le: string | null; visas: { libelle: string; nom: string; le: string }[] }[]
  rapport: { statut: string; auteur: string; decide_par: string | null; decide_le: string | null; depart_reel: string | null; retour_reel: string | null } | null
  livrables: { id: number; intitule: string; statut: string; fichier: string | null; exige_par: string | null }[]
  ordres: {
    id: number
    reference: string
    beneficiaire: string
    statut: string
    document_id: number | null
    version: number | null
    passages: Pick<Passage, 'id' | 'sens' | 'methode' | 'lieu' | 'resultat' | 'explication' | 'date'>[]
    preuves: { id: number; source: string; statut: string; nom: string | null }[]
    depenses: Pick<Depense, 'id' | 'libelle' | 'nature' | 'montant' | 'montant_retenu' | 'statut' | 'charge'>[]
    liquidation: (Pick<Liquidation, 'id' | 'statut' | 'jours_prevus' | 'jours_retenus' | 'indemnites' | 'frais' | 'total' | 'avance' | 'solde'> & { preparee_par_nom: string; decidee_par_nom: string | null }) | null
    versements: { type: string; montant: number; operateur: string | null; statut: string; reference_operateur: string | null; le: string | null }[]
  }[]
  synthese: { budget_prevu: number; dont_frais_prevus: number; indemnites: number; frais: number; regle: number; recouvre: number; jours_prevus: number; jours_realises: number | null }
  restes: string[]
  cloture: { le: string; par: string; intacte: boolean } | null
}

// ── Rapprochement d'un relevé d'opérateur ──

export type ColonneReleve = 'telephone' | 'montant' | 'statut' | 'reference'
export interface LigneReleve { telephone: string; montant: number | null; statut: string | null; reference: string | null }

export interface Rapprochement {
  lot: LotPaiement
  releve: { id: number; nom: string; nb_lignes: number; importe_par: string; importe_le: string; applique_par: string | null; applique_le: string | null } | null
  versements: {
    versement_id: number
    reference_om: string
    beneficiaire: string
    telephone: string
    montant: number
    proposition: 'PAYE' | 'ECHEC' | 'A_DECIDER'
    explication: string
    reference: string | null
    lignes: LigneReleve[]
  }[]
  inconnues: LigneReleve[]
  colonnes?: Record<ColonneReleve, number | null>
  entetes?: string[]
  colonnes_a_designer?: boolean
}

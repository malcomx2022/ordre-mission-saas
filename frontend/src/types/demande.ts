import type { Passage, PresenceCarnet } from './terrain'

export type StatutDemande = 'BROUILLON' | 'SOUMISE' | 'A_CORRIGER' | 'APPROUVEE' | 'REFUSEE' | 'ANNULEE'
export type StatutRapport = 'BROUILLON' | 'SOUMIS' | 'A_COMPLETER' | 'VALIDE'
export type VueDemandes = 'mes' | 'a_decider' | 'toutes'

export interface Participant {
  agent_id: number
  nom: string
  matricule: string
  role: 'PARTICIPANT' | 'CAV'
  type_prise_en_charge: string
  /** Null : toute la durée de la mission. */
  nb_jours: number | null
  montant_transport: number
  /** Null : aucun taux au barème pour cette personne. */
  montant_estime?: number | null
}

export interface EtapeItineraire {
  lieu: string
  site_id: number | null
  date_arrivee: string
  date_depart: string
  activites: string | null
  contact_nom: string | null
  contact_telephone: string | null
}

export interface LivrablePrevu { intitule: string; echeance: string | null }

export interface Approbation {
  id: number
  tour: number
  rang: number
  libelle: string
  statut: 'EN_ATTENTE' | 'APPROUVEE' | 'REFUSEE' | 'CORRECTION' | 'SANS_OBJET'
  par: string | null
  fonction: string | null
  /** Décision prise par délégation de cette personne. */
  pour: string | null
  commentaire: string | null
  le: string | null
}

export interface DocumentOm { id: number; version: number; statut: 'VALIDE' | 'REMPLACE' | 'REVOQUE'; emis_le: string }

export interface Chevauchement {
  agent_id: number
  agent: string
  nature: 'MISSION' | 'DEMANDE'
  /** Null sans droit de consultation : on sait la personne prise, pas où. */
  reference: string | null
  destination: string | null
  du: string
  au: string
  jours_communs: number
}

/** Ligne de liste. */
export interface Demande {
  id: number
  numero: string
  type: 'INITIALE' | 'AVENANT'
  statut: StatutDemande
  demandeur_nom: string
  est_demandeur: boolean
  modifiable: boolean
  mission_id: number | null
  objet: string
  contexte: string | null
  destination: string
  zone_code: string
  date_depart: string
  date_retour: string
  projet_id: number | null
  centre_cout_id: number | null
  vehicule_id: number | null
  modele_om_id: number | null
  moyen_transport: string | null
  prise_en_charge_tiers: boolean
  autres_frais: number
  montant_estime: number
  motif: string | null
  soumise_le: string | null
  decidee_le: string | null
  etape_courante: string | null
}

export interface DemandeDetail extends Demande {
  participants: Participant[]
  etapes: EtapeItineraire[]
  livrables: LivrablePrevu[]
  approbations: Approbation[]
  a_decider: boolean
  approbateurs: string[]
  chevauchements: Chevauchement[]
  mission: {
    id: number
    annulee_le: string | null
    motif_annulation: string | null
    rapport: StatutRapport | null
    peut_annuler: boolean
    peut_avenant: boolean
    ordres: { id: number; reference: string; agent: string; statut: string; documents: DocumentOm[] }[]
  } | null
}

export type DemandeSaisie = Pick<DemandeDetail,
  'objet' | 'contexte' | 'destination' | 'zone_code' | 'date_depart' | 'date_retour' | 'projet_id' | 'centre_cout_id'
  | 'vehicule_id' | 'modele_om_id' | 'moyen_transport' | 'prise_en_charge_tiers' | 'autres_frais' | 'motif'
  | 'participants' | 'etapes' | 'livrables'>

// ── Carnet (aucun montant : le téléphone le conserve) ──

export interface CarnetResume {
  id: number
  objet: string
  destination: string
  date_depart: string
  date_retour: string
  reference: string | null
  annulee: boolean
  rapport: StatutRapport | null
}

export interface Livrable {
  id: number
  intitule: string
  echeance: string | null
  statut: string
  /** Bailleur qui exige la pièce. */
  exige_par: string | null
  fichier: string | null
  depose_par: string | null
  depose_le: string | null
}

export const RUBRIQUES_RAPPORT = {
  activites: 'Activités réalisées',
  resultats: 'Résultats obtenus',
  difficultes: 'Difficultés rencontrées',
  recommandations: 'Recommandations et suites',
} as const

export interface RapportSaisie {
  depart_reel: string | null
  retour_reel: string | null
  activites: string | null
  resultats: string | null
  difficultes: string | null
  recommandations: string | null
  /** Version sur laquelle on écrit : 409 si le rapport a changé depuis. */
  version?: number
  cle_saisie?: string
}

export interface RapportMission extends RapportSaisie {
  statut: StatutRapport
  auteur: string
  soumis_le: string | null
  decide_par: string | null
  decide_le: string | null
  commentaire: string | null
  hors_connexion?: boolean
  declare_le?: string | null
}

export interface Carnet extends Omit<CarnetResume, 'rapport'> {
  role: 'PARTICIPANT' | 'CAV'
  motif_annulation: string | null
  participants: { nom: string; role: string }[]
  moyen_transport: string | null
  vehicule: string | null
  projet: string | null
  ordre: {
    document_id: number
    version: number
    emis_le: string
    visas: { libelle: string; nom: string; fonction: string | null; le: string }[]
    verification: string
    qr: string
  } | null
  etapes: (Omit<EtapeItineraire, 'site_id'> & { id: number })[]
  passages: Passage[]
  presence: PresenceCarnet
  livrables: Livrable[]
  rapport: RapportMission | null
  rapport_ouvert: boolean
}

export interface CompteRenduResume {
  id: number
  objet: string
  destination: string
  date_retour: string
  auteur: string
  soumis_le: string | null
  statut: StatutRapport
}

export interface CompteRendu {
  id: number
  mission: Omit<CarnetResume, 'reference' | 'annulee' | 'rapport'> & { participants: { nom: string; role: string }[] }
  rapport: RapportMission
  livrables: Livrable[]
  peut_decider: boolean
}

// ── Réglages : circuit, modèles d'ordre, délégations, invitations ──

export interface CircuitEtape {
  libelle: string
  approbateur: 'RESPONSABLE' | 'ROLE' | 'UTILISATEUR'
  role: string | null
  utilisateur_id: number | null
  montant_min: number | null
  zones: string[]
  projets: number[]
  sur_projet: boolean
}

export interface Circuit {
  version: number
  statut: 'BROUILLON' | 'PUBLIE'
  publie_le: string | null
  publie_par: string | null
  anomalies: string[]
  etapes: CircuitEtape[]
}

export interface EtatCircuit {
  publie: Circuit | null
  brouillon: Circuit | null
  profils: { code: string; libelle: string }[]
  comptes: { id: number; nom: string; profil: string }[]
}

export interface Simulation {
  version: number
  statut: string
  anomalies: string[]
  etapes: { rang: number; libelle: string; requise: boolean; approbateurs: string[] }[]
}

export interface ContenuModele {
  langue?: 'fr' | 'en' | 'pt'
  titre: string
  numerotation: string
  blocs: string[]
  champs_obligatoires: string[]
  mentions: string | null
}

export interface VersionModele { version: number; contenu: ContenuModele; publie_le: string | null; publie_par: string | null }

export interface ModeleOm {
  id: number
  nom: string
  par_defaut: boolean
  actif: boolean
  publiee: VersionModele | null
  brouillon: VersionModele | null
}

export interface EtatModeles {
  modeles: ModeleOm[]
  blocs: { code: string; libelle: string }[]
  champs: { code: string; libelle: string }[]
}

export interface Delegation {
  id: number
  de: string
  a: string
  du: string
  au: string
  motif: string
  /** Donnée par moi (sinon : reçue). */
  donnee: boolean
  etat: 'EN_COURS' | 'A_VENIR' | 'TERMINEE' | 'REVOQUEE'
}

export interface Invitation {
  id: number
  email: string
  role: string
  role_libelle: string
  invitee_par: string
  expire_le: string
  created_at: string
  etat: 'EN_ATTENTE' | 'ACCEPTEE' | 'REVOQUEE' | 'EXPIREE'
}

export interface Verification {
  organisation: string
  reference: string
  version: number
  etat: 'VALIDE' | 'TERMINE' | 'REMPLACE' | 'REVOQUE' | 'NON_CONFORME'
  du: string
  au: string
  emis_le: string
  retire_le: string | null
}

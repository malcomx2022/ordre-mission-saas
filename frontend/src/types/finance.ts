import type { Operateur } from './agent'
import type { LotPaiement } from './paiement'

export type StatutInstruction = 'PREPAREE' | 'TRANSMISE' | 'EN_COURS' | 'INCERTAINE' | 'REUSSIE' | 'ECHOUEE' | 'ANNULEE'
export type EnvironnementPaiement = 'TEST' | 'REEL'

/** Compte de l'organisation chez un prestataire. Les clés n'en ressortent jamais. */
export interface ConnexionPaiement {
  prestataire: string
  libelle: string
  operateurs_possibles: Operateur[]
  environnement: EnvironnementPaiement
  operateurs: Operateur[]
  actif: boolean
  double_controle: boolean
  cle_api_definie: boolean
  secret_webhook_defini: boolean
  verifiee_le: string | null
  en_suspens: number
  adresse_notifications: string
}

export interface PrestataireActif { prestataire: string; libelle: string; environnement: EnvironnementPaiement; operateurs: Operateur[]; double_controle: boolean }

export interface EvenementPaiement {
  source: 'ENVOI' | 'CONSULTATION' | 'NOTIFICATION' | 'DECISION'
  nom: string
  statut: StatutInstruction | null
  detail: string | null
  par: string | null
  le: string | null
}

export interface InstructionPaiement {
  id: number
  lot_id: number
  reference: string
  statut: StatutInstruction
  environnement: EnvironnementPaiement
  prestataire: string
  reference_om: string
  mission: string | null
  beneficiaire: string
  telephone: string
  operateur: Operateur
  montant: number
  motif: string | null
  alerte: string | null
  reference_operateur: string | null
  reference_prestataire: string | null
  transmis_par: string
  transmise_le: string
  terminee_le: string | null
  abandon_possible: boolean
  journal: EvenementPaiement[]
}

export interface SuiviLot { lot: LotPaiement; instructions: InstructionPaiement[] }

/** Un compte de trésorerie par opérateur du pays : `compte_mtn`, `compte_moov`… */
export interface PlanComptable {
  [cle: string]: string
  journal_paiement: string
  journal_operations: string
  compte_personnel: string
  compte_indemnites: string
  compte_frais: string
  compte_retenue: string
  depuis: string
}

export interface ExportComptable {
  id: number
  numero: number
  jusqu_au: string
  nb_pieces: number
  total: number
  par: string
  le: string
  annule_le: string | null
  annule_par: string | null
  motif_annulation: string | null
}

export interface Comptabilite {
  plan: PlanComptable
  plan_enregistre: boolean
  jusqu_au: string
  apercu: { nb_pieces: number; total: number; contrepassations: number; essais: number }
  exports: ExportComptable[]
}

export type Periodicite = 'MENSUEL' | 'ANNUEL'
export type EtatAbonnement = 'A_JOUR' | 'EN_RETARD' | 'ECHU'
export interface AlerteAbonnement { etat: EtatAbonnement; fin: string; limite_grace: string }

export interface SaisieOffre {
  code?: string
  nom: string
  description: string | null
  prix_mensuel: number
  prix_annuel: number
  max_utilisateurs: number | null
  max_missions: number | null
  modules: string[]
  actif: boolean
}
export interface Offre extends SaisieOffre { id: number; code: string }

export interface EcheanceAbonnement { id: number; du: string; au: string; montant: number; statut: 'A_REGLER' | 'REGLEE' | 'ANNULEE'; reglee_le: string | null; reference: string | null }

export interface Abonnement extends AlerteAbonnement {
  id: number
  offre_id: number
  offre: string
  statut: 'ESSAI' | 'ACTIF' | 'RESILIE'
  periodicite: Periodicite
  prix: number
  devise: string
  max_utilisateurs: number | null
  max_missions: number | null
  modules: string[]
  debut: string
  echeances: EcheanceAbonnement[]
}

export interface UsageOrganisation { utilisateurs: number; missions: number }
export interface MonAbonnement { abonnement: Abonnement | null; usage: UsageOrganisation }
export interface OrganisationAbonnee { id: number; nom: string; code: string; actif: boolean; usage: UsageOrganisation; abonnement: Abonnement | null }
export interface EtatAbonnements { revenu_mensuel: number; devise: string; offres: Offre[]; modules: Record<string, string>; organisations: OrganisationAbonnee[] }

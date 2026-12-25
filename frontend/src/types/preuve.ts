import type { Operateur } from './agent'

/** Preuve de mission (attestation de présence, photo…) : justifie le RELIQUAT d'un OM. */
export type StatutPreuve = 'SOUMISE' | 'ACCEPTEE' | 'REFUSEE'

export const STATUT_PREUVE_LABELS: Record<StatutPreuve, string> = {
  SOUMISE: 'À vérifier',
  ACCEPTEE: 'Acceptée',
  REFUSEE: 'Refusée',
}

export interface ControlePreuve {
  cle: 'reference_unique' | 'date_periode'
  ok: boolean | null
  libelle: string
  detail: string
}

export interface Preuve {
  id: number
  ordre_mission_id: number
  depot: string
  source: 'AGENT' | 'GUICHET'
  statut: StatutPreuve
  nom: string
  mime: string
  taille: number
  empreinte: string
  reference: string | null
  date_realisation: string | null
  lieu: string | null
  motif_refus: string | null
  verifiee_par_nom: string | null
  verifiee_le: string | null
  deposee_le: string
  /** État des reliquats en signature ou validé : ni refus ni suppression. */
  figee: boolean
  ordre_mission?: {
    id: number
    reference_om: string
    statut: string
    reliquat: number
    beneficiaire: string | null
    matricule: string | null
    role: 'PARTICIPANT' | 'CAV'
  } | null
  mission?: {
    id: number
    objet: string
    destination: string
    date_depart: string | null
    date_retour: string | null
  } | null
  controles?: ControlePreuve[]
  autres?: { id: number; nom: string; mime: string; statut: StatutPreuve }[]
}

export interface CompteursPreuves {
  soumises: number
  acceptees: number
  refusees: number
  om_sans_preuve: number
}

export interface PreuvesOrdre {
  reliquat_a_justifier: boolean
  justifie: boolean
  preuves: Preuve[]
}

/** Suivi du reliquat vu par l'agent sur le portail. */
export type SuiviReliquat = 'SANS_RELIQUAT' | 'PAYE' | 'JUSTIFIE' | 'EN_VERIFICATION' | 'A_JUSTIFIER'

/**
 * Étape du reliquat justifié (`reliquat.etape`, renseignée seulement pour JUSTIFIE) :
 * où en est l'état des reliquats de la mission, puis le fichier de paiement.
 * AVANCE_A_VERSER : état validé, mais le reliquat attend le versement de l'avance.
 * HORS_ETAT : preuve acceptée après l'établissement de l'état, l'OM n'y figure pas.
 */
export type EtapeReliquat = 'EN_PREPARATION' | 'CONTROLE' | 'VISE_DAF' | 'AVANCE_A_VERSER' | 'VALIDE' | 'FICHIER_TRANSMIS' | 'HORS_ETAT'

/** Ce que l'agent voit de SON ordre de mission (portail public). */
export interface PortailOrdre {
  symbole: string
  reference_om: string
  beneficiaire: string | null
  mission: { objet: string | null; destination: string | null; date_depart: string | null; date_retour: string | null }
  nb_jours: number
  avance: { montant: number; paye: boolean }
  reliquat: { montant: number; statut: SuiviReliquat; etape?: EtapeReliquat | null }
  operateur: Operateur | null
  telephone_fin: string | null
  peut_deposer: boolean
  preuves: { depot: string; nom: string; statut: StatutPreuve; motif_refus: string | null; deposee_le: string }[]
}

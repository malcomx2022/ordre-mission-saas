export * from './agent'
export * from './mission'
export * from './paiement'
export * from './bareme'
export * from './etat'
export * from './preuve'
export * from './demande'
export * from './terrain'
export * from './finance'

export type UserRole =
  | 'SUPER_ADMIN' | 'ADMIN' | 'GESTIONNAIRE_OM' | 'AGENT_FINANCIER'
  | 'DAF' | 'DG' | 'CONTROLEUR' | 'LECTEUR' | 'RESPONSABLE' | 'MISSIONNAIRE'

/** Compte de la plateforme : hors organisation, jamais proposé dans l'administration. */
export type RoleCompte = UserRole | 'EXPLOITANT'

export const ROLE_LABELS: Record<RoleCompte, string> = {
  EXPLOITANT: 'Exploitant de la plateforme',
  SUPER_ADMIN: 'Super administrateur',
  ADMIN: 'Administrateur',
  GESTIONNAIRE_OM: 'Gestionnaire OM',
  AGENT_FINANCIER: 'Agent financier',
  DAF: "Directeur de l'Administration et des Finances",
  DG: 'Directeur Général',
  CONTROLEUR: 'Contrôleur',
  LECTEUR: 'Lecteur',
  RESPONSABLE: 'Responsable',
  MISSIONNAIRE: 'Missionnaire',
}

export interface User {
  id: number
  name: string
  email: string
  role: RoleCompte
  role_libelle?: string
  telephone?: string | null
  /** Fiche agent de la personne (règle « signataire non bénéficiaire »). */
  agent_id?: number | null
  agent?: { id: number; nom_complet: string; matricule: string } | null
  actif?: boolean
  must_change_password?: boolean
  /** null : compte de l'exploitant. */
  organisation_id?: number | null
  mfa_active?: boolean
  /** Profil sensible sans second facteur : l'API est bloquée jusqu'à l'activation. */
  mfa_a_activer?: boolean
  derniere_connexion?: string | null
  cree_par?: number | null
  email_verified_at?: string
  created_at?: string
  updated_at?: string
}

export interface ApiErrorResponse {
  message: string
  errors?: Record<string, string[]>
}

/** Session ouverte : le jeton est dans un cookie HttpOnly, jamais dans la réponse. */
export interface Session {
  user: User
  permissions: string[]
  mfa_a_activer?: boolean
}

export type LoginResponse = Session | { mfa_requise: true; defi: string }

export interface MfaPreparation {
  secret: string
  /** Image du QR code (data URI). */
  qr: string
}

/** Identité de l'organisation : interface et en-tête de ses documents. */
export interface Organisation {
  code: string
  nom: string
  sigle: string | null
  mention: string | null
  adresse: string | null
  telephone: string | null
  email: string | null
  couleur: string | null
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface ApiResponse<T> {
  data: T
  message?: string
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: PaginationMeta
}

export interface AuditLog {
  id: number
  action: string
  entite: string
  entite_id: number | null
  donnees?: Record<string, unknown> | null
  ip_address?: string | null
  utilisateur?: { id: number; name: string; email: string; role: UserRole } | null
  created_at: string
}
export type { BailleurRef } from '@/utils/referentiels'

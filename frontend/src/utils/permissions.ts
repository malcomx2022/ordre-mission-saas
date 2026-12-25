import type { UserRole } from '@/types'

/**
 * Source UNIQUE du RBAC côté frontend (miroir de App\Support\Permissions).
 * Utilisée par useAuth, le guard du routeur et la directive v-permission.
 */
export type Permission =
  | 'dashboard.consulter'
  | 'personnel.consulter' | 'personnel.gerer'
  | 'om.consulter' | 'om.retranscrire' | 'om.valider' | 'om.numeroter'
  | 'om.viser' | 'om.approuver' | 'om.rejeter'
  | 'paiements.consulter' | 'paiements.generer' | 'paiements.confirmer' | 'paiements.preuves'
  | 'paiements.transmettre' | 'comptabilite.exporter'
  | 'baremes.consulter' | 'baremes.modifier'
  | 'rapports.consulter'
  | 'audit.consulter'
  | 'utilisateurs.gerer'
  | 'superadmins.gerer'
  | 'parametres.gerer'
  | 'roles.gerer'
  | 'demandes.creer' | 'demandes.consulter' | 'demandes.approuver'
  | 'carnet.consulter' | 'comptes_rendus.valider'
  | 'referentiels.gerer' | 'circuits.gerer' | 'modeles.gerer'
  | 'presences.valider' | 'liquidations.consulter' | 'depenses.verifier' | 'liquidations.valider'
  | PermissionPlateforme

/** Réservée à l'exploitant : hors de `TOUTES_PERMISSIONS`, aucun profil d'organisation ne la reçoit. */
export type PermissionPlateforme = 'plateforme.gerer'

export const TOUTES_PERMISSIONS: Permission[] = [
  'dashboard.consulter',
  'personnel.consulter', 'personnel.gerer',
  'om.consulter', 'om.retranscrire', 'om.valider', 'om.numeroter',
  'om.viser', 'om.approuver', 'om.rejeter',
  'paiements.consulter', 'paiements.generer', 'paiements.confirmer', 'paiements.preuves',
  'paiements.transmettre', 'comptabilite.exporter',
  'baremes.consulter', 'baremes.modifier',
  'rapports.consulter',
  'audit.consulter',
  'utilisateurs.gerer',
  'superadmins.gerer',
  'parametres.gerer',
  'roles.gerer',
  'demandes.creer', 'demandes.consulter', 'demandes.approuver',
  'carnet.consulter', 'comptes_rendus.valider',
  'referentiels.gerer', 'circuits.gerer', 'modeles.gerer',
  'presences.valider', 'liquidations.consulter', 'depenses.verifier', 'liquidations.valider',
]

/**
 * Libellés lisibles des permissions (source unique, exhaustive : une entrée par
 * clé de `TOUTES_PERMISSIONS`). Utilisée par la fiche profil et l'écran 403.
 */
export const PERMISSION_LABELS: Record<Permission, string> = {
  'dashboard.consulter': 'Tableau de bord',
  'personnel.consulter': 'Consulter le personnel',
  'personnel.gerer': 'Gérer le personnel',
  'om.consulter': 'Consulter les OM',
  'om.retranscrire': 'Retranscrire les missions',
  'om.valider': 'Valider / rejeter les OM',
  'om.numeroter': "Numéroter l'état de paiement",
  'om.viser': "Viser l'état de paiement (DAF)",
  'om.approuver': "Approuver l'état de paiement (DG)",
  'om.rejeter': 'Rejeter un OM',
  'paiements.consulter': 'Consulter les paiements',
  'paiements.generer': 'Générer les fichiers de paiement',
  'paiements.confirmer': 'Confirmer les paiements',
  'paiements.preuves': 'Vérifier les preuves de mission',
  'paiements.transmettre': 'Transmettre un lot au prestataire de paiement',
  'comptabilite.exporter': 'Exporter les écritures comptables',
  'baremes.consulter': 'Consulter le barème',
  'baremes.modifier': 'Modifier le barème',
  'rapports.consulter': 'Consulter les rapports',
  'audit.consulter': "Consulter le journal d'audit",
  'utilisateurs.gerer': 'Gérer les utilisateurs',
  'superadmins.gerer': 'Gérer les super administrateurs',
  'parametres.gerer': 'Paramètres système',
  'roles.gerer': 'Gérer la matrice des rôles',
  'demandes.creer': 'Demander une mission',
  'demandes.consulter': 'Consulter toutes les demandes',
  'demandes.approuver': 'Approuver les demandes',
  'carnet.consulter': 'Carnet de ses missions',
  'comptes_rendus.valider': 'Valider les rapports de mission',
  'referentiels.gerer': 'Gérer les référentiels',
  'circuits.gerer': "Régler le circuit d'approbation",
  'modeles.gerer': "Gérer les modèles d'ordre",
  'presences.valider': 'Constater les présences',
  'liquidations.consulter': 'Consulter dépenses, liquidations et dossiers',
  'depenses.verifier': 'Vérifier les dépenses et préparer les liquidations',
  'liquidations.valider': 'Valider les liquidations et clore les dossiers',
  'plateforme.gerer': 'Exploiter la plateforme',
}

export const ROLE_PERMISSIONS: Record<UserRole, Permission[]> = {
  SUPER_ADMIN: TOUTES_PERMISSIONS,
  ADMIN: [
    'dashboard.consulter',
    'personnel.consulter', 'personnel.gerer',
    'om.consulter',
    'paiements.consulter',
    'baremes.consulter', 'baremes.modifier',
    'rapports.consulter',
    'audit.consulter',
    'utilisateurs.gerer',
    'demandes.creer', 'demandes.consulter', 'carnet.consulter',
    'referentiels.gerer', 'circuits.gerer', 'modeles.gerer',
  ],
  GESTIONNAIRE_OM: [
    'dashboard.consulter',
    'personnel.consulter', 'personnel.gerer',
    'om.consulter', 'om.retranscrire',
    'paiements.consulter',
    'baremes.consulter',
    'rapports.consulter',
    'demandes.creer', 'demandes.consulter', 'carnet.consulter', 'referentiels.gerer',
    'presences.valider', 'liquidations.consulter',
  ],
  AGENT_FINANCIER: [
    'dashboard.consulter',
    'personnel.consulter',
    'om.consulter',
    'paiements.consulter', 'paiements.generer', 'paiements.confirmer', 'paiements.preuves', 'paiements.transmettre', 'comptabilite.exporter',
    'baremes.consulter',
    'rapports.consulter',
    'demandes.creer', 'demandes.consulter', 'carnet.consulter',
    'liquidations.consulter', 'depenses.verifier',
  ],
  // 1re signature du circuit double : « Vu » du DAF.
  DAF: [
    'dashboard.consulter',
    'personnel.consulter',
    'om.consulter', 'om.numeroter', 'om.viser', 'om.rejeter',
    'paiements.consulter', 'comptabilite.exporter',
    'baremes.consulter',
    'rapports.consulter',
    'audit.consulter',
    'demandes.creer', 'demandes.consulter', 'demandes.approuver', 'carnet.consulter', 'comptes_rendus.valider',
    'presences.valider', 'liquidations.consulter', 'liquidations.valider',
  ],
  // 2e et derniere signature : le DG arrete l'etat, l'OM devient payable.
  DG: [
    'dashboard.consulter',
    'personnel.consulter',
    'om.consulter', 'om.numeroter', 'om.approuver', 'om.rejeter',
    'paiements.consulter',
    'baremes.consulter',
    'rapports.consulter',
    'audit.consulter',
    'demandes.creer', 'demandes.consulter', 'demandes.approuver', 'carnet.consulter', 'comptes_rendus.valider',
    'presences.valider', 'liquidations.consulter', 'liquidations.valider',
  ],
  CONTROLEUR: [
    'dashboard.consulter',
    'personnel.consulter',
    'om.consulter', 'om.valider', 'om.numeroter', 'om.rejeter',
    'paiements.consulter',
    'baremes.consulter',
    'rapports.consulter',
    'audit.consulter',
    'demandes.creer', 'demandes.consulter', 'demandes.approuver', 'carnet.consulter', 'comptes_rendus.valider',
    'presences.valider', 'liquidations.consulter',
  ],
  LECTEUR: [
    'dashboard.consulter',
    'om.consulter',
    'rapports.consulter',
    'demandes.consulter',
  ],
  RESPONSABLE: [
    'personnel.consulter',
    'demandes.creer', 'demandes.consulter', 'demandes.approuver',
    'carnet.consulter', 'comptes_rendus.valider',
    'presences.valider',
  ],
  MISSIONNAIRE: ['demandes.creer', 'carnet.consulter'],
}

export function permissionsForRole(role?: UserRole | string | null): Permission[] {
  if (!role) return []
  return ROLE_PERMISSIONS[role as UserRole] ?? []
}

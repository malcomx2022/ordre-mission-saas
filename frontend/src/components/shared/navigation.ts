import type { Permission } from '@/utils/permissions'

/**
 * Définition du menu latéral.
 *
 * Règle : chaque entrée porte la MÊME permission que le `meta.permission` de sa
 * route (cf. router/index.ts). Un lien affiché doit toujours mener à un écran
 * réellement accessible — sans quoi l'utilisateur atterrit sur /403 ou sur un
 * écran vide accompagné d'un 403 de l'API. La cohérence est verrouillée par
 * `__tests__/navigation.spec.ts`.
 *
 * Extrait du composant pour rester testable : `<script setup>` n'exporte rien.
 */
export interface NavItem {
  label: string
  icon: string
  to: string
  badge?: number
  permission?: Permission
  /** Sous-écrans, dépliés quand la section parente est active. */
  children?: NavItem[]
}

export interface NavGroup {
  title: string
  items: NavItem[]
}

export const NAVIGATION: NavGroup[] = [
  {
    title: 'Plateforme',
    items: [
      { label: 'Organisations', icon: 'briefcase', to: '/plateforme/organisations', permission: 'plateforme.gerer' },
      { label: 'Pays', icon: 'map', to: '/plateforme/pays', permission: 'plateforme.gerer' },
      { label: 'Offres et abonnements', icon: 'credit-card', to: '/plateforme/abonnements', permission: 'plateforme.gerer' },
      { label: 'Sauvegardes', icon: 'shield', to: '/plateforme/sauvegardes', permission: 'plateforme.gerer' },
      { label: "Journal de l'exploitant", icon: 'clock', to: '/plateforme/journal', permission: 'plateforme.gerer' },
    ],
  },
  {
    title: 'Principal',
    items: [
      { label: 'Tableau de bord', icon: 'grid', to: '/', permission: 'dashboard.consulter' },
    ],
  },
  {
    title: 'Mes missions',
    items: [
      { label: 'Carnet de mission', icon: 'map', to: '/carnet', permission: 'carnet.consulter' },
      {
        label: 'Mes demandes', icon: 'send', to: '/demandes', permission: 'demandes.creer',
        children: [
          { label: 'Nouvelle demande', icon: '', to: '/demandes/nouvelle', permission: 'demandes.creer' },
        ],
      },
      { label: 'À approuver', icon: 'inbox', to: '/demandes/a-approuver', permission: 'demandes.approuver' },
      { label: 'Rapports à valider', icon: 'clipboard', to: '/comptes-rendus', permission: 'comptes_rendus.valider' },
      {
        label: 'Présences', icon: 'map', to: '/presences', permission: 'presences.valider',
        children: [
          { label: 'Codes temporaires', icon: '', to: '/presences/codes', permission: 'presences.valider' },
        ],
      },
      { label: 'Délégations', icon: 'users', to: '/delegations', permission: 'demandes.approuver' },
      { label: 'Toutes les demandes', icon: 'list', to: '/demandes/toutes', permission: 'demandes.consulter' },
    ],
  },
  {
    title: 'Gestion',
    items: [
      {
        label: 'Personnel', icon: 'users', to: '/agents', permission: 'personnel.consulter',
        children: [
          { label: 'Nouvel agent', icon: '', to: '/agents/nouveau', permission: 'personnel.gerer' },
          { label: 'Import CSV', icon: '', to: '/agents/import', permission: 'personnel.gerer' },
        ],
      },
      { label: 'Missions', icon: 'briefcase', to: '/missions', permission: 'om.consulter' },
      {
        label: 'Ordres de Mission', icon: 'file-text', to: '/ordres', permission: 'om.consulter',
        children: [
          { label: 'Retranscrire', icon: '', to: '/ordres/nouveau', permission: 'om.retranscrire' },
        ],
      },
      { label: 'États de paiement', icon: 'check-square', to: '/etats', permission: 'om.consulter' },
      { label: 'Dossiers de mission', icon: 'clipboard', to: '/dossiers', permission: 'liquidations.consulter' },
    ],
  },
  {
    title: 'Finances',
    items: [
      { label: 'Dépenses', icon: 'inbox', to: '/depenses', permission: 'liquidations.consulter' },
      { label: 'Cours des devises', icon: 'bar-chart-2', to: '/taux-change', permission: 'depenses.verifier' },
      { label: 'Liquidations', icon: 'calculator', to: '/liquidations', permission: 'liquidations.consulter' },
      {
        label: 'Paiements', icon: 'credit-card', to: '/paiements', permission: 'paiements.consulter',
        children: [
          { label: 'Générer un fichier', icon: '', to: '/paiements/generer', permission: 'paiements.generer' },
          { label: 'Transmissions', icon: '', to: '/paiements/transmissions', permission: 'paiements.consulter' },
          { label: 'Statuts', icon: '', to: '/paiements/statuts', permission: 'paiements.consulter' },
          { label: 'Régularisations', icon: '', to: '/paiements/regularisations', permission: 'paiements.consulter' },
          { label: 'Historique', icon: '', to: '/paiements/historique', permission: 'paiements.consulter' },
          { label: 'Rapprochement', icon: '', to: '/paiements/reconciliation', permission: 'paiements.consulter' },
        ],
      },
      { label: 'Preuves de mission', icon: 'paperclip', to: '/preuves', permission: 'paiements.preuves' },
      { label: 'Comptabilité', icon: 'calculator', to: '/comptabilite', permission: 'comptabilite.exporter' },
      {
        label: 'Barèmes', icon: 'calculator', to: '/taux', permission: 'baremes.consulter',
        children: [
          { label: 'Configurer', icon: '', to: '/taux/configurer', permission: 'baremes.modifier' },
        ],
      },
    ],
  },
  {
    title: 'Analyses',
    items: [
      {
        label: 'Rapports', icon: 'bar-chart-2', to: '/rapports', permission: 'rapports.consulter',
        children: [
          { label: 'Mensuel', icon: '', to: '/rapports/mensuel', permission: 'rapports.consulter' },
          { label: 'Par agent', icon: '', to: '/rapports/agents', permission: 'rapports.consulter' },
          { label: 'Prévu et réalisé', icon: '', to: '/rapports/analyses', permission: 'rapports.consulter' },
          { label: 'Bailleurs', icon: '', to: '/rapports/bailleurs', permission: 'rapports.consulter' },
          { label: 'Trop-perçus', icon: '', to: '/rapports/trop-percus', permission: 'rapports.consulter' },
          { label: 'Export', icon: '', to: '/rapports/export', permission: 'rapports.consulter' },
        ],
      },
      { label: 'Audit', icon: 'clock', to: '/audit', permission: 'audit.consulter' },
    ],
  },
  {
    title: 'Système',
    items: [
      {
        label: 'Utilisateurs', icon: 'shield', to: '/admin/utilisateurs', permission: 'utilisateurs.gerer',
        children: [
          { label: 'Invitations', icon: '', to: '/admin/invitations', permission: 'utilisateurs.gerer' },
          { label: 'Nouvel utilisateur', icon: '', to: '/admin/utilisateurs/nouveau', permission: 'utilisateurs.gerer' },
          { label: 'Matrice des permissions', icon: '', to: '/admin/roles', permission: 'utilisateurs.gerer' },
        ],
      },
      { label: 'Abonnement', icon: 'credit-card', to: '/admin/abonnement', permission: 'utilisateurs.gerer' },
      { label: 'Référentiels', icon: 'list', to: '/admin/referentiels', permission: 'referentiels.gerer' },
      { label: 'Circuit d’approbation', icon: 'check-square', to: '/admin/circuit', permission: 'circuits.gerer' },
      { label: 'Modèles d’ordre', icon: 'file-text', to: '/admin/modeles-ordre', permission: 'modeles.gerer' },
      { label: 'Signatures', icon: 'edit-3', to: '/admin/signatures', permission: 'parametres.gerer' },
      {
        label: 'Paramètres', icon: 'settings', to: '/admin/parametres', permission: 'parametres.gerer',
        children: [
          { label: 'Prestataire de paiement', icon: '', to: '/admin/prestataire-paiement', permission: 'parametres.gerer' },
          { label: 'Messagerie', icon: '', to: '/admin/email', permission: 'parametres.gerer' },
        ],
      },
    ],
  },
]

/** Toutes les entrées, parents et enfants confondus. */
export function toutesLesEntrees(groupes: NavGroup[] = NAVIGATION): NavItem[] {
  return groupes.flatMap((g) => g.items.flatMap((i) => [i, ...(i.children ?? [])]))
}

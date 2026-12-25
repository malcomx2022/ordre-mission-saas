import { createRouter, createWebHistory } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { chargerPartAvance } from '@/composables/usePartAvance'
import { chargerReferentiels } from '@/composables/useReferentiels'
import { enLigne } from '@/composables/useConnexion'
import { permissionsForRole } from '@/utils/permissions'
import type { Permission } from '@/utils/permissions'

declare module 'vue-router' {
  interface RouteMeta {
    auth?: boolean
    guest?: boolean
    permission?: Permission | Permission[]
  }
}

// Exporté pour les contrôles de cohérence menu ↔ routes ↔ RBAC
// (cf. __tests__/navigation.spec.ts).
export const routes: RouteRecordRaw[] = [
  // ── AUTH ──
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/auth/LoginView.vue'),
    meta: { guest: true },
  },
  {
    path: '/mot-de-passe-oublie',
    name: 'forgot-password',
    component: () => import('@/views/auth/ForgotPasswordView.vue'),
    meta: { guest: true },
  },
  {
    path: '/reinitialiser/:token',
    name: 'reset-password',
    component: () => import('@/views/auth/ResetPasswordView.vue'),
    meta: { guest: true },
  },
  {
    path: '/changer-mot-de-passe',
    name: 'force-password-change',
    component: () => import('@/views/auth/ForcePasswordChangeView.vue'),
    meta: { auth: true },
  },
  {
    path: '/double-authentification',
    name: 'mfa-activation',
    component: () => import('@/views/auth/MfaActivationView.vue'),
    meta: { auth: true },
  },

  // ── SANS COMPTE : inscription, invitation, contrôle d'un ordre par son QR code ──
  {
    path: '/inscription',
    name: 'inscription',
    component: () => import('@/views/public/InscriptionView.vue'),
  },
  {
    path: '/inscription/confirmer',
    name: 'inscription-confirmer',
    component: () => import('@/views/public/OuvertureView.vue'),
    props: { mode: 'inscription' },
  },
  {
    path: '/invitation',
    name: 'invitation',
    component: () => import('@/views/public/OuvertureView.vue'),
    props: { mode: 'invitation' },
  },
  {
    path: '/verifier/:organisation/:code',
    name: 'verification',
    component: () => import('@/views/public/VerificationView.vue'),
  },
  // La personne qui reçoit la mission atteste un passage ; le jeton voyage après « # ».
  {
    path: '/accueil/:organisation',
    name: 'accueil',
    component: () => import('@/views/public/AccueilView.vue'),
  },

  // ── PLATEFORME (exploitant uniquement) ──
  {
    path: '/plateforme/organisations',
    name: 'plateforme-organisations',
    component: () => import('@/views/plateforme/OrganisationsView.vue'),
    meta: { auth: true, permission: 'plateforme.gerer' },
  },
  {
    path: '/plateforme/pays',
    name: 'plateforme-pays',
    component: () => import('@/views/plateforme/PaysView.vue'),
    meta: { auth: true, permission: 'plateforme.gerer' },
  },
  {
    path: '/plateforme/abonnements',
    name: 'plateforme-abonnements',
    component: () => import('@/views/plateforme/AbonnementsView.vue'),
    meta: { auth: true, permission: 'plateforme.gerer' },
  },
  {
    path: '/plateforme/journal',
    name: 'plateforme-journal',
    component: () => import('@/views/plateforme/JournalView.vue'),
    meta: { auth: true, permission: 'plateforme.gerer' },
  },
  {
    path: '/plateforme/sauvegardes',
    name: 'plateforme-sauvegardes',
    component: () => import('@/views/plateforme/BackupView.vue'),
    meta: { auth: true, permission: 'plateforme.gerer' },
  },

  // ── DASHBOARD ──
  {
    path: '/',
    name: 'dashboard',
    component: () => import('@/views/dashboard/DashboardView.vue'),
    meta: { auth: true, permission: 'dashboard.consulter' },
  },

  // ── PERSONNEL / AGENTS ──
  {
    path: '/agents',
    name: 'agents',
    component: () => import('@/views/agents/AgentListView.vue'),
    meta: { auth: true, permission: 'personnel.consulter' },
  },
  {
    path: '/agents/nouveau',
    name: 'agent-create',
    component: () => import('@/views/agents/AgentCreateView.vue'),
    meta: { auth: true, permission: 'personnel.gerer' },
  },
  {
    path: '/agents/import',
    name: 'agent-import',
    component: () => import('@/views/agents/AgentImportView.vue'),
    meta: { auth: true, permission: 'personnel.gerer' },
  },
  {
    path: '/agents/:id(\\d+)',
    name: 'agent-detail',
    component: () => import('@/views/agents/AgentDetailView.vue'),
    meta: { auth: true, permission: 'personnel.consulter' },
  },
  {
    path: '/agents/:id(\\d+)/modifier',
    name: 'agent-edit',
    component: () => import('@/views/agents/AgentEditView.vue'),
    meta: { auth: true, permission: 'personnel.gerer' },
  },
  {
    path: '/mon-profil',
    name: 'profile',
    component: () => import('@/views/agents/AgentProfileView.vue'),
    meta: { auth: true },
  },

  // ── DEMANDES DE MISSION (demande → circuit → ordres émis) ──
  {
    path: '/demandes',
    name: 'demandes',
    component: () => import('@/views/demandes/DemandeListView.vue'),
    props: { vue: 'mes' },
    meta: { auth: true, permission: 'demandes.creer' },
  },
  {
    path: '/demandes/toutes',
    name: 'demandes-toutes',
    component: () => import('@/views/demandes/DemandeListView.vue'),
    props: { vue: 'toutes' },
    meta: { auth: true, permission: 'demandes.consulter' },
  },
  {
    path: '/demandes/a-approuver',
    name: 'demandes-a-approuver',
    component: () => import('@/views/demandes/DemandeListView.vue'),
    props: { vue: 'a_decider' },
    meta: { auth: true, permission: 'demandes.approuver' },
  },
  {
    path: '/demandes/hors-connexion',
    name: 'demande-hors-connexion',
    component: () => import('@/views/demandes/DemandeHorsConnexionView.vue'),
    meta: { auth: true, permission: 'demandes.creer' },
  },
  {
    path: '/demandes/nouvelle',
    name: 'demande-nouvelle',
    component: () => import('@/views/demandes/DemandeFormView.vue'),
    meta: { auth: true, permission: 'demandes.creer' },
  },
  {
    path: '/demandes/:id(\\d+)',
    name: 'demande',
    component: () => import('@/views/demandes/DemandeDetailView.vue'),
    meta: { auth: true, permission: ['demandes.creer', 'demandes.consulter', 'demandes.approuver'] },
  },
  {
    path: '/demandes/:id(\\d+)/modifier',
    name: 'demande-modifier',
    component: () => import('@/views/demandes/DemandeFormView.vue'),
    meta: { auth: true, permission: 'demandes.creer' },
  },
  {
    path: '/delegations',
    name: 'delegations',
    component: () => import('@/views/demandes/DelegationsView.vue'),
    meta: { auth: true, permission: 'demandes.approuver' },
  },

  // ── CARNET (hors connexion, cf. public/sw.js) ET RAPPORTS DE MISSION ──
  {
    path: '/carnet',
    name: 'carnet',
    component: () => import('@/views/carnet/CarnetListView.vue'),
    meta: { auth: true, permission: 'carnet.consulter' },
  },
  {
    path: '/carnet/:id(\\d+)',
    name: 'carnet-mission',
    component: () => import('@/views/carnet/CarnetDetailView.vue'),
    meta: { auth: true, permission: 'carnet.consulter' },
  },
  {
    path: '/comptes-rendus',
    name: 'comptes-rendus',
    component: () => import('@/views/carnet/CompteRenduListView.vue'),
    meta: { auth: true, permission: 'comptes_rendus.valider' },
  },
  {
    path: '/comptes-rendus/:id(\\d+)',
    name: 'compte-rendu',
    component: () => import('@/views/carnet/CompteRenduDetailView.vue'),
    meta: { auth: true, permission: 'comptes_rendus.valider' },
  },

  // ── PRÉSENCES, DÉPENSES, LIQUIDATIONS, DOSSIERS (docs/terrain-finance.md) ──
  {
    path: '/presences',
    name: 'presences',
    component: () => import('@/views/presences/PresencesView.vue'),
    meta: { auth: true, permission: 'presences.valider' },
  },
  {
    path: '/presences/codes',
    name: 'presences-codes',
    component: () => import('@/views/presences/CodesView.vue'),
    meta: { auth: true, permission: 'presences.valider' },
  },
  {
    path: '/presences/missions/:id(\\d+)',
    name: 'presence-mission',
    component: () => import('@/views/presences/PresenceMissionView.vue'),
    meta: { auth: true, permission: 'presences.valider' },
  },
  {
    path: '/depenses',
    name: 'depenses',
    component: () => import('@/views/liquidations/DepensesView.vue'),
    meta: { auth: true, permission: 'liquidations.consulter' },
  },
  {
    path: '/liquidations',
    name: 'liquidations',
    component: () => import('@/views/liquidations/LiquidationsView.vue'),
    meta: { auth: true, permission: 'liquidations.consulter' },
  },
  {
    path: '/liquidations/ordres/:id(\\d+)',
    name: 'liquidation-ordre',
    component: () => import('@/views/liquidations/LiquidationOrdreView.vue'),
    meta: { auth: true, permission: 'liquidations.consulter' },
  },
  {
    path: '/dossiers',
    name: 'dossiers',
    component: () => import('@/views/dossiers/DossierListView.vue'),
    meta: { auth: true, permission: 'liquidations.consulter' },
  },
  {
    path: '/dossiers/:id(\\d+)',
    name: 'dossier',
    component: () => import('@/views/dossiers/DossierDetailView.vue'),
    meta: { auth: true, permission: 'liquidations.consulter' },
  },

  // ── ORDRES DE MISSION ──
  // `ordres` et non `missions` : ce nom était en collision avec la route
  // /missions ci-dessous, et Vue Router garde alors la DERNIÈRE déclarée.
  {
    path: '/ordres',
    name: 'ordres',
    component: () => import('@/views/missions/MissionListView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  {
    path: '/ordres/nouveau',
    name: 'mission-create',
    component: () => import('@/views/missions/MissionCreateView.vue'),
    meta: { auth: true, permission: 'om.retranscrire' },
  },
  {
    path: '/ordres/:id(\\d+)',
    name: 'mission-detail',
    component: () => import('@/views/missions/MissionDetailView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  {
    path: '/ordres/:id(\\d+)/modifier',
    name: 'mission-edit',
    component: () => import('@/views/missions/MissionEditView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  // Écrans de redirection vers la fiche : om.consulter suffit. Les guarder par
  // om.valider renverrait un 403 au DAF et au DG, qui n'ont pas cette clé.
  {
    path: '/ordres/:id(\\d+)/valider-n1',
    name: 'mission-validate-n1',
    component: () => import('@/views/missions/MissionValidation1View.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  {
    path: '/ordres/:id(\\d+)/valider-dg',
    name: 'mission-validate-dg',
    component: () => import('@/views/missions/MissionValidation2View.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  {
    path: '/ordres/:id(\\d+)/pdf',
    name: 'mission-pdf',
    component: () => import('@/views/missions/MissionPdfView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  {
    path: '/ordres/:id(\\d+)/historique',
    name: 'mission-history',
    component: () => import('@/views/missions/MissionHistoryView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },

  // ── MISSIONS (point d'entrée : N OM + 1 état de paiement) ──
  {
    path: '/missions',
    name: 'missions',
    component: () => import('@/views/missions/MissionsIndexView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },

  // ── ÉTATS DE PAIEMENT (circuit contrôle -> DAF -> DG) ──
  {
    path: '/etats',
    name: 'etats',
    component: () => import('@/views/etats/EtatListView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },
  {
    path: '/missions/:missionId/etat',
    name: 'etat-mission',
    component: () => import('@/views/etats/EtatDetailView.vue'),
    meta: { auth: true, permission: 'om.consulter' },
  },

  // ── PAIEMENTS ──
  {
    path: '/paiements',
    name: 'paiements',
    component: () => import('@/views/paiements/PaiementListView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },
  {
    path: '/paiements/generer',
    name: 'paiement-generer',
    component: () => import('@/views/paiements/PaiementGenererView.vue'),
    meta: { auth: true, permission: 'paiements.generer' },
  },
  {
    path: '/paiements/transmissions',
    name: 'paiement-transmissions',
    component: () => import('@/views/paiements/TransmissionsView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },
  {
    path: '/paiements/lots/:id(\\d+)/transmission',
    name: 'paiement-transmission',
    component: () => import('@/views/paiements/TransmissionLotView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },
  {
    path: '/taux-change',
    name: 'taux-change',
    component: () => import('@/views/taux/TauxChangeView.vue'),
    meta: { auth: true, permission: 'depenses.verifier' },
  },
  {
    path: '/comptabilite',
    name: 'comptabilite',
    component: () => import('@/views/comptabilite/ComptabiliteView.vue'),
    meta: { auth: true, permission: 'comptabilite.exporter' },
  },
  {
    path: '/admin/prestataire-paiement',
    name: 'prestataire-paiement',
    component: () => import('@/views/admin/PrestatairePaiementView.vue'),
    meta: { auth: true, permission: 'parametres.gerer' },
  },
  {
    path: '/admin/abonnement',
    name: 'abonnement',
    component: () => import('@/views/admin/AbonnementView.vue'),
    meta: { auth: true, permission: 'utilisateurs.gerer' },
  },
  {
    path: '/paiements/statuts',
    name: 'paiement-statuts',
    component: () => import('@/views/paiements/PaiementStatutView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },
  {
    path: '/paiements/lots/:id(\\d+)/rapprochement',
    name: 'paiement-rapprochement',
    component: () => import('@/views/paiements/RapprochementLotView.vue'),
    meta: { auth: true, permission: 'paiements.confirmer' },
  },
  {
    path: '/paiements/reconciliation',
    name: 'paiement-reconciliation',
    component: () => import('@/views/paiements/PaiementReconciliationView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },
  {
    path: '/paiements/historique',
    name: 'paiement-historique',
    component: () => import('@/views/paiements/PaiementHistoriqueView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },
  {
    path: '/paiements/regularisations',
    name: 'paiement-regularisations',
    component: () => import('@/views/paiements/PaiementRegularisationView.vue'),
    meta: { auth: true, permission: 'paiements.consulter' },
  },

  // ── TAUX PER DIEM ──
  // ── PREUVES DE MISSION (docs/preuves-mission.md) ──
  {
    path: '/preuves',
    name: 'preuves',
    component: () => import('@/views/preuves/PreuveListView.vue'),
    meta: { auth: true, permission: 'paiements.preuves' },
  },
  {
    path: '/preuves/:id(\\d+)',
    name: 'preuve-verification',
    component: () => import('@/views/preuves/PreuveVerificationView.vue'),
    meta: { auth: true, permission: 'paiements.preuves' },
  },
  // Portail PUBLIC de l'agent (sans compte) : code de l'organisation (pré-rempli par le
  // lien imprimé sur l'OM), référence de l'OM et matricule.
  {
    path: '/preuve/:organisation?',
    name: 'portail-preuve',
    component: () => import('@/views/preuves/PortailPreuveView.vue'),
  },

  {
    path: '/taux',
    name: 'taux',
    component: () => import('@/views/taux/TauxListView.vue'),
    meta: { auth: true, permission: 'baremes.consulter' },
  },
  {
    path: '/taux/configurer',
    name: 'taux-edit',
    component: () => import('@/views/taux/TauxEditView.vue'),
    meta: { auth: true, permission: 'baremes.modifier' },
  },

  // ── RAPPORTS ──
  {
    path: '/rapports',
    name: 'rapports',
    component: () => import('@/views/rapports/RapportDashboardView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },
  {
    path: '/rapports/mensuel',
    name: 'rapport-mensuel',
    component: () => import('@/views/rapports/RapportMensuelView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },
  {
    path: '/rapports/agents',
    name: 'rapport-agents',
    component: () => import('@/views/rapports/RapportAgentView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },
  {
    path: '/rapports/analyses',
    name: 'rapport-analyses',
    component: () => import('@/views/rapports/AnalysesView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },
  {
    path: '/rapports/bailleurs',
    name: 'rapport-bailleurs',
    component: () => import('@/views/rapports/BailleursView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },
  {
    path: '/rapports/trop-percus',
    name: 'rapport-trop-percus',
    component: () => import('@/views/rapports/RapportTropPercusView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },
  {
    path: '/rapports/export',
    name: 'rapport-export',
    component: () => import('@/views/rapports/RapportExportView.vue'),
    meta: { auth: true, permission: 'rapports.consulter' },
  },

  // ── AUDIT ──
  {
    path: '/audit',
    name: 'audit',
    component: () => import('@/views/audit/AuditListView.vue'),
    meta: { auth: true, permission: 'audit.consulter' },
  },
  {
    path: '/audit/:id(\\d+)',
    name: 'audit-detail',
    component: () => import('@/views/audit/AuditDetailView.vue'),
    meta: { auth: true, permission: 'audit.consulter' },
  },

  // ── ADMINISTRATION ──
  {
    path: '/admin/utilisateurs',
    name: 'admin-users',
    component: () => import('@/views/admin/UserManagementView.vue'),
    meta: { auth: true, permission: 'utilisateurs.gerer' },
  },
  {
    path: '/admin/utilisateurs/nouveau',
    name: 'admin-user-create',
    component: () => import('@/views/admin/UserCreateView.vue'),
    meta: { auth: true, permission: 'utilisateurs.gerer' },
  },
  {
    // Overrides de permissions par utilisateur (RBAC niveau 2). Atteinte depuis
    // la liste des utilisateurs ; l'édition exige roles.gerer (gardée en interne).
    path: '/admin/utilisateurs/:id(\\d+)/permissions',
    name: 'admin-user-permissions',
    component: () => import('@/views/admin/UserPermissionsView.vue'),
    meta: { auth: true, permission: 'utilisateurs.gerer' },
  },
  {
    path: '/admin/roles',
    name: 'admin-roles',
    component: () => import('@/views/admin/RolesView.vue'),
    meta: { auth: true, permission: 'utilisateurs.gerer' },
  },
  {
    path: '/admin/invitations',
    name: 'admin-invitations',
    component: () => import('@/views/organisation/InvitationsView.vue'),
    meta: { auth: true, permission: 'utilisateurs.gerer' },
  },
  {
    path: '/admin/referentiels',
    name: 'admin-referentiels',
    component: () => import('@/views/organisation/ReferentielsView.vue'),
    meta: { auth: true, permission: 'referentiels.gerer' },
  },
  {
    path: '/admin/circuit',
    name: 'admin-circuit',
    component: () => import('@/views/organisation/CircuitView.vue'),
    meta: { auth: true, permission: 'circuits.gerer' },
  },
  {
    path: '/admin/modeles-ordre',
    name: 'admin-modeles-ordre',
    component: () => import('@/views/organisation/ModelesOmView.vue'),
    meta: { auth: true, permission: 'modeles.gerer' },
  },
  {
    path: '/admin/signatures',
    name: 'admin-signatures',
    component: () => import('@/views/admin/SignaturesView.vue'),
    meta: { auth: true, permission: 'parametres.gerer' },
  },
  {
    path: '/admin/parametres',
    name: 'admin-settings',
    component: () => import('@/views/admin/SettingsView.vue'),
    meta: { auth: true, permission: 'parametres.gerer' },
  },
  {
    path: '/admin/email',
    name: 'admin-email',
    component: () => import('@/views/admin/EmailConfigView.vue'),
    meta: { auth: true, permission: 'parametres.gerer' },
  },

  // ── PAGES SYSTEME ──
  {
    path: '/403',
    name: 'forbidden',
    component: () => import('@/views/system/ForbiddenView.vue'),
  },
  {
    path: '/500',
    name: 'server-error',
    component: () => import('@/views/system/ServerErrorView.vue'),
  },
  {
    path: '/maintenance',
    name: 'maintenance',
    component: () => import('@/views/system/MaintenanceView.vue'),
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/system/NotFoundView.vue'),
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  // Redirect to login if auth required and not authenticated
  if (to.meta.auth && !auth.isAuthenticated) {
    if (auth.sessionConnue) {
      try {
        await auth.fetchUser()
      } catch (e) {
        // Erreur passagère de l'API (429, 5xx, réseau) : la session est conservée,
        // l'écran d'erreur propose de revenir à la page demandée. 503 : l'intercepteur
        // ouvre déjà l'écran Maintenance, qui y revient seul.
        const statut = (e as { response?: { status?: number } } | null)?.response?.status
        return statut === 503
          ? { name: 'maintenance', query: { redirect: to.fullPath } }
          : { name: 'server-error', query: { redirect: to.fullPath } }
      }
    }
    // Session restaurée (rechargement) : on poursuit vers les mêmes contrôles
    // que la navigation ordinaire — dont le changement de mot de passe imposé,
    // qui ne doit pas être court-circuité par un retour direct à checkPermission().
    if (!auth.isAuthenticated) {
      return { name: 'login', query: { redirect: to.fullPath } }
    }
  }

  // Redirect to dashboard if guest route and authenticated
  if (to.meta.guest && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }

  // Changement de mot de passe imposé : on confine l'utilisateur à l'écran dédié
  // tant que must_change_password n'est pas levé (cohérent avec le verrou backend 423).
  if (auth.isAuthenticated && auth.mustChangePassword && to.name !== 'force-password-change') {
    return { name: 'force-password-change' }
  }

  // Même confinement tant que la double authentification exigée n'est pas activée.
  if (auth.isAuthenticated && !auth.mustChangePassword && auth.mfaAActiver && to.name !== 'mfa-activation') {
    return { name: 'mfa-activation' }
  }

  // L'exploitant n'a pas de tableau de bord d'organisation : son accueil est la plateforme.
  if (auth.estExploitant && to.name === 'dashboard') {
    return { name: 'plateforme-organisations' }
  }

  // Accueil : sans tableau de bord (missionnaire, responsable), ou sans réseau, c'est le
  // carnet, seul écran lisible hors connexion ; à défaut, les demandes.
  if (auth.isAuthenticated && to.name === 'dashboard' && (!auth.can('dashboard.consulter') || !enLigne.value)) {
    if (auth.can('carnet.consulter')) return { name: 'carnet' }
    if (auth.can('demandes.consulter')) return { name: 'demandes-toutes' }
  }

  // Sans réseau, le formulaire complet ne s'ouvre pas : l'essentiel se note sur l'appareil.
  if (to.name === 'demande-nouvelle' && !enLigne.value) return { name: 'demande-hors-connexion' }

  // Pourcentage d'avance et référentiels chargés avant tout écran authentifié : les vues
  // les lisent de façon synchrone (zone par défaut, instantanés partAvance()). Idempotent.
  // Pas pendant une étape imposée (l'API répondrait 423), ni chez l'exploitant.
  if (auth.isAuthenticated && !auth.etapeImposee && !auth.estExploitant) {
    await Promise.all([chargerPartAvance(), chargerReferentiels()])
  }

  return checkPermission()

  function checkPermission() {
    if (!to.meta.permission) return true

    // Permission(s) exigée(s) : transmise(s) à l'écran 403 pour un message exact.
    const required = Array.isArray(to.meta.permission) ? to.meta.permission : [to.meta.permission]
    const refuser = () => ({ name: 'forbidden', query: { required: required.join(',') } })

    const userRole = auth.user?.role
    if (!userRole) return refuser()

    // Permissions renvoyées par l'API (repli sur la matrice locale si non chargées).
    const perms = auth.permissions.length
      ? (auth.permissions as Permission[])
      : permissionsForRole(userRole)
    const isSuperAdmin = userRole === 'SUPER_ADMIN'
    const hasAny = required.some((p) => (isSuperAdmin && p !== 'plateforme.gerer') || perms.includes(p))

    if (!hasAny) return refuser()
    return true
  }
})

export default router

import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import { authService } from '@/services/auth'
import { chargerPartAvance, reinitialiser as reinitialiserPartAvance } from '@/composables/usePartAvance'
import { chargerApplication, oublierApplication } from '@/composables/useApplication'
import { chargerReferentiels, oublierReferentiels } from '@/composables/useReferentiels'
import { viderCopies } from '@/composables/useConnexion'
import { reprendreSaisies } from '@/composables/useSaisies'
import { useToast } from '@/composables/useToast'
import { useNotificationsStore } from '@/stores/notifications'
import type { Session, User } from '@/types'

/**
 * Simple indice (sans valeur secrète) qu'une session a été ouverte dans ce navigateur :
 * le cookie HttpOnly n'étant pas lisible, il évite d'interroger l'API à chaque visite
 * anonyme. Le serveur reste seul juge de la session.
 */
const CLE_SESSION = 'session_ouverte'

/** Statut HTTP d'une erreur Axios (undefined : réseau injoignable ou autre erreur). */
function statutHttp(e: unknown): number | undefined {
  return (e as { response?: { status?: number } } | null)?.response?.status
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const sessionConnue = ref(localStorage.getItem(CLE_SESSION) === '1')
  const permissions = ref<string[]>([])
  const loading = ref(false)

  const isAuthenticated = computed(() => sessionConnue.value && !!user.value)
  const isSuperAdmin = computed(() => user.value?.role === 'SUPER_ADMIN')
  /** L'utilisateur doit changer son mot de passe (création/réinitialisation admin). */
  const mustChangePassword = computed(() => user.value?.must_change_password === true)

  /** Profil sensible dont la double authentification reste à activer. */
  const mfaAActiver = computed(() => user.value?.mfa_a_activer === true)
  /** Compte de la plateforme : aucun écran ni réglage d'organisation ne le concerne. */
  const estExploitant = computed(() => user.value?.role === 'EXPLOITANT')
  /** L'API n'est utilisable qu'une fois ces étapes franchies (elle répond 423 sinon). */
  const etapeImposee = computed(() => mustChangePassword.value || mfaAActiver.value)

  /** Le SUPER_ADMIN a toujours la permission DANS son organisation (Gate::before backend). */
  function can(permission: string): boolean {
    return (isSuperAdmin.value && permission !== 'plateforme.gerer') || permissions.value.includes(permission)
  }

  /**
   * Pré-charge les réglages de l'organisation dès la session ouverte (idempotent) :
   * les écrans les liront sans latence ni retour à 70 %. Pas pendant une étape
   * imposée (l'API répond 423), ni chez l'exploitant, qui n'a pas d'organisation.
   */
  function prechargerReglages() {
    // Saisies faites sans réseau : relues dès que l'on sait qui est connecté.
    if (!etapeImposee.value && !estExploitant.value) void reprendreSaisies(user.value)
    if (etapeImposee.value || estExploitant.value) return
    void chargerPartAvance()
    void chargerApplication()
    void chargerReferentiels()
  }

  function ouvrir(session: Session) {
    // Navigateur fermé sans déconnexion : la copie d'un autre compte ne doit pas subsister.
    viderCopies()
    user.value = { ...session.user, mfa_a_activer: session.mfa_a_activer === true }
    permissions.value = session.permissions ?? []
    sessionConnue.value = true
    localStorage.setItem(CLE_SESSION, '1')
    prechargerReglages()
  }

  /** Renvoie le défi à relever si un code de vérification est attendu, sinon null (session ouverte). */
  async function login(email: string, password: string): Promise<string | null> {
    loading.value = true
    try {
      const reponse = await authService.login(email, password)
      if ('mfa_requise' in reponse) return reponse.defi
      ouvrir(reponse)
      return null
    } finally {
      loading.value = false
    }
  }

  async function verifierCode(defi: string, code: string) {
    loading.value = true
    try {
      ouvrir(await authService.verifierMfa(defi, code))
    } finally {
      loading.value = false
    }
  }

  async function fetchUser() {
    if (!sessionConnue.value) return
    try {
      const [utilisateur, perms] = await Promise.all([
        authService.me(),
        authService.mePermissions(),
      ])
      const etaitBloque = etapeImposee.value
      user.value = utilisateur
      permissions.value = perms ?? []
      // Sortie d'une étape imposée : on repart d'un cache
      // vierge pour relire la vraie valeur serveur (et non le défaut 70 %).
      if (etaitBloque && !etapeImposee.value) reinitialiserPartAvance()
      prechargerReglages()
    } catch (e) {
      // Seul un 401 (jeton expiré ou révoqué) met fin à la session. Une erreur
      // passagère (429, 5xx, réseau) la garde : logout() révoquerait le jeton.
      if (statutHttp(e) === 401) {
        await logout()
        return
      }
      throw e
    }
  }

  async function logout() {
    if (sessionConnue.value) {
      try {
        await authService.logout()
      } catch {
        // Le cookie HttpOnly ne peut être retiré que par le serveur : on le dit.
        useToast().warning('Déconnexion non confirmée par le serveur : fermez le navigateur si le poste est partagé.')
      }
    }
    oublierSession()
  }

  /**
   * Purge locale de la session, sans appel réseau : sur un 401 (jeton expiré ou
   * révoqué), appeler /auth/logout reviendrait lui aussi en 401 et relancerait
   * l'intercepteur. Revue du 07/12/2026.
   */
  function oublierSession() {
    user.value = null
    // Elles restent sur l'appareil, liées à leur compte, jusqu'à sa prochaine connexion.
    void reprendreSaisies(null)
    sessionConnue.value = false
    permissions.value = []
    // Ne pas conserver le réglage d'une session à l'autre : purge du cache.
    reinitialiserPartAvance()
    oublierApplication()
    oublierReferentiels()
    // Purge le feed de la cloche : pas de notifications d'un compte à l'autre.
    useNotificationsStore().vider()
    viderCopies()
    localStorage.removeItem(CLE_SESSION)
    sessionStorage.clear()
  }

  return {
    user, sessionConnue, permissions, loading, isAuthenticated, isSuperAdmin, estExploitant,
    mustChangePassword, mfaAActiver, etapeImposee, can, login, verifierCode, fetchUser, logout, oublierSession,
  }
})

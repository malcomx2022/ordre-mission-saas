import axios from 'axios'
import type { AxiosInstance, AxiosError } from 'axios'
import { useAuthStore } from '@/stores/auth'
import { enLigne, noterReponse } from '@/composables/useConnexion'
import { useToast } from '@/composables/useToast'
import router from '@/router'

declare module 'axios' {
  interface AxiosRequestConfig {
    /** Ni message ni redirection sur un refus : l'appelant s'en charge. */
    silencieux?: boolean
  }
}

interface ApiErrorResponse {
  message?: string
  code?: string
  errors?: Record<string, string[]>
}

// Priorité : config runtime (public/runtime-config.js, éditable après déploiement)
// > variable de build VITE_API_URL > défaut local.
const runtimeApiUrl =
  (typeof window !== 'undefined' && window.__APP_CONFIG__?.apiUrl) || ''

const apiClient: AxiosInstance = axios.create({
  baseURL: runtimeApiUrl || import.meta.env.VITE_API_URL || 'http://localhost:8000',
  // La session voyage dans un cookie HttpOnly, illisible d'ici ; l'en-tête
  // X-Requested-With prouve au serveur que l'écriture vient bien de l'interface.
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

/** Adresse de l'API effectivement appelée (runtime-config.js > VITE_API_URL > défaut local). */
export const API_BASE_URL: string = apiClient.defaults.baseURL ?? ''

/**
 * Motif lisible quand l'API ne répond pas du tout (aucune réponse HTTP) : le
 * navigateur ne distingue pas une adresse erronée, un refus CORS, un certificat
 * invalide ou une erreur PHP fatale (réponse sans en-têtes CORS). On nomme donc
 * l'adresse appelée et, cas le plus fréquent après un déploiement, on signale
 * un `runtime-config.js` resté vide (repli sur http://localhost:8000).
 */
export function diagnosticApiInjoignable(
  baseUrl: string = API_BASE_URL,
  pageHost: string = typeof window !== 'undefined' ? window.location.hostname : '',
): string {
  const local = /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?/i.test(baseUrl)
  const pageLocale = pageHost === 'localhost' || pageHost === '127.0.0.1' || pageHost === ''
  if (local && !pageLocale) {
    return `L'adresse de l'API n'est pas configurée (${baseUrl}) : renseignez apiUrl dans runtime-config.js `
      + 'à la racine du site, puis rechargez la page (Ctrl+F5).'
  }
  return `Le serveur de l'API (${baseUrl}) ne répond pas. Vérifiez votre réseau, l'adresse de l'API `
    + '(runtime-config.js), son certificat HTTPS et l\'origine autorisée (CORS_ALLOWED_ORIGINS).'
}

/**
 * Sur un téléchargement (responseType: 'blob'), un échec renvoie le corps
 * d'erreur EN BLOB, pas en JSON : error.response.data.message est alors
 * undefined et l'utilisateur ne voit qu'un message générique (« impossible de
 * télécharger »), jamais la vraie cause. On relit le blob et on le reconvertit
 * en objet { message, errors } pour que la suite du traitement le voie.
 */
export async function normaliserErreurBlob(error: AxiosError<ApiErrorResponse>): Promise<void> {
  const data = error.response?.data as unknown
  if (data instanceof Blob && data.type.includes('application/json')) {
    try {
      const texte = await data.text()
      error.response!.data = JSON.parse(texte)
    } catch {
      // Blob illisible ou non-JSON : on laisse le message générique.
    }
  }
}

apiClient.interceptors.response.use(
  (response) => {
    noterReponse(response.headers)
    return response
  },
  async (error: AxiosError<ApiErrorResponse>) => {
    await normaliserErreurBlob(error)
    const status = error.response?.status
    // Envoi en arrière-plan : l'appelant range le refus, l'écran en cours n'est pas détourné.
    if (error.config?.silencieux && status !== 401) return Promise.reject(error)
    // Refus (422) : le motif par champ plutôt que « Donnees invalides. ».
    const message = motifRefus(error.response?.data) ?? error.response?.data?.message

    switch (status) {
      case 401: {
        // Session expirée ou révoquée : purge locale seulement (un /auth/logout
        // repartirait en 401). La page demandée — filtres compris — est gardée
        // pour y revenir après la connexion, sauf si l'on est déjà sur /login
        // (plusieurs requêtes en 401 n'écrasent pas la page de retour).
        useAuthStore().oublierSession()
        const courante = router.currentRoute.value
        if (courante.name !== 'login') {
          router.push({ name: 'login', query: { redirect: courante.fullPath } })
        }
        break
      }

      case 403: {
        const { error: toastError } = useToast()
        // Organisation suspendue par l'exploitant : aucune page n'est plus utilisable.
        if (error.response?.data?.code === 'ORGANISATION_SUSPENDUE') {
          useAuthStore().oublierSession()
          toastError(message || 'Votre organisation est suspendue.')
          router.push({ name: 'login' })
          break
        }
        toastError(message || 'Accès refusé. Vous n\'avez pas les permissions nécessaires.')
        router.push('/403')
        break
      }

      case 404: {
        const { error: toastError } = useToast()
        toastError(message || 'Ressource introuvable.')
        break
      }

      case 422: {
        const { warning } = useToast()
        warning(message || 'Données invalides. Vérifiez le formulaire.')
        break
      }

      case 423: {
        // Étape imposée par le backend : double authentification à activer
        // (MFA_REQUISE) ou mot de passe à changer (PASSWORD_CHANGE_REQUIRED).
        const etape = error.response?.data?.code === 'MFA_REQUISE' ? 'mfa-activation' : 'force-password-change'
        if (router.currentRoute.value.name !== etape) {
          router.push({ name: etape })
        }
        break
      }

      case 500: {
        const { error: toastError } = useToast()
        toastError(message || 'Erreur interne du serveur. Veuillez réessayer.')
        break
      }

      case 503: {
        // API en maintenance (php artisan down, pendant une mise à jour) : l'écran
        // Maintenance sonde l'API et revient à la page demandée dès qu'elle répond.
        const courante = router.currentRoute.value
        if (courante.name !== 'maintenance') {
          router.push({ name: 'maintenance', query: { redirect: courante.fullPath } })
        }
        break
      }

      default: {
        // Sans réseau, le bandeau du carnet le dit déjà : pas un message par lecture manquée.
        if (!error.response && (enLigne.value || error.config?.method !== 'get')) {
          const { error: toastError } = useToast()
          toastError('Erreur de connexion. Vérifiez votre réseau.')
        }
      }
    }

    return Promise.reject(error)
  },
)

/**
 * Premier motif d'un refus de validation (422) : l'API répond « Donnees invalides. »
 * et met la vraie raison par champ dans `errors` (séparation des tâches, numéro
 * déjà attribué, part d'avance hors bornes…).
 */
function motifRefus(data: ApiErrorResponse | undefined): string | undefined {
  const motifs = data?.errors ? Object.values(data.errors) : []
  return motifs.find((m) => Array.isArray(m) && m.length > 0)?.[0]
}

export function useApi() {
  return apiClient
}

export function getValidationErrors(error: unknown): Record<string, string[]> {
  if (axios.isAxiosError(error) && error.response?.status === 422) {
    return error.response.data?.errors || {}
  }
  return {}
}

/**
 * Message à afficher pour une erreur : motif du refus (422), message du serveur, sinon
 * `repli` — le message propre de l'écran (« Échec de l'export. »…), qui ne sert donc
 * plus que lorsque le serveur ne dit rien (réseau coupé, réponse sans message).
 */
export function getErrorMessage(error: unknown, repli = 'Une erreur est survenue.'): string {
  if (axios.isAxiosError(error)) {
    // Limite de requêtes (connexion au-delà des tentatives réglées, exports…) :
    // Laravel répond « Too Many Attempts. », en anglais.
    if (error.response?.status === 429) {
      return 'Trop de tentatives en peu de temps : patientez une minute avant de réessayer.'
    }
    return motifRefus(error.response?.data) || error.response?.data?.message || repli
  }
  // Erreur levée par l'application elle-même (ex. assertValidBlobResponse, qui
  // y recopie le message du serveur) : son message est déjà destiné à l'usager.
  if (error instanceof Error && error.message) return error.message
  return 'Une erreur inattendue est survenue.'
}

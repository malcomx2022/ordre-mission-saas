import { ref } from 'vue'

/** En-tête posé par le service worker (public/sw.js) quand il répond avec une copie de l'appareil. */
const EN_TETE_COPIE = 'x-copie-le'

/** Le terminal joint-il le serveur ? `navigator.onLine` ne connaît que l'antenne : les réponses affinent. */
export const enLigne = ref(typeof navigator === 'undefined' || navigator.onLine !== false)
/** Date (ISO) de la copie affichée, hors connexion. */
export const copieDu = ref<string | null>(null)

if (typeof window !== 'undefined') {
  window.addEventListener('online', () => { enLigne.value = true })
  window.addEventListener('offline', () => { enLigne.value = false })
}

/** Appelée à chaque réponse de l'API : vraie réponse, ou copie servie faute de réseau. */
export function noterReponse(entetes: unknown): void {
  const copie = (entetes as Record<string, string> | undefined)?.[EN_TETE_COPIE] ?? null
  copieDu.value = copie
  enLigne.value = !copie
}

/** Fin ou début de session : le carnet d'une personne ne reste pas sur l'appareil pour la suivante. */
export function viderCopies(): void {
  if (typeof navigator === 'undefined' || typeof caches === 'undefined') return
  // Le service worker cesse aussi d'enregistrer les réponses encore en route.
  navigator.serviceWorker?.controller?.postMessage('vider')
  void caches.delete('carnet').catch(() => {})
}

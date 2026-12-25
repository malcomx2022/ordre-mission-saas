import { ref, shallowRef } from 'vue'
import { getErrorMessage } from './useApi'

/** Liste rechargée au gré des filtres : seule la dernière demande compte. */
export function useListe<T>(lire: () => Promise<T[]>, echecParDefaut: string) {
  const lignes = shallowRef<T[]>([])
  const loading = ref(true)
  const echec = ref('')
  let derniere = 0
  async function charger() {
    const moi = ++derniere
    loading.value = true
    echec.value = ''
    try {
      const r = await lire()
      if (moi === derniere) lignes.value = r
    } catch (e) {
      if (moi === derniere) echec.value = getErrorMessage(e, echecParDefaut)
    } finally {
      if (moi === derniere) loading.value = false
    }
  }
  return { lignes, loading, echec, charger }
}

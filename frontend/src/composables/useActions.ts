import { ref } from 'vue'
import { getErrorMessage, getValidationErrors } from './useApi'
import { useToast } from './useToast'

/** Une action à la fois : témoin d'attente, message de succès, refus rendus champ par champ. */
export function useActions() {
  const toast = useToast()
  const enCours = ref('')
  const erreurs = ref<Record<string, string[]>>({})

  /** @returns vrai si l'action a abouti. Sans `message`, l'appelant annonce lui-même le résultat. */
  async function agir(cle: string, action: () => Promise<unknown>, message = ''): Promise<boolean> {
    if (enCours.value) return false
    enCours.value = cle
    erreurs.value = {}
    try {
      await action()
      if (message) toast.success(message)
      return true
    } catch (e) {
      erreurs.value = getValidationErrors(e)
      if (!Object.keys(erreurs.value).length) toast.error(getErrorMessage(e))
      return false
    } finally {
      enCours.value = ''
    }
  }
  return { enCours, erreurs, agir, toast }
}

import { readonly, ref } from 'vue'

/**
 * État du menu latéral (responsive).
 *
 * - Dès `lg` (1024 px) : le menu est fixe et toujours visible — `ouvert` n'a pas d'effet.
 * - Sous `lg` : le menu est un tiroir hors écran, ouvert par le bouton menu de la barre
 *   du haut (`AppTopBar`) et refermé au changement d'écran, à `Échap` ou au clic sur le voile
 *   (`AppSidebar`).
 *
 * État partagé au niveau du module : la barre du haut et le menu sont deux composants frères.
 */
const ouvert = ref(false)

/** Élément qui avait le focus avant l'ouverture (le bouton menu), pour le lui rendre. */
let focusAvantOuverture: HTMLElement | null = null

export function useSidebar() {
  function ouvrir() {
    if (typeof document !== 'undefined') focusAvantOuverture = document.activeElement as HTMLElement | null
    ouvert.value = true
  }

  function fermer({ rendreFocus = false }: { rendreFocus?: boolean } = {}) {
    if (!ouvert.value) return
    ouvert.value = false
    if (rendreFocus) focusAvantOuverture?.focus?.()
    focusAvantOuverture = null
  }

  function basculer() {
    if (ouvert.value) fermer({ rendreFocus: true })
    else ouvrir()
  }

  return { ouvert: readonly(ouvert), ouvrir, fermer, basculer }
}

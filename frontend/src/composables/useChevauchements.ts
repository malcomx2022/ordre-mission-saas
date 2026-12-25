import { ref, watch } from 'vue'
import { demandesService } from '@/services/demandes'
import type { Chevauchement } from '@/types'

interface Periode { agents: number[]; date_depart: string; date_retour: string; demande_id?: number | null }

/** Alerte pendant la saisie : personnes déjà en mission ou demandées aux mêmes dates. */
export function useChevauchements(source: () => Periode, actif: () => boolean = () => true) {
  const chevauchements = ref<Chevauchement[]>([])
  let minuteur: ReturnType<typeof setTimeout> | undefined
  let tour = 0

  watch(() => JSON.stringify([source().agents, source().date_depart, source().date_retour]), (_, __, nettoyer) => {
    const n = ++tour
    const p = source()
    if (!actif() || !p.agents.length || !p.date_depart || !p.date_retour || p.date_retour < p.date_depart) {
      chevauchements.value = []
      return
    }
    minuteur = setTimeout(async () => {
      try {
        const r = await demandesService.chevauchements(p)
        if (n === tour) chevauchements.value = r
      } catch {
        // Simple rappel : son absence n'empêche pas la saisie.
      }
    }, 400)
    nettoyer(() => clearTimeout(minuteur))
  })

  return { chevauchements }
}

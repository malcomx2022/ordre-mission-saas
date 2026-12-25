import { api, unwrap } from '@/services/http'
import { definirReferentiels, type Referentiels } from '@/utils/referentiels'

export * from '@/utils/referentiels'

let charges = false
let promesse: Promise<void> | null = null

/** Fin de session : rien d'une organisation ne passe au compte suivant. */
export function oublierReferentiels(): void {
  definirReferentiels({})
  charges = false
  promesse = null
}

/** Idempotent. Un échec n'est pas mémorisé : l'écran suivant réessaie. */
export function chargerReferentiels(force = false): Promise<void> {
  if (charges && !force) return Promise.resolve()
  if (promesse) return promesse
  const courante = api.get('/api/referentiels')
    .then(({ data }) => {
      // Session fermée entre-temps : ne rien garder de l'organisation précédente.
      if (promesse === courante) {
        definirReferentiels(unwrap<Referentiels>(data))
        charges = true
      }
    })
    .catch(() => {})
    .finally(() => { if (promesse === courante) promesse = null })
  promesse = courante
  return courante
}


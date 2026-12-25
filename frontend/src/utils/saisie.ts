import type { Categorie } from '@/types'
import { referentiels } from '@/utils/referentiels'

/**
 * Catégorie déduite de l'indice (prioritaire) ou du salaire brut, selon les seuils des
 * catégories de l'organisation. Null si elle les attribue directement.
 */
export function categorieDeduite(indice?: number | null, salaireBrut?: number | null): Categorie | null {
  const { categories, categorie_par_seuils: parSeuils } = referentiels.value
  if (!parSeuils) return null
  const selon = (seuil: 'indice_min' | 'salaire_min', valeur: number) =>
    categories.filter((c) => c[seuil] != null && valeur >= c[seuil]).sort((a, b) => b[seuil]! - a[seuil]!)[0]?.code ?? null
  // Un champ `v-model.number` vidé vaut '' (et non null) : il ne compte pas.
  if (estNombre(indice)) return selon('indice_min', indice)
  if (estNombre(salaireBrut)) return selon('salaire_min', salaireBrut)
  return null
}

function estNombre(v: unknown): v is number {
  return typeof v === 'number' && !Number.isNaN(v)
}

/**
 * Mois « AAAA-MM » à l'heure LOCALE. `toISOString()` convertit
 * en UTC : minuit le 1er du mois y devient le dernier jour du mois précédent.
 */
export function moisLocal(d: Date = new Date()): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}

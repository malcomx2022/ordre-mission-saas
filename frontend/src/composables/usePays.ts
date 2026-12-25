import { computed, ref } from 'vue'
import type { Operateur, Pays } from '@/types'

/**
 * Pays de l'organisation connectée : numéros, opérateurs, devise. Lu avec les réglages
 * publics (useApplication) ; null hors session. Rien n'est écrit en dur ici : le profil
 * vient du serveur (config/pays.php), qui reste juge à l'enregistrement.
 */
export const pays = ref<Pays | null>(null)

export const operateurs = computed(() => pays.value?.operateurs ?? [])

/** « FCFA », « GNF »… Vide tant que le pays n'est pas connu : mieux vaut aucun symbole qu'un faux. */
export const symbole = computed(() => pays.value?.symbole ?? '')

/** « (FCFA) » après un intitulé de colonne ou de champ. */
export const enDevise = computed(() => (symbole.value ? `(${symbole.value})` : ''))

export const operateurLabel = (code?: Operateur | null) => operateurs.value.find((o) => o.code === code)?.libelle ?? code ?? '—'

/** Couleur stable d'un opérateur, selon son rang dans le pays. */
const TEINTES = ['bg-gold-50 text-gold-600', 'bg-blue-50 text-blue-600', 'bg-purple-50 text-purple-700', 'bg-green-50 text-green-700']
export const teinteOperateur = (code?: Operateur | null) =>
  TEINTES[Math.max(0, operateurs.value.findIndex((o) => o.code === code)) % TEINTES.length]

/** Numéro national valide dans ce pays. Pays inconnu : le serveur tranchera. */
export function telephoneValide(tel?: string | null): boolean {
  if (!tel) return false
  return pays.value === null || new RegExp(pays.value.telephone.motif).test(tel)
}

/** Opérateur reconnu au préfixe le plus long, ou null (numéro inconnu, ou pays sans table de préfixes). */
export function operateurPour(tel?: string | null): Operateur | null {
  if (!telephoneValide(tel)) return null
  let trouve: { code: Operateur; long: number } | null = null
  for (const o of operateurs.value)
    for (const p of o.prefixes)
      if (tel!.startsWith(p) && p.length > (trouve?.long ?? 0)) trouve = { code: o.code, long: p.length }
  return trouve?.code ?? null
}

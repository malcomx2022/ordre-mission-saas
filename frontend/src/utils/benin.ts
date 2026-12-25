import type { Categorie, Operateur } from '@/types'
import { referentiels } from '@/utils/referentiels'

/**
 * Miroir frontend de config/benin.php (téléphonie + déduction de catégorie),
 * pour le retour visuel temps réel. La validation source de vérité reste l'API.
 */

const PREFIXES: Record<Operateur, string[]> = {
  MTN: ['50', '51', '52', '53', '54', '55', '56', '57', '58', '59',
    '90', '91', '92', '93', '94', '95', '96', '97', '98', '99'],
  MOOV: ['40', '41', '42', '43', '44', '45', '46', '47', '48', '49',
    '60', '61', '62', '63', '64', '65', '66', '67', '68', '69'],
}

/** Numéro national valide : 10 chiffres débutant par 01. */
export function telephoneValide(tel: string | null | undefined): boolean {
  return !!tel && /^01\d{8}$/.test(tel)
}

/** Opérateur déduit du numéro, ou null si inconnu/invalide. */
export function operateurPour(tel: string | null | undefined): Operateur | null {
  if (!telephoneValide(tel)) return null
  const prefixe = tel!.slice(2, 4)
  if (PREFIXES.MTN.includes(prefixe)) return 'MTN'
  if (PREFIXES.MOOV.includes(prefixe)) return 'MOOV'
  return null
}

/** Cohérence numéro ↔ opérateur. */
export function operateurCoherent(tel: string | null | undefined, operateur: Operateur): boolean {
  const deduit = operateurPour(tel)
  return deduit !== null && deduit === operateur
}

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
 * Mois « AAAA-MM » à l'heure LOCALE (Bénin, UTC+1). `toISOString()` convertit
 * en UTC : minuit le 1er du mois y devient le dernier jour du mois précédent.
 */
export function moisLocal(d: Date = new Date()): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}

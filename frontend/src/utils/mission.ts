import { symbole } from '@/composables/usePays'
import type { Approbation, DocumentOm, StatutDemande, StatutRapport } from '@/types'

type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral'
type Etiquette = { label: string; variant: Variante }

export const STATUTS_DEMANDE: Record<StatutDemande, Etiquette> = {
  BROUILLON: { label: 'Brouillon', variant: 'neutral' },
  SOUMISE: { label: 'En cours d’approbation', variant: 'info' },
  A_CORRIGER: { label: 'À corriger', variant: 'warning' },
  APPROUVEE: { label: 'Approuvée', variant: 'success' },
  REFUSEE: { label: 'Refusée', variant: 'danger' },
  ANNULEE: { label: 'Annulée', variant: 'neutral' },
}

export const STATUTS_APPROBATION: Record<Approbation['statut'], Etiquette> = {
  EN_ATTENTE: { label: 'En attente', variant: 'neutral' },
  APPROUVEE: { label: 'Approuvée', variant: 'success' },
  REFUSEE: { label: 'Refusée', variant: 'danger' },
  CORRECTION: { label: 'Correction demandée', variant: 'warning' },
  SANS_OBJET: { label: 'Sans objet', variant: 'neutral' },
}

export const STATUTS_RAPPORT: Record<StatutRapport, Etiquette> = {
  BROUILLON: { label: 'Rapport commencé', variant: 'neutral' },
  SOUMIS: { label: 'Rapport à l’examen', variant: 'info' },
  A_COMPLETER: { label: 'Rapport à compléter', variant: 'warning' },
  VALIDE: { label: 'Rapport validé', variant: 'success' },
}

export const STATUTS_DOCUMENT: Record<DocumentOm['statut'], Etiquette> = {
  VALIDE: { label: 'En vigueur', variant: 'success' },
  REMPLACE: { label: 'Remplacé', variant: 'neutral' },
  REVOQUE: { label: 'Révoqué', variant: 'danger' },
}

/** Date « AAAA-MM-JJ » ou horodatage ISO → JJ/MM/AAAA (sans décalage de fuseau pour une date simple). */
export function dateFr(iso?: string | null): string {
  if (!iso) return '—'
  const simple = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso)
  return simple ? `${simple[3]}/${simple[2]}/${simple[1]}` : new Date(iso).toLocaleDateString('fr-FR')
}

export const periodeFr = (du: string, au: string) => (du === au ? `le ${dateFr(du)}` : `du ${dateFr(du)} au ${dateFr(au)}`)

export const montantFr = (n?: number | null) => (n == null ? '—' : `${n.toLocaleString('fr-FR')} ${symbole.value}`.trimEnd())

/** Aujourd'hui, à l'heure locale, au format des champs de date. */
export function aujourdhui(): string {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/** Style des champs de formulaire, commun aux écrans de mission. */
export const CHAMP = 'w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-body focus:outline-none focus:border-marque-500 disabled:bg-gray-50 disabled:text-gray-500'
export const ETIQUETTE = 'text-[11px] text-gray-500 font-body block mb-1'

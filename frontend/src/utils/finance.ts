import type { EtatAbonnement, StatutInstruction } from '@/types'

type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral'

export const STATUTS_INSTRUCTION: Record<StatutInstruction, { variant: Variante; label: string }> = {
  PREPAREE: { variant: 'neutral', label: 'À envoyer' },
  TRANSMISE: { variant: 'info', label: 'Envoi en cours' },
  EN_COURS: { variant: 'info', label: 'En cours chez le prestataire' },
  INCERTAINE: { variant: 'warning', label: 'Réponse attendue' },
  REUSSIE: { variant: 'success', label: 'Payé' },
  ECHOUEE: { variant: 'danger', label: 'Refusé' },
  ANNULEE: { variant: 'neutral', label: 'Abandonné' },
}
export const enSuspens = (s: StatutInstruction) => !['REUSSIE', 'ECHOUEE', 'ANNULEE'].includes(s)

export const ETATS_ABONNEMENT: Record<EtatAbonnement, { variant: Variante; label: string }> = {
  A_JOUR: { variant: 'success', label: 'À jour' },
  EN_RETARD: { variant: 'warning', label: 'Règlement attendu' },
  ECHU: { variant: 'danger', label: 'Échu' },
}

export const limite = (n: number | null) => (n == null ? 'sans limite' : n.toLocaleString('fr-FR'))
export const heureFr = (iso: string | null) => (iso ? new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—')
export const prixFr = (n: number, devise: string) => `${n.toLocaleString('fr-FR')} ${devise === 'XOF' ? 'FCFA' : devise}`
export const cadence = (p: 'MENSUEL' | 'ANNUEL') => (p === 'ANNUEL' ? 'par an' : 'par mois')

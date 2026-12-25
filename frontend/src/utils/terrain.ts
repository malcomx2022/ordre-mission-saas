import type { Liquidation, MethodePassage, Passage, ResultatPassage, SensPassage, StatutDepense, VisaAccueil } from '@/types'

type Etiquette = { label: string; variant: 'success' | 'warning' | 'danger' | 'info' | 'neutral' }

export const SENS: Record<SensPassage, string> = { ARRIVEE: 'Arrivée', DEPART: 'Départ' }

export const METHODES: Record<MethodePassage, string> = {
  POSITION: 'Position', QR: 'Code sur place', VISA: 'Attestation de l’hôte', DECLARATION: 'Déclaration', EXCEPTION: 'Validation d’un responsable',
}

export const RESULTATS: Record<ResultatPassage, Etiquette> = {
  CORROBORE: { label: 'Constaté', variant: 'success' },
  A_VERIFIER: { label: 'À l’examen', variant: 'info' },
  JUSTIFICATIF_REQUIS: { label: 'À justifier', variant: 'warning' },
  ECARTE: { label: 'Écarté', variant: 'danger' },
}

export const STATUTS_VISA: Record<VisaAccueil['etat'], Etiquette> = {
  EN_ATTENTE: { label: 'En attente', variant: 'info' },
  SIGNE: { label: 'Signée', variant: 'success' },
  EXPIRE: { label: 'Expiré', variant: 'neutral' },
  RETIRE: { label: 'Retiré', variant: 'neutral' },
}

export const STATUTS_DEPENSE: Record<StatutDepense, Etiquette> = {
  SOUMISE: { label: 'À vérifier', variant: 'info' },
  A_AUTORISER: { label: 'Dépassement à autoriser', variant: 'warning' },
  ACCEPTEE: { label: 'Retenue', variant: 'success' },
  REFUSEE: { label: 'Refusée', variant: 'danger' },
}

export const STATUTS_LIQUIDATION: Record<Liquidation['statut'], Etiquette> = {
  A_VALIDER: { label: 'À valider', variant: 'info' },
  VALIDEE: { label: 'Validée', variant: 'success' },
  RENVOYEE: { label: 'Renvoyée', variant: 'warning' },
  ANNULEE: { label: 'Annulée', variant: 'neutral' },
}

export const FICHIERS = 'image/jpeg,image/png,application/pdf'
export const TAILLE_MAX = 5 * 1024 * 1024

/** Date et heure courtes, à l'heure du terminal. */
export const instantFr = (iso?: string | null) => (iso ? new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—')

/** Encore à justifier ou à examiner : ni tranché, ni déjà constaté autrement au même endroit. */
export const passageOuvert = (p: Passage, tous: Passage[]) => (p.resultat === 'A_VERIFIER' || p.resultat === 'JUSTIFICATIF_REQUIS')
  && !tous.some((c) => c.resultat === 'CORROBORE' && c.sens === p.sens && (!c.etape_id || !p.etape_id || c.etape_id === p.etape_id))

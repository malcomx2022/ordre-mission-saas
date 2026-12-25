/**
 * Lecture des entrées du journal d'audit propres aux preuves de mission.
 *
 * Quand la comptabilité revient sur une décision (preuve refusée puis acceptée,
 * ou acceptée puis refusée), le serveur verse la décision annulée à l'entrée
 * (`donnees.decision_annulee`, cf. `PreuveService::decisionAnnulee`).
 */

export interface DecisionAnnulee {
  statut: 'ACCEPTEE' | 'REFUSEE'
  par?: string
  le?: string
  motif?: string
}

export function decisionAnnulee(donnees: unknown): DecisionAnnulee | null {
  if (!donnees || typeof donnees !== 'object') return null
  const d = (donnees as Record<string, unknown>).decision_annulee
  if (!d || typeof d !== 'object') return null
  const statut = (d as DecisionAnnulee).statut
  return statut === 'ACCEPTEE' || statut === 'REFUSEE' ? (d as DecisionAnnulee) : null
}

/** « Revient sur le refus d'Amina BELLO du 02/12/2026 15:31 — motif : … » */
export function libelleDecisionAnnulee(d: DecisionAnnulee): string {
  const quoi = d.statut === 'REFUSEE' ? 'le refus' : 'l’acceptation'
  const qui = d.par ? (/^[aeiouyhàâéèêîôû]/i.test(d.par) ? ` d’${d.par}` : ` de ${d.par}`) : ''
  const quand = d.le
    ? ` du ${new Date(d.le).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}`
    : ''
  const motif = d.motif ? ` — motif : ${d.motif}` : ''
  return `Revient sur ${quoi}${qui}${quand}${motif}`
}

/** Libellés des actions des preuves (historique d'un OM). */
export const ACTIONS_PREUVE: Record<string, string> = {
  PREUVE_DEPOT: 'Dépôt de preuve',
  PREUVE_ACCEPTEE: 'Preuve acceptée',
  PREUVE_REFUSEE: 'Preuve refusée',
  PREUVE_SUPPRIMEE: 'Preuve supprimée',
  PORTAIL_ACCES: 'Accès de l’agent au portail',
}

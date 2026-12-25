import { api, filenameFromDisposition, saveBlob, toPage, unwrap, type Page } from './http'
import type { Chevauchement, Delegation, Demande, DemandeDetail, DemandeSaisie, VueDemandes } from '@/types'

/** Enregistre un PDF reçu de l'API sous le nom qu'elle propose. */
export async function telecharger(url: string, repli: string): Promise<void> {
  const r = await api.get(url, { responseType: 'blob' })
  saveBlob(r.data as Blob, filenameFromDisposition(r.headers['content-disposition'], repli))
}

export const demandesService = {
  async list(params: { vue: VueDemandes; statut?: string; recherche?: string; page?: number }): Promise<Page<Demande>> {
    const { data } = await api.get('/api/demandes', { params })
    return toPage<Demande>(data)
  },
  async get(id: number): Promise<DemandeDetail> {
    return unwrap<DemandeDetail>((await api.get(`/api/demandes/${id}`)).data)
  },
  async enregistrer(id: number | null, saisie: DemandeSaisie): Promise<DemandeDetail> {
    const { data } = await (id ? api.put(`/api/demandes/${id}`, saisie) : api.post('/api/demandes', saisie))
    return unwrap<DemandeDetail>(data)
  },
  async soumettre(id: number): Promise<DemandeDetail> {
    return unwrap<DemandeDetail>((await api.post(`/api/demandes/${id}/soumettre`)).data)
  },
  async annuler(id: number): Promise<DemandeDetail> {
    return unwrap<DemandeDetail>((await api.post(`/api/demandes/${id}/annuler`)).data)
  },
  async decider(id: number, decision: 'APPROUVEE' | 'REFUSEE' | 'CORRECTION', commentaire: string | null): Promise<DemandeDetail> {
    return unwrap<DemandeDetail>((await api.post(`/api/demandes/${id}/decider`, { decision, commentaire })).data)
  },
  /** Personnes que l'on peut envoyer en mission : identité seulement. */
  async agents(q: string): Promise<{ id: number; nom: string; matricule: string }[]> {
    return unwrap((await api.get('/api/demandes/agents', { params: { q } })).data)
  },
  async chevauchements(p: { agents: number[]; date_depart: string; date_retour: string; demande_id?: number | null }): Promise<Chevauchement[]> {
    return unwrap<Chevauchement[]>((await api.post('/api/demandes/chevauchements', p)).data)
  },
  async avenant(missionId: number): Promise<DemandeDetail> {
    return unwrap<DemandeDetail>((await api.post(`/api/missions/${missionId}/avenant`)).data)
  },
  async annulerMission(missionId: number, motif: string): Promise<void> {
    await api.post(`/api/missions/${missionId}/annuler`, { motif })
  },
  documentPdf: (id: number) => telecharger(`/api/documents/${id}/pdf`, `ordre-${id}.pdf`),

  async delegations(): Promise<{ delegations: Delegation[]; delegataires: { id: number; nom: string }[] }> {
    return unwrap((await api.get('/api/delegations')).data)
  },
  async deleguer(p: { delegataire_id: number; du: string; au: string; motif: string }): Promise<void> {
    await api.post('/api/delegations', p)
  },
  async revoquerDelegation(id: number): Promise<void> {
    await api.post(`/api/delegations/${id}/revoquer`)
  },
}

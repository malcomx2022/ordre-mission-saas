import { api, unwrap } from './http'
import { telecharger } from './demandes'
import type { Carnet, CarnetResume, CompteRendu, CompteRenduResume, RapportSaisie } from '@/types'

export const carnetService = {
  async list(): Promise<CarnetResume[]> {
    return unwrap<CarnetResume[]>((await api.get('/api/carnet')).data)
  },
  async get(id: number): Promise<Carnet> {
    const c = unwrap<Carnet>((await api.get(`/api/carnet/${id}`)).data)
    // Une copie gardée sur l'appareil peut dater d'avant la présence sur place.
    return { ...c, passages: c.passages ?? [], presence: c.presence ?? { active: false, position: false, depart: false, conservation: 0, ouverte: false } }
  },
  async enregistrerRapport(id: number, r: RapportSaisie): Promise<Carnet> {
    return unwrap<Carnet>((await api.put(`/api/carnet/${id}/rapport`, r)).data)
  },
  async soumettreRapport(id: number): Promise<Carnet> {
    return unwrap<Carnet>((await api.post(`/api/carnet/${id}/rapport/soumettre`)).data)
  },
  /** Livrable prévu (`livrable`) ou ajouté (`intitule`). */
  async remettre(id: number, fichier: File, cible: { livrable?: number; intitule?: string }): Promise<Carnet> {
    const fd = new FormData()
    fd.append('fichier', fichier)
    if (cible.livrable) fd.append('livrable_id', String(cible.livrable))
    if (cible.intitule) fd.append('intitule', cible.intitule)
    return unwrap<Carnet>((await api.post(`/api/carnet/${id}/livrables`, fd, { headers: { 'Content-Type': 'multipart/form-data' } })).data)
  },
  livrable: (id: number, nom: string) => telecharger(`/api/livrables/${id}/fichier`, nom),

  async comptesRendus(statut: string): Promise<CompteRenduResume[]> {
    return unwrap<CompteRenduResume[]>((await api.get('/api/comptes-rendus', { params: { statut } })).data)
  },
  async compteRendu(id: number): Promise<CompteRendu> {
    return unwrap<CompteRendu>((await api.get(`/api/comptes-rendus/${id}`)).data)
  },
  async decider(id: number, decision: 'VALIDE' | 'A_COMPLETER', commentaire: string | null): Promise<CompteRendu> {
    return unwrap<CompteRendu>((await api.post(`/api/comptes-rendus/${id}/decider`, { decision, commentaire })).data)
  },
}

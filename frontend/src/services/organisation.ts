import { api, unwrap } from './http'
import type { Circuit, CircuitEtape, ContenuModele, EtatCircuit, EtatModeles, Invitation, ModeleOm, Simulation } from '@/types'
import type { Reference } from '@/utils/referentiels'

export type ListeReference = 'categories' | 'zones' | 'types' | 'centres' | 'projets' | 'bailleurs' | 'sites' | 'vehicules'

/** Réglages que chaque organisation fait elle-même : référentiels, circuit, modèles d'ordre, invitations. */
export const organisationService = {
  async liste(liste: ListeReference): Promise<Reference[]> {
    return unwrap<Reference[]>((await api.get(`/api/referentiels/${liste}`)).data)
  },
  async ecrireReference(liste: ListeReference, id: number | null, valeurs: Record<string, unknown>): Promise<void> {
    await (id ? api.put(`/api/referentiels/${liste}/${id}`, valeurs) : api.post(`/api/referentiels/${liste}`, valeurs))
  },
  async supprimerReference(liste: ListeReference, id: number): Promise<void> {
    await api.delete(`/api/referentiels/${liste}/${id}`)
  },

  async circuit(): Promise<EtatCircuit> {
    return unwrap<EtatCircuit>((await api.get('/api/circuit')).data)
  },
  async enregistrerCircuit(etapes: CircuitEtape[]): Promise<Circuit> {
    return unwrap<Circuit>((await api.put('/api/circuit', { etapes })).data)
  },
  async publierCircuit(): Promise<Circuit> {
    return unwrap<Circuit>((await api.post('/api/circuit/publier')).data)
  },
  async abandonnerCircuit(): Promise<void> {
    await api.delete('/api/circuit')
  },
  async simulerCircuit(p: { montant: number; zone_code: string; projet_id: number | null; agent_id: number | null }): Promise<Simulation> {
    return unwrap<Simulation>((await api.post('/api/circuit/simuler', p)).data)
  },

  async modeles(): Promise<EtatModeles> {
    return unwrap<EtatModeles>((await api.get('/api/modeles-om')).data)
  },
  async creerModele(nom: string): Promise<ModeleOm> {
    return unwrap<ModeleOm>((await api.post('/api/modeles-om', { nom })).data)
  },
  async enregistrerModele(id: number, nom: string, contenu: ContenuModele): Promise<ModeleOm> {
    return unwrap<ModeleOm>((await api.put(`/api/modeles-om/${id}`, { nom, contenu })).data)
  },
  async publierModele(id: number): Promise<ModeleOm> {
    return unwrap<ModeleOm>((await api.post(`/api/modeles-om/${id}/publier`)).data)
  },
  async reglerModele(id: number, par_defaut: boolean, actif: boolean): Promise<void> {
    await api.put(`/api/modeles-om/${id}/reglage`, { par_defaut, actif })
  },
  async apercuModele(contenu: ContenuModele): Promise<Blob> {
    return (await api.post('/api/modeles-om/apercu', { contenu }, { responseType: 'blob' })).data as Blob
  },

  async invitations(): Promise<Invitation[]> {
    return unwrap<Invitation[]>((await api.get('/api/admin/invitations')).data)
  },
  async inviter(p: { email: string; role: string; agent_id: number | null }): Promise<void> {
    await api.post('/api/admin/invitations', p)
  },
  async revoquerInvitation(id: number): Promise<void> {
    await api.post(`/api/admin/invitations/${id}/revoquer`)
  },
}

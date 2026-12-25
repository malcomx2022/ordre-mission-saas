import axios, { type AxiosInstance } from 'axios'
import { api, toPage, unwrap, type Page } from './http'
import type { CompteursPreuves, PortailOrdre, Preuve, PreuvesOrdre, StatutPreuve } from '@/types'

/**
 * Preuves de mission (docs/preuves-mission.md) : le RELIQUAT d'un OM n'est payé
 * qu'avec au moins une preuve ACCEPTEE.
 */

export interface MetaPreuve {
  reference?: string
  date_realisation?: string
  lieu?: string
}

/** Construit le corps multipart d'un dépôt (1 à 5 fichiers). */
export function formulaireDepot(fichiers: File[], meta: MetaPreuve = {}, extra: Record<string, string> = {}): FormData {
  const form = new FormData()
  fichiers.forEach((f) => form.append('fichiers[]', f))
  for (const [cle, valeur] of Object.entries({ ...meta, ...extra })) {
    if (valeur) form.append(cle, valeur)
  }
  return form
}

/** Côté comptabilité (compte connecté). */
export const preuvesService = {
  async file(params: { page?: number; statut?: StatutPreuve; mission_id?: number; search?: string } = {}):
    Promise<{ page: Page<Preuve>; compteurs: CompteursPreuves }> {
    const { data } = await api.get('/api/preuves', { params })
    return { page: toPage<Preuve>(data), compteurs: data.compteurs as CompteursPreuves }
  },

  async detail(id: number): Promise<Preuve> {
    const { data } = await api.get(`/api/preuves/${id}`)
    return unwrap<Preuve>(data)
  },

  async pourOrdre(ordreId: number): Promise<PreuvesOrdre> {
    const { data } = await api.get(`/api/ordres/${ordreId}/preuves`)
    return unwrap<PreuvesOrdre>(data)
  },

  /** Dépôt au guichet (agent sans smartphone). */
  async deposer(ordreId: number, fichiers: File[], meta: MetaPreuve = {}): Promise<Preuve[]> {
    const { data } = await api.post(`/api/ordres/${ordreId}/preuves`, formulaireDepot(fichiers, meta), {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    return unwrap<Preuve[]>(data)
  },

  async accepter(id: number, meta: MetaPreuve = {}): Promise<Preuve> {
    const { data } = await api.post(`/api/preuves/${id}/accepter`, meta)
    return unwrap<Preuve>(data)
  },

  async refuser(id: number, motif: string): Promise<Preuve> {
    const { data } = await api.post(`/api/preuves/${id}/refuser`, { motif })
    return unwrap<Preuve>(data)
  },

  async supprimer(id: number): Promise<void> {
    await api.delete(`/api/preuves/${id}`)
  },

  /** Le fichier (PDF ou photo), pour l'afficher ou l'imprimer. */
  async fichier(id: number): Promise<Blob> {
    const { data } = await api.get(`/api/preuves/${id}/fichier`, { responseType: 'blob' })
    return data as Blob
  },
}

/**
 * Portail PUBLIC de l'agent : client axios distinct, sans les intercepteurs de
 * session du personnel (un 401 ici signifie « jeton du portail expiré », il ne
 * doit ni déconnecter ni rediriger vers /login).
 */
let client: AxiosInstance | null = null
function portailClient(): AxiosInstance {
  // Même adresse que l'API du personnel (runtime-config.js > VITE_API_URL), créée à la demande.
  client ??= axios.create({ baseURL: api.defaults.baseURL, headers: { Accept: 'application/json' } })
  return client
}

export const portailService = {
  async acces(organisation: string, referenceOm: string, matricule: string): Promise<{ jeton: string; expire_dans: number; ordre: PortailOrdre }> {
    const { data } = await portailClient().post('/api/portail/acces', { organisation, reference_om: referenceOm, matricule })
    return unwrap(data)
  },

  async ordre(jeton: string): Promise<PortailOrdre> {
    const { data } = await portailClient().get('/api/portail/ordre', { headers: { 'X-Jeton-Preuve': jeton } })
    return unwrap<PortailOrdre>(data)
  },

  async deposer(jeton: string, fichiers: File[], meta: MetaPreuve = {}):
    Promise<{ depot: string; deposee_le: string; nb_fichiers: number; ordre: PortailOrdre }> {
    const { data } = await portailClient().post('/api/portail/preuves', formulaireDepot(fichiers, meta, { certification: '1' }), {
      headers: { 'X-Jeton-Preuve': jeton, 'Content-Type': 'multipart/form-data' },
    })
    return unwrap(data)
  },
}

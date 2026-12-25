import { api, unwrap } from './http'

/** Organisation cliente vue par l'exploitant : identité et nombre de comptes, aucune donnée métier. */
export interface OrganisationCliente {
  id: number
  code: string
  nom: string
  sigle: string | null
  actif: boolean
  suspendue_le: string | null
  created_at: string | null
  nb_comptes?: number
}

export interface NouvelleOrganisation {
  code: string
  nom: string
  sigle: string | null
  modele: string
  bareme_modele: boolean
  admin_name: string
  admin_email: string
}

export interface OrganisationCreee {
  organisation: OrganisationCliente
  admin: { name: string; email: string }
  /** Montré une seule fois. */
  mot_de_passe: string
}

export interface LigneJournal {
  id: number
  action: string
  par: string | null
  donnees: Record<string, unknown> | null
  le: string | null
}

export const plateformeService = {
  async organisations(): Promise<OrganisationCliente[]> {
    const { data } = await api.get('/api/plateforme/organisations')
    return unwrap<OrganisationCliente[]>(data)
  },

  async creer(payload: NouvelleOrganisation): Promise<OrganisationCreee> {
    const { data } = await api.post('/api/plateforme/organisations', payload)
    return unwrap<OrganisationCreee>(data)
  },

  async suspendre(id: number): Promise<void> {
    await api.post(`/api/plateforme/organisations/${id}/suspendre`)
  },

  async reactiver(id: number): Promise<void> {
    await api.post(`/api/plateforme/organisations/${id}/reactiver`)
  },

  async journal(): Promise<LigneJournal[]> {
    const { data } = await api.get('/api/plateforme/journal')
    return unwrap<LigneJournal[]>(data)
  },
}

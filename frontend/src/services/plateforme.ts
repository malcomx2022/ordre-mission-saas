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
  pays?: string
}

/** Analyses consignées avant d'ouvrir un pays : l'application les garde, elle ne les fait pas. */
export interface AnalysesPays {
  juridique_par: string
  juridique_le: string
  juridique_reference: string
  securite_par: string
  securite_le: string
  conclusions: string
}

export interface PaysPlateforme {
  code: string
  nom: string
  devise: string
  indicatif: string
  operateurs: string[]
  origine: boolean
  ouvert: boolean
  nb_organisations: number
  historique: (AnalysesPays & { id: number; ouvert_par_nom: string; ouvert_le: string; ferme_le: string | null; ferme_par_nom: string | null; motif_fermeture: string | null })[]
}

export interface NouvelleOrganisation {
  pays: string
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

  async pays(): Promise<PaysPlateforme[]> {
    return unwrap((await api.get('/api/plateforme/pays')).data)
  },

  async ouvrirPays(code: string, analyses: AnalysesPays): Promise<PaysPlateforme[]> {
    return unwrap((await api.post(`/api/plateforme/pays/${code}/ouvrir`, analyses)).data)
  },

  async fermerPays(code: string, motif: string): Promise<PaysPlateforme[]> {
    return unwrap((await api.post(`/api/plateforme/pays/${code}/fermer`, { motif })).data)
  },

  async journal(): Promise<LigneJournal[]> {
    const { data } = await api.get('/api/plateforme/journal')
    return unwrap<LigneJournal[]>(data)
  },
}

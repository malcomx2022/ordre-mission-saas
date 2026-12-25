import { api, unwrap } from './http'
import { telecharger } from './demandes'
import type { Analyse, BailleurRef, DepenseBailleur, EtatChange, Signalement, VentilationProjet } from '@/types'

/** Bornes facultatives : sans elles, le serveur prend les douze derniers mois. */
export interface Periode { du?: string; au?: string }
const params = (p: Periode) => ({ du: p.du || undefined, au: p.au || undefined })

export const changeService = {
  async lire(): Promise<EtatChange> {
    return unwrap((await api.get('/api/taux-change')).data)
  },
  async enregistrer(p: { devise: string; taux: string; date_effet: string; source: string }): Promise<void> {
    await api.post('/api/taux-change', p)
  },
  async supprimer(id: number): Promise<void> {
    await api.delete(`/api/taux-change/${id}`)
  },
}

export const bailleursService = {
  async ventilation(): Promise<VentilationProjet[]> {
    return unwrap((await api.get('/api/rapports/bailleurs')).data)
  },
  async detail(id: number, p: Periode): Promise<{ bailleur: BailleurRef; depenses: DepenseBailleur[] }> {
    return unwrap((await api.get(`/api/rapports/bailleurs/${id}`, { params: params(p) })).data)
  },
  exporter: (id: number, p: Periode, nom: string) =>
    telecharger(`/api/rapports/bailleurs/${id}/export?${new URLSearchParams(Object.entries(params(p)).filter((e): e is [string, string] => !!e[1]))}`, nom),
}

export const analysesService = {
  async lire(p: Periode): Promise<Analyse> {
    return unwrap((await api.get('/api/analyses', { params: params(p) })).data)
  },
  async signalements(p: Periode): Promise<Signalement[]> {
    return unwrap((await api.get('/api/analyses/signalements', { params: params(p) })).data)
  },
  async examiner(cle: string, motif: string, p: Periode): Promise<void> {
    await api.post('/api/analyses/signalements/examiner', { cle, motif, ...params(p) })
  },
}

import { api, unwrap } from './http'
import { telecharger } from './demandes'
import type {
  Abonnement, Comptabilite, ConnexionPaiement, EnvironnementPaiement, EtatAbonnements, ExportComptable, InstructionPaiement, MonAbonnement, Offre, Operateur, Periodicite,
  PlanComptable, PrestataireActif, SaisieOffre, SuiviLot,
} from '@/types'

export interface SaisieConnexion { environnement: EnvironnementPaiement; operateurs: Operateur[]; actif: boolean; double_controle: boolean; cle_api?: string; secret_webhook?: string }

const CONNEXIONS = '/api/admin/paiement/connexions'

/** Lots confiés à un prestataire. Répéter un appel ne paie jamais deux fois : le serveur s'en porte garant. */
export const prestatairesService = {
  async connexions(): Promise<{ tests_autorises: boolean; prestataires: ConnexionPaiement[] }> {
    return unwrap((await api.get(CONNEXIONS)).data)
  },
  async enregistrer(code: string, c: SaisieConnexion): Promise<ConnexionPaiement> {
    return unwrap((await api.put(`${CONNEXIONS}/${code}`, c)).data)
  },
  async verifier(code: string): Promise<ConnexionPaiement> {
    return unwrap((await api.post(`${CONNEXIONS}/${code}/verifier`)).data)
  },
  async actifs(): Promise<PrestataireActif[]> {
    return unwrap((await api.get('/api/paiements/connexions')).data)
  },
  async aSuivre(): Promise<InstructionPaiement[]> {
    return unwrap((await api.get('/api/paiements/instructions', { params: { per_page: 100 } })).data)
  },
  async suivi(lot: number): Promise<SuiviLot> {
    return unwrap((await api.get(`/api/paiements/lots/${lot}/instructions`)).data)
  },
  async transmettre(lot: number): Promise<SuiviLot> {
    return unwrap((await api.post(`/api/paiements/lots/${lot}/transmettre`)).data)
  },
  async actualiser(id: number): Promise<InstructionPaiement> {
    return unwrap((await api.post(`/api/paiements/instructions/${id}/actualiser`)).data)
  },
  /** Rend le message du serveur : le paiement a pu aboutir entre-temps. */
  async abandonner(id: number, motif: string): Promise<string> {
    return (await api.post(`/api/paiements/instructions/${id}/abandonner`, { motif })).data?.message ?? ''
  },
}

export const comptabiliteService = {
  async lire(jusquAu?: string): Promise<Comptabilite> {
    return unwrap((await api.get('/api/comptabilite', { params: { jusqu_au: jusquAu || undefined } })).data)
  },
  async enregistrerPlan(plan: PlanComptable): Promise<void> {
    await api.put('/api/comptabilite/plan', plan)
  },
  async exporter(jusquAu: string): Promise<ExportComptable> {
    return unwrap((await api.post('/api/comptabilite/exports', { jusqu_au: jusquAu })).data)
  },
  async annuler(id: number, motif: string): Promise<void> {
    await api.post(`/api/comptabilite/exports/${id}/annuler`, { motif })
  },
  fichier: (id: number, format: 'csv' | 'xlsx') => telecharger(`/api/comptabilite/exports/${id}/fichier?format=${format}`, `ecritures.${format}`),
}

export const abonnementsService = {
  async mien(): Promise<MonAbonnement> {
    return unwrap((await api.get('/api/admin/abonnement')).data)
  },
  async tous(): Promise<EtatAbonnements> {
    return unwrap((await api.get('/api/plateforme/abonnements')).data)
  },
  async ecrireOffre(id: number | null, offre: SaisieOffre): Promise<Offre> {
    return unwrap((await (id ? api.put(`/api/plateforme/offres/${id}`, offre) : api.post('/api/plateforme/offres', offre))).data)
  },
  async souscrire(organisation: number, s: { offre_id: number; periodicite: Periodicite; essai_jours: number }): Promise<Abonnement> {
    return unwrap((await api.post(`/api/plateforme/organisations/${organisation}/abonnement`, s)).data)
  },
  async resilier(organisation: number, motif: string): Promise<void> {
    await api.post(`/api/plateforme/organisations/${organisation}/abonnement/resilier`, { motif })
  },
  async regler(echeance: number, r: { reglee_le: string; reference: string }): Promise<void> {
    await api.post(`/api/plateforme/echeances/${echeance}/regler`, r)
  },
}

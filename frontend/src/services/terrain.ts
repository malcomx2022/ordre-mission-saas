import { api, unwrap } from './http'
import { telecharger } from './demandes'
import { langue, type Langue } from '@/utils/langue'
import type {
  Accueil, AccueilSaisie, CodeTerrain, DepenseAVerifier, DepenseSaisie, Dossier, DossierResume, LiquidationOrdre, LiquidationResume,
  MesDepenses, MissionAConstater, Passage, PassageATraiter, PassageSaisie, PresenceMission, Rapprochement, ColonneReleve, SensPassage, VisaAccueil, VueLiquidations,
} from '@/types'

const MULTIPART = { headers: { 'Content-Type': 'multipart/form-data' } }
function formulaire(valeurs: Record<string, string | number | File | null | undefined>): FormData {
  const fd = new FormData()
  for (const [cle, v] of Object.entries(valeurs)) if (v != null && v !== '') fd.append(cle, typeof v === 'number' ? String(v) : v)
  return fd
}

/** Ce que la personne en mission fait depuis son carnet. */
export const passagesService = {
  async signaler(mission: number, p: PassageSaisie): Promise<Passage> {
    return unwrap<Passage>((await api.post(`/api/carnet/${mission}/passages`, p)).data)
  },
  async joindre(mission: number, passage: number, fichier: File): Promise<Passage> {
    return unwrap<Passage>((await api.post(`/api/carnet/${mission}/passages/${passage}/piece`, formulaire({ fichier }), MULTIPART)).data)
  },
  async contester(mission: number, passage: number, motif: string): Promise<Passage> {
    return unwrap<Passage>((await api.post(`/api/carnet/${mission}/passages/${passage}/contester`, { motif })).data)
  },
  async lienAccueil(mission: number, etape: number | null): Promise<VisaAccueil> {
    return unwrap<VisaAccueil>((await api.post(`/api/carnet/${mission}/visas`, { etape_id: etape })).data)
  },
  attestationVierge: (mission: number, l: Langue = 'fr') => telecharger(`/api/carnet/${mission}/attestation-vierge?langue=${l}`, 'attestation-a-signer.pdf'),
  piece: (id: number, nom: string) => telecharger(`/api/passages/${id}/piece`, nom),
}

/** Ce que constate un responsable. */
export const presencesService = {
  async list(resultat: string): Promise<PassageATraiter[]> {
    return unwrap<PassageATraiter[]>((await api.get('/api/presences', { params: { resultat } })).data)
  },
  async missions(params: { search?: string; manque?: 1 }): Promise<MissionAConstater[]> {
    return unwrap<MissionAConstater[]>((await api.get('/api/presences/missions', { params })).data)
  },
  async mission(id: number): Promise<PresenceMission> {
    return unwrap<PresenceMission>((await api.get(`/api/presences/missions/${id}`)).data)
  },
  async decider(passage: number, confirme: boolean, motif: string): Promise<void> {
    await api.post(`/api/presences/${passage}/decider`, { confirme, motif })
  },
  async valider(ordre: number, p: { sens: SensPassage; date: string; motif: string; etape_id: number | null }): Promise<void> {
    await api.post(`/api/presences/ordres/${ordre}/valider`, p)
  },
  async verserAttestation(ordre: number): Promise<void> {
    await api.post(`/api/presences/ordres/${ordre}/attestation`)
  },
  async creerVisa(mission: number, p: { etape_id: number | null; contact_nom: string | null; contact_fonction: string | null }): Promise<VisaAccueil> {
    return unwrap<VisaAccueil>((await api.post(`/api/presences/missions/${mission}/visas`, p)).data)
  },
  async retirerVisa(id: number): Promise<void> {
    await api.delete(`/api/presences/visas/${id}`)
  },
  async codes(): Promise<{ codes: CodeTerrain[]; sites: { id: number; libelle: string }[] }> {
    return unwrap((await api.get('/api/presences/qr')).data)
  },
  async creerCode(p: { mission_id?: number; site_id?: number; heures: number }): Promise<CodeTerrain> {
    return unwrap<CodeTerrain>((await api.post('/api/presences/qr', p)).data)
  },
  async retirerCode(id: number): Promise<void> {
    await api.delete(`/api/presences/qr/${id}`)
  },
}

/** Page sans compte de la personne qui reçoit la mission. Le jeton voyage dans le corps, jamais dans l'adresse. */
/** Page traduite : elle affiche elle-même ses erreurs, dans la langue choisie. */
const SANS_MESSAGE = { silencieux: true }
export const accueilService = {
  async lire(organisation: string, jeton: string): Promise<Accueil> {
    return unwrap<Accueil>((await api.post('/api/accueil/lire', { organisation, jeton, langue: langue.value }, SANS_MESSAGE)).data)
  },
  async signer(organisation: string, jeton: string, p: AccueilSaisie): Promise<Accueil> {
    return unwrap<Accueil>((await api.post('/api/accueil/signer', { organisation, jeton, langue: langue.value, ...p }, SANS_MESSAGE)).data)
  },
  async attestation(organisation: string, jeton: string): Promise<Blob> {
    return (await api.post('/api/accueil/attestation', { organisation, jeton, langue: langue.value }, { responseType: 'blob' })).data as Blob
  },
}

const corpsDepense = (d: DepenseSaisie) => formulaire({ ...d, montant: d.devise ? null : d.montant })

export const depensesService = {
  async miennes(mission: number): Promise<MesDepenses> {
    return unwrap<MesDepenses>((await api.get(`/api/carnet/${mission}/depenses`)).data)
  },
  async declarer(mission: number, d: DepenseSaisie): Promise<void> {
    await api.post(`/api/carnet/${mission}/depenses`, corpsDepense(d), MULTIPART)
  },
  async retirer(mission: number, id: number): Promise<void> {
    await api.delete(`/api/carnet/${mission}/depenses/${id}`)
  },
  async list(statut: string): Promise<DepenseAVerifier[]> {
    return unwrap<DepenseAVerifier[]>((await api.get('/api/depenses', { params: { statut } })).data)
  },
  async saisir(ordre: number, d: DepenseSaisie): Promise<void> {
    await api.post(`/api/ordres/${ordre}/depenses`, corpsDepense(d), MULTIPART)
  },
  /** Rend le statut obtenu : au-delà du budget approuvé, la dépense attend une autorisation. */
  async verifier(id: number, p: { accepte: boolean; montant_retenu: number | null; motif: string | null; hors_bailleur?: string | null }): Promise<string> {
    return unwrap<{ statut: string }>((await api.post(`/api/depenses/${id}/verifier`, p)).data).statut
  },
  async autoriser(id: number, p: { accorde: boolean; motif: string }): Promise<void> {
    await api.post(`/api/depenses/${id}/autoriser`, p)
  },
  piece: (id: number, nom: string) => telecharger(`/api/depenses/${id}/piece`, nom),
}

export const liquidationsService = {
  async list(vue: VueLiquidations): Promise<LiquidationResume[]> {
    return unwrap<LiquidationResume[]>((await api.get('/api/liquidations', { params: { vue } })).data)
  },
  async ordre(id: number): Promise<LiquidationOrdre> {
    return unwrap<LiquidationOrdre>((await api.get(`/api/liquidations/ordres/${id}`)).data)
  },
  async preparer(ordre: number, p: { jours_retenus: number | null; observation: string | null }): Promise<void> {
    await api.post(`/api/liquidations/ordres/${ordre}`, p)
  },
  async decider(id: number, p: { valide: boolean; commentaire: string | null }): Promise<void> {
    await api.post(`/api/liquidations/${id}/decider`, p)
  },
  async annuler(id: number, motif: string): Promise<void> {
    await api.post(`/api/liquidations/${id}/annuler`, { motif })
  },
}

export const dossiersService = {
  async list(params: { etat: 'OUVERT' | 'CLOS'; search?: string; page?: number }): Promise<{ dossiers: DossierResume[]; page: number; pages: number; total: number }> {
    return unwrap((await api.get('/api/dossiers', { params })).data)
  },
  async get(id: number): Promise<Dossier> {
    return unwrap<Dossier>((await api.get(`/api/dossiers/${id}`)).data)
  },
  async clore(id: number): Promise<Dossier> {
    return unwrap<Dossier>((await api.post(`/api/dossiers/${id}/clore`)).data)
  },
  pdf: (id: number) => telecharger(`/api/dossiers/${id}/pdf`, `dossier-mission-${id}.pdf`),
}

export const rapprochementService = {
  async get(lot: number): Promise<Rapprochement> {
    return unwrap<Rapprochement>((await api.get(`/api/paiements/lots/${lot}/releve`)).data)
  },
  async importer(lot: number, fichier: File, colonnes: Partial<Record<ColonneReleve, number | null>>): Promise<Rapprochement> {
    const champs = Object.fromEntries(Object.entries(colonnes).map(([c, v]) => [`colonnes[${c}]`, v]))
    return unwrap<Rapprochement>((await api.post(`/api/paiements/lots/${lot}/releve`, formulaire({ fichier, ...champs }), MULTIPART)).data)
  },
  async appliquer(lot: number, p: { releve_id: number; decisions: { versement_id: number; paye: boolean }[]; motif: string | null }): Promise<Rapprochement> {
    return unwrap<Rapprochement>((await api.post(`/api/paiements/lots/${lot}/rapprocher`, p)).data)
  },
}

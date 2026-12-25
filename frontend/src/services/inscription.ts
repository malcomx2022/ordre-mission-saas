import { api, unwrap } from './http'
import type { Verification } from '@/types'

export interface ModeleOrganisation { code: string; libelle: string; description: string; pays: string[] | null }
export interface PaysOuvert { code: string; nom: string; devise: string }
/** Un modèle peut être réservé à certains pays (textes, barèmes). */
export const modelesPour = (modeles: ModeleOrganisation[], pays: string) => modeles.filter((m) => !m.pays || m.pays.includes(pays))

/** Parcours sans compte : inscription, invitation, vérification d'un ordre. */
export const inscriptionService = {
  async modeles(): Promise<{ ouverte: boolean; modeles: ModeleOrganisation[]; pays: PaysOuvert[]; pays_defaut: string }> {
    return unwrap((await api.get('/api/inscription/modeles')).data)
  },
  async demander(p: { organisation: string; sigle: string | null; pays: string; modele: string; nom: string; email: string }): Promise<void> {
    await api.post('/api/inscription', p)
  },
  async lire(jeton: string): Promise<{ organisation: string; email: string; nom: string }> {
    return unwrap((await api.post('/api/inscription/lire', { jeton })).data)
  },
  async confirmer(p: { jeton: string; password: string; password_confirmation: string }): Promise<{ organisation: string; code: string; email: string }> {
    return unwrap((await api.post('/api/inscription/confirmer', p)).data)
  },
  async lireInvitation(jeton: string): Promise<{ organisation: string; email: string; profil: string }> {
    return unwrap((await api.post('/api/invitation/lire', { jeton })).data)
  },
  async accepter(p: { jeton: string; nom: string; password: string; password_confirmation: string }): Promise<{ email: string }> {
    return unwrap((await api.post('/api/invitation/accepter', p)).data)
  },
  async verifier(organisation: string, code: string): Promise<Verification> {
    return unwrap<Verification>((await api.get(`/api/verifier/${encodeURIComponent(organisation)}/${encodeURIComponent(code)}`, { silencieux: true })).data)
  },
}

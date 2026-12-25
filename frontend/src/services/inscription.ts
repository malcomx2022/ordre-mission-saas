import { api, unwrap } from './http'
import type { Verification } from '@/types'

export interface ModeleOrganisation { code: string; libelle: string; description: string }

/** Parcours sans compte : inscription, invitation, vérification d'un ordre. */
export const inscriptionService = {
  async modeles(): Promise<{ ouverte: boolean; modeles: ModeleOrganisation[] }> {
    return unwrap((await api.get('/api/inscription/modeles')).data)
  },
  async demander(p: { organisation: string; sigle: string | null; modele: string; nom: string; email: string }): Promise<void> {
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
    return unwrap<Verification>((await api.get(`/api/verifier/${encodeURIComponent(organisation)}/${encodeURIComponent(code)}`)).data)
  },
}

import { api, unwrap } from './http'
import type { LoginResponse, MfaPreparation, Session, User } from '@/types'

export const authService = {
  /** Ouvre la session, ou annonce qu'un code de vérification est attendu (`defi`). */
  async login(email: string, password: string): Promise<LoginResponse> {
    const { data } = await api.post('/api/auth/login', { email, password })
    return unwrap<LoginResponse>(data)
  },

  /** Deuxième étape : code de l'application d'authentification, ou code de secours. */
  async verifierMfa(defi: string, code: string): Promise<Session> {
    const { data } = await api.post('/api/auth/mfa/verifier', { defi, code })
    return unwrap<Session>(data)
  },

  async preparerMfa(): Promise<MfaPreparation> {
    const { data } = await api.post('/api/auth/mfa/preparer')
    return unwrap<MfaPreparation>(data)
  },

  /** Active la double authentification ; les codes de secours ne sont renvoyés qu'ici. */
  async activerMfa(code: string): Promise<string[]> {
    const { data } = await api.post('/api/auth/mfa/activer', { code })
    return unwrap<{ codes_secours: string[] }>(data).codes_secours
  },

  async me(): Promise<User> {
    const { data } = await api.get('/api/auth/me')
    return unwrap<User>(data)
  },

  async mePermissions(): Promise<string[]> {
    const { data } = await api.get('/api/auth/me/permissions')
    return unwrap<string[]>(data)
  },

  async logout(): Promise<void> {
    await api.post('/api/auth/logout')
  },

  async changePassword(payload: {
    current_password: string
    password: string
    password_confirmation: string
  }): Promise<void> {
    await api.post('/api/auth/mot-de-passe/changer', payload)
  },

  async sendResetLink(email: string): Promise<void> {
    await api.post('/api/auth/mot-de-passe/email', { email })
  },

  async resetPassword(payload: {
    token: string
    email: string
    password: string
    password_confirmation: string
  }): Promise<void> {
    await api.post('/api/auth/mot-de-passe/reset', payload)
  },
}

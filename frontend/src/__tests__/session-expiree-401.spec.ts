import { describe, it, expect, vi, beforeEach } from 'vitest'

/*
 * Session expirée ou révoquée (401) — revue du 07/12/2026. L'intercepteur purge la
 * session LOCALEMENT (un POST /auth/logout repartirait en 401 et relancerait
 * l'intercepteur), garde la page demandée avec ses filtres, et n'écrase pas cette
 * page de retour quand plusieurs requêtes échouent en même temps.
 */
const { push, route, oublierSession, logout } = vi.hoisted(() => ({
  push: vi.fn(),
  route: { value: { name: 'etats', fullPath: '/etats?statut=VISA_DAF' } as { name: string, fullPath: string } },
  oublierSession: vi.fn(),
  logout: vi.fn(),
}))
vi.mock('@/router', () => ({ default: { push: (...a: unknown[]) => push(...a), currentRoute: route } }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ oublierSession, logout }) }))

import { useApi } from '../composables/useApi'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const intercepteurErreur = () => (useApi().interceptors.response as any).handlers[0].rejected as (e: unknown) => Promise<unknown>
const erreur401 = { isAxiosError: true, response: { status: 401, data: { message: 'Non authentifie.' } } }

describe('Session expirée (401)', () => {
  beforeEach(() => {
    push.mockReset()
    oublierSession.mockReset()
    logout.mockReset()
    route.value = { name: 'etats', fullPath: '/etats?statut=VISA_DAF' }
  })

  it('purge la session sans appel réseau et garde la page demandée avec ses filtres', async () => {
    await expect(intercepteurErreur()(erreur401)).rejects.toBe(erreur401)

    expect(oublierSession).toHaveBeenCalledOnce()
    expect(logout).not.toHaveBeenCalled()
    expect(push).toHaveBeenCalledWith({ name: 'login', query: { redirect: '/etats?statut=VISA_DAF' } })
  })

  it('n’écrase pas la page de retour quand l’écran de connexion est déjà affiché', async () => {
    route.value = { name: 'login', fullPath: '/login?redirect=/etats' }
    await expect(intercepteurErreur()(erreur401)).rejects.toBe(erreur401)

    expect(oublierSession).toHaveBeenCalledOnce()
    expect(push).not.toHaveBeenCalled()
  })
})

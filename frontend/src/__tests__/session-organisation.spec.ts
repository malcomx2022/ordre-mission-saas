import { describe, it, expect, vi, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { contrasteBlanc, nuances, COULEUR_DEFAUT } from '../utils/theme'

/*
 * Session du SaaS : cookie HttpOnly (aucun jeton lisible), second facteur, espace de
 * l'exploitant et couleur de l'organisation.
 */
const { post, get, put } = vi.hoisted(() => ({ post: vi.fn(), get: vi.fn(), put: vi.fn() }))
vi.mock('@/services/http', async (original) => ({ ...(await original<object>()), api: { post, get, put } }))

const compte = (role: string, plus = {}) => ({ id: 1, name: 'A B', email: 'a@demo.test', role, must_change_password: false, ...plus })

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  for (const f of [post, get, put]) f.mockReset()
  get.mockImplementation((url: string) => Promise.resolve({
    data: { data: url.endsWith('part-avance') ? 70 : { nom: 'Missions Nord', organisation: { code: 'nord', nom: 'Agence Nord', couleur: '#7A1F5C' } } },
  }))
})

const store = async () => (await import('@/stores/auth')).useAuthStore()
const routeur = async () => (await import('@/router')).default

describe('session', () => {
  it('ne conserve aucun jeton dans le navigateur', async () => {
    post.mockResolvedValue({ data: { data: { token: 'SECRET', user: compte('LECTEUR'), permissions: [] } } })
    const auth = await store()
    expect(await auth.login('a@demo.test', 'x')).toBeNull()
    expect(auth.isAuthenticated).toBe(true)
    expect(JSON.stringify({ ...localStorage }) + JSON.stringify({ ...sessionStorage })).not.toContain('SECRET')
  })

  it('envoie le cookie et l’en-tête qui prouve l’origine', async () => {
    const { useApi } = await import('@/composables/useApi')
    expect(useApi().defaults.withCredentials).toBe(true)
    expect((useApi().defaults.headers as unknown as Record<string, string>)['X-Requested-With']).toBe('XMLHttpRequest')
  })

  it('prend puis oublie l’identité de l’organisation', async () => {
    post.mockResolvedValue({ data: { data: { user: compte('LECTEUR'), permissions: [] } } })
    const { organisation } = await import('@/composables/useApplication')
    const auth = await store()
    await auth.login('a@demo.test', 'x')
    await flushPromises()
    expect(organisation.value?.nom).toBe('Agence Nord')
    expect(document.documentElement.style.getPropertyValue('--marque-500')).toBe('122 31 92')

    auth.oublierSession()
    expect(organisation.value).toBeNull()
    expect(document.title).toBe('Ordres de mission')
    expect(document.documentElement.style.getPropertyValue('--marque-500')).toBe('31 95 139')
  })
})

describe('double authentification', () => {
  it('demande le code avant d’ouvrir la session', async () => {
    const router = await routeur()
    await router.push('/login')
    const { default: View } = await import('../views/auth/LoginView.vue')
    const w = mount(View, { global: { plugins: [router] } })

    post.mockResolvedValueOnce({ data: { data: { mfa_requise: true, defi: 'DEFI' } } })
    await w.find('input[type="email"]').setValue('dg@demo.test')
    await w.find('input[type="password"]').setValue('secret')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect((await store()).isAuthenticated).toBe(false)
    expect(w.find('input[type="password"]').exists()).toBe(false)

    post.mockResolvedValueOnce({ data: { data: { user: compte('LECTEUR'), permissions: ['dashboard.consulter'] } } })
    await w.find('#code').setValue('123456')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(post).toHaveBeenLastCalledWith('/api/auth/mfa/verifier', { defi: 'DEFI', code: '123456' })
    expect((await store()).isAuthenticated).toBe(true)
  })

  it('confine un profil sensible à l’activation, sans appel voué au 423', async () => {
    post.mockResolvedValue({ data: { data: { user: compte('DG'), permissions: ['om.consulter'], mfa_a_activer: true } } })
    const auth = await store()
    await auth.login('dg@demo.test', 'x')
    expect(get).not.toHaveBeenCalled()
    const router = await routeur()
    await router.push('/ordres')
    expect(router.currentRoute.value.name).toBe('mfa-activation')
  })
})

describe('exploitant', () => {
  it('arrive sur la plateforme et n’ouvre aucun écran d’organisation', async () => {
    post.mockResolvedValue({ data: { data: { user: compte('EXPLOITANT'), permissions: ['plateforme.gerer'] } } })
    await (await store()).login('e@demo.test', 'x')
    const router = await routeur()
    await router.push('/')
    expect(router.currentRoute.value.name).toBe('plateforme-organisations')
    await router.push('/ordres')
    expect(router.currentRoute.value.name).toBe('forbidden')
    expect(get).not.toHaveBeenCalledWith('/api/admin/parametres/application')
  })

  it('ferme la plateforme au SUPER_ADMIN d’une organisation', async () => {
    post.mockResolvedValue({ data: { data: { user: compte('SUPER_ADMIN'), permissions: ['dashboard.consulter'] } } })
    await (await store()).login('s@demo.test', 'x')
    const router = await routeur()
    await router.push('/plateforme/sauvegardes')
    expect(router.currentRoute.value.name).toBe('forbidden')
  })
})

describe('couleur de l’organisation', () => {
  it.each(['#FFE600', '#FFFFFF', '#27B35D', COULEUR_DEFAUT])('garde le texte blanc lisible sur %s', (hex) => {
    expect(contrasteBlanc(nuances(hex)[500]!)).toBeGreaterThanOrEqual(4.5)
  })

  it('ignore une valeur qui n’est pas une couleur', () => {
    expect(nuances('red;}')).toEqual(nuances(COULEUR_DEFAUT))
  })
})

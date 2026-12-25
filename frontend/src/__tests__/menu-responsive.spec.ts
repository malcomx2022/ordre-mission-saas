import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, reactive } from 'vue'
import { createRouter, createMemoryHistory } from 'vue-router'
import { useSidebar } from '../composables/useSidebar'

/*
 * Menu latéral responsive (lot 1, docs/responsive-etat-des-lieux.md) :
 * sous 1024 px le menu est un tiroir hors écran, ouvert par le bouton menu de la
 * barre du haut, refermé au changement d'écran, à Échap et au clic sur le voile.
 * Fermé, il sort aussi de la tabulation (`inert`). Dès 1024 px, il reste fixe.
 */

vi.mock('@/composables/useAuth', () => ({ useAuth: () => ({ can: () => true }) }))
vi.mock('@/stores/auth', () => ({
  useAuthStore: () => reactive({ user: { name: 'Awa Dossou', role: 'ADMIN' }, logout: vi.fn() }),
}))
vi.mock('@/stores/notifications', () => ({
  useNotificationsStore: () => reactive({
    notifications: [], unreadCount: 0, chargement: false,
    charger: vi.fn(), marquerLu: vi.fn(), marquerToutLu: vi.fn(),
  }),
}))

/** Simule la largeur d'écran vue par `matchMedia('(min-width: 1024px)')`. */
function largeur(bureau: boolean) {
  window.matchMedia = vi.fn().mockImplementation((q: string) => ({
    matches: bureau, media: q, onchange: null,
    addEventListener: vi.fn(), removeEventListener: vi.fn(),
    addListener: vi.fn(), removeListener: vi.fn(), dispatchEvent: vi.fn(),
  })) as unknown as typeof window.matchMedia
}

const ecran = defineComponent({ render: () => h('div') })

async function monterMenu() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: ecran },
      { path: '/ordres', component: ecran },
      { path: '/login', component: ecran },
    ],
  })
  await router.push('/')
  await router.isReady()
  const { default: AppSidebar } = await import('../components/shared/AppSidebar.vue')
  const w = mount(AppSidebar, { global: { plugins: [router] }, attachTo: document.body })
  return { w, router }
}

const original = window.matchMedia

beforeEach(() => {
  useSidebar().fermer()
})
afterEach(() => {
  window.matchMedia = original
  document.body.innerHTML = ''
  document.documentElement.style.overflow = ''
})

describe('menu latéral — mobile et tablette (< 1024 px)', () => {
  beforeEach(() => largeur(false))

  it('est fermé, hors écran et hors tabulation par défaut', async () => {
    const { w } = await monterMenu()
    const menu = w.get('aside')
    expect(menu.classes()).toContain('-translate-x-full')
    expect(menu.attributes('inert')).toBeDefined()
    expect(w.find('[data-test="voile-menu"]').exists()).toBe(false)
    w.unmount()
  })

  it('s’ouvre, bloque le défilement de la page et donne le focus au menu', async () => {
    const { w } = await monterMenu()
    useSidebar().ouvrir()
    await flushPromises()

    const menu = w.get('aside')
    expect(menu.classes()).toContain('translate-x-0')
    expect(menu.attributes('inert')).toBeUndefined()
    expect(w.find('[data-test="voile-menu"]').exists()).toBe(true)
    expect(document.documentElement.style.overflow).toBe('hidden')
    expect(document.activeElement).toBe(w.get('[data-test="fermer-menu"]').element)
    w.unmount()
  })

  it('se referme à Échap, au clic sur le voile et sur le bouton fermer', async () => {
    const { w } = await monterMenu()
    const { ouvrir, ouvert } = useSidebar()

    ouvrir(); await flushPromises()
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()
    expect(ouvert.value).toBe(false)
    expect(document.documentElement.style.overflow).toBe('')

    ouvrir(); await flushPromises()
    await w.get('[data-test="voile-menu"]').trigger('click')
    expect(ouvert.value).toBe(false)

    ouvrir(); await flushPromises()
    await w.get('[data-test="fermer-menu"]').trigger('click')
    expect(ouvert.value).toBe(false)
    w.unmount()
  })

  it('se referme quand on change d’écran', async () => {
    const { w, router } = await monterMenu()
    const { ouvrir, ouvert } = useSidebar()
    ouvrir(); await flushPromises()

    await router.push('/ordres')
    await flushPromises()
    expect(ouvert.value).toBe(false)
    w.unmount()
  })
})

describe('menu latéral — bureau (≥ 1024 px)', () => {
  beforeEach(() => largeur(true))

  it('reste dans la tabulation : le décalage hors écran est annulé par lg:translate-x-0', async () => {
    const { w } = await monterMenu()
    const menu = w.get('aside')
    expect(menu.attributes('inert')).toBeUndefined()
    expect(menu.classes()).toContain('lg:translate-x-0')
    w.unmount()
  })
})

describe('barre du haut — bouton menu', () => {
  it('ouvre et referme le menu, et l’annonce (aria-expanded)', async () => {
    const { default: AppTopBar } = await import('../components/shared/AppTopBar.vue')
    const w = mount(AppTopBar, { props: { title: 'Ordres de mission' } })
    const bouton = w.get('[data-test="ouvrir-menu"]')

    expect(bouton.classes()).toContain('lg:hidden')
    expect(bouton.attributes('aria-controls')).toBe('menu-principal')
    expect(bouton.attributes('aria-expanded')).toBe('false')

    await bouton.trigger('click')
    expect(useSidebar().ouvert.value).toBe(true)
    expect(bouton.attributes('aria-expanded')).toBe('true')

    await bouton.trigger('click')
    expect(useSidebar().ouvert.value).toBe(false)
    w.unmount()
  })

  it('tronque un titre long au lieu de le casser mot à mot', async () => {
    const { default: AppTopBar } = await import('../components/shared/AppTopBar.vue')
    const w = mount(AppTopBar, { props: { title: 'Gestion des Utilisateurs', subtitle: 'Comptes d’accès' } })
    expect(w.get('h1').classes()).toContain('truncate')
    w.unmount()
  })
})

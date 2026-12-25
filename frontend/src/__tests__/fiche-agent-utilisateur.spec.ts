import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, ref } from 'vue'

/*
 * Règles « signataire non bénéficiaire » et « payeur non bénéficiaire » : la
 * fiche agent d'un compte se rattache depuis l'administration (modale
 * d'édition et création). Le serveur refuse ensuite à ce compte toute
 * signature d'un état dont l'agent est bénéficiaire, et la génération ou la
 * confirmation d'un lot où il est payé ; ici, on vérifie ce que l'écran
 * envoie et ce qu'il annonce.
 */

const get = vi.fn()
const put = vi.fn()
const post = vi.fn()
const search = vi.fn()

vi.mock('@/composables/useApi', () => ({
  useApi: () => ({ get, put, post, delete: vi.fn() }),
  getValidationErrors: () => ({}),
}))
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: vi.fn(), error: vi.fn(), warning: vi.fn(), show: vi.fn() }),
}))
vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({ user: ref({ id: 1 }), isSuperAdmin: () => false }),
}))
vi.mock('@/services', () => ({
  rolesService: { matrice: vi.fn().mockResolvedValue({ profils: [{ cle: 'DG', libelle: 'Directeur Général', systeme: true }] }) },
  agentsService: { search: (...a: unknown[]) => search(...a) },
}))
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }))

/** Combobox simplifiée : un bouton choisit l'agent 7, un autre efface. */
const AppCombobox = defineComponent({
  props: { modelValue: { type: [String, Number], default: null }, fetcher: { type: Function, default: undefined }, selectedLabel: { type: String, default: '' } },
  emits: ['change'],
  setup: (props, { emit }) => () => h('div', { 'data-test': 'combo', 'data-distant': props.fetcher ? '1' : '0', 'data-label': props.selectedLabel }, [
    h('button', { 'data-test': 'choisir-agent', onClick: () => emit('change', { value: 7, label: 'ZANNOU Armel — EMP-1001' }) }, 'agent'),
    h('button', { 'data-test': 'effacer', onClick: () => emit('change', null) }, 'effacer'),
  ]),
})
const stubs = {
  AppLayout: defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) }),
  AppPagination: true,
  AppButton: defineComponent({ emits: ['click'], setup: (_, { slots, emit }) => () => h('button', { onClick: () => emit('click') }, slots.default?.()) }),
  AppCombobox,
  teleport: true,
}

const DG = { id: 5, name: 'Armel ZANNOU', email: 'dg@demo.test', role: 'DG', actif: true, agent_id: null, agent: null }

beforeEach(() => {
  get.mockReset(); put.mockReset(); post.mockReset(); search.mockReset()
  put.mockResolvedValue({ data: {} })
})

async function monterGestion(utilisateur: object = DG) {
  get.mockResolvedValue({ data: { data: [utilisateur], meta: { current_page: 1, last_page: 1, total: 1 } } })
  const { default: View } = await import('../views/admin/UserManagementView.vue')
  const w = mount(View, { global: { stubs } })
  await flushPromises()
  await w.get('button[title="Modifier le rôle et la fiche agent"]').trigger('click')
  return w
}

describe('Gestion des utilisateurs — fiche agent', () => {
  it('rattache une fiche agent sans toucher au rôle', async () => {
    const w = await monterGestion()
    const champ = w.get('[data-test="champ-fiche-agent"]')
    await champ.get('[data-test="choisir-agent"]').trigger('click')
    await w.findAll('button').find((b) => b.text() === 'Enregistrer')!.trigger('click')
    await flushPromises()

    expect(put).toHaveBeenCalledWith('/api/admin/users/5', { agent_id: 7 })
  })

  it('pré-remplit la fiche rattachée et permet de la détacher', async () => {
    const w = await monterGestion({ ...DG, agent_id: 7, agent: { id: 7, nom_complet: 'ZANNOU Armel', matricule: 'EMP-1001' } })
    expect(w.text()).toContain('Agent EMP-1001')
    const champ = w.get('[data-test="champ-fiche-agent"]')
    expect(champ.get('[data-test="combo"]').attributes('data-label')).toBe('ZANNOU Armel — EMP-1001')

    await champ.get('[data-test="effacer"]').trigger('click')
    await w.findAll('button').find((b) => b.text() === 'Enregistrer')!.trigger('click')
    await flushPromises()
    expect(put).toHaveBeenCalledWith('/api/admin/users/5', { agent_id: null })
  })

  it('annonce les deux règles sous le champ (signature et paiement)', async () => {
    const w = await monterGestion()
    const aide = w.get('[data-test="aide-fiche-agent"]').text()
    expect(aide).toContain('ni valider un état ou un OM')
    expect(aide).toContain('ni générer ou confirmer un lot de paiement où elle est payée')
    expect(aide).toContain('son propre recouvrement')
  })

  it('n’envoie rien quand ni le rôle ni la fiche ne changent', async () => {
    const w = await monterGestion()
    const bouton = w.findAll('button').find((b) => b.text() === 'Enregistrer')!
    expect(bouton.attributes('disabled')).toBeDefined()
  })
})

describe('Gestion des utilisateurs — e-mail du compte', () => {
  it('pré-remplit l’e-mail et envoie seulement la nouvelle adresse', async () => {
    const w = await monterGestion()
    const champ = w.get<HTMLInputElement>('[data-test="champ-email"]')
    expect(champ.element.value).toBe('dg@demo.test')

    await champ.setValue('  armel.zannou@demo.test ')
    await w.findAll('button').find((b) => b.text() === 'Enregistrer')!.trigger('click')
    await flushPromises()
    expect(put).toHaveBeenCalledWith('/api/admin/users/5', { email: 'armel.zannou@demo.test' })
  })

  it('n’envoie rien pour un e-mail vidé ou inchangé', async () => {
    const w = await monterGestion()
    const champ = w.get('[data-test="champ-email"]')
    const bouton = () => w.findAll('button').find((b) => b.text() === 'Enregistrer')!
    await champ.setValue('   ')
    expect(bouton().attributes('disabled')).toBeDefined()
    await champ.setValue('dg@demo.test')
    expect(bouton().attributes('disabled')).toBeDefined()
  })
})

describe('Création d’un utilisateur — fiche agent', () => {
  it('envoie la fiche agent choisie avec le compte', async () => {
    post.mockResolvedValue({ data: {} })
    const { default: View } = await import('../views/admin/UserCreateView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()
    await w.get('[data-test="champ-fiche-agent"] [data-test="choisir-agent"]').trigger('click')
    await w.findAll('button').find((b) => b.text() === 'Créer l\'utilisateur')!.trigger('click')
    await flushPromises()

    expect(post).toHaveBeenCalledWith('/api/admin/users', expect.objectContaining({ agent_id: 7 }))
  })

  it('envoie la fonction saisie et ne propose plus d’option sans effet', async () => {
    post.mockResolvedValue({ data: {} })
    const { default: View } = await import('../views/admin/UserCreateView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()
    await w.get('input[placeholder="Intitulé du poste"]').setValue('  Contrôleur financier ')
    await w.findAll('button').find((b) => b.text() === 'Créer l\'utilisateur')!.trigger('click')
    await flushPromises()

    expect(post).toHaveBeenCalledWith('/api/admin/users', expect.objectContaining({ fonction: 'Contrôleur financier' }))
    expect(w.text()).not.toContain('Envoyer les identifiants')
    expect(w.text()).not.toContain('Enregistrer en brouillon')
    expect(w.text()).not.toContain('Direction')
  })

  it('génère un mot de passe conforme à la règle du serveur', async () => {
    const { default: View } = await import('../views/admin/UserCreateView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()
    const champ = w.get<HTMLInputElement>('input[type="password"]')
    for (let i = 0; i < 50; i++) {
      await w.findAll('button').find((b) => b.text() === 'Générer')!.trigger('click')
      const mdp = champ.element.value
      expect(mdp.length).toBeGreaterThanOrEqual(12)
      expect(mdp).toMatch(/[A-Z]/)
      expect(mdp).toMatch(/[a-z]/)
      expect(mdp).toMatch(/[0-9]/)
      expect(mdp).toMatch(/[^A-Za-z0-9]/)
    }
  })

  it('annonce les deux règles sous le champ', async () => {
    const { default: View } = await import('../views/admin/UserCreateView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()
    const aide = w.get('[data-test="aide-fiche-agent"]').text()
    expect(aide).toContain('ni contrôler, ni viser, ni valider un état ou un OM')
    // titres de section accentués
    expect(w.text()).toContain('Rôle et permissions')
    expect(w.text()).toContain('Sécurité du compte')
    expect(aide).toContain('ni générer ou confirmer un lot de paiement où elle est payée')
  })
})

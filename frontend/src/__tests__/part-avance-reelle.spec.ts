import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, ref } from 'vue'

/*
 * Part d'avance d'une mission EXISTANTE : celle de ses OM (renvoyée par l'API,
 * `part_avance`), pas le réglage courant. Ici le réglage vaut 70 % alors que la
 * mission a été retranscrite à 60 % : l'écran de l'état et le sélecteur de
 * tranche de la génération doivent afficher 60 / 40, comme le PDF de l'OM.
 * Sans part renvoyée (mission exonérée, pas encore choisie), repli sur le réglage.
 */

const parMission = vi.fn()
const previsualiser = vi.fn()

vi.mock('@/services/etats', () => ({ etatsService: { parMission: (...a: unknown[]) => parMission(...a) } }))
vi.mock('@/services/paiements', () => ({
  paiementsService: {
    previsualiser: (...a: unknown[]) => previsualiser(...a),
    lots: vi.fn().mockResolvedValue({ items: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }),
  },
}))
vi.mock('@/services/missions', () => ({ missionsService: { search: vi.fn().mockResolvedValue([]) } }))
vi.mock('@/composables/usePartAvance', () => ({ usePartAvance: () => ({ partAvance: ref(70) }) }))
vi.mock('@/composables/useApi', () => ({ useApi: () => ({}), getErrorMessage: () => 'Erreur' }))
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: vi.fn(), error: vi.fn(), warning: vi.fn(), show: vi.fn() }),
}))
vi.mock('@/composables/useAuth', () => ({
  useAuth: () => ({
    canCreerMissions: () => false, canValiderOM: () => false, canViserOM: () => false,
    canApprouverOM: () => false, canRejeterOM: () => false, canNumeroterEtat: () => false,
  }),
}))
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { missionId: '5' } }) }))

const stubs = {
  AppLayout: defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) }),
  AppCombobox: defineComponent({
    emits: ['change'],
    setup: (_, { emit }) => () => h('button', { 'data-test': 'choisir', onClick: () => emit('change', { value: 5 }) }, 'mission'),
  }),
}

function etat(partAvance: number | null) {
  return {
    id: 1, mission_id: 5, tranche: 'AVANCE', numero: null, statut: 'BROUILLON', nb_beneficiaires: 2,
    montant_total: 90000, montant_avance: 90000, montant_reliquat: 0, montant_total_lettres: '',
    part_avance: partAvance, controle: null, visa_daf: null, validation_dg: null,
    commentaire_rejet: null, prochaine_etape: 'CONTROLE', paiement_ouvert: false,
  }
}

async function monterEtat() {
  const { default: View } = await import('../views/etats/EtatDetailView.vue')
  const wrapper = mount(View, { global: { stubs } })
  await flushPromises()
  return wrapper
}

async function monterGeneration() {
  const { default: Comp } = await import('../components/paiements/PaiementGeneration.vue')
  const wrapper = mount(Comp, { global: { stubs } })
  await wrapper.get('[data-test="choisir"]').trigger('click')
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  parMission.mockReset()
  previsualiser.mockReset()
})

describe('EtatDetailView — part d’avance de la mission', () => {
  it('affiche la part des OM de la mission, pas le réglage courant', async () => {
    parMission.mockResolvedValue({ avance: etat(60), reliquat: null })
    const texte = (await monterEtat()).text()
    expect(texte).toContain('Avances (60 %)')
    expect(texte).toContain('Reliquats (40 %)')
    expect(texte).toContain('Avance (60 %)')
    expect(texte).not.toContain('70 %')
  })

  it('retombe sur le réglage courant quand l’API ne renvoie pas de part', async () => {
    parMission.mockResolvedValue({ avance: etat(null), reliquat: null })
    expect((await monterEtat()).text()).toContain('Avances (70 %)')
  })
})

describe('PaiementGeneration — part d’avance de la mission choisie', () => {
  it('libelle les tranches avec la part de la mission', async () => {
    previsualiser.mockResolvedValue({ part_avance: 60, nb_lignes: 1, total: 60000, beneficiaires: [] })
    const options = (await monterGeneration()).findAll('option').map((o) => o.text())
    expect(options).toContain('Avance (60 %)')
    expect(options).toContain('Reliquat (40 %)')
  })

  it('garde le réglage courant tant qu’aucune part n’est connue', async () => {
    previsualiser.mockResolvedValue({ part_avance: null, nb_lignes: 0, total: 0, beneficiaires: [] })
    const options = (await monterGeneration()).findAll('option').map((o) => o.text())
    expect(options).toContain('Avance (70 %)')
  })
})

describe('PaiementGeneration — opérateur désactivé dans les Paramètres', () => {
  it('affiche le bandeau et désactive la génération', async () => {
    previsualiser.mockResolvedValue({ part_avance: 70, operateur_actif: false, nb_lignes: 1, total: 60000, beneficiaires: [] })
    const wrapper = await monterGeneration()
    expect(wrapper.text()).toContain('sont désactivés dans les Paramètres')
    const bouton = wrapper.findAll('button').find((b) => b.text().includes('Générer le fichier'))
    expect(bouton?.attributes('disabled')).toBeDefined()
  })

  it('laisse générer un opérateur ouvert', async () => {
    previsualiser.mockResolvedValue({ part_avance: 70, operateur_actif: true, nb_lignes: 1, total: 60000, beneficiaires: [] })
    const wrapper = await monterGeneration()
    expect(wrapper.text()).not.toContain('sont désactivés')
    const bouton = wrapper.findAll('button').find((b) => b.text().includes('Générer le fichier'))
    expect(bouton?.attributes('disabled')).toBeUndefined()
  })
})

describe('PaiementGeneration — reliquats retenus tant que l’avance n’est pas versée', () => {
  it('signale les reliquats qui attendent la confirmation du lot d’avance', async () => {
    previsualiser.mockResolvedValue({ part_avance: 70, nb_lignes: 0, total: 0, avance_non_versee: 2, beneficiaires: [] })
    const bandeau = (await monterGeneration()).find('[data-test="avance-non-versee"]')
    expect(bandeau.exists()).toBe(true)
    expect(bandeau.text()).toContain('2 reliquat(s) retenu(s) : l’avance de l’OM n’est pas encore versée')
  })

  it('reste discret quand aucune avance ne bloque', async () => {
    previsualiser.mockResolvedValue({ part_avance: 70, nb_lignes: 1, total: 30000, avance_non_versee: 0, beneficiaires: [] })
    expect((await monterGeneration()).find('[data-test="avance-non-versee"]').exists()).toBe(false)
  })
})

describe('PaiementGeneration — payeur non bénéficiaire', () => {
  it('prévient l’agent financier bénéficiaire du lot et bloque la génération', async () => {
    previsualiser.mockResolvedValue({ part_avance: 70, operateur_actif: true, nb_lignes: 2, total: 90000, vous_beneficiaire: '0000000101', beneficiaires: [] })
    const wrapper = await monterGeneration()
    expect(wrapper.get('[data-test="vous-beneficiaire"]').text()).toContain('Vous êtes bénéficiaire de ce lot (OM 0000000101)')
    const bouton = wrapper.findAll('button').find((b) => b.text().includes('Générer le fichier'))
    expect(bouton?.attributes('disabled')).toBeDefined()
  })
})

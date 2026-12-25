import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { enableAutoUnmount, mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { CARNET, REPONSES_MISSION } from '../../e2e/donnees-mission'
import { useAuthStore } from '@/stores/auth'
import DemandeFormView from '@/views/demandes/DemandeFormView.vue'
import DemandeDetailView from '@/views/demandes/DemandeDetailView.vue'
import CarnetDetailView from '@/views/carnet/CarnetDetailView.vue'
import CircuitView from '@/views/organisation/CircuitView.vue'
import OuvertureView from '@/views/public/OuvertureView.vue'
import type { User } from '@/types'

/*
 * Écrans du parcours d'une mission : ce que chacun ENVOIE à l'API. Seul le client HTTP est
 * simulé ; le même parcours est joué contre l'API réelle par scripts/recette/pilotes.cjs.
 */
const { api, route, push } = vi.hoisted(() => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
  route: { params: {} as Record<string, string>, hash: '', name: '', fullPath: '/', query: {} },
  push: vi.fn(),
}))
vi.mock('@/services/http', async (original) => ({ ...(await original<object>()), api }))
vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRouter: () => ({ push, replace: push }), useRoute: () => route }))

const AppLayout = defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) })
const monter = async (vue: Parameters<typeof mount>[0], props = {}) => {
  const w = mount(vue, { props, global: { stubs: { AppLayout, PagePublique: AppLayout, teleport: true, RouterLink: true } } })
  await flushPromises()
  return w as VueWrapper
}
const refus = (errors: Record<string, string[]>) => Object.assign(new Error('422'), { isAxiosError: true, response: { status: 422, data: { message: 'Refus', errors } } })
const bouton = (w: VueWrapper, texte: string) => w.findAll('button').find((b) => b.text() === texte)!

enableAutoUnmount(afterEach)
beforeEach(() => {
  setActivePinia(createPinia())
  Object.assign(route, { params: {}, hash: '', name: '', fullPath: '/' })
  push.mockReset()
  for (const f of Object.values(api)) f.mockReset().mockImplementation(async (url: string) => ({ data: REPONSES_MISSION[url] ?? { data: null } }))
})

describe('nouvelle demande', () => {
  const ouvrir = async () => {
    route.name = 'demande-nouvelle'
    useAuthStore().user = { id: 1, agent: { id: 12, nom_complet: 'HOUNSOU Bienvenue', matricule: 'M12' } } as User
    const w = await monter(DemandeFormView)
    await w.get('[name=objet]').setValue('Suivi')
    await w.get('[name=destination]').setValue('Parakou')
    await w.get('[name=date_depart]').setValue('2027-02-01')
    await w.get('[name=date_retour]').setValue('2027-02-03')
    return w
  }

  it('propose le demandeur, enregistre puis envoie', async () => {
    api.post.mockImplementation(async () => ({ data: { data: { ...(REPONSES_MISSION['/api/demandes/5'] as { data: object }).data, id: 5 } } }))
    const w = await ouvrir()
    expect(w.text()).toContain('HOUNSOU Bienvenue')
    await w.get('[data-test=envoyer]').trigger('click')
    await flushPromises()

    const [creation, envoi] = api.post.mock.calls
    expect(creation![0]).toBe('/api/demandes')
    expect(creation![1]).toMatchObject({ objet: 'Suivi', date_depart: '2027-02-01', participants: [{ agent_id: 12, type_prise_en_charge: 'JOURNEE_COMPLETE', nb_jours: null, montant_transport: 0 }] })
    expect(envoi![0]).toBe('/api/demandes/5/soumettre')
    expect(push).toHaveBeenCalledWith('/demandes/5')
  })

  it('affiche le motif du refus et garde la saisie', async () => {
    api.post.mockRejectedValue(refus({ projet_id: ['Le projet est exigé par le modèle d’ordre.'] }))
    const w = await ouvrir()
    await w.get('[data-test=envoyer]').trigger('click')
    await flushPromises()
    expect(w.get('[role=alert]').text()).toContain('Le projet est exigé')
    expect((w.get('[name=objet]').element as HTMLInputElement).value).toBe('Suivi')
    expect(push).not.toHaveBeenCalled()
  })

  it('signale une personne déjà en mission aux mêmes dates', async () => {
    vi.useFakeTimers()
    try {
      const w = await ouvrir()
      await vi.advanceTimersByTimeAsync(500)
      await flushPromises()
      expect(w.text()).toContain('N° 0003/ADN/2027')
    } finally {
      vi.useRealTimers()
    }
  })
})

describe('décision', () => {
  it('exige un motif pour refuser, pas pour approuver', async () => {
    route.params = { id: '5' }
    const w = await monter(DemandeDetailView)
    await bouton(w, 'Refuser').trigger('click')
    const confirmer = () => w.get('[data-test=confirmer]')
    expect(confirmer().attributes('disabled')).toBeDefined()
    await w.get('[name=motif-decision]').setValue('Budget épuisé pour ce trimestre.')
    await confirmer().trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenLastCalledWith('/api/demandes/5/decider', { decision: 'REFUSEE', commentaire: 'Budget épuisé pour ce trimestre.' })

    await bouton(w, 'Approuver').trigger('click')
    expect(confirmer().attributes('disabled')).toBeUndefined()
    await confirmer().trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenLastCalledWith('/api/demandes/5/decider', { decision: 'APPROUVEE', commentaire: null })
  })
})

describe('carnet', () => {
  it('enregistre la saisie avant de l’envoyer, et n’affiche aucun montant', async () => {
    route.params = { id: '9' }
    api.get.mockImplementation(async (url: string) => ({ data: url === '/api/carnet/9' ? { data: CARNET } : { data: { natures: {}, ouvert: false, depenses: [], liquidation: null } } }))
    api.put.mockResolvedValue({ data: { data: CARNET } })
    api.post.mockResolvedValue({ data: { data: { ...CARNET, rapport_ouvert: false, rapport: { ...CARNET.rapport, statut: 'SOUMIS' } } } })
    const w = await monter(CarnetDetailView)
    expect(w.text()).not.toContain('FCFA')
    expect(w.text()).toContain('Joindre le compte rendu de visite.')
    await w.get('[name=resultats]').setValue('Dix forages réceptionnés, deux à reprendre.')
    await w.get('[data-test=envoyer-rapport]').trigger('click')
    await flushPromises()
    expect(api.put).toHaveBeenCalledWith('/api/carnet/9/rapport', expect.objectContaining({ resultats: 'Dix forages réceptionnés, deux à reprendre.' }))
    expect(api.post).toHaveBeenCalledWith('/api/carnet/9/rapport/soumettre')
    expect(w.find('[data-test=envoyer-rapport]').exists()).toBe(false)
  })
})

describe('circuit', () => {
  it('enregistre le brouillon modifié avant de le publier', async () => {
    const w = await monter(CircuitView)
    if (!w.find('[data-test=publier]').exists()) await bouton(w, 'Modifier').trigger('click')
    await w.get('form input').setValue('Accord du chef de service')
    // jsdom ne valide pas les formulaires : la saisie est complète.
    w.get('form').element.reportValidity = () => true
    await w.get('[data-test=publier]').trigger('click')
    await flushPromises()
    expect(api.put.mock.calls[0]).toEqual(['/api/circuit', { etapes: expect.arrayContaining([expect.objectContaining({ libelle: 'Accord du chef de service', approbateur: 'RESPONSABLE', role: null })]) }])
    expect(api.post).toHaveBeenCalledWith('/api/circuit/publier')
  })
})

describe('lien reçu par e-mail', () => {
  it('refuse un lien sans jeton sans interroger l’API', async () => {
    const w = await monter(OuvertureView, { mode: 'invitation' })
    expect(w.text()).toContain('Lien incomplet')
    expect(api.post).not.toHaveBeenCalled()
  })

  it('accepte une invitation avec un mot de passe conforme', async () => {
    route.hash = '#jeton-secret'
    api.post.mockResolvedValue({ data: { data: { organisation: 'Mairie', email: 'a@mairie.test', profil: 'Missionnaire' } } })
    const w = await monter(OuvertureView, { mode: 'invitation' })
    expect(api.post).toHaveBeenCalledWith('/api/invitation/lire', { jeton: 'jeton-secret' })
    const envoyer = () => w.get('button[type=submit]')
    await w.get('[name=nom]').setValue('Bienvenue HOUNSOU')
    for (const n of ['password', 'password_confirmation']) await w.get(`[name=${n}]`).setValue('MotDePasseLong1')
    expect(envoyer().attributes('disabled')).toBeDefined() // il manque un symbole
    for (const n of ['password', 'password_confirmation']) await w.get(`[name=${n}]`).setValue('MotDePasseLong1!')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(api.post).toHaveBeenLastCalledWith('/api/invitation/accepter', { jeton: 'jeton-secret', nom: 'Bienvenue HOUNSOU', password: 'MotDePasseLong1!', password_confirmation: 'MotDePasseLong1!' })
    expect(w.text()).toContain('Connectez-vous avec a@mairie.test')
  })
})

describe('fin de session', () => {
  it('efface les copies hors connexion de l’appareil', async () => {
    const supprimer = vi.fn().mockResolvedValue(true)
    vi.stubGlobal('caches', { delete: supprimer })
    try {
      await useAuthStore().logout()
      expect(supprimer).toHaveBeenCalledWith('carnet')
    } finally {
      vi.unstubAllGlobals()
    }
  })
})

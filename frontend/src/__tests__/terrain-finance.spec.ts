import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { enableAutoUnmount, mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { ACCUEIL, RAPPROCHEMENT, REPONSES_TERRAIN } from '../../e2e/donnees-terrain'
import { CARNET, REPONSES_MISSION } from '../../e2e/donnees-mission'
import { useAuthStore } from '@/stores/auth'
import { lirePresence } from '@/utils/reglagesPresence'
import { langue } from '@/utils/langue'
import { aujourdhui } from '@/utils/mission'
import CarnetDetailView from '@/views/carnet/CarnetDetailView.vue'
import CarnetListView from '@/views/carnet/CarnetListView.vue'
import PresencesView from '@/views/presences/PresencesView.vue'
import PresenceMissionView from '@/views/presences/PresenceMissionView.vue'
import AccueilView from '@/views/public/AccueilView.vue'
import DepensesView from '@/views/liquidations/DepensesView.vue'
import LiquidationOrdreView from '@/views/liquidations/LiquidationOrdreView.vue'
import DossierDetailView from '@/views/dossiers/DossierDetailView.vue'
import RapprochementLotView from '@/views/paiements/RapprochementLotView.vue'
import type { Dossier, User } from '@/types'
import type { Permission } from '@/utils/permissions'

/*
 * Écrans du lot 2 : ce que chacun ENVOIE à l'API, et ce qu'il refuse d'envoyer. Le même parcours,
 * jusqu'au dossier clos, est joué contre l'API réelle par scripts/recette/pilotes.cjs.
 */
const { api, route, replace } = vi.hoisted(() => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
  route: { params: {} as Record<string, string>, hash: '', name: '', fullPath: '/', query: {} as Record<string, string> },
  replace: vi.fn(),
}))
vi.mock('@/services/http', async (original) => ({ ...(await original<object>()), api }))
vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRouter: () => ({ push: replace, replace }), useRoute: () => route }))

const AppLayout = defineComponent({ setup: (_, { slots }) => () => h('div', [slots['header-actions']?.(), slots.default?.()]) })
const monter = async (vue: Parameters<typeof mount>[0], droits: Permission[] = []) => {
  const store = useAuthStore()
  store.user = { id: 1, role: 'DAF' } as User
  store.permissions = droits
  const w = mount(vue, { global: { stubs: { AppLayout, PagePublique: AppLayout, teleport: true, RouterLink: true, Transition: false } } })
  await flushPromises()
  return w as VueWrapper
}
const bouton = (w: VueWrapper, texte: string) => w.findAll('button').find((b) => b.text() === texte)!
const envoyer = async (w: VueWrapper, formulaire: string) => {
  await w.get(formulaire).trigger('submit')
  await flushPromises()
}
const reponses = (plus: Record<string, unknown>) => api.get.mockImplementation(async (url: string) => ({ data: plus[url] ?? REPONSES_MISSION[url] ?? { data: null } }))

enableAutoUnmount(afterEach)
beforeEach(() => {
  langue.value = 'fr'
  setActivePinia(createPinia())
  Object.assign(route, { params: {}, hash: '', query: {} })
  replace.mockReset()
  for (const f of Object.values(api)) f.mockReset().mockImplementation(async (url: string) => ({ data: REPONSES_MISSION[url] ?? { data: {} } }))
})

/** Clé d'idempotence : la même saisie rejouée n'est enregistrée qu'une fois. */
const CLE = expect.stringMatching(/^[0-9a-f-]{36}$/)

describe('présence depuis le carnet', () => {
  const PASSAGE = { data: { data: { resultat: 'JUSTIFICATIF_REQUIS', explication: 'Une attestation est attendue.' } } }
  const ouvrir = async () => {
    route.params = { id: '9' }
    reponses({ '/api/carnet/9': { data: { ...CARNET, passages: [] } } })
    api.post.mockResolvedValue(PASSAGE)
    return monter(CarnetDetailView)
  }
  const localiser = (f: (ok: (p: unknown) => void, non: () => void) => void) => {
    const getCurrentPosition = vi.fn(f)
    Object.defineProperty(navigator, 'geolocation', { value: { getCurrentPosition }, configurable: true })
    return getCurrentPosition
  }

  it('signale une arrivée passée sans jamais demander la position', async () => {
    const mesure = localiser(() => {})
    const w = await ouvrir()
    await w.get('[data-test=signaler-arrivee]').trigger('click')
    expect(w.find('[name=position]').exists()).toBe(false)
    await envoyer(w, 'form')
    expect(api.post).toHaveBeenCalledWith('/api/carnet/9/passages', { sens: 'ARRIVEE', etape_id: 1, date: CARNET.date_depart, cle_saisie: CLE })
    expect(mesure).not.toHaveBeenCalled()
  })

  it('ne mesure la position que cochée, et signale quand même si elle est refusée', async () => {
    const mesure = localiser((_, non) => non())
    const w = await ouvrir()
    await w.get('[data-test=signaler-arrivee]').trigger('click')
    await w.get('[name=date]').setValue(aujourdhui())
    expect((w.get('[name=position]').element as HTMLInputElement).checked).toBe(false)
    expect(w.text()).toContain('effacée après 90 jours')
    await w.get('[name=position]').setValue(true)
    await envoyer(w, 'form')
    expect(mesure).toHaveBeenCalledOnce()
    expect(api.post).toHaveBeenCalledWith('/api/carnet/9/passages', { sens: 'ARRIVEE', etape_id: 1, date: aujourdhui(), cle_saisie: CLE })
  })

  it('reprend le code scanné et retrouve la mission en cours', async () => {
    route.query = { code: 'K7QM2XPA' }
    const jour = aujourdhui()
    reponses({ '/api/carnet': { data: [{ ...CARNET, id: 9, date_depart: jour, date_retour: jour, rapport: null }] } })
    await monter(CarnetListView)
    expect(replace).toHaveBeenCalledWith({ path: '/carnet/9', query: { code: 'K7QM2XPA' } })

    const w = await ouvrir()
    expect((w.get('[name=code]').element as HTMLInputElement).value).toBe('K7QM2XPA')
  })

  it('ne propose plus de signaler une arrivée constatée, seulement le départ', async () => {
    route.params = { id: '9' }
    const w = await monter(CarnetDetailView)
    expect(w.text()).toContain('Constaté')
    expect(w.find('[data-test=signaler-arrivee]').exists()).toBe(false)
    expect(bouton(w, 'Signaler mon départ')).toBeDefined()
  })

  it('exige une pièce ou une explication pour une dépense', async () => {
    const w = await ouvrir()
    await w.get('[data-test=ajouter-depense]').trigger('click')
    const valider = () => w.get('[data-test=form-depense] button[type=submit]')
    expect(valider().attributes('disabled')).toBeDefined()
    await w.get('[name=nature]').setValue('TRANSPORT')
    await w.get('[name=montant]').setValue('12000')
    await w.get('[name=libelle]').setValue('Taxi')
    await w.get('[name=sans_piece]').setValue(true)
    await w.get('[name=sans_justificatif]').setValue('Reçu non remis')
    expect(valider().attributes('disabled')).toBeUndefined()
    await envoyer(w, '[data-test=form-depense]')
    const [url, corps] = api.post.mock.calls[0]!
    expect(url).toBe('/api/carnet/9/depenses')
    expect(Object.fromEntries(corps as FormData)).toEqual({ nature: 'TRANSPORT', montant: '12000', libelle: 'Taxi', date_depense: aujourdhui(), sans_justificatif: 'Reçu non remis' })
  })
})

describe('constater une présence', () => {
  it('écarte un passage avec un motif', async () => {
    const w = await monter(PresencesView, ['presences.valider'])
    await bouton(w, 'Écarter').trigger('click')
    await w.get('[name=motif]').setValue('Vu au bureau ce jour-là')
    await envoyer(w, '#form-motif')
    expect(api.post).toHaveBeenCalledWith('/api/presences/1/decider', { confirme: false, motif: 'Vu au bureau ce jour-là' })
  })

  it('valide sans autre preuve la personne qui n’a rien pu signaler', async () => {
    route.params = { id: '9' }
    const w = await monter(PresenceMissionView, ['presences.valider'])
    await w.findAll('[data-test=exception]')[1]!.trigger('click')
    await w.get('[name=motif]').setValue('Appel du chef d’antenne')
    await envoyer(w, '#form-motif')
    expect(api.post).toHaveBeenCalledWith('/api/presences/ordres/13/valider', { sens: 'ARRIVEE', date: '2026-12-01', etape_id: 1, motif: 'Appel du chef d’antenne' })
  })

  it('ne redemande rien pour une arrivée déjà constatée au même endroit', async () => {
    route.params = { id: '9' }
    const w = await monter(PresenceMissionView, ['presences.valider'])
    expect(w.text()).toContain('À justifier')
    expect(bouton(w, 'Constater')).toBeUndefined()
  })

  it('ne propose aucune décision à qui prend part à la mission', async () => {
    route.params = { id: '9' }
    reponses({ '/api/presences/missions/9': { data: { ...(REPONSES_TERRAIN['/api/presences/missions/9'] as { data: object }).data, concerne: true } } })
    const w = await monter(PresenceMissionView, ['presences.valider'])
    expect(w.text()).toContain('une autre personne constate')
    expect(w.find('[data-test=exception]').exists()).toBe(false)
    expect(bouton(w, 'Constater')).toBeUndefined()
  })
})

describe('page de l’hôte', () => {
  it('refuse un lien sans jeton sans interroger l’API', async () => {
    route.params = { organisation: 'adn' }
    const w = await monter(AccueilView)
    expect(w.text()).toContain('incomplet')
    expect(api.post).not.toHaveBeenCalled()
  })

  it('envoie le jeton dans le corps et l’attestation signée', async () => {
    Object.assign(route, { params: { organisation: 'adn' }, hash: '#secret' })
    const w = await monter(AccueilView)
    expect(api.post).toHaveBeenCalledWith('/api/accueil/lire', { organisation: 'adn', jeton: 'secret', langue: 'fr' }, { silencieux: true })
    await w.findAll('[name=ordres]')[0]!.setValue(true)
    await w.get('[name=fonction]').setValue('Chef d’antenne')
    await w.get('[name=certification]').setValue(true)
    api.post.mockResolvedValue({ data: { data: { ...ACCUEIL, signature: { nom: 'Chef d’antenne', fonction: 'Chef d’antenne', le: '2026-12-05T08:00:00Z', ordres: [12], arrivee: '2026-12-01', depart: '2026-12-05', observation: null } } } })
    await envoyer(w, 'form')
    expect(api.post).toHaveBeenLastCalledWith('/api/accueil/signer', {
      organisation: 'adn', jeton: 'secret', langue: 'fr', nom: 'Chef d’antenne', fonction: 'Chef d’antenne', ordres: [12], arrivee: '2026-12-01', depart: '2026-12-05', observation: null, certification: true,
    }, { silencieux: true })
    expect(w.text()).toContain('Attestation signée')
    expect(w.find('form').exists()).toBe(false)
  })
})

describe('dépenses et liquidation', () => {
  it('annonce le dépassement du budget au lieu d’une dépense retenue', async () => {
    api.post.mockResolvedValue({ data: { data: { statut: 'A_AUTORISER' } } })
    const w = await monter(DepensesView, ['liquidations.consulter', 'depenses.verifier'])
    await bouton(w, 'Retenir').trigger('click')
    await w.get('[name=montant_retenu]').setValue('30000')
    await w.get('[name=motif]').setValue('Une nuitée est déjà couverte')
    await envoyer(w, '#form-motif')
    expect(api.post).toHaveBeenCalledWith('/api/depenses/1/verifier', { accepte: true, montant_retenu: 30000, motif: 'Une nuitée est déjà couverte', hors_bailleur: null })
  })

  it('n’offre rien à décider à qui ne fait que consulter', async () => {
    const w = await monter(DepensesView, ['liquidations.consulter'])
    expect(w.text()).toContain('Plein de gasoil')
    expect(bouton(w, 'Retenir')).toBeUndefined()
  })

  it('propose les jours du rapport et prépare la liquidation', async () => {
    route.params = { id: '12' }
    const w = await monter(LiquidationOrdreView, ['liquidations.consulter', 'depenses.verifier'])
    expect(w.text()).toContain('Trop-perçu à rendre')
    expect((w.get('[name=jours_retenus]').element as HTMLInputElement).value).toBe('4')
    await w.get('[data-test=preparer]').trigger('submit')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/api/liquidations/ordres/12', { jours_retenus: 4, observation: null })
  })

  it('fige les dépenses d’une liquidation préparée et la fait valider', async () => {
    route.params = { id: '13' }
    const w = await monter(LiquidationOrdreView, ['liquidations.consulter', 'depenses.verifier', 'liquidations.valider'])
    expect(bouton(w, 'Retenir')).toBeUndefined()
    expect(bouton(w, 'Saisir une pièce remise au guichet')).toBeUndefined()
    await w.get('[data-test=valider-liquidation]').trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/api/liquidations/1/decider', { valide: true, commentaire: null })
  })
})

describe('dossier', () => {
  const DOSSIER = (REPONSES_TERRAIN['/api/dossiers/9'] as { data: Dossier }).data
  it('ne se clôt que complet, après confirmation', async () => {
    route.params = { id: '9' }
    const incomplet = await monter(DossierDetailView, ['liquidations.consulter', 'liquidations.valider'])
    expect(incomplet.text()).toContain('règlement non soldé')
    expect(incomplet.find('[data-test=clore]').exists()).toBe(false)

    reponses({ '/api/dossiers/9': { data: { ...DOSSIER, restes: [] } } })
    api.post.mockResolvedValue({ data: { data: { ...DOSSIER, restes: [], cloture: { le: '2026-12-20T08:00:00Z', par: 'Direction', intacte: true } } } })
    const w = await monter(DossierDetailView, ['liquidations.consulter', 'liquidations.valider'])
    await w.get('[data-test=clore]').trigger('click')
    expect(api.post).not.toHaveBeenCalled()
    await w.get('[data-test=confirmer-cloture]').trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/api/dossiers/9/clore')
    expect(w.text()).toContain('Clos par Direction')
  })
})

describe('rapprochement d’un relevé', () => {
  it('attend une décision sur chaque versement et un motif hors du relevé', async () => {
    route.params = { id: '4' }
    api.post.mockResolvedValue({ data: { data: { ...RAPPROCHEMENT, versements: [], inconnues: [] } } })
    const w = await monter(RapprochementLotView, ['paiements.confirmer'])
    const appliquer = () => w.get('[data-test=appliquer]')
    expect(appliquer().text()).toBe('1 ligne(s) à décider')
    expect(appliquer().attributes('disabled')).toBeDefined()
    await w.get('input[name=v22][value=ECHEC]').setValue(true)
    expect(appliquer().attributes('disabled')).toBeUndefined()
    await w.get('[name=motif]').setValue('Numéro suspendu, confirmé par l’agence')
    await appliquer().trigger('submit')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/api/paiements/lots/4/rapprocher', {
      releve_id: 6, motif: 'Numéro suspendu, confirmé par l’agence', decisions: [{ versement_id: 21, paye: true }, { versement_id: 22, paye: false }],
    })
  })
})

it('laisse la collecte de la position coupée tant qu’elle n’est pas demandée', () => {
  expect(lirePresence({ appName: 'X' }).presencePosition).toBe(false)
  expect(lirePresence({ presencePosition: true, presenceRayon: 800 })).toMatchObject({ presencePosition: true, presenceRayon: 800, presenceActive: true })
  expect(Object.keys(lirePresence({ appName: 'X' }))).not.toContain('appName')
})

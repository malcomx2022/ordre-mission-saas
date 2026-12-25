import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { enableAutoUnmount, mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { ABONNEMENTS, COMPTABILITE, CONNEXIONS, INSTRUCTION, LOT_A_TRANSMETTRE, OFFRE, REPONSES_FINANCE, SUIVI } from '../../e2e/donnees-finance'
import { useAuthStore } from '@/stores/auth'
import { alerteAbonnement } from '@/composables/useApplication'
import { aujourdhui } from '@/utils/mission'
import BandeauAbonnement from '@/components/shared/BandeauAbonnement.vue'
import TransmissionLotView from '@/views/paiements/TransmissionLotView.vue'
import TransmissionsView from '@/views/paiements/TransmissionsView.vue'
import PrestatairePaiementView from '@/views/admin/PrestatairePaiementView.vue'
import AbonnementView from '@/views/admin/AbonnementView.vue'
import ComptabiliteView from '@/views/comptabilite/ComptabiliteView.vue'
import AbonnementsView from '@/views/plateforme/AbonnementsView.vue'
import type { User } from '@/types'
import type { Permission } from '@/utils/permissions'

/*
 * Écrans du lot 3 : ce que chacun ENVOIE à l'API, et ce qu'il refuse d'envoyer. Le même parcours
 * est joué contre l'API réelle et un prestataire fictif par scripts/recette/paiements.cjs.
 */
const { api, route } = vi.hoisted(() => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
  route: { params: {} as Record<string, string>, hash: '', name: '', fullPath: '/', query: {} },
}))
vi.mock('@/services/http', async (original) => ({ ...(await original<object>()), api }))
vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRouter: () => ({ push: vi.fn(), replace: vi.fn() }), useRoute: () => route }))

const AppLayout = defineComponent({ setup: (_, { slots }) => () => h('div', [slots['header-actions']?.(), slots.default?.()]) })
const monter = async (vue: Parameters<typeof mount>[0], droits: Permission[] = []) => {
  const store = useAuthStore()
  store.user = { id: 1, role: 'AGENT_FINANCIER' } as User
  store.permissions = droits
  const w = mount(vue, { global: { stubs: { AppLayout, teleport: true, RouterLink: true, Transition: false } } })
  await flushPromises()
  return w as VueWrapper
}
const bouton = (w: VueWrapper, texte: string) => w.findAll('button').find((b) => b.text() === texte)
const cliquer = async (w: VueWrapper, texte: string) => { await bouton(w, texte)!.trigger('click'); await flushPromises() }
const envoyer = async (w: VueWrapper, formulaire: string) => { await w.get(formulaire).trigger('submit'); await flushPromises() }
const repondre = (plus: Record<string, unknown> = {}) => api.get.mockImplementation(async (url: string) => ({ data: plus[url] ?? REPONSES_FINANCE[url] ?? { data: null } }))

enableAutoUnmount(afterEach)
beforeEach(() => {
  setActivePinia(createPinia())
  route.params = {}
  alerteAbonnement.value = null
  for (const f of Object.values(api)) f.mockReset().mockResolvedValue({ data: { data: {} } })
  repondre()
})
afterEach(() => { vi.useRealTimers() })

describe('transmission d’un lot', () => {
  const ouvrir = (lot: string, droits: Permission[] = ['paiements.transmettre']) => { route.params = { id: lot }; return monter(TransmissionLotView, droits) }

  it('exige de confirmer que le fichier n’a pas été déposé, puis transmet une fois', async () => {
    const w = await ouvrir('5')
    await cliquer(w, 'Transmettre à FedaPay')
    expect(w.text()).toContain('aucun argent ne sera versé')
    expect(bouton(w, 'Transmettre')!.attributes('disabled')).toBeDefined()
    await w.get('input[name=depose]').setValue(true)
    expect(bouton(w, 'Transmettre')!.attributes('disabled')).toBeUndefined()
    api.post.mockResolvedValue({ data: { data: SUIVI } })
    await envoyer(w, '#form-transmettre')
    expect(api.post.mock.calls).toEqual([['/api/paiements/lots/5/transmettre']])
    expect(w.text()).toContain('1 payé(s) sur 2')
    expect(w.find('#form-transmettre').exists()).toBe(false)
  })

  it('un double envoi du formulaire ne part qu’une fois', async () => {
    const w = await ouvrir('5')
    await cliquer(w, 'Transmettre à FedaPay')
    api.post.mockReturnValue(new Promise(() => {}))
    void w.get('#form-transmettre').trigger('submit')
    void w.get('#form-transmettre').trigger('submit')
    await flushPromises()
    expect(api.post).toHaveBeenCalledTimes(1)
  })

  it('montre le refus du serveur sans fermer', async () => {
    const w = await ouvrir('5')
    await cliquer(w, 'Transmettre à FedaPay')
    api.post.mockRejectedValue({ isAxiosError: true, response: { status: 422, data: { message: 'x', errors: { payeur: ['Vous avez généré ce lot.'] } } } })
    await envoyer(w, '#form-transmettre')
    expect(w.get('#form-transmettre').text()).toContain('Vous avez généré ce lot.')
  })

  it('sans le droit : ni transmission, ni abandon', async () => {
    let w = await ouvrir('5', ['paiements.consulter'])
    expect(bouton(w, 'Transmettre à FedaPay')).toBeUndefined()
    w = await ouvrir('4', ['paiements.consulter'])
    expect(w.text()).toContain('Réponse attendue')
    expect(bouton(w, 'Abandonner')).toBeUndefined()
  })

  it('sans prestataire pour l’opérateur, renvoie au dépôt du fichier', async () => {
    repondre({ '/api/paiements/lots/5/instructions': { data: { ...LOT_A_TRANSMETTRE, lot: { ...LOT_A_TRANSMETTRE.lot, operateur: 'MOOV' } } } })
    const w = await ouvrir('5')
    expect(w.text()).toContain('Aucun prestataire actif pour MOOV')
  })

  it('relit l’état tant qu’un paiement attend, puis s’arrête', async () => {
    vi.useFakeTimers()
    await ouvrir('4')
    const lectures = () => api.get.mock.calls.filter(([u]) => u === '/api/paiements/lots/4/instructions').length
    expect(lectures()).toBe(1)
    repondre({ '/api/paiements/lots/4/instructions': { data: { ...SUIVI, instructions: [SUIVI.instructions[1]] } } })
    await vi.advanceTimersByTimeAsync(10_000)
    expect(lectures()).toBe(2)
    await vi.advanceTimersByTimeAsync(60_000)
    expect(lectures()).toBe(2)
    expect(api.post).not.toHaveBeenCalled()
  })

  it('prévient en environnement d’essai', async () => {
    expect((await ouvrir('4')).text()).toContain('aucun argent n’est versé, même quand')
  })
})

describe('paiements en suspens', () => {
  it('relit un état, ou abandonne avec un motif et rend la réponse du serveur', async () => {
    const w = await monter(TransmissionsView, ['paiements.transmettre'])
    expect(w.text()).toContain(INSTRUCTION.alerte)
    await cliquer(w, 'Relire l’état')
    expect(api.post).toHaveBeenLastCalledWith('/api/paiements/instructions/31/actualiser')
    await w.findAll('button').find((b) => b.text() === 'Abandonner')!.trigger('click')
    await w.get('textarea[name=motif]').setValue('  Numéro erroné  ')
    api.post.mockResolvedValue({ data: { message: 'Le paiement avait abouti.', data: {} } })
    await envoyer(w, '#form-motif')
    expect(api.post).toHaveBeenLastCalledWith('/api/paiements/instructions/31/abandonner', { motif: 'Numéro erroné' })
  })
})

describe('prestataire de paiement', () => {
  it('n’envoie jamais une clé laissée vide, qui effacerait l’ancienne', async () => {
    const w = await monter(PrestatairePaiementView)
    api.put.mockResolvedValue({ data: { data: CONNEXIONS.prestataires[0] } })
    await envoyer(w, '[data-test=FEDAPAY]')
    const [url, corps] = api.put.mock.calls[0]!
    expect(url).toBe('/api/admin/paiement/connexions/FEDAPAY')
    expect(JSON.parse(JSON.stringify(corps))).toEqual({ environnement: 'TEST', operateurs: ['MTN'], actif: true, double_controle: true })
  })

  it('envoie la clé saisie puis vide le champ', async () => {
    const w = await monter(PrestatairePaiementView)
    const cle = () => w.get<HTMLInputElement>('[data-test=FEDAPAY] input[name=cle_api]')
    await cle().setValue(' sk_sandbox_1 ')
    api.put.mockResolvedValue({ data: { data: CONNEXIONS.prestataires[0] } })
    await envoyer(w, '[data-test=FEDAPAY]')
    expect(api.put.mock.calls[0]![1].cle_api).toBe('sk_sandbox_1')
    expect(cle().element.value).toBe('')
    expect(cle().attributes('type')).toBe('password')
  })

  it('la simulation n’a ni clé ni environnement réel', async () => {
    const f = (await monter(PrestatairePaiementView)).get('[data-test=SIMULATION]')
    expect(f.find('input[name=cle_api]').exists()).toBe(false)
    expect(f.find('option[value=REEL]').exists()).toBe(false)
  })
})

describe('comptabilité', () => {
  it('n’exporte rien avant l’enregistrement des comptes', async () => {
    repondre({ '/api/comptabilite': { data: { ...COMPTABILITE, plan_enregistre: false } } })
    const w = await monter(ComptabiliteView)
    expect(bouton(w, 'Exporter')).toBeUndefined()
    await w.get('input[name=compte_mtn]').setValue('5525')
    await envoyer(w, '[data-test=plan]')
    expect(api.put).toHaveBeenCalledWith('/api/comptabilite/plan', { ...COMPTABILITE.plan, compte_mtn: '5525' })
  })

  it('exporte jusqu’à la date choisie et signale les paiements d’essai', async () => {
    const w = await monter(ComptabiliteView)
    expect(w.text()).toContain('2 paiement(s) d’essai compris')
    await w.get('input[name=jusqu_au]').setValue('2026-12-10')
    await flushPromises()
    expect(api.get).toHaveBeenLastCalledWith('/api/comptabilite', { params: { jusqu_au: '2026-12-10' } })
    await envoyer(w, 'form')
    expect(api.post).toHaveBeenCalledWith('/api/comptabilite/exports', { jusqu_au: '2026-12-10' })
  })

  it('sans écriture, l’export est désactivé', async () => {
    repondre({ '/api/comptabilite': { data: { ...COMPTABILITE, apercu: { nb_pieces: 0, total: 0, contrepassations: 0, essais: 0 } } } })
    expect(bouton(await monter(ComptabiliteView), 'Exporter')!.attributes('disabled')).toBeDefined()
  })

  it('seul le dernier export s’annule, avec un motif', async () => {
    const w = await monter(ComptabiliteView)
    expect(w.findAll('button').filter((b) => b.text() === 'Annuler')).toHaveLength(1)
    await cliquer(w, 'Annuler')
    await w.get('textarea[name=motif]').setValue('Mauvais compte')
    await envoyer(w, '#form-motif')
    expect(api.post).toHaveBeenCalledWith('/api/comptabilite/exports/7/annuler', { motif: 'Mauvais compte' })
  })
})

describe('abonnements', () => {
  it('l’organisation lit son offre, son usage et ses échéances', async () => {
    const w = await monter(AbonnementView)
    expect(w.text()).toContain('11 / 25')
    expect(w.text()).toContain('8 / sans limite')
    expect(w.text()).toContain('Paiement par un prestataire : non compris')
    expect(w.findAll('button')).toHaveLength(0)
  })

  it('sans abonnement, aucune limite n’est annoncée', async () => {
    repondre({ '/api/admin/abonnement': { data: { abonnement: null, usage: { utilisateurs: 1, missions: 0 } } } })
    expect((await monter(AbonnementView)).text()).toContain('sans limite d’offre')
  })

  it('l’exploitant crée une offre : une limite vide vaut « sans limite »', async () => {
    const w = await monter(AbonnementsView)
    await cliquer(w, 'Nouvelle offre')
    for (const [n, v] of [['nom', 'Essentielle'], ['code', 'ESSENTIELLE'], ['prix_mensuel', '500'], ['prix_annuel', '5000'], ['max_utilisateurs', '10'], ['max_missions', '']]) await w.get(`#form-offre input[name=${n}]`).setValue(v)
    await envoyer(w, '#form-offre')
    expect(api.post).toHaveBeenCalledWith('/api/plateforme/offres', { code: 'ESSENTIELLE', nom: 'Essentielle', description: null, prix_mensuel: 500, prix_annuel: 5000, max_utilisateurs: 10, max_missions: null, modules: [], actif: true })
  })

  it('abonne une organisation à une offre ouverte seulement', async () => {
    const w = await monter(AbonnementsView)
    await w.get('[data-test=organisation-2] button').trigger('click')
    expect(w.findAll('select[name=offre_id] option').map((o) => o.text())).toEqual([OFFRE.nom])
    await w.get('select[name=periodicite]').setValue('ANNUEL')
    await w.get('input[name=essai_jours]').setValue('30')
    await envoyer(w, '#form-souscrire')
    expect(api.post).toHaveBeenCalledWith('/api/plateforme/organisations/2/abonnement', { offre_id: 3, periodicite: 'ANNUEL', essai_jours: 30 })
  })

  it('règle l’échéance due, avec sa référence', async () => {
    const w = await monter(AbonnementsView)
    expect(w.get('[data-test=revenu]').text().replace(/\s/g, ' ')).toBe('1 000 FCFA')
    expect(w.findAll('button').filter((b) => b.text() === 'Enregistrer le règlement')).toHaveLength(1)
    await cliquer(w, 'Enregistrer le règlement')
    await w.get('input[name=reference]').setValue('VIR-1')
    await envoyer(w, '#form-regler')
    expect(api.post).toHaveBeenCalledWith(`/api/plateforme/echeances/${ABONNEMENTS.organisations[0]!.abonnement!.echeances[0]!.id}/regler`, { reglee_le: aujourdhui(), reference: 'VIR-1' })
  })

  it('le bandeau ne s’adresse qu’aux administrateurs', async () => {
    alerteAbonnement.value = { etat: 'ECHU', fin: '2026-12-01', limite_grace: '2026-12-16' }
    expect((await monter(BandeauAbonnement)).text()).toBe('')
    expect((await monter(BandeauAbonnement, ['utilisateurs.gerer'])).text()).toContain('Les dossiers en cours restent ouverts.')
  })
})

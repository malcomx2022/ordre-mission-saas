import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { PDFDocument } from 'pdf-lib'

import { ascii, assemblerDossier } from '../utils/dossierPreuves'
import type { PieceJointe, PortailOrdre, Preuve } from '../types'

/*
 * Preuves de mission (docs/preuves-mission.md) : le reliquat d'un OM n'est payé
 * que sur preuve acceptée. On verrouille le portail public de l'agent, la file
 * et la vérification côté comptabilité, et l'assemblage du dossier « état + preuves ».
 */

const acces = vi.fn()
const ordrePortail = vi.fn()
const deposerPortail = vi.fn()
const file = vi.fn()
const detail = vi.fn()
const accepter = vi.fn()
const refuser = vi.fn()
const fichier = vi.fn()

vi.mock('../services/preuves', () => ({
  portailService: {
    acces: (...a: unknown[]) => acces(...a),
    ordre: (...a: unknown[]) => ordrePortail(...a),
    deposer: (...a: unknown[]) => deposerPortail(...a),
  },
  preuvesService: {
    file: (...a: unknown[]) => file(...a),
    detail: (...a: unknown[]) => detail(...a),
    accepter: (...a: unknown[]) => accepter(...a),
    refuser: (...a: unknown[]) => refuser(...a),
    supprimer: vi.fn(),
    fichier: (...a: unknown[]) => fichier(...a),
  },
}))

const push = vi.fn()
vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {}, params: { id: '5', organisation: 'demo-nord' } }),
  useRouter: () => ({ push }),
}))

vi.mock('../composables/useApi', () => ({
  getErrorMessage: (e: { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }, repli = 'Erreur') =>
    Object.values(e?.response?.data?.errors ?? {})[0]?.[0] ?? e?.response?.data?.message ?? repli,
  diagnosticApiInjoignable: () => 'API injoignable',
  useApi: () => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn(), defaults: {}, interceptors: { request: { use: vi.fn() }, response: { use: vi.fn() } } }),
}))

vi.mock('../composables/useToast', () => ({
  useToast: () => ({ success: vi.fn(), error: vi.fn() }),
}))

const stubs = {
  AppLayout: defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) }),
  AppLogo: true,
  PreuveApercu: true,
  RouterLink: defineComponent({ setup: (_, { slots }) => () => h('a', slots.default?.()) }),
  AppModal: defineComponent({
    props: { show: Boolean },
    setup: (p, { slots }) => () => (p.show ? h('div', [slots.default?.(), slots.footer?.()]) : null),
  }),
}

const ORDRE: PortailOrdre = {
  symbole: 'FCFA',
  reference_om: '0000000101',
  beneficiaire: 'KPADE Elise',
  mission: { objet: 'Contrôle routier', destination: 'Grand-Popo', date_depart: '2026-11-14', date_retour: '2026-11-17' },
  nb_jours: 4,
  avance: { montant: 70000, paye: true },
  reliquat: { montant: 30000, statut: 'A_JUSTIFIER' },
  operateur: 'MTN',
  telephone_fin: '7455',
  peut_deposer: true,
  preuves: [],
}

const PREUVE: Preuve = {
  id: 5, ordre_mission_id: 9, depot: 'DEP-2026-00005', source: 'AGENT', statut: 'SOUMISE',
  nom: 'attestation.pdf', mime: 'application/pdf', taille: 2048, empreinte: 'a'.repeat(64),
  reference: 'PDM-1', date_realisation: '2026-11-16', lieu: 'Grand-Popo', motif_refus: null,
  verifiee_par_nom: null, verifiee_le: null, deposee_le: '2026-11-20T10:00:00Z', figee: false,
  ordre_mission: { id: 9, reference_om: '0000000101', statut: 'VALIDE', reliquat: 30000, beneficiaire: 'KPADE Elise', matricule: 'EMP-12345', role: 'PARTICIPANT' },
  mission: { id: 1, objet: 'Contrôle routier', destination: 'Grand-Popo', date_depart: '2026-11-14', date_retour: '2026-11-17' },
  controles: [{ cle: 'date_periode', ok: true, libelle: 'Date dans la période', detail: '16/11/2026' }],
  autres: [],
}

beforeEach(() => {
  for (const f of [acces, ordrePortail, deposerPortail, file, detail, accepter, refuser, fichier, push]) f.mockReset()
  sessionStorage.clear()
})

describe('Portail agent (/preuve)', () => {
  async function monter() {
    const { default: View } = await import('../views/preuves/PortailPreuveView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()
    return w
  }

  it('identifie l’agent par la référence de l’OM et le matricule, sans autre donnée', async () => {
    acces.mockResolvedValue({ jeton: 'J', expire_dans: 7200, ordre: ORDRE })
    const w = await monter()

    await w.find('#ref-om').setValue(' 0000000101 ')
    await w.find('#matricule').setValue('EMP-12345')
    await w.find('form').trigger('submit')
    await flushPromises()

    expect(acces).toHaveBeenCalledWith('demo-nord', '0000000101', 'EMP-12345')
    expect(w.text()).toContain('KPADE Elise')
    expect(w.text()).toContain('Preuve attendue')
    expect(w.text()).toContain('se terminant par 7455')
  })

  it('affiche le motif unique d’un échec d’identification', async () => {
    acces.mockRejectedValue({ isAxiosError: true, response: { status: 422, data: { message: 'x', errors: { matricule: ['Référence de l’ordre de mission ou matricule incorrect.'] } } } })
    const w = await monter()
    await w.find('#ref-om').setValue('X')
    await w.find('#matricule').setValue('Y')
    await w.find('form').trigger('submit')
    await flushPromises()

    expect(w.find('[role="alert"]').exists()).toBe(true)
  })

  it('n’envoie qu’avec un fichier ET la certification, puis affiche le numéro de dépôt', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue(ORDRE)
    deposerPortail.mockResolvedValue({ depot: 'DEP-2026-00012', deposee_le: '', nb_fichiers: 1, ordre: { ...ORDRE, reliquat: { montant: 30000, statut: 'EN_VERIFICATION' } } })
    const w = await monter()

    const envoyer = () => w.findAll('button').find((b) => b.text().includes('Envoyer mes preuves'))!
    expect(envoyer().attributes('disabled')).toBeDefined()

    const input = w.find('input[type="file"]')
    const pdf = new File(['%PDF-1.4'], 'attestation.pdf', { type: 'application/pdf' })
    Object.defineProperty(input.element, 'files', { value: [pdf] })
    await input.trigger('change')
    expect(envoyer().attributes('disabled')).toBeDefined() // certification non cochée

    await w.find('input[type="checkbox"]').setValue(true)
    await envoyer().trigger('click')
    await flushPromises()

    expect(deposerPortail).toHaveBeenCalledWith('J', [pdf], expect.any(Object))
    expect(w.text()).toContain('DEP-2026-00012')
    expect(w.text()).toContain('En vérification')
  })

  it('affiche en tête le motif du DERNIER refus tant que le reliquat attend une preuve', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    const refus = (depot: string, motif: string, le: string) => ({ depot, nom: 'a.png', statut: 'REFUSEE' as const, motif_refus: motif, deposee_le: le })
    ordrePortail.mockResolvedValue({
      ...ORDRE,
      preuves: [refus('DEP-2026-00003', 'Photo illisible, merci de rescanner.', '2026-11-20T10:00:00Z'), refus('DEP-2026-00007', 'Attestation au nom d’un autre agent.', '2026-11-25T10:00:00Z')],
    })
    const w = await monter()

    const bandeau = w.find('[data-test="refus-motif"]')
    expect(bandeau.exists()).toBe(true)
    expect(bandeau.text()).toContain('DEP-2026-00007')
    expect(bandeau.text()).toContain('Attestation au nom d’un autre agent.')
    expect(bandeau.text()).not.toContain('Photo illisible')
  })

  it('masque le bandeau de refus dès qu’une nouvelle preuve est en vérification', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({
      ...ORDRE,
      reliquat: { montant: 30000, statut: 'EN_VERIFICATION' },
      preuves: [
        { depot: 'DEP-2026-00007', nom: 'a.png', statut: 'REFUSEE', motif_refus: 'Attestation au nom d’un autre agent.', deposee_le: '2026-11-25T10:00:00Z' },
        { depot: 'DEP-2026-00008', nom: 'b.pdf', statut: 'SOUMISE', motif_refus: null, deposee_le: '2026-11-26T10:00:00Z' },
      ],
    })
    const w = await monter()

    expect(w.find('[data-test="refus-motif"]').exists()).toBe(false)
  })

  it('replie le dépôt quand le reliquat est justifié et annonce la signature de l’état des reliquats', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({
      ...ORDRE,
      reliquat: { montant: 30000, statut: 'JUSTIFIE' },
      preuves: [{ depot: 'DEP-2026-00008', nom: 'b.pdf', statut: 'ACCEPTEE', motif_refus: null, deposee_le: '2026-11-26T10:00:00Z' }],
    })
    const w = await monter()

    expect(w.text()).toContain('une fois l’état des reliquats de la mission signé')
    expect(w.text()).not.toContain('prochain lot')
    expect(w.find('[data-test="formulaire-depot"]').exists()).toBe(false)

    await w.findAll('button').find((b) => b.text() === 'Ajouter une pièce')!.trigger('click')
    expect(w.find('[data-test="formulaire-depot"]').exists()).toBe(true)
    expect(w.find('[data-test="ajout-replie"]').exists()).toBe(false)

    await w.findAll('button').find((b) => b.text() === 'Annuler')!.trigger('click')
    expect(w.find('[data-test="formulaire-depot"]').exists()).toBe(false)
  })

  it('montre l’étape exacte de l’état des reliquats sur le parcours du reliquat', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({ ...ORDRE, reliquat: { montant: 30000, statut: 'JUSTIFIE', etape: 'VISE_DAF' } })
    const w = await monter()

    expect(w.text()).toContain('visé par le DAF ; il attend la validation du DG')
    const etapes = w.findAll('[data-test="parcours-reliquat"] li')
    expect(etapes.map((e) => e.attributes('data-etat'))).toEqual(['fait', 'fait', 'fait', 'encours', 'avenir', 'avenir'])
    expect(etapes[3]!.text()).toContain('Validation du DG — en cours')
    expect(etapes[3]!.attributes('aria-current')).toBe('step')
    expect(w.find('[data-test="hors-etat"]').exists()).toBe(false)
  })

  it('prévient l’agent dont la preuve est arrivée après l’établissement de l’état', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({ ...ORDRE, reliquat: { montant: 30000, statut: 'JUSTIFIE', etape: 'HORS_ETAT' } })
    const w = await monter()

    expect(w.text()).toContain('votre reliquat n’y figure pas')
    expect(w.find('[data-test="hors-etat"]').exists()).toBe(true)
    expect(w.find('[data-test="parcours-reliquat"]').exists()).toBe(false)
  })

  it('annonce que le reliquat attend le versement de l’avance', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({ ...ORDRE, reliquat: { montant: 30000, statut: 'JUSTIFIE', etape: 'AVANCE_A_VERSER' } })
    const w = await monter()

    expect(w.text()).toContain('Il sera mis en paiement après le versement de votre avance.')
    const etats = w.findAll('[data-test="parcours-reliquat"] li').map((e) => e.attributes('data-etat'))
    expect(etats).toEqual(['fait', 'fait', 'fait', 'fait', 'encours', 'avenir'])
  })

  it('garde le parcours, toutes étapes franchies, une fois le reliquat versé', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({ ...ORDRE, reliquat: { montant: 30000, statut: 'PAYE', etape: null } })
    const w = await monter()

    expect(w.text()).toContain('Le reliquat a été versé')
    const etapes = w.findAll('[data-test="parcours-reliquat"] li')
    expect(etapes.map((e) => e.attributes('data-etat'))).toEqual(Array(6).fill('fait'))
    expect(w.find('[aria-current="step"]').exists()).toBe(false)
  })

  it('ne montre aucun parcours tant que le reliquat n’est pas justifié', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue({ ...ORDRE, reliquat: { montant: 30000, statut: 'A_JUSTIFIER', etape: null } })
    const w = await monter()

    expect(w.find('[data-test="parcours-reliquat"]').exists()).toBe(false)
  })

  it('montre le formulaire de dépôt d’emblée tant que le reliquat attend une preuve', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue(ORDRE)
    const w = await monter()

    expect(w.find('[data-test="formulaire-depot"]').exists()).toBe(true)
    expect(w.find('[data-test="ajout-replie"]').exists()).toBe(false)
  })

  it('refuse un fichier qui n’est ni PDF ni image avant tout envoi', async () => {
    sessionStorage.setItem('portail_preuve', JSON.stringify({ jeton: 'J', exp: Date.now() + 60_000 }))
    ordrePortail.mockResolvedValue(ORDRE)
    const w = await monter()

    const input = w.find('input[type="file"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'note.docx', { type: 'application/msword' })] })
    await input.trigger('change')

    expect(w.text()).toContain('seuls les fichiers PDF, JPG et PNG sont acceptés')
  })
})

describe('Comptabilité', () => {
  it('ouvre la file sur les preuves à vérifier, avec les compteurs', async () => {
    file.mockResolvedValue({
      page: { items: [{ ...PREUVE }], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } },
      compteurs: { soumises: 1, acceptees: 4, refusees: 0, om_sans_preuve: 3 },
    })
    const { default: View } = await import('../views/preuves/PreuveListView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()

    expect(file).toHaveBeenCalledWith(expect.objectContaining({ statut: 'SOUMISE' }))
    expect(w.text()).toContain('DEP-2026-00005')
    expect(w.text()).toContain('EMP-12345')
  })

  it('affiche le motif d’une preuve refusée directement dans la liste', async () => {
    file.mockResolvedValue({
      page: {
        items: [
          { ...PREUVE, id: 7, statut: 'REFUSEE', motif_refus: 'Attestation au nom d’un autre agent.' },
          { ...PREUVE, id: 8, statut: 'ACCEPTEE', motif_refus: null },
        ],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 2 },
      },
      compteurs: { soumises: 0, acceptees: 1, refusees: 1, om_sans_preuve: 1 },
    })
    const { default: View } = await import('../views/preuves/PreuveListView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()

    const motifs = w.findAll('[data-test="motif-refus"]')
    expect(motifs).toHaveLength(1)
    expect(motifs[0]!.text()).toContain('Attestation au nom d’un autre agent.')
  })

  it('accepte avec les informations corrigées, puis passe à la preuve suivante', async () => {
    detail.mockResolvedValue(PREUVE)
    accepter.mockResolvedValue({ ...PREUVE, statut: 'ACCEPTEE' })
    file.mockResolvedValue({ page: { items: [{ ...PREUVE, id: 6 }], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } }, compteurs: {} })
    const { default: View } = await import('../views/preuves/PreuveVerificationView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()

    await w.find('#v-ref').setValue('PDM-2026-9')
    await w.findAll('button').find((b) => b.text() === 'Accepter')!.trigger('click')
    await flushPromises()

    expect(accepter).toHaveBeenCalledWith(5, { reference: 'PDM-2026-9', date_realisation: '2026-11-16', lieu: 'Grand-Popo' })
    expect(push).toHaveBeenCalledWith('/preuves/6')
  })

  it('exige un motif d’au moins 10 caractères pour refuser', async () => {
    detail.mockResolvedValue(PREUVE)
    const { default: View } = await import('../views/preuves/PreuveVerificationView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()

    await w.findAll('button').find((b) => b.text() === 'Refuser')!.trigger('click')
    await w.find('#motif-refus').setValue('court')
    const refus = w.findAll('button').filter((b) => b.text() === 'Refuser')
    const confirmer = refus[refus.length - 1]!
    expect(confirmer.attributes('disabled')).toBeDefined()
    expect(refuser).not.toHaveBeenCalled()
  })

  it('signale en tête une preuve refusée et demande confirmation avant de l’accepter', async () => {
    detail.mockResolvedValue({
      ...PREUVE, statut: 'REFUSEE', motif_refus: 'Attestation d’une autre mission.',
      verifiee_par_nom: 'Agent Financier', verifiee_le: '2026-12-02T09:00:00Z',
    })
    accepter.mockResolvedValue({ ...PREUVE, statut: 'ACCEPTEE' })
    file.mockResolvedValue({ page: { items: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }, compteurs: {} })
    const { default: View } = await import('../views/preuves/PreuveVerificationView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()

    const bandeau = w.find('[data-test="preuve-refusee"]')
    expect(bandeau.exists()).toBe(true)
    expect(bandeau.text()).toContain('Agent Financier')
    expect(bandeau.text()).toContain('Attestation d’une autre mission.')

    await w.findAll('button').find((b) => b.text() === 'Accepter')!.trigger('click')
    await flushPromises()
    expect(accepter).not.toHaveBeenCalled()
    expect(w.find('[data-test="confirmation-acceptation"]').exists()).toBe(true)

    await w.findAll('button').find((b) => b.text() === 'Accepter quand même')!.trigger('click')
    await flushPromises()
    expect(accepter).toHaveBeenCalledTimes(1)
    expect(push).toHaveBeenCalledWith('/preuves')
  })

  it('n’affiche pas le bandeau de refus sur une preuve à vérifier', async () => {
    detail.mockResolvedValue(PREUVE)
    const { default: View } = await import('../views/preuves/PreuveVerificationView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()
    expect(w.find('[data-test="preuve-refusee"]').exists()).toBe(false)
  })

  it('ne propose aucune décision sur une preuve figée par un état signé', async () => {
    detail.mockResolvedValue({ ...PREUVE, statut: 'ACCEPTEE', figee: true })
    const { default: View } = await import('../views/preuves/PreuveVerificationView.vue')
    const w = mount(View, { global: { stubs } })
    await flushPromises()

    expect(w.findAll('button').some((b) => ['Refuser', 'Supprimer'].includes(b.text()))).toBe(false)
    expect(w.text()).toContain('ne peut plus être refusée ni supprimée')
  })
})

describe('Dossier imprimable « état + preuves »', () => {
  async function pdf(pages: number): Promise<ArrayBuffer> {
    const doc = await PDFDocument.create()
    for (let i = 0; i < pages; i++) doc.addPage()
    const octets = await doc.save()
    return octets.buffer.slice(octets.byteOffset, octets.byteOffset + octets.byteLength) as ArrayBuffer
  }

  const piece = (annexe: string, mime: string): PieceJointe => ({
    annexe, preuve_id: 1, mime, numero: '0000000101', beneficiaire: 'KPADE Élise', reference: 'PDM-1', date: '16/11/2026', nom: 'f', empreinte: '',
  })

  it('met l’état en tête puis chaque pièce dans l’ordre du bordereau', async () => {
    const octets = await assemblerDossier(await pdf(2), [
      { piece: piece('A-1', 'application/pdf'), contenu: await pdf(3) },
      { piece: piece('A-2', 'application/pdf'), contenu: await pdf(1) },
    ])
    expect((await PDFDocument.load(octets)).getPageCount()).toBe(6)
  })

  it('remplace une pièce illisible par une page qui le signale', async () => {
    const illisible = new TextEncoder().encode('pas un pdf').buffer as ArrayBuffer
    const octets = await assemblerDossier(await pdf(1), [{ piece: piece('A-1', 'application/pdf'), contenu: illisible }])
    expect((await PDFDocument.load(octets)).getPageCount()).toBe(2)
  })

  it('écrit le bandeau en ASCII (police standard)', () => {
    expect(ascii('Annexe A-1 — KPADE Élise')).toBe('Annexe A-1 - KPADE Elise')
  })
})

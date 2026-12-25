import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Saisie } from '@/utils/coffre'
import type { User } from '@/types'

/* File des saisies sans réseau : rien n'est perdu, rien n'est doublé, rien ne passe d'un compte à l'autre. */
const { api, stock } = vi.hoisted(() => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn() },
  stock: new Map<string, unknown>(),
}))
vi.mock('@/services/http', async (original) => ({ ...(await original<object>()), api }))
vi.mock('@/utils/coffre', () => ({ coffre: {
  tout: async () => [...stock.values()],
  mettre: async (s: { cle: string }) => { stock.set(s.cle, structuredClone(s)) },
  oter: async (cle: string) => { stock.delete(cle) },
} }))
import { enLigne } from '@/composables/useConnexion'
import { abandonner, brouillons, deposer, garderLaMienne, nombreEnAttente, reprendreSaisies, toutAbandonner, transmettre, useSaisies } from '@/composables/useSaisies'

const AGENT = { id: 7, agent_id: 3 } as User
const refus = (status: number, message = '') => Object.assign(new Error(message), { isAxiosError: true, response: { status, data: { message } } })
const PASSAGE = { type: 'passage' as const, mission: 9, titre: 'Suivi', donnees: { sens: 'ARRIVEE' as const, etape_id: 1, date: '2026-12-01' } }
const RAPPORT = { type: 'rapport' as const, mission: 9, titre: 'Suivi', donnees: { depart_reel: null, retour_reel: null, activites: 'Visite', resultats: null, difficultes: null, recommandations: null, version: 2 } }
const premiere = () => useSaisies().saisies.value[0] as Saisie

beforeEach(async () => {
  stock.clear()
  for (const f of Object.values(api)) f.mockReset().mockResolvedValue({ data: { data: {} } })
  enLigne.value = false
  await reprendreSaisies(AGENT)
})
afterEach(() => reprendreSaisies(null))

describe('saisies hors connexion', () => {
  it('garde un passage sans réseau, puis l’envoie une fois avec son heure déclarée et sa clé', async () => {
    await deposer(PASSAGE)
    const { cle, saisi_le } = premiere()
    await transmettre()
    expect(api.post).not.toHaveBeenCalled()

    enLigne.value = true
    await vi.waitFor(() => expect(nombreEnAttente()).toBe(0))
    expect(api.post).toHaveBeenCalledExactlyOnceWith('/api/carnet/9/passages', { ...PASSAGE.donnees, cle_saisie: cle, hors_connexion: true, saisi_le }, { silencieux: true })
    expect(stock.size).toBe(0)
  })

  it.each([undefined, 401, 429, 503])('garde la saisie intacte sur une absence de réponse ou un incident (%s)', async (code) => {
    await deposer(PASSAGE)
    const { cle } = premiere()
    api.post.mockRejectedValue(code ? refus(code) : Object.assign(new Error(), { isAxiosError: true }))
    enLigne.value = true
    await vi.waitFor(() => expect(api.post).toHaveBeenCalled())
    await vi.waitFor(() => expect(useSaisies().envoi.value).toBe(false))
    expect(premiere()).toMatchObject({ cle, type: 'passage' })
    expect(premiere().refus).toBeUndefined()
  })

  it('réessaie seule après un incident passager, avec la même clé', async () => {
    await deposer(PASSAGE)
    const { cle } = premiere()
    vi.useFakeTimers()
    try {
      api.post.mockRejectedValueOnce(refus(429))
      enLigne.value = true
      await vi.advanceTimersByTimeAsync(10)
      expect(nombreEnAttente()).toBe(1)
      await vi.advanceTimersByTimeAsync(60_000)
      expect(nombreEnAttente()).toBe(0)
      expect(api.post.mock.calls.map((x) => x[1].cle_saisie)).toEqual([cle, cle])
    } finally { vi.useRealTimers() }
  })

  it('range un refus sur la saisie concernée sans bloquer les suivantes', async () => {
    await deposer(PASSAGE)
    await deposer(RAPPORT)
    api.post.mockRejectedValue(refus(422, 'Le dossier de cette mission est clos.'))
    enLigne.value = true
    await vi.waitFor(() => expect(nombreEnAttente()).toBe(1))
    expect(premiere()).toMatchObject({ type: 'passage', refus: 'Le dossier de cette mission est clos.' })
  })

  it('n’écrase pas un rapport modifié entre-temps : la personne tranche, sur la version à jour', async () => {
    await deposer(RAPPORT)
    const avant = premiere().cle
    api.put.mockRejectedValueOnce(refus(409))
    enLigne.value = true
    await vi.waitFor(() => expect(premiere()?.conflit).toBe(true))
    await transmettre()
    expect(api.put).toHaveBeenCalledOnce()

    api.get.mockResolvedValue({ data: { data: { rapport: { version: 5 } } } })
    await garderLaMienne(premiere())
    expect(api.put).toHaveBeenLastCalledWith('/api/carnet/9/rapport', expect.objectContaining({ version: 5, activites: 'Visite' }), { silencieux: true })
    expect(api.put.mock.lastCall![1].cle_saisie).not.toBe(avant)
    expect(nombreEnAttente()).toBe(0)
  })

  it('ne garde qu’un rapport par mission, le dernier écrit', async () => {
    await deposer(RAPPORT)
    await deposer({ ...RAPPORT, donnees: { ...RAPPORT.donnees, activites: 'Visite et réunion' } })
    expect(nombreEnAttente()).toBe(1)
    expect(stock.size).toBe(1)
    expect(premiere().donnees).toMatchObject({ activites: 'Visite et réunion' })
  })

  it('crée un brouillon de demande sans montant, la personne en mission', async () => {
    await deposer({ type: 'demande', mission: null, titre: 'Forages', donnees: { objet: 'Forages', contexte: null, destination: 'Kandi', date_depart: '2027-01-05', date_retour: '2027-01-08', moyen_transport: null } })
    api.post.mockResolvedValue({ data: { data: { id: 31 } } })
    enLigne.value = true
    await vi.waitFor(() => expect(nombreEnAttente()).toBe(0))
    const [url, corps] = api.post.mock.lastCall!
    expect(url).toBe('/api/demandes')
    expect(corps).toMatchObject({ objet: 'Forages', zone_code: 'INTERIEUR', participants: [{ agent_id: 3, montant_transport: 0 }], etapes: [] })
    expect(brouillons.value).toEqual([{ id: 31, objet: 'Forages' }])
  })

  it('ne montre rien à un autre compte, et rend tout au premier à son retour', async () => {
    await deposer(PASSAGE)
    await reprendreSaisies({ id: 8 } as User)
    expect(nombreEnAttente()).toBe(0)
    await toutAbandonner()
    await reprendreSaisies(AGENT)
    expect(nombreEnAttente()).toBe(1)
    await abandonner(premiere().cle)
    expect(stock.size).toBe(0)
  })

  it('efface au bout de trente jours une saisie que le serveur refuserait', async () => {
    await deposer(PASSAGE)
    const s = premiere()
    stock.set(s.cle, { ...s, saisi_le: new Date(Date.now() - 31 * 86400000).toISOString() })
    await reprendreSaisies(AGENT)
    expect(nombreEnAttente()).toBe(0)
    expect(stock.size).toBe(0)
  })
})

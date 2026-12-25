import { describe, it, expect, vi, beforeEach } from 'vitest'

/*
 * Nom de l'application (Paramètres › Général) : titre de l'onglet du navigateur,
 * lu par la route publique parametres/application. Un échec garde le titre.
 */

const get = vi.fn()
vi.mock('@/services/http', () => ({ api: { get: (...a: unknown[]) => get(...a) } }))

beforeEach(() => {
  get.mockReset()
  document.title = 'Ordres de mission'
})

describe('chargerApplication', () => {
  it('donne au titre de l’onglet le nom réglé', async () => {
    get.mockResolvedValue({ data: { data: { nom: 'Ordres de mission', operateurs: { MTN: true, MOOV: true } } } })
    const { chargerApplication } = await import('@/composables/useApplication')
    await chargerApplication()
    expect(get).toHaveBeenCalledWith('/api/admin/parametres/application')
    expect(document.title).toBe('Ordres de mission')
  })

  it('suit l’ouverture de la validation OM par OM annoncée par le serveur', async () => {
    get.mockResolvedValue({ data: { data: { nom: 'Ordres de mission', validation_par_om: false } } })
    const { chargerApplication, validationParOm } = await import('@/composables/useApplication')
    await chargerApplication()
    expect(validationParOm.value).toBe(false)
    validationParOm.value = true
  })

  it('garde le titre en cas d’échec', async () => {
    get.mockRejectedValue(new Error('401'))
    const { chargerApplication } = await import('@/composables/useApplication')
    await chargerApplication()
    expect(document.title).toBe('Ordres de mission')
  })
})

import { afterEach, describe, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { BENIN } from '../../e2e/donnees-pays'
import { operateurPour, operateurs, pays, telephoneValide } from '@/composables/usePays'
import { convertir } from '@/utils/devise'
import { montantFr } from '@/utils/mission'
import { langue, t, traduit } from '@/utils/langue'

afterEach(() => { langue.value = 'fr' })

describe('profil de pays', () => {
  it('suit les numéros, les opérateurs et la devise du pays de l’organisation', () => {
    expect([operateurPour('0197000001'), operateurPour('0160000001'), telephoneValide('97000001')]).toEqual(['MTN', 'MOOV', false])
    pays.value = { ...BENIN, code: 'GN', devise: 'GNF', symbole: 'GNF', telephone: { ...BENIN.telephone, motif: '^6\\d{8}$' }, operateurs: [{ code: 'ORANGE', libelle: 'Orange', prefixes: [], extension: 'xlsx', actif: true }] }
    expect(telephoneValide('620000001')).toBe(true)
    // Aucune tranche connue : la personne choisit, rien n'est deviné.
    expect(operateurPour('620000001')).toBeNull()
    expect(operateurs.value.map((o) => o.libelle)).toEqual(['Orange'])
    expect(montantFr(1000)).toContain('GNF')
  })
  it('convertit au plus proche, comme le serveur', () => {
    expect(convertir(100, '655.957')).toBe(65596)
    expect(convertir(10.5, '605.25')).toBe(6355)
  })
})

describe('pages publiques en trois langues', () => {
  it('a une traduction pour chaque texte affiché, dans les deux langues', () => {
    const vues = ['public/VerificationView.vue', 'public/AccueilView.vue'].map((f) => readFileSync(`src/views/${f}`, 'utf8')).join('\n')
    const cites = [...vues.matchAll(/\bt\([^'()]*'([^']+)'/g)].map((m) => m[1]!)
    expect(cites.length).toBeGreaterThan(25)
    expect(cites.filter((c) => !traduit(c))).toEqual([])
    const etats = [...vues.matchAll(/(?:titre|texte): '([^']+)'/g)].map((m) => m[1]!)
    expect(etats.length).toBeGreaterThanOrEqual(8)
    expect(etats.filter((c) => !traduit(c))).toEqual([])
  })
  it('place les valeurs dans la phrase traduite', () => {
    langue.value = 'en'
    expect(t('du {du} au {au}', { du: '01/12', au: '05/12' })).toBe('01/12 to 05/12')
    langue.value = 'pt'
    expect(t('Référence')).toBe('Referência')
  })
})

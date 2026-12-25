import { describe, it, expect, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { h } from 'vue'
import AppModal from '../components/shared/AppModal.vue'
import AppPagination from '../components/shared/AppPagination.vue'
import WizardStepper from '../components/missions/WizardStepper.vue'

/*
 * Composants partagés responsive (lot 2, docs/responsive-etat-des-lieux.md).
 */

afterEach(() => {
  document.body.innerHTML = ''
})

describe('AppModal', () => {
  const monter = (show = true) => mount(AppModal, {
    props: { show, title: 'Rejeter l’état' },
    slots: {
      default: () => h('p', 'Motif du rejet'),
      footer: () => [h('button', 'Annuler'), h('button', 'Rejeter')],
    },
    attachTo: document.body,
  })

  it('est une fenêtre de dialogue nommée par son titre', () => {
    const w = monter()
    const dialogue = document.querySelector('[role="dialog"]')!
    expect(dialogue.getAttribute('aria-modal')).toBe('true')
    const titre = document.getElementById(dialogue.getAttribute('aria-labelledby')!)
    expect(titre?.textContent).toBe('Rejeter l’état')
    w.unmount()
  })

  it('borne sa hauteur : le corps défile, en-tête et pied restent visibles', () => {
    const w = monter()
    const dialogue = document.querySelector('[role="dialog"]')!
    expect(dialogue.classList).toContain('panneau')
    expect(dialogue.classList).toContain('flex-col')
    const [entete, corps, pied] = Array.from(dialogue.children)
    expect(entete!.classList).toContain('shrink-0')
    expect(corps!.classList).toContain('overflow-y-auto')
    expect(pied!.classList).toContain('shrink-0')
    // Boutons du pied : passent à la ligne plutôt que de déborder.
    expect(pied!.classList).toContain('flex-wrap')
    w.unmount()
  })

  it('se ferme à Échap tant qu’elle est ouverte, plus ensuite', async () => {
    const w = monter()
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(w.emitted('close')).toHaveLength(1)

    await w.setProps({ show: false })
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(w.emitted('close')).toHaveLength(1)
    w.unmount()
  })
})

describe('AppPagination', () => {
  it('affiche « page / total » en mobile et les numéros dès sm', () => {
    const w = mount(AppPagination, { props: { currentPage: 3, lastPage: 7, total: 140 } })
    expect(w.get('[data-test="page-courante"]').text()).toBe('3 / 7')
    expect(w.get('[data-test="page-courante"]').classes()).toContain('sm:hidden')

    const numeros = w.findAll('button').filter((b) => /^\d+$/.test(b.text()))
    expect(numeros.map((b) => b.text())).toEqual(['1', '2', '3', '4', '5'])
    for (const b of numeros) expect(b.classes()).toContain('hidden')
    expect(numeros.find((b) => b.text() === '3')!.attributes('aria-current')).toBe('page')
  })

  it('émet la page demandée par Préc. / Suiv.', async () => {
    const w = mount(AppPagination, { props: { currentPage: 3, lastPage: 7, total: 140 } })
    const [prec, , , , , , suiv] = w.findAll('button')
    await prec!.trigger('click')
    await suiv!.trigger('click')
    expect(w.emitted('page-change')).toEqual([[2], [4]])
  })
})

describe('WizardStepper', () => {
  const steps = [
    { label: 'Mission', subLabel: 'Objet, dates' },
    { label: 'Bénéficiaires', subLabel: 'Participants, CAV' },
    { label: 'Récapitulatif', subLabel: 'Vérification' },
  ]

  it('rappelle l’étape courante sous md, où les libellés sont masqués', () => {
    const w = mount(WizardStepper, { props: { currentStep: 2, steps } })
    const rappel = w.get('[data-test="etape-courante"]')
    expect(rappel.classes()).toContain('md:hidden')
    expect(rappel.text()).toBe('Étape 2 / 3 — Bénéficiaires')
  })

  it('marque les étapes passées « Terminé »', () => {
    const w = mount(WizardStepper, { props: { currentStep: 3, steps } })
    expect(w.text()).toContain('Terminé')
  })
})

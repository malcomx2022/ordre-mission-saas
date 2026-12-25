import { APPLICATION } from './donnees-pays'
import { test, expect, type Browser, type Page } from '@playwright/test'
import { ETATS_MISSION_SIGNEE, HISTORIQUE_ORDRE_AMENDE, ORDRE_AMENDE, PREUVES_ORDRE_AMENDE } from './donnees-detail'
import { REPONSES_MISSION } from './donnees-mission'

/*
 * Garde-fou responsive (lot 0, docs/responsive-etat-des-lieux.md).
 *
 * 1. Aucun écran ne doit élargir la page au-delà de l'écran (défilement horizontal
 *    de toute la page) à 360, 768 et 1280 px. Seuls les tableaux défilent, dans leur cadre.
 * 2. Le gabarit : sous 1024 px, menu en tiroir ouvert par le bouton menu ; au-delà,
 *    menu fixe et contenu décalé de sa largeur.
 *
 * API mockée au niveau réseau (comme parcours-critique.spec.ts) : listes vides, sauf pour les
 * écrans détail de DETAILS, servis avec des réponses relevées sur l'API réelle (donnees-detail.ts).
 * Un contenu coupé par une carte (`overflow-hidden`) compte comme un débordement : il ne se voit plus.
 */

const PERMISSIONS = [
  'dashboard.consulter', 'personnel.consulter', 'personnel.gerer',
  'om.consulter', 'om.retranscrire', 'om.valider', 'om.numeroter', 'om.viser', 'om.approuver', 'om.rejeter',
  'paiements.consulter', 'paiements.generer', 'paiements.confirmer', 'paiements.preuves',
  'baremes.consulter', 'baremes.modifier', 'rapports.consulter', 'audit.consulter',
  'utilisateurs.gerer', 'superadmins.gerer', 'parametres.gerer', 'roles.gerer',
  'demandes.creer', 'demandes.consulter', 'demandes.approuver', 'carnet.consulter', 'comptes_rendus.valider',
  'referentiels.gerer', 'circuits.gerer', 'modeles.gerer',
  'presences.valider', 'liquidations.consulter', 'depenses.verifier', 'liquidations.valider',
  'paiements.transmettre', 'comptabilite.exporter',
]
const USER = { id: 1, name: 'Admin SUPER', email: 'superadmin@demo.test', role: 'SUPER_ADMIN', must_change_password: false }

/** Écrans de l'exploitant de la plateforme (compte hors organisation). */
const PLATEFORME = ['/plateforme/organisations', '/plateforme/sauvegardes', '/plateforme/journal', '/plateforme/abonnements', '/plateforme/pays']
const EXPLOITANT = { ...USER, name: 'Exploitant', role: 'EXPLOITANT' }
const ORGANISATIONS = [
  { id: 1, code: 'agence-de-demonstration-nord', nom: 'Agence de Démonstration du Nord', sigle: 'ADN', actif: true, suspendue_le: null, created_at: '2026-12-01T08:00:00Z', nb_comptes: 11 },
  { id: 2, code: 'office-sud', nom: 'Office du Sud', sigle: null, actif: false, suspendue_le: '2026-12-20T08:00:00Z', created_at: '2026-12-02T08:00:00Z', nb_comptes: 3 },
]

/** Écrans publics : pas de session. */
const PUBLICS = ['/login', '/mot-de-passe-oublie', '/preuve', '/inscription', '/inscription/confirmer#jeton', '/invitation#jeton', '/verifier/adn/abc', '/accueil/adn#jeton']

/** Écrans du menu (et leurs sous-écrans) + quelques écrans hors menu. */
const CONNECTES = [
  '/', '/agents', '/agents/nouveau', '/agents/import', '/mon-profil',
  '/ordres', '/ordres/nouveau', '/missions', '/etats',
  '/paiements', '/paiements/generer', '/paiements/statuts', '/paiements/reconciliation',
  '/paiements/historique', '/paiements/regularisations', '/preuves',
  '/taux', '/taux/configurer',
  '/rapports', '/rapports/mensuel', '/rapports/agents', '/rapports/trop-percus', '/rapports/export',
  '/audit',
  '/admin/utilisateurs', '/admin/utilisateurs/nouveau', '/admin/roles', '/admin/signatures',
  '/admin/parametres', '/admin/email',
  '/admin/invitations', '/admin/referentiels', '/admin/circuit', '/admin/modeles-ordre',
  '/carnet', '/demandes', '/demandes/toutes', '/demandes/a-approuver', '/demandes/nouvelle', '/delegations', '/comptes-rendus',
  '/presences', '/presences/codes', '/depenses', '/liquidations', '/dossiers',
  '/paiements/transmissions', '/comptabilite', '/admin/prestataire-paiement', '/admin/abonnement',
  '/taux-change', '/rapports/bailleurs', '/rapports/analyses', '/demandes/hors-connexion',
]

/**
 * Écrans détail servis avec des données réelles (lot 3) : fiche et journal d'un OM amendé, état signé.
 * Valeur : un texte qui n'apparaît qu'une fois les données affichées.
 */
const DETAILS: Record<string, string> = {
  '/ordres/17': 'Mission écourtée à trois jours (avenant n° 2)',
  '/ordres/17/historique': 'IP: 127.0.0.1',
  '/missions/7/etat': 'Armel ZANNOU',
  '/demandes': 'DM-2027-0005',
  '/demandes/5': 'Préciser les villages visités.',
  '/demandes/7/modifier': 'HOUNSOU Bienvenue Marie-Madeleine',
  '/carnet': 'Rapport à rendre',
  '/carnet/9': 'Joindre le compte rendu de visite.',
  '/comptes-rendus': 'Bienvenue HOUNSOU',
  '/comptes-rendus/4': 'Dix forages réceptionnés.',
  '/admin/circuit': 'Moussa TCHABI',
  '/admin/modeles-ordre': 'Personne en mission',
  '/admin/referentiels': 'Cadre supérieur',
  '/admin/invitations': 'organisation-de-demonstration',
  '/delegations': 'Congés annuels',
  '/inscription': 'Administration béninoise',
  '/invitation#jeton': 'invitee@demo.test',
  '/inscription/confirmer#jeton': 'admin@demo.test',
  '/verifier/adn/abc': 'N° 0009/ADN/2027',
  '/accueil/adn#jeton': 'ZANNOU Armel',
  '/presences': 'attestation-signee-et-tamponnee',
  '/presences/codes': 'K7QM2XPA',
  '/presences/missions/9': 'Équipe reçue et chantiers visités.',
  '/depenses': 'Plein de gasoil',
  '/liquidations': 'Trop-perçu',
  '/liquidations/ordres/12': 'Préparer la liquidation',
  '/liquidations/ordres/13': 'Le péage est compté deux fois.',
  '/dossiers': 'point(s) à régler',
  '/dossiers/9': 'TX-2026-00000981',
  '/paiements/lots/4/rapprochement': 'Absent du relevé.',
  '/paiements/transmissions': 'Sans réponse depuis plus d’une journée',
  '/paiements/lots/4/transmission': 'FP-2026-00000000000000981',
  '/paiements/lots/5/transmission': 'Transmettre à FedaPay',
  '/comptabilite': 'Fichier produit avant la clôture du mois.',
  '/admin/prestataire-paiement': 'agence-de-demonstration-nord/fedapay',
  '/admin/abonnement': 'VIREMENT-2026-11-0000000000000981',
  '/plateforme/abonnements': 'Ancienne offre',
  '/plateforme/pays': '3 organisation(s)',
  '/taux-change': 'BCEAO, cours moyen',
  '/rapports/bailleurs': 'Eau potable rurale, phase 3',
  '/rapports/analyses': 'Péage réglé la veille du départ.',
}
const HORS_ORGANISATION = new Set([...PUBLICS, ...PLATEFORME])

/**
 * Dette connue : écrans qui débordent encore à une largeur donnée, à corriger par les
 * lots 3-4 de l'état des lieux. Une fois un écran corrigé, le retirer d'ici : le test
 * le surveillera à son tour. Ne jamais y ajouter un écran pour faire passer le test.
 */
const DETTE: Record<number, string[]> = {}

const LARGEURS = [360, 768, 1280]

const UTILISATEUR = {
  id: 2, name: 'Amina BELLO', email: 'finance@demo.test', role: 'AGENT_FINANCIER', actif: true,
  telephone: null, fonction: null, agent_id: null, derniere_connexion: '2026-12-21T10:06:11.000000Z',
}

const PAGE_VIDE = { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }
const PROFILS = ['SUPER_ADMIN', 'ADMIN', 'GESTIONNAIRE_OM', 'AGENT_FINANCIER', 'CONTROLEUR', 'DAF', 'DG', 'LECTEUR', 'RESPONSABLE', 'MISSIONNAIRE']

/**
 * Réponses simulées. Par défaut une page vide ; les écrans qui attendent un objet
 * (et plantent en build de production sinon) reçoivent la forme du contrat réel.
 */
function reponseApi(path: string): unknown {
  if (REPONSES_MISSION[path]) return REPONSES_MISSION[path]
  if (path.endsWith('/api/auth/me')) return { data: USER }
  if (path.endsWith('/api/auth/me/permissions')) return { data: PERMISSIONS }
  if (path.endsWith('/parametres/part-avance')) return { data: 70 }
  if (path.endsWith('/parametres/application')) return { data: { ...APPLICATION, abonnement: { etat: 'EN_RETARD', fin: '2026-12-14', limite_grace: '2026-12-29' } } }
  if (path.endsWith('/api/ordres/17')) return ORDRE_AMENDE
  if (path.endsWith('/api/ordres/17/preuves')) return PREUVES_ORDRE_AMENDE
  if (path.endsWith('/api/ordres/17/historique')) return HISTORIQUE_ORDRE_AMENDE
  if (path.endsWith('/api/missions/7/etat')) return ETATS_MISSION_SIGNEE
  // Un compte géré : la liste des utilisateurs a une ligne, avec ses actions.
  if (path.endsWith('/api/admin/users')) {
    return { ...PAGE_VIDE, data: [UTILISATEUR], meta: { ...PAGE_VIDE.meta, total: 1 } }
  }
  // La file des preuves renvoie ses compteurs avec la page.
  if (path.endsWith('/api/preuves')) return { ...PAGE_VIDE, compteurs: { soumises: 0, acceptees: 0, refusees: 0, om_sans_preuve: 0 } }
  if (path.endsWith('/api/rapports/mensuel')) {
    return { data: {
      mois: '2026-12', periode: { debut: '2026-12-01', fin: '2026-12-31' },
      synthese: { nb_versements: 0, montant_total: 0 }, par_operateur: [], par_tranche: [], par_statut: [],
    } }
  }
  if (path.endsWith('/api/rapports/trop-percus')) {
    const zero = { nb: 0, montant: 0 }
    return { data: { a_recouvrer: zero, recouvre: zero, total: zero, par_operateur: [] } }
  }
  // Matrice des permissions : 8 profils × toutes les clés (écran large par nature).
  if (path.endsWith('/api/admin/roles')) {
    return { data: {
      profils: PROFILS.map((cle) => ({
        cle, libelle: cle, systeme: true, verrouille: cle === 'SUPER_ADMIN', personnalise: false, nb_utilisateurs: 1,
      })),
      permissions: PERMISSIONS,
      matrice: Object.fromEntries(PROFILS.map((cle, i) => [cle, PERMISSIONS.slice(0, PERMISSIONS.length - i * 2)])),
      non_assignables: ['superadmins.gerer', 'parametres.gerer', 'roles.gerer'],
    } }
  }
  if (path.endsWith('/api/plateforme/organisations')) return { data: ORGANISATIONS }
  if (path.endsWith('/api/plateforme/journal')) {
    return { data: [{ id: 1, action: 'CREATE_ORGANISATION', par: 'Exploitant', donnees: { code: 'agence-de-demonstration-nord' }, le: '2026-12-01T08:00:00Z' }] }
  }
  return PAGE_VIDE
}

async function simulerApi(page: Page, connecte: boolean, exploitant = false) {
  if (connecte) await page.addInitScript(() => localStorage.setItem('session_ouverte', '1'))
  await page.route('**/api/**', (route) => {
    const path = new URL(route.request().url()).pathname
    const corps = exploitant && path.endsWith('/api/auth/me') ? { data: EXPLOITANT }
      : exploitant && path.endsWith('/permissions') ? { data: ['plateforme.gerer'] } : reponseApi(path)
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(corps) })
  })
}

/**
 * Largeur du document au-delà de l'écran, et les éléments fautifs (hors conteneurs qui défilent) ;
 * textes coupés par un ancêtre `overflow: hidden` (carte) sans être tronqués volontairement (`truncate`).
 */
async function mesurer(page: Page) {
  return page.evaluate(() => {
    const vw = window.innerWidth
    const docW = document.documentElement.scrollWidth
    const coupes: string[] = []
    // Grille aux colonnes inégales : toutes les grilles du projet sont en `grid-cols-N` (pistes
    // égales) ; une piste différente est une colonne IMPLICITE (`col-span-2` sans préfixe dans
    // une grille à une colonne) — la page ne déborde pas, mais les cartes se superposent.
    const ecrases: string[] = []
    for (const g of Array.from(document.querySelectorAll('body *'))) {
      if (getComputedStyle(g).display !== 'grid' || !g.getBoundingClientRect().width) continue
      const pistes = getComputedStyle(g).gridTemplateColumns.split(' ').map(parseFloat)
      if (pistes.length > 1 && Math.max(...pistes) - Math.min(...pistes) > 2) ecrases.push(`grille ${pistes.map(Math.round).join(' / ')} px « ${(g.textContent ?? '').trim().slice(0, 30)} »`)
    }
    for (const el of Array.from(document.querySelectorAll('body *'))) {
      if (el.children.length || !el.textContent?.trim() || getComputedStyle(el).textOverflow === 'ellipsis') continue
      const b = el.getBoundingClientRect()
      if (b.width === 0) continue
      for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
        const ox = getComputedStyle(p).overflowX
        if (ox === 'auto' || ox === 'scroll') break
        if (ox === 'hidden' || ox === 'clip') {
          if (b.right > p.getBoundingClientRect().right + 2) coupes.push(`« ${el.textContent.trim().slice(0, 30)} »`)
          break
        }
      }
    }
    const fautifs: string[] = []
    if (docW > vw) {
      for (const el of Array.from(document.querySelectorAll('body *'))) {
        const b = el.getBoundingClientRect()
        if (b.width === 0 || b.right <= vw + 1) continue
        let p = el.parentElement
        let defile = false
        while (p) {
          const ox = getComputedStyle(p).overflowX
          if ((ox === 'auto' || ox === 'scroll' || ox === 'hidden') && p.scrollWidth > p.clientWidth) { defile = true; break }
          p = p.parentElement
        }
        if (!defile) fautifs.push(`${el.tagName.toLowerCase()}.${(el.getAttribute('class') ?? '').split(' ').slice(0, 4).join('.')}`)
      }
    }
    // Lot 5 (finitions) : texte d'au moins 11 px (taille des badges de la charte) et, sous 1024 px
    // (écrans tactiles), cibles d'au moins 40 × 40 px — une case à cocher compte pour son libellé.
    const petits: string[] = []
    const cibles: string[] = []
    const visible = (el: Element) => {
      const b = el.getBoundingClientRect()
      const st = getComputedStyle(el)
      return b.width > 0 && b.height > 0 && st.visibility !== 'hidden' && Number(st.opacity) > 0 && b.right > 0
    }
    for (const el of Array.from(document.querySelectorAll('body *'))) {
      if (!visible(el)) continue
      const texte = Array.from(el.childNodes).some((n) => n.nodeType === Node.TEXT_NODE && n.textContent?.trim())
      if (texte && parseFloat(getComputedStyle(el).fontSize) < 11) petits.push(`« ${(el.textContent ?? '').trim().slice(0, 25)} » ${getComputedStyle(el).fontSize}`)
      if (vw >= 1024 || !el.matches('a[href], button, select, [role="button"], input[type=checkbox], input[type=radio]')) continue
      if (getComputedStyle(el).display === 'inline') continue // lien au fil du texte
      const cible = el.matches('input') && el.closest('label') ? el.closest('label')! : el
      const b = cible.getBoundingClientRect()
      if (b.width < 39.9 || b.height < 39.9) cibles.push(`« ${((el.textContent ?? '').trim() || el.getAttribute('aria-label') || el.getAttribute('title') || el.tagName).slice(0, 25)} » ${Math.round(b.width)}×${Math.round(b.height)}`)
    }
    return {
      vw, docW, fautifs: fautifs.slice(-3), coupes: coupes.slice(0, 3), ecrases: ecrases.slice(0, 3),
      petits: petits.slice(0, 3), cibles: cibles.slice(0, 3),
    }
  })
}

/** Ouvre l'écran et attend son rendu (gabarit, formulaire ou titre), pas seulement l'URL. */
async function ouvrir(page: Page, route: string) {
  await page.goto(route, { waitUntil: 'domcontentloaded' })
  await expect(page.locator('main, form, h1, h2').first(), route).toBeVisible()
  if (DETAILS[route]) await expect(page.getByText(DETAILS[route]).filter({ visible: true }).first().or(page.locator('option:checked', { hasText: DETAILS[route] }).first()), route).toBeAttached()
  await page.evaluate(() => document.fonts.ready)
}

/** Parcourt les écrans à une largeur donnée ; renvoie ceux qui élargissent la page. */
async function debordements(browser: Browser, largeur: number): Promise<string[]> {
  const dette = new Set(DETTE[largeur] ?? [])
  const resultat: string[] = []

  for (const [routes, connecte, exploitant] of [
    [PUBLICS, false, false], [[...new Set([...CONNECTES, ...Object.keys(DETAILS).filter((d) => !HORS_ORGANISATION.has(d))])], true, false], [PLATEFORME, true, true],
  ] as const) {
    const context = await browser.newContext({ viewport: { width: largeur, height: 800 } })
    const page = await context.newPage()
    await simulerApi(page, connecte, exploitant)
    // Un écran qui plante (réponse simulée incomplète, erreur de rendu) est signalé tel quel.
    let courante = ''
    page.on('pageerror', (e) => resultat.push(`${courante} : erreur JavaScript — ${e.message}`))
    // En production, Vue journalise l'erreur de rendu (console.error) sans lever d'exception.
    page.on('console', (m) => {
      if (m.type() === 'error') resultat.push(`${courante} : console.error — ${m.text().split('\n')[0]}`)
    })

    for (const route of routes.filter((r) => !dette.has(r))) {
      courante = route
      await ouvrir(page, route)
      const m = await mesurer(page)
      if (m.docW > m.vw) resultat.push(`${route} : ${m.docW} px > ${m.vw} px — ${m.fautifs.join(' | ')}`)
      if (m.coupes.length) resultat.push(`${route} : contenu coupé — ${m.coupes.join(' | ')}`)
      if (m.ecrases.length) resultat.push(`${route} : grille à colonne implicite — ${m.ecrases.join(' | ')}`)
      if (m.petits.length) resultat.push(`${route} : texte sous 11 px — ${m.petits.join(' | ')}`)
      if (m.cibles.length) resultat.push(`${route} : cible tactile sous 40 px — ${m.cibles.join(' | ')}`)
    }
    await context.close()
  }
  return resultat
}

for (const largeur of LARGEURS) {
  test(`aucun écran ne déborde horizontalement à ${largeur} px`, async ({ browser }) => {
    test.setTimeout(180_000)
    expect(await debordements(browser, largeur), 'écrans qui élargissent la page ou plantent').toEqual([])
  })
}

test.describe('gabarit sous 1024 px : menu en tiroir', () => {
  test.use({ viewport: { width: 390, height: 844 } })

  test('le contenu prend toute la largeur et le menu s’ouvre puis se referme', async ({ page }) => {
    await simulerApi(page, true)
    await ouvrir(page, '/ordres')

    const menu = page.locator('#menu-principal')
    const bouton = page.getByRole('button', { name: 'Ouvrir le menu' })

    // Fermé : hors écran, contenu pleine largeur.
    await expect(bouton).toBeVisible()
    await expect(bouton).toHaveAttribute('aria-expanded', 'false')
    await expect(menu).not.toBeInViewport()
    expect(await page.locator('main').evaluate((m) => m.getBoundingClientRect().width)).toBe(390)

    // Ouvert par le bouton, refermé par Échap.
    await bouton.click()
    await expect(menu).toBeInViewport()
    await expect(bouton).toHaveAttribute('aria-expanded', 'true')
    await page.keyboard.press('Escape')
    await expect(menu).not.toBeInViewport()

    // Un lien du menu mène à l'écran et referme le tiroir.
    await bouton.click()
    await menu.getByRole('link', { name: 'Paiements' }).click()
    await expect(page).toHaveURL(/\/paiements$/)
    await expect(menu).not.toBeInViewport()
  })
})

test.describe('gabarit dès 1024 px : menu fixe', () => {
  test.use({ viewport: { width: 1280, height: 800 } })

  test('le menu est visible, le bouton menu masqué, le contenu décalé', async ({ page }) => {
    await simulerApi(page, true)
    await ouvrir(page, '/ordres')

    await expect(page.locator('#menu-principal')).toBeInViewport()
    await expect(page.getByRole('button', { name: 'Ouvrir le menu' })).toBeHidden()
    expect(await page.locator('main').evaluate((m) => m.getBoundingClientRect().left)).toBe(256)
  })
})

test.describe('écran tactile : actions de ligne visibles sans survol', () => {
  test.use({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true })

  test('les actions d’un utilisateur sont visibles et assez grandes pour le doigt', async ({ page }) => {
    await simulerApi(page, true)
    await ouvrir(page, '/admin/utilisateurs')

    const actions = page.getByTitle('Réinitialiser le mot de passe')
    await expect(actions).toBeVisible()
    // Masquées au repos seulement sur un appareil à souris ([@media(hover:hover)]:opacity-0).
    expect(await actions.evaluate((b) => getComputedStyle(b.parentElement!).opacity)).toBe('1')
    const taille = await actions.boundingBox()
    expect(taille?.width).toBeGreaterThanOrEqual(40)
    expect(taille?.height).toBeGreaterThanOrEqual(40)
  })
})

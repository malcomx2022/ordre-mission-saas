import { createServer, type Server } from 'node:http'
import { existsSync, readFileSync } from 'node:fs'
import { extname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import type { AddressInfo } from 'node:net'
import { test, expect } from '@playwright/test'
import { CARNET, CARNET_RESUME, REPONSES_MISSION } from './donnees-mission'

/*
 * Carnet hors connexion, sur la version compilée (dist/) et un vrai serveur que l'on arrête :
 * ce que l'appareil garde, ce qu'il ne garde jamais, et le vidage à la déconnexion.
 */
const DEPENSE = /Plein de gasoil/
const DIST = fileURLToPath(new URL('../dist', import.meta.url))
const TYPES: Record<string, string> = { '.js': 'text/javascript', '.css': 'text/css', '.html': 'text/html', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2', '.webmanifest': 'application/manifest+json' }
const API: Record<string, unknown> = {
  ...REPONSES_MISSION,
  '/api/auth/me': { data: { id: 1, name: 'Bienvenue HOUNSOU', email: 'agent@demo.test', role: 'MISSIONNAIRE', agent_id: 1, must_change_password: false } },
  '/api/auth/me/permissions': { data: ['demandes.creer', 'carnet.consulter'] },
  '/api/admin/parametres/part-avance': { data: 70 },
  '/api/admin/parametres/application': { data: { nom: 'Ordres de mission', operateurs: { MTN: true, MOOV: true } } },
  '/api/notifications': { data: [] },
  '/api/auth/logout': { data: null },
}

test.use({ serviceWorkers: 'allow', viewport: { width: 390, height: 844 } })
test.skip(!existsSync(join(DIST, 'sw.js')), 'nécessite « npm run build »')

let serveur: Server
let base = ''
async function demarrer(port = 0) {
  serveur = createServer((req, res) => {
    const chemin = new URL(req.url!, 'http://x').pathname
    if (chemin.startsWith('/api/')) {
      res.writeHead(200, { 'Content-Type': 'application/json' })
      res.end(JSON.stringify(API[chemin] ?? { data: [] }))
      return
    }
    // L'interface appelle l'API à sa propre adresse.
    if (chemin === '/runtime-config.js') {
      res.writeHead(200, { 'Content-Type': 'text/javascript' })
      res.end(`window.__APP_CONFIG__ = { apiUrl: '${base}' }`)
      return
    }
    const fichier = join(DIST, chemin)
    const servi = extname(chemin) && existsSync(fichier) ? fichier : join(DIST, 'index.html')
    res.writeHead(200, { 'Content-Type': TYPES[extname(servi)] ?? 'application/octet-stream' })
    res.end(readFileSync(servi))
  })
  await new Promise<void>((ok) => serveur.listen(port, '127.0.0.1', ok))
  base = `http://127.0.0.1:${(serveur.address() as AddressInfo).port}`
}
async function couper() {
  serveur.closeAllConnections()
  await new Promise((ok) => serveur.close(ok))
}

test('le carnet ouvert reste lisible sans réseau, sans donnée financière, et disparaît à la déconnexion', async ({ page }) => {
  await demarrer()
  await page.addInitScript(() => { if (!sessionStorage.getItem('vu')) { localStorage.setItem('session_ouverte', '1'); sessionStorage.setItem('vu', '1') } })
  // L'accueil d'un missionnaire est son carnet.
  await page.goto(`${base}/`)
  await expect(page).toHaveURL(/\/carnet$/)
  await page.evaluate(() => navigator.serviceWorker.ready)
  await page.reload()
  await page.getByText(CARNET_RESUME.objet).first().click()
  await expect(page.getByAltText('QR code de vérification de l’ordre')).toBeVisible()
  // Les dépenses portent des montants : affichées en ligne, jamais gardées (liste exacte plus bas).
  await expect(page.getByText(DEPENSE).first()).toBeVisible()
  // Écran avec des montants : consulté, jamais enregistré.
  await page.goto(`${base}/demandes/5`)
  await expect(page.getByText('Montant estimé')).toBeVisible()
  await page.goto(`${base}/carnet`)
  await expect(page.getByText(CARNET_RESUME.objet).first()).toBeVisible()

  const gardees = () => page.evaluate(async () => {
    if (!(await caches.has('carnet'))) return []
    return (await (await caches.open('carnet')).keys()).map((r) => new URL(r.url).pathname).sort()
  })
  await expect.poll(gardees).toEqual([
    '/api/admin/parametres/application', '/api/admin/parametres/part-avance', '/api/auth/me', '/api/auth/me/permissions', '/api/carnet', '/api/carnet/9',
  ])

  // Réseau coupé, application rouverte.
  const port = Number(new URL(base).port)
  await couper()
  await page.goto(`${base}/`)
  await expect(page.locator('[data-test=hors-connexion]')).toBeVisible()
  await page.getByText(CARNET_RESUME.objet).first().click()
  await expect(page.getByText(CARNET.reference).first()).toBeVisible()
  await expect(page.getByText('Visite des forages et relevé des débits.')).toBeVisible()
  await expect(page.locator('[data-test=envoyer-rapport]')).toBeDisabled()
  await expect(page.getByText(/Confirmé par téléphone/).first()).toBeVisible()
  await expect(page.getByText(DEPENSE)).toHaveCount(0)

  // Réseau revenu : déconnexion, plus aucune copie.
  await demarrer(port)
  await page.goto(`${base}/carnet`)
  await page.getByRole('button', { name: 'Ouvrir le menu' }).click()
  await page.getByRole('button', { name: 'Se déconnecter' }).click()
  await expect(page).toHaveURL(/\/login/)
  await expect.poll(gardees).toEqual([])
  await couper()
})

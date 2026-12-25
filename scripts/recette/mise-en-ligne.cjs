#!/usr/bin/env node
/*
 * Première organisation sur une installation neuve de production, puis après restauration.
 * Lancé par mise-en-ligne.sh, qui installe, archive, détruit et restaure.
 *   node scripts/recette/mise-en-ligne.cjs ouvrir|retrouver|ecrans <fichier d'état>
 */
const { createHmac } = require('node:crypto')
const { readFileSync, writeFileSync } = require('node:fs')
const { API, section, controle, egal, statut, refus, get, post, exiger, requete, terminer } = require('./lib.cjs')

const [etape, fichier] = process.argv.slice(2)
const COURRIEL = process.env.COURRIEL_URL || 'http://127.0.0.1:8025'
const EXPLOITANT = 'exploitant@pilote.test'
const donnees = async (promesse, libelle) => (await exiger(promesse, libelle)).json.data
const pause = (ms) => new Promise((ok) => setTimeout(ok, ms))

/** Code de l'application d'authentification (RFC 6238). */
function totp(secret, pas) {
  const bits = [...secret].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('')
  const cle = Buffer.from(bits.match(/.{8}/g).map((o) => parseInt(o, 2)))
  const compteur = Buffer.alloc(8)
  compteur.writeBigUInt64BE(BigInt(pas))
  const h = createHmac('sha1', cle).update(compteur).digest()
  return String((h.readUInt32BE(h[19] & 15) & 0x7fffffff) % 1e6).padStart(6, '0')
}
/** Un code ne sert qu'une fois : attendre le suivant s'il vient d'être employé. */
async function code(compte) {
  let pas = Math.floor(Date.now() / 30000)
  while (pas <= (compte.pas ?? 0)) { await pause(1000); pas = Math.floor(Date.now() / 30000) }
  compte.pas = pas
  return totp(compte.secret, pas)
}
/** Dernier message reçu par cette adresse. */
async function message(adresse, sujet) {
  for (let i = 0; i < 20; i++) {
    const { messages } = await (await fetch(`${COURRIEL}/api/v1/messages`)).json()
    const m = messages.find((x) => x.To[0].Address === adresse && x.Subject.includes(sujet))
    if (m) return (await (await fetch(`${COURRIEL}/api/v1/message/${m.ID}`)).json()).Text
    await pause(500)
  }
  return ''
}
/** Mot de passe provisoire → le sien → double authentification. Rien d'autre n'est accessible avant. */
async function prendrePossession(email, provisoire, motDePasse, ressource) {
  const jeton = (await donnees(post(null, '/auth/login', { email, password: provisoire, jeton: true }), `connexion ${email}`)).token
  statut('mot de passe provisoire : rien d’autre n’est ouvert', await get(jeton, ressource), 423)
  await exiger(post(jeton, '/auth/mot-de-passe/changer', { current_password: provisoire, password: motDePasse, password_confirmation: motDePasse }), 'nouveau mot de passe')
  statut('double authentification exigée', await get(jeton, ressource), 423)
  const compte = { email, motDePasse, jeton, secret: (await donnees(post(jeton, '/auth/mfa/preparer'), 'double authentification')).secret }
  egal('codes de secours remis', (await donnees(post(jeton, '/auth/mfa/activer', { code: await code(compte) }), 'activation')).codes_secours.length, 8)
  return compte
}
async function connecter(compte) {
  const d = await donnees(post(null, '/auth/login', { email: compte.email, password: compte.motDePasse }), `connexion ${compte.email}`)
  controle('le mot de passe seul ne suffit pas', d.mfa_requise === true && !d.token)
  return (await donnees(post(null, '/auth/mfa/verifier', { defi: d.defi, code: await code(compte), jeton: true }), 'second facteur')).token
}

const connecterAgent = async () => (await donnees(post(null, '/auth/login', { email: 'agent@pilote.test', password: 'Agent-Pilote-2027!', jeton: true }), 'connexion de l’agent')).token

async function ouvrir() {
  section('Adresse unique, en HTTPS')
  const page = await fetch(API)
  controle('l’interface répond', page.status === 200 && (await page.text()).includes('id="app"'))
  controle('en-têtes de protection', /frame-ancestors 'none'/.test(page.headers.get('content-security-policy')) && page.headers.has('strict-transport-security'))
  egal('la page et l’agent hors connexion ne se gardent pas en cache', [page.headers.get('cache-control'), (await fetch(`${API}/sw.js`)).headers.get('cache-control')], ['no-cache', 'no-cache'])
  egal('un écran s’ouvre par son adresse', (await fetch(`${API}/carnet`)).status, 200)
  egal('un fichier d’une version passée est absent, pas remplacé', (await fetch(`${API}/assets/ancien.js`)).status, 404)
  egal('HTTP renvoie vers HTTPS', (await fetch(API.replace('https', 'http'), { redirect: 'manual' })).status, 308)
  statut('l’API exige une session', await get(null, '/missions'), 401)
  const erreur = await requete(null, 'GET', '/inexistante')
  controle('aucun détail technique dans une erreur', erreur.status === 404 && !/vendor|trace|exception/i.test(erreur.text))
  statut('aucune inscription libre', await post(null, '/inscription', { organisation: 'Intrus', nom: 'X', email: 'x@intrus.test', modele: 'ONG' }), 403)

  section('Exploitant')
  controle('message d’essai reçu', (await message(EXPLOITANT, 'Message d’essai')) !== '')
  const exploitant = await prendrePossession(EXPLOITANT, process.env.MOT_DE_PASSE_PROVISOIRE, 'Exploitant-Pilote-2027!', '/plateforme/organisations')
  egal('aucune organisation de démonstration', (await donnees(get(exploitant.jeton, '/plateforme/organisations'), 'organisations')).length, 0)

  section('Première organisation')
  const o = await donnees(post(exploitant.jeton, '/plateforme/organisations', { code: 'pilote', nom: 'Organisation pilote', sigle: 'OP', modele: 'ONG', admin_name: 'Administrateur Pilote', admin_email: 'admin@pilote.test' }), 'création')
  const admin = await prendrePossession('admin@pilote.test', o.mot_de_passe, 'Administrateur-Pilote-2027!', '/agents')

  section('Un agent, sa mission')
  refus('les refus sont expliqués en français', await post(admin.jeton, '/agents', { nom: 'HOUNSOU', prenoms: 'Bienvenue', categorie: 'CADRE' }), 'obligatoire', { contient: true })
  const agent = await donnees(post(admin.jeton, '/agents', { nom: 'HOUNSOU', prenoms: 'Bienvenue', matricule: 'P-001', categorie: 'CADRE', telephone: '0197000102', operateur: 'MTN' }), 'agent')
  await exiger(post(admin.jeton, '/admin/invitations', { email: 'agent@pilote.test', role: 'MISSIONNAIRE', agent_id: agent.id }), 'invitation')
  const lien = (await message('agent@pilote.test', 'Invitation')).match(/https:\/\/\S+#\S+/)?.[0] ?? ''
  controle('l’invitation mène à cette adresse', lien.startsWith(`${API}/invitation#`), lien)
  await exiger(post(null, '/invitation/accepter', { jeton: lien.split('#')[1], nom: 'Bienvenue HOUNSOU', password: 'Agent-Pilote-2027!', password_confirmation: 'Agent-Pilote-2027!' }), 'acceptation')
  const jeton = await connecterAgent()
  controle('l’agent, qui ne signe ni ne paie, entre sans second facteur', !!jeton)
  const demande = await donnees(post(jeton, '/demandes', { objet: 'Première mission du pilote', destination: 'Parakou', zone_code: 'NATIONAL', date_depart: '2027-02-01', date_retour: '2027-02-03', etapes: [], participants: [{ agent_id: agent.id, type_prise_en_charge: 'NUITEE' }] }), 'demande')

  writeFileSync(fichier, JSON.stringify({ exploitant, admin, agent: agent.id, demande: demande.id }))
}

async function retrouver() {
  const e = JSON.parse(readFileSync(fichier, 'utf8'))
  section('Après restauration sur un serveur vide')
  const admin = await connecter(e.admin)
  egal('l’agent est là', (await donnees(get(admin, `/agents/${e.agent}`), 'agent')).matricule, 'P-001')
  statut('son brouillon reste privé', await get(admin, `/demandes/${e.demande}`), 404)
  egal('et il le retrouve', (await donnees(get(await connecterAgent(), `/demandes/${e.demande}`), 'demande')).objet, 'Première mission du pilote')
  writeFileSync(fichier, JSON.stringify(e))
}

/** Les écrans dans un vrai navigateur, sous la politique de sécurité de production. */
async function ecrans() {
  const e = JSON.parse(readFileSync(fichier, 'utf8'))
  const { chromium } = require(process.env.PLAYWRIGHT || 'playwright')
  const navigateur = await chromium.launch()
  try {
    const page = await (await navigateur.newContext({ ignoreHTTPSErrors: true, viewport: { width: 390, height: 844 } })).newPage()
    const anomalies = []
    await page.exposeFunction('signalerRefus', (r) => { anomalies.push(r) })
    await page.addInitScript(() => document.addEventListener('securitypolicyviolation', (v) => window.signalerRefus(`${v.violatedDirective} ${v.blockedURI}`)))
    page.on('pageerror', (x) => anomalies.push(x.message))

    section('Écrans, dans un navigateur')
    await page.goto(`${API}/login`)
    await page.fill('input[type=email]', e.admin.email)
    await page.fill('input[type=password]', e.admin.motDePasse)
    await page.click('button[type=submit]')
    await page.fill('#code', await code(e.admin))
    await page.click('button[type=submit]')
    await page.waitForURL((u) => u.pathname !== '/login')
    for (const [chemin, texte] of [['/', 'OP'], ['/agents', 'HOUNSOU'], ['/admin/invitations', 'agent@pilote.test'], ['/admin/modeles-ordre', 'Modèle']]) {
      await page.goto(API + chemin)
      await page.getByText(texte).first().waitFor({ state: 'attached', timeout: 15000 })
      controle(`écran ${chemin}`, true)
    }
    const [pdf] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /aperçu/i }).first().click()])
    controle('aperçu d’un ordre en PDF', readFileSync(await pdf.path()).subarray(0, 5).toString() === '%PDF-')
    // Les pièces s'affichent dans un cadre et une image « blob: » (PreuveApercu.vue).
    await page.evaluate(() => {
      for (const [balise, type] of [['iframe', 'text/plain'], ['img', 'image/svg+xml']]) {
        const e = document.createElement(balise)
        e.src = URL.createObjectURL(new Blob(['<svg xmlns="http://www.w3.org/2000/svg"/>'], { type }))
        document.body.append(e)
      }
    })
    await page.waitForTimeout(500)
    egal('aucune ressource refusée, aucune erreur', anomalies, [])
  } finally {
    await navigateur.close()
  }
  writeFileSync(fichier, JSON.stringify(e))
}

({ ouvrir, retrouver, ecrans })[etape]().then(() => terminer({ ouvrir: 'Première organisation en production', retrouver: 'Données retrouvées', ecrans: 'Écrans' }[etape]))
  .catch((e) => { console.error(e); process.exit(1) })

/*
 * Service worker : application installable, carnet de mission lisible sans réseau.
 *
 * Ce qui reste sur l'appareil :
 *   - la coquille de l'application (page, écrans du carnet, icônes), sans donnée ;
 *   - le carnet de la personne connectée, que l'API sert SANS AUCUN MONTANT, et ce qu'il
 *     faut pour l'ouvrir (identité, permissions, nom de l'organisation).
 * Tout le reste — demandes, paiements, barèmes, documents PDF — passe par le réseau et
 * n'est jamais enregistré. La copie est vidée à la déconnexion et au premier 401.
 *
 * VERSION et COQUILLE sont remplacées à la compilation (vite.config.ts).
 */
const VERSION = 'dev'
const COQUILLE = ['/']

const CACHE_COQUILLE = `coquille-${VERSION}`
const CACHE_CARNET = 'carnet'
const DUREE_MAX = 30 * 24 * 3600 * 1000
const ATTENTE = 8000

const CONSERVES = [
  /\/api\/carnet(\/\d+)?$/,
  /\/api\/auth\/me(\/permissions)?$/,
  /\/api\/admin\/parametres\/(application|part-avance)$/,
]

/** Augmente à chaque vidage : une réponse demandée avant ne sera plus enregistrée. */
let generation = 0
async function vider() {
  generation++
  await caches.delete(CACHE_CARNET)
}

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE_COQUILLE).then((c) => c.addAll(COQUILLE)).then(() => self.skipWaiting()))
})

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const nom of await caches.keys()) {
      if (nom.startsWith('coquille-') && nom !== CACHE_COQUILLE) await caches.delete(nom)
    }
    await self.clients.claim()
  })())
})

self.addEventListener('message', (event) => {
  if (event.data === 'vider') event.waitUntil(vider())
})

self.addEventListener('fetch', (event) => {
  const { request } = event
  if (request.method !== 'GET') return
  const url = new URL(request.url)

  // L'API peut être servie par un autre domaine : on reconnaît ses chemins.
  if (url.pathname.includes('/api/')) {
    if (!url.search && CONSERVES.some((r) => r.test(url.pathname))) event.respondWith(carnet(event, url.href))
    return
  }
  if (url.origin !== self.location.origin) return

  if (request.mode === 'navigate') event.respondWith(fetch(request).catch(() => coquille('/')))
  else if (url.pathname.startsWith('/assets/')) event.respondWith(fragment(request))
  else if (COQUILLE.includes(url.pathname)) event.respondWith(fetch(request).catch(() => coquille(url.pathname)))
})

async function coquille(chemin) {
  return (await caches.match(chemin, { cacheName: CACHE_COQUILLE })) ?? Response.error()
}

/** Fichiers au nom haché : leur contenu ne change jamais. */
async function fragment(request) {
  return (await caches.match(request.url, { cacheName: CACHE_COQUILLE })) ?? fetch(request)
}

/** Réseau d'abord ; à défaut, ou s'il tarde trop, la dernière copie de moins de trente jours. */
async function carnet(event, cle) {
  const depart = generation
  const reseau = fetch(event.request).then(async (reponse) => {
    if (reponse.ok) event.waitUntil(garder(cle, reponse.clone(), depart).catch(() => {}))
    // Session finie : plus rien à garder. Mission retirée : sa copie non plus.
    else if (reponse.status === 401) await vider()
    else if (reponse.status === 403 || reponse.status === 404) await (await caches.open(CACHE_CARNET)).delete(cle)
    return reponse
  })
  const copie = await lire(cle)
  if (!copie) return reseau
  // Le serveur en panne (5xx) vaut une absence de réseau.
  const attente = new Promise((ok) => { setTimeout(() => ok(copie), ATTENTE) })
  return Promise.race([reseau.then((r) => (r.status >= 500 && r.status !== 503 ? copie : r)).catch(() => copie), attente])
}

async function garder(cle, reponse, depart) {
  const corps = await reponse.blob()
  const cache = await caches.open(CACHE_CARNET)
  if (depart !== generation) return
  await cache.put(cle, new Response(corps, { headers: { 'Content-Type': 'application/json', 'X-Copie-Le': new Date().toISOString() } }))
  if (depart !== generation) await caches.delete(CACHE_CARNET)
}

async function lire(cle) {
  const copie = await caches.match(cle, { cacheName: CACHE_CARNET })
  if (!copie || Date.now() - Date.parse(copie.headers.get('X-Copie-Le')) > DUREE_MAX) return null
  return copie
}

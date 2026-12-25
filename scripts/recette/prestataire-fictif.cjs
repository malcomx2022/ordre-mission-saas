/*
 * FedaPay fictif, d'après sa documentation publique (github.com/fedapay/docs). Il COMPTE l'argent
 * sorti, et suppose le pire : un second envoi du même dépôt paierait une seconde fois.
 * Les deux derniers chiffres du téléphone choisissent l'issue :
 *   11 payé, mais la connexion est coupée avant la réponse · 12 payé, mais la réponse n'arrive
 *   jamais (délai dépassé) · 13 refusé · autres : payé.
 */
const http = require('http')
const crypto = require('crypto')

const CLE = 'sk_sandbox_recette'
const SECRET = 'wh_sandbox_recette'

function demarrer(port) {
  const depots = new Map()
  /** Un élément par paiement réellement sorti. */
  const sorties = []
  const appels = []
  /** Vrai : l'état des dépôts déjà envoyés ne se lit plus, comme pendant une panne. */
  const etat = { panne: false }

  const serveur = http.createServer((req, res) => {
    const morceaux = []
    req.on('data', (m) => morceaux.push(m)).on('end', () => {
      const chemin = req.url.split('?')[0]
      appels.push(`${req.method} ${chemin}`)
      const rendre = (code, corps) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(corps)) }
      if (req.headers.authorization !== `Bearer ${CLE}`) return rendre(401, { message: 'Non autorisé' })
      const corps = morceaux.length ? JSON.parse(Buffer.concat(morceaux).toString('utf8') || '{}') : {}

      if (req.method === 'POST' && chemin === '/v1/payouts') {
        const id = Math.max(0, ...depots.keys()) + 1
        depots.set(id, { id, reference: `FP${Date.now()}${id}`, status: 'pending', amount: corps.amount, mode: corps.mode, merchant_reference: corps.merchant_reference, telephone: corps.customer.phone_number.number })
        return rendre(201, { 'v1/payout': depots.get(id) })
      }
      if (req.method === 'PUT' && chemin === '/v1/payouts/start') {
        const d = depots.get(corps.payouts[0].id)
        const issue = d.telephone.slice(-2)
        if (issue === '13') {
          Object.assign(d, { status: 'failed', last_error_message: 'Compte du bénéficiaire inactif' })
          return rendre(200, { 'v1/payouts': [d] })
        }
        sorties.push({ telephone: d.telephone, montant: d.amount })
        d.status = 'sent'
        if (issue === '11') return void req.socket.destroy()
        if (issue === '12') return undefined
        return rendre(200, { 'v1/payouts': [d] })
      }
      if (req.method === 'DELETE') {
        depots.delete(Number(chemin.split('/').pop()))
        res.writeHead(204)
        return res.end()
      }
      if (req.method === 'GET') {
        if (chemin === '/v1/payouts') return rendre(200, { 'v1/payouts': [...depots.values()] })
        const cle = chemin.split('/').pop()
        const d = chemin.includes('/merchant/') ? [...depots.values()].find((x) => x.merchant_reference === cle) : depots.get(Number(cle))
        if (etat.panne && d && d.status !== 'pending') return rendre(503, { message: 'Service indisponible' })
        return d ? rendre(200, { 'v1/payout': d }) : rendre(404, { message: 'Introuvable' })
      }
      return rendre(404, { message: 'Inconnu' })
    })
  })

  /** Notification signée comme FedaPay ; `age` en secondes. */
  function notification(evenement, depot, { secret = SECRET, age = 0, nom = 'payout.sent' } = {}) {
    const corps = JSON.stringify({ id: evenement, name: nom, object: 'event', entity: depot })
    const t = Math.floor(Date.now() / 1000) - age
    return { corps, signature: `t=${t},s=${crypto.createHmac('sha256', secret).update(`${t}.${corps}`).digest('hex')}` }
  }

  return new Promise((ok, non) => serveur.once('error', non).listen(port, '127.0.0.1', () => ok({
    depots, sorties, appels, etat, notification,
    arreter: () => { serveur.closeAllConnections(); serveur.close() },
  })))
}

module.exports = { demarrer, CLE, SECRET }

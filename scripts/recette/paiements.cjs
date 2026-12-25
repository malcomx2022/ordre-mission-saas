#!/usr/bin/env node
/*
 * Critère de sortie du lot 3 : un appel répété ou un délai dépassé ne paie jamais deux fois.
 *
 * L'API réellement servie dialogue avec un FedaPay fictif lancé par ce script (prestataire-fictif.cjs),
 * qui compte l'argent sorti. L'API doit donc avoir été démarrée avec
 *   FEDAPAY_URL_TEST=http://127.0.0.1:8099 et PAIEMENT_TESTS=true.
 * Puis : export comptable de ces paiements, et abonnement de l'organisation.
 *
 * Ce script ne prouve rien sur le vrai FedaPay : son bac à sable reste à éprouver avec un compte.
 *   API_URL=http://127.0.0.1:8000 node scripts/recette/paiements.cjs
 */
const { API, ORGANISATION, section, controle, egal, statut, refus, get, post, put, exiger, connecter, attendreApi, terminer } = require('./lib.cjs')
const prestataire = require('./prestataire-fictif.cjs')

const RUN = Date.now().toString(36).toUpperCase()
const suffixe = String(Date.now()).slice(-4)
const jour = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10)
const donnees = async (promesse, libelle) => (await exiger(promesse, libelle)).json.data
const CONNEXION = '/admin/paiement/connexions/FEDAPAY'

/** Quatre bénéficiaires, une issue chacun (cf. prestataire-fictif). */
const CAS = [['10', 'NORMAL'], ['11', 'COUPURE'], ['12', 'DELAI'], ['13', 'REFUS']]
const telephone = (fin) => `0197${suffixe}${fin}`

async function preparerLot() {
  const agents = []
  for (const [fin, nom] of CAS) {
    agents.push(await donnees(post('gestion', '/agents', { nom: `${nom}${RUN}`, prenoms: 'Recette', matricule: `PAY-${RUN}-${fin}`, indice: 850, telephone: telephone(fin), operateur: 'MTN' }), `agent ${nom}`))
  }
  const mission = await donnees(post('gestion', '/missions', {
    objet: `Recette paiements ${RUN}`, destination: 'Parakou', zone_code: 'INTERIEUR', date_depart: jour(-3), date_retour: jour(-1), imputation_budgetaire: `PAY-${RUN}`,
    ordres: agents.map((a, n) => ({ reference_om: `PAY-${RUN}-${n}`, agent_id: a.id, role: 'PARTICIPANT', type_prise_en_charge: 'JOURNEE_COMPLETE' })),
  }), 'mission')
  const etat = await donnees(post('gestion', `/missions/${mission.id}/etat/recapituler`, { tranche: 'AVANCE' }), 'récapitulatif')
  await exiger(post('controle', `/etats/${etat.id}/controler`), 'contrôle')
  await exiger(post('daf', `/etats/${etat.id}/viser`), 'visa')
  await exiger(put('dg', `/etats/${etat.id}/numero`, { numero: `PAY-${RUN}` }), 'numéro')
  await exiger(post('dg', `/etats/${etat.id}/approuver`), 'approbation')
  return { mission, agents }
}
async function generer(mission) {
  const sel = { mission_id: mission, tranche: 'AVANCE', operateur: 'MTN' }
  await exiger(post('finance', '/paiements/lots/generer', sel), 'génération du lot')
  return (await donnees(get('finance', `/paiements/lots?${new URLSearchParams(sel)}`), 'lots'))[0]
}
const instructions = async (lot) => (await donnees(get('finance', `/paiements/lots/${lot}/instructions`), 'instructions')).instructions
const etatDe = async (lot, fin) => (await instructions(lot)).find((i) => i.telephone === telephone(fin))

/** Notification brute : la signature porte sur les octets envoyés. */
async function notifier({ corps, signature }) {
  const rep = await fetch(`${API}/api/webhooks/paiements/${ORGANISATION}/fedapay`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-FEDAPAY-SIGNATURE': signature }, body: corps })
  const text = await rep.text()
  return { status: rep.status, text, json: JSON.parse(text) }
}

async function main() {
  console.log(`Paiements par prestataire sur ${API} (exécution ${RUN})`)
  await attendreApi()
  const fedapay = await prestataire.demarrer(8099)
  const paye = (fin) => fedapay.sorties.filter((s) => s.telephone.endsWith(telephone(fin))).length
  for (const nom of ['superadmin', 'gestion', 'finance', 'controle', 'daf', 'dg', 'exploitant@demo.test']) await connecter(nom)

  section('Connexion au prestataire')
  const saisie = { environnement: 'TEST', operateurs: ['MTN'], actif: true, double_controle: true, secret_webhook: prestataire.SECRET }
  refus('clé refusée par le prestataire : rien n’est activé', await put('superadmin', CONNEXION, { ...saisie, cle_api: 'sk_sandbox_fausse' }), 'refusée', { contient: true })
  const connexion = await exiger(put('superadmin', CONNEXION, { ...saisie, cle_api: prestataire.CLE }), 'connexion')
  controle('les secrets ne ressortent jamais', connexion.json.data.actif && !connexion.text.includes(prestataire.CLE) && !connexion.text.includes(prestataire.SECRET))
  statut('le DAF autorise, il ne transmet pas', await post('daf', '/paiements/lots/1/transmettre'), 403)

  section('Transmission répétée, coupure et délai dépassé')
  const { mission, agents } = await preparerLot()
  const lot = await generer(mission.id)
  refus('deux personnes par lot', await post('finance', `/paiements/lots/${lot.id}/transmettre`), 'Vous avez généré ce lot', { contient: true })
  // Pendant la panne, aucune consultation ne peut lever le doute.
  fedapay.etat.panne = true
  const debut = Date.now()
  const envois = await Promise.all([1, 2, 3].map(() => post('superadmin', `/paiements/lots/${lot.id}/transmettre`)))
  controle(`trois transmissions simultanées acceptées sans erreur (${Math.round((Date.now() - debut) / 1000)} s)`, envois.every((e) => e.status === 200), envois.map((e) => `${e.status} ${e.text.slice(0, 200)}`))
  egal('une seule instruction par bénéficiaire', (await instructions(lot.id)).length, CAS.length)
  egal('un seul paiement sorti pour chacun, aucun pour le refusé', CAS.map(([fin]) => paye(fin)), [1, 1, 1, 0])
  egal('sans réponse : ni payé, ni refusé', [(await etatDe(lot.id, '11')).statut, (await etatDe(lot.id, '12')).statut], ['INCERTAINE', 'INCERTAINE'])
  statut('son fichier ne se dépose plus chez l’opérateur', await get('finance', `/paiements/lots/${lot.id}/download`), 422)
  statut('ni confirmation à la main', await post('finance', `/paiements/lots/${lot.id}/confirmer`), 422)
  statut('un ordre parti ne s’abandonne pas aussitôt', await post('superadmin', `/paiements/instructions/${(await etatDe(lot.id, '12')).id}/abandonner`, { motif: 'Pas de réponse' }), 422)
  for (let n = 0; n < 3; n++) await exiger(post('superadmin', `/paiements/instructions/${(await etatDe(lot.id, '12')).id}/actualiser`), 'relecture')
  egal('relire pendant la panne ne paie rien', [paye('11'), paye('12')], [1, 1])

  section('Notifications signées')
  fedapay.etat.panne = false
  const depot = (fin) => [...fedapay.depots.values()].find((d) => d.telephone.endsWith(telephone(fin)))
  statut('signature fausse', await notifier(fedapay.notification(`evt-a-${RUN}`, depot('12'), { secret: 'autre' })), 401)
  statut('message ancien rejoué', await notifier(fedapay.notification(`evt-b-${RUN}`, depot('12'), { age: 3600 })), 401)
  egal('rien n’a bougé', (await etatDe(lot.id, '12')).statut, 'INCERTAINE')
  const vraie = fedapay.notification(`evt-c-${RUN}`, depot('12'))
  egal('notification acceptée', (await exiger(notifier(vraie), 'notification')).json.data.nouvelle, true)
  egal('la même, une seconde fois, est ignorée', (await exiger(notifier(vraie), 'doublon')).json.data.nouvelle, false)
  egal('PAYÉ après un délai dépassé, une seule fois', [(await etatDe(lot.id, '12')).statut, paye('12')], ['REUSSIE', 1])
  await exiger(notifier(fedapay.notification(`evt-d-${RUN}`, { ...depot('13'), status: 'sent' })), 'notification mensongère')
  egal('un message ne vaut pas paiement : l’état se relit', (await etatDe(lot.id, '13')).statut, 'ECHOUEE')
  await exiger(post('superadmin', `/paiements/instructions/${(await etatDe(lot.id, '11')).id}/actualiser`), 'relecture')
  egal('PAYÉ après une coupure, une seule fois', [(await etatDe(lot.id, '11')).statut, paye('11')], ['REUSSIE', 1])
  egal('lot clos', (await donnees(get('finance', `/paiements/lots/${lot.id}/instructions`), 'lot')).lot.statut, 'CONFIRME')

  section('Le refusé repart, seul')
  await exiger(put('gestion', `/agents/${agents[3].id}`, { nom: `REFUS${RUN}`, prenoms: 'Recette', matricule: `PAY-${RUN}-13`, indice: 850, telephone: telephone('14'), operateur: 'MTN' }), 'numéro corrigé')
  const suite = await generer(mission.id)
  egal('lot complémentaire d’une ligne', [suite.id !== lot.id, suite.nb_lignes], [true, 1])
  await exiger(post('superadmin', `/paiements/lots/${suite.id}/transmettre`), 'transmission')
  egal('payé au nouveau numéro', [(await instructions(suite.id))[0].statut, paye('14'), paye('13')], ['REUSSIE', 1, 0])
  egal('CHACUN PAYÉ UNE FOIS', ['10', '11', '12', '14'].map(paye), [1, 1, 1, 1])
  const starts = fedapay.appels.filter((a) => a === 'PUT /v1/payouts/start').length
  egal('cinq ordres donnés pour cinq instructions', starts, 5)

  section('Export comptable')
  const plan = { journal_paiement: 'MM', journal_operations: 'OD', compte_mtn: '5521', compte_moov: '5522', compte_personnel: '421', compte_indemnites: '6384', compte_frais: '6384', compte_retenue: '422', depuis: jour(-3) }
  await exiger(put('finance', '/comptabilite/plan', plan), 'plan de comptes')
  controle('les paiements d’essai sont signalés', (await donnees(get('finance', '/comptabilite'), 'aperçu')).apercu.essais >= 4)
  const exporte = await donnees(post('finance', '/comptabilite/exports', { jusqu_au: jour(0) }), 'export')
  refus('rien ne sort deux fois', await post('finance', '/comptabilite/exports', { jusqu_au: jour(0) }), 'Rien à exporter', { contient: true })
  const csv = (await exiger(get('finance', `/comptabilite/exports/${exporte.id}/fichier?format=csv`), 'fichier')).buffer.toString('utf8')
  const lignes = csv.trim().split('\r\n').slice(1).map((l) => l.split(';'))
  const somme = (n) => lignes.reduce((s, l) => s + Number(l[n] || 0), 0)
  egal('débits = crédits = total annoncé', [somme(6), somme(7)], [exporte.total, exporte.total])
  egal('nos quatre paiements y sont, une fois', lignes.filter((l) => l[3] === '5521' && l[4]?.startsWith(`PAY-${RUN}`)).length, 4)

  section('Abonnement')
  const X = 'exploitant@demo.test'
  const organisation = (await donnees(get(X, '/plateforme/organisations'), 'organisations')).find((o) => o.code === ORGANISATION)
  const offre = await donnees(post(X, '/plateforme/offres', { code: `R-${RUN}`, nom: 'Recette', prix_mensuel: 1000, prix_annuel: 10000, max_utilisateurs: null, max_missions: 1, modules: [], actif: true }), 'offre')
  const abonnement = await donnees(post(X, `/plateforme/organisations/${organisation.id}/abonnement`, { offre_id: offre.id, periodicite: 'MENSUEL' }), 'abonnement')
  const regler = () => post(X, `/plateforme/echeances/${abonnement.echeances[0].id}/regler`, { reglee_le: jour(0), reference: RUN })
  egal('période réglée', (await donnees(regler(), 'règlement')).etat, 'A_JOUR')
  statut('une échéance ne se règle pas deux fois', await regler(), 422)
  refus('limite de missions atteinte', await post('gestion', '/missions', { objet: 'X', destination: 'X', zone_code: 'INTERIEUR', date_depart: jour(0), date_retour: jour(0), ordres: [{ reference_om: `ABO-${RUN}`, agent_id: agents[0].id, role: 'PARTICIPANT', type_prise_en_charge: 'JOURNEE_COMPLETE' }] }), 'par mois', { contient: true })
  refus('module absent de l’offre', await post('finance', '/comptabilite/exports', { jusqu_au: jour(0) }), 'ne fait pas partie', { contient: true })
  statut('les paiements partis se suivent toujours', await get('finance', '/paiements/instructions'), 200)
  statut('l’organisation lit son abonnement', await get('superadmin', '/admin/abonnement'), 200)
  statut('l’exploitant ne voit aucun lot', await get(X, `/paiements/lots/${lot.id}/instructions`), 404)
  // L'organisation de démonstration retrouve son état de départ.
  await exiger(post(X, `/plateforme/organisations/${organisation.id}/abonnement/resilier`, { motif: 'Fin de la recette' }), 'résiliation')
  await exiger(put(X, `/plateforme/offres/${offre.id}`, { ...offre, actif: false }), 'offre retirée')
  await exiger(put('superadmin', CONNEXION, { ...saisie, secret_webhook: undefined, actif: false }), 'connexion désactivée')

  fedapay.arreter()
  terminer('Paiements par prestataire')
}
main().catch((e) => { console.error(e); process.exit(1) })

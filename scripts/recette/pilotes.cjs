#!/usr/bin/env node
/*
 * Critère de sortie du lot 1 : trois organisations, bâties sur trois modèles différents, mènent
 * chacune une mission de la demande au rapport validé — sur l'API réellement servie.
 *
 * Vérifie aussi, dans chacune : personne ne décide pour soi-même, l'ordre signé est figé et
 * vérifiable, l'avenant le remplace, le carnet ne montre aucun montant, et rien ne passe d'une
 * organisation à l'autre. Rejouable : chaque exécution crée ses propres missions.
 *   API_URL=http://127.0.0.1:8000 node scripts/recette/pilotes.cjs
 */
const { API, section, controle, egal, statut, refus, get, post, put, exiger, connecter, attendreApi, estPdf, terminer } = require('./lib.cjs')

/** Dates sans fuseau, comme les champs de date de l'interface. */
const jour = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10)
const RUN = Date.now().toString(36).toUpperCase()

const PILOTES = [
  { nom: 'Mairie (administration)', domaine: 'mairie.demo.test', zone: 'INTERIEUR', type: 'JOURNEE_COMPLETE', circuit: ['responsable', 'daf', 'direction'], reference: /^OM\/MDD\/\d{4}\/\d+$/ },
  { nom: 'PME de terrain', domaine: 'pme.demo.test', zone: 'NATIONAL', type: 'NUITEE', circuit: ['responsable'], reference: /^TSD-OM-\d{4}-\d+$/ },
  { nom: 'ONG', domaine: 'ong.demo.test', zone: 'NATIONAL', type: 'NUITEE', circuit: ['responsable', 'daf'], projet: true, reference: /^OM\/EPT\/\d{4}\/\d+$/ },
]

async function approuver(compte, demande, libelle) {
  const d = (await exiger(get(compte, `/demandes/${demande}`), libelle)).json.data
  controle(`${libelle} : son tour`, d.a_decider === true, d.etape_courante)
  return (await exiger(post(compte, `/demandes/${demande}/decider`, { decision: 'APPROUVEE' }), libelle)).json.data
}

async function mener(p) {
  section(`${p.nom} — connexions et référentiels`)
  const c = (nom) => `${nom}@${p.domaine}`
  for (const nom of ['agent', 'responsable', 'daf', 'direction']) await connecter(c(nom))
  const moi = (await exiger(get(c('agent'), '/auth/me'), 'profil')).json.data
  const refs = (await exiger(get(c('agent'), '/referentiels'), 'référentiels')).json.data
  controle('zones et prises en charge de l’organisation', refs.zones.some((z) => z.code === p.zone) && refs.types.some((t) => t.code === p.type))

  section(`${p.nom} — demande`)
  const saisie = {
    objet: `Recette pilote ${RUN}`, contexte: 'Suivi trimestriel des ouvrages.', destination: 'Parakou', zone_code: p.zone,
    date_depart: jour(-1), date_retour: jour(1), projet_id: null, moyen_transport: 'Véhicule de service', autres_frais: 0,
    participants: [{ agent_id: moi.agent_id, role: 'PARTICIPANT', type_prise_en_charge: p.type }],
    etapes: [{ lieu: 'Parakou', date_arrivee: jour(-1), date_depart: jour(1), activites: 'Visite des ouvrages', contact_nom: 'Chef d’antenne', contact_telephone: '+2290100000000' }],
    livrables: [{ intitule: 'Compte rendu de visite', echeance: jour(5) }],
  }
  const demande = (await exiger(post(c('agent'), '/demandes', saisie), 'création de la demande')).json.data
  controle('montant estimé au barème de l’organisation', demande.montant_estime > 0, demande.montant_estime)
  if (p.projet) {
    refus('modèle ONG : le projet est exigé avant l’envoi', await post(c('agent'), `/demandes/${demande.id}/soumettre`), 'exigé par le modèle', { contient: true })
    saisie.projet_id = refs.projets[0].id
    await exiger(put(c('agent'), `/demandes/${demande.id}`, saisie), 'rattachement au projet')
  }
  egal('demande envoyée', (await exiger(post(c('agent'), `/demandes/${demande.id}/soumettre`), 'envoi')).json.data.statut, 'SOUMISE')

  section(`${p.nom} — circuit : ${p.circuit.join(' → ')}`)
  statut('le demandeur ne décide pas pour lui-même', await post(c('agent'), `/demandes/${demande.id}/decider`, { decision: 'APPROUVEE' }), 403)
  let apres
  for (const nom of p.circuit) apres = await approuver(c(nom), demande.id, `accord de ${nom}`)
  egal('demande approuvée au terme du circuit', apres.statut, 'APPROUVEE')

  section(`${p.nom} — ordre émis`)
  const vue = async () => (await exiger(get(c('agent'), `/demandes/${demande.id}`), 'demande')).json.data.mission
  let mission = await vue()
  const ordre = mission.ordres[0]
  controle(`référence au format de l’organisation (${ordre.reference})`, p.reference.test(ordre.reference), ordre.reference)
  const premier = ordre.documents.find((x) => x.statut === 'VALIDE')
  const pdf = await get(c('agent'), `/documents/${premier.id}/pdf`)
  controle('ordre de mission en PDF', pdf.status === 200 && estPdf(pdf), `${pdf.status} ${pdf.type}`)
  const encore = await get(c('agent'), `/documents/${premier.id}/pdf`)
  controle('document figé : deux téléchargements identiques', encore.buffer.equals(pdf.buffer))
  const lire = async () => (await exiger(get(c('agent'), `/carnet/${mission.id}`), 'carnet')).json.data
  let carnet = await lire()
  egal('visas du circuit portés sur l’ordre', carnet.ordre.visas.length, p.circuit.length)
  controle('aucun montant dans le carnet', !/montant|taux|avance|reliquat/i.test(JSON.stringify(carnet)))
  const verifier = (lien) => get(null, new URL(lien).pathname)
  const v1 = carnet.ordre.verification
  egal('QR code : ordre valide, vérifié sans compte', (await exiger(verifier(v1), 'vérification')).json.data.etat, 'VALIDE')

  section(`${p.nom} — avenant`)
  const avenant = (await exiger(post(c('agent'), `/missions/${mission.id}/avenant`), 'ouverture de l’avenant')).json.data
  const modif = { ...saisie, date_retour: jour(2), motif: 'Une visite de plus demandée par l’antenne.' }
  modif.etapes = [{ ...saisie.etapes[0], date_depart: jour(2) }]
  await exiger(put(c('agent'), `/demandes/${avenant.id}`, modif), 'saisie de l’avenant')
  await exiger(post(c('agent'), `/demandes/${avenant.id}/soumettre`), 'envoi de l’avenant')
  for (const nom of p.circuit) apres = await approuver(c(nom), avenant.id, `avenant, accord de ${nom}`)
  carnet = await lire()
  egal('version 2 émise', [carnet.ordre.version, carnet.date_retour], [2, jour(2)])
  egal('l’ancien QR code annonce le remplacement', (await exiger(verifier(v1), 'vérification')).json.data.etat, 'REMPLACE')

  section(`${p.nom} — rapport`)
  // Le retour réel est aujourd'hui : on ne rend pas compte d'un jour à venir.
  const rapport = { depart_reel: jour(-1), retour_reel: jour(0), activites: 'Six ouvrages visités.', resultats: 'Cinq ouvrages conformes.', difficultes: null, recommandations: 'Reprendre l’ouvrage n° 4.' }
  await exiger(put(c('agent'), `/carnet/${mission.id}/rapport`, rapport), 'rédaction')
  egal('rapport envoyé', (await exiger(post(c('agent'), `/carnet/${mission.id}/rapport/soumettre`), 'envoi du rapport')).json.data.rapport.statut, 'SOUMIS')
  const file = (await exiger(get(c('responsable'), '/comptes-rendus?statut=SOUMIS'), 'rapports à valider')).json.data
  const aValider = file.find((r) => r.objet === saisie.objet)
  controle('le responsable le reçoit', Boolean(aValider))
  await exiger(post(c('responsable'), `/comptes-rendus/${aValider.id}/decider`, { decision: 'A_COMPLETER', commentaire: 'Précisez les ouvrages visités.' }), 'renvoi')
  await exiger(put(c('agent'), `/carnet/${mission.id}/rapport`, { ...rapport, activites: 'Ouvrages 1 à 6 visités.' }), 'complément')
  await exiger(post(c('agent'), `/carnet/${mission.id}/rapport/soumettre`), 'second envoi')
  egal('RAPPORT VALIDÉ', (await exiger(post(c('responsable'), `/comptes-rendus/${aValider.id}/decider`, { decision: 'VALIDE' }), 'validation')).json.data.rapport.statut, 'VALIDE')
  mission = await vue()
  egal('la demande porte le rapport validé', mission.rapport, 'VALIDE')
  return { agent: c('agent'), demande: demande.id, mission: mission.id, document: premier.id }
}

async function main() {
  console.log(`Trois organisations pilotes sur ${API} (exécution ${RUN})`)
  await attendreApi()
  const faits = []
  for (const p of PILOTES) faits.push(await mener(p))

  section('Cloisonnement entre les trois organisations')
  for (const [i, f] of faits.entries()) {
    const voisin = faits[(i + 1) % faits.length]
    for (const chemin of [`/demandes/${voisin.demande}`, `/carnet/${voisin.mission}`, `/documents/${voisin.document}/pdf`]) {
      statut(`${f.agent} ne voit pas ${chemin}`, await get(f.agent, chemin), 404)
    }
  }
  terminer('Trois organisations pilotes')
}
main().catch((e) => { console.error(e); process.exit(1) })

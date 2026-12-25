#!/usr/bin/env node
/*
 * Critères de sortie des lots 1 et 2 : trois organisations, bâties sur trois modèles différents,
 * mènent chacune une mission de la demande au rapport validé, puis au dossier clos — sur l'API
 * réellement servie, sans qu'aucune position ne soit jamais envoyée ni aucun appel fait sur place.
 *
 * Chacune constate l'arrivée à sa façon : attestation papier tamponnée (mairie), validation motivée
 * d'un responsable (PME), lien ouvert et signé par l'hôte (ONG).
 *
 * Vérifie aussi, dans chacune : personne ne décide pour soi-même, l'ordre signé est figé et
 * vérifiable, l'avenant le remplace, le carnet ne montre aucun montant, et rien ne passe d'une
 * organisation à l'autre. Rejouable : chaque exécution crée ses propres missions.
 *   API_URL=http://127.0.0.1:8000 node scripts/recette/pilotes.cjs
 */
const { API, PDF_FACTICE, section, controle, egal, statut, refus, get, post, put, exiger, connecter, envoyerFormulaire, attendreApi, estPdf, terminer } = require('./lib.cjs')

/** Dates sans fuseau, comme les champs de date de l'interface. */
const jour = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10)
/** Bienvenue HOUNSOU, missionnaire de chaque organisation pilote (PilotesSeeder). */
const TELEPHONE = '0197000102'
const RUN = Date.now().toString(36).toUpperCase()

const PILOTES = [
  { nom: 'Mairie (administration)', domaine: 'mairie.demo.test', zone: 'INTERIEUR', type: 'JOURNEE_COMPLETE', circuit: ['responsable', 'daf', 'direction'], presence: 'papier', reference: /^OM\/MDD\/\d{4}\/\d+$/ },
  { nom: 'PME de terrain', domaine: 'pme.demo.test', zone: 'NATIONAL', type: 'NUITEE', circuit: ['responsable'], presence: 'exception', reference: /^TSD-OM-\d{4}-\d+$/ },
  { nom: 'ONG', domaine: 'ong.demo.test', zone: 'NATIONAL', type: 'NUITEE', circuit: ['responsable', 'daf'], presence: 'visa', projet: true, reference: /^OM\/EPT\/\d{4}\/\d+$/ },
]

async function approuver(compte, demande, libelle) {
  const d = (await exiger(get(compte, `/demandes/${demande}`), libelle)).json.data
  controle(`${libelle} : son tour`, d.a_decider === true, d.etape_courante)
  return (await exiger(post(compte, `/demandes/${demande}/decider`, { decision: 'APPROUVEE' }), libelle)).json.data
}

/** Fichier PDF propre à cette exécution : une même pièce ne justifie pas deux dépenses. */
const piece = (nom) => ({ champ: 'fichier', nom: `${nom}.pdf`, type: 'application/pdf', contenu: Buffer.concat([PDF_FACTICE, Buffer.from(`% ${nom} ${RUN}\n`)]) })
const donnees = async (promesse, libelle) => (await exiger(promesse, libelle)).json.data

/** État signé par trois personnes, fichier MTN déposé, puis relevé de l'opérateur rapproché. */
async function regler(c, mission, tranche) {
  const etat = await donnees(post(c('superadmin'), `/missions/${mission}/etat/recapituler`, { tranche }), 'récapitulatif')
  await exiger(post(c('superadmin'), `/etats/${etat.id}/controler`), 'contrôle')
  await exiger(post(c('daf'), `/etats/${etat.id}/viser`), 'visa')
  await exiger(put(c('direction'), `/etats/${etat.id}/numero`, { numero: `${RUN}-${mission}-${tranche}` }), 'numéro')
  await exiger(post(c('direction'), `/etats/${etat.id}/approuver`), 'approbation')
  await exiger(post(c('finance'), '/paiements/lots/generer', { mission_id: mission, tranche, operateur: 'MTN' }), 'fichier MTN')
  const [lot] = await donnees(get(c('finance'), `/paiements/lots?mission_id=${mission}&tranche=${tranche}&operateur=MTN`), 'lots')

  const releve = `Numéro;Montant;Statut;Référence\n229${TELEPHONE};${lot.montant_total};Successful;TX-${RUN}-${lot.id}\n22901000000099;5000;Successful;AUTRE\n`
  const r = await donnees(envoyerFormulaire(c('finance'), `/paiements/lots/${lot.id}/releve`, {},
    [{ champ: 'fichier', nom: 'releve.csv', type: 'text/csv', contenu: Buffer.from(releve) }]), 'import du relevé')
  egal(`${tranche} : le relevé propose, sans rien régler`, [r.versements.map((v) => v.proposition), r.inconnues.length, r.lot.statut], [['PAYE'], 1, 'GENERE'])
  const fait = await donnees(post(c('finance'), `/paiements/lots/${lot.id}/rapprocher`, { releve_id: r.releve.id, decisions: [{ versement_id: r.versements[0].versement_id, paye: true }] }), 'rapprochement')
  egal(`${tranche} : versement confirmé par la décision`, fait.lot.statut, 'CONFIRME')
}

/** Arrivée constatée sans GPS ni réseau sur place, selon les moyens de chaque organisation. */
async function constater(p, c, mission, ordre) {
  const etatPassage = async () => (await donnees(get(c('agent'), `/carnet/${mission}`), 'carnet')).passages.map((x) => x.resultat)
  if (p.presence === 'exception') {
    statut('l’agent ne valide pas sa propre présence', await post(c('agent'), `/presences/ordres/${ordre}/valider`, { sens: 'ARRIVEE', date: jour(-1), motif: 'J’y étais' }), 403)
    await exiger(post(c('responsable'), `/presences/ordres/${ordre}/valider`, { sens: 'ARRIVEE', date: jour(-1), motif: 'Confirmé par téléphone avec l’antenne' }), 'validation motivée')
  } else if (p.presence === 'visa') {
    const visa = await donnees(post(c('responsable'), `/presences/missions/${mission}/visas`, { contact_nom: 'Chef d’antenne' }), 'lien d’accueil')
    const [chemin, jeton] = new URL(visa.lien).hash ? [new URL(visa.lien).pathname, new URL(visa.lien).hash.slice(1)] : []
    const acces = { organisation: chemin.split('/').pop(), jeton }
    const vue = await exiger(post(null, '/accueil/lire', acces), 'page de l’hôte')
    controle('l’hôte ne voit ni montant ni numéro', !/montant|avance|telephone|matricule/i.test(vue.text))
    await exiger(post(null, '/accueil/signer', { ...acces, nom: 'Chef d’antenne', fonction: 'Responsable d’antenne', ordres: [ordre], arrivee: jour(-1), depart: jour(0), certification: true }), 'signature de l’hôte')
    statut('attestation de l’hôte en PDF', await post(null, '/accueil/attestation', acces), 200)
  } else {
    controle('attestation papier à emporter', estPdf(await get(c('agent'), `/carnet/${mission}/attestation-vierge`)))
    const passage = await donnees(post(c('agent'), `/carnet/${mission}/passages`, { sens: 'ARRIVEE', date: jour(-1) }), 'signalement au retour')
    egal('sans position ni code, une pièce est attendue', passage.resultat, 'JUSTIFICATIF_REQUIS')
    await exiger(envoyerFormulaire(c('agent'), `/carnet/${mission}/passages/${passage.id}/piece`, {}, [piece('attestation-tamponnee')]), 'attestation jointe')
    await exiger(post(c('responsable'), `/presences/${passage.id}/decider`, { confirme: true, motif: 'Tampon lisible de l’antenne' }), 'constat')
  }
  controle('arrivée constatée sans GPS ni réseau', (await etatPassage()).includes('CORROBORE'))
  await exiger(post(c('responsable'), `/presences/ordres/${ordre}/attestation`), 'attestation versée au dossier')
}

/** Du rapport validé au dossier clos : avance, présence, dépense, liquidation, solde, clôture. */
async function clore(p, c, mission) {
  section(`${p.nom} — avance et présence`)
  await regler(c, mission, 'AVANCE')
  const dossier = () => donnees(get(c('daf'), `/dossiers/${mission}`), 'dossier')
  const ordre = (await dossier()).ordres[0].id
  await constater(p, c, mission, ordre)
  // Le bailleur de l'ONG exige une pièce : le rapport est déjà validé, elle se remet encore.
  for (const l of (await donnees(get(c('agent'), `/carnet/${mission}`), 'carnet')).livrables.filter((x) => x.exige_par && !x.fichier)) {
    refus('pièce du bailleur attendue', await post(c('daf'), `/dossiers/${mission}/clore`), l.intitule, { contient: true })
    await exiger(envoyerFormulaire(c('agent'), `/carnet/${mission}/livrables`, { livrable_id: l.id }, [piece('piece-du-bailleur')]), 'pièce du bailleur')
  }
  refus('constater la présence ne clôt rien', await post(c('daf'), `/dossiers/${mission}/clore`), 'liquidation', { contient: true })
  for (const x of (await dossier()).ordres[0].preuves) await exiger(post(c('finance'), `/preuves/${x.id}/accepter`), 'preuve acceptée')

  section(`${p.nom} — dépense et liquidation`)
  const depense = await donnees(envoyerFormulaire(c('agent'), `/carnet/${mission}/depenses`,
    { nature: 'CARBURANT', libelle: 'Plein du véhicule', date_depense: jour(-1), montant: 15000 }, [piece('facture')]), 'dépense déclarée')
  statut('l’agent ne vérifie pas sa dépense', await post(c('agent'), `/depenses/${depense.id}/verifier`, { accepte: true }), 403)
  egal('dépense retenue en partie', (await donnees(post(c('finance'), `/depenses/${depense.id}/verifier`, { accepte: true, montant_retenu: 12000, motif: 'Une ligne illisible' }), 'vérification')).statut, 'ACCEPTEE')
  const { compte } = await donnees(get(c('finance'), `/liquidations/ordres/${ordre}`), 'compte')
  egal('jours : quatre autorisés, deux réalisés selon le rapport', [compte.jours_prevus, compte.jours_proposes, compte.frais], [4, 2, 12000])
  const liquidation = await donnees(post(c('finance'), `/liquidations/ordres/${ordre}`, { jours_retenus: 3, observation: 'Retour de nuit, un jour de plus dû.' }), 'préparation')
  statut('qui prépare ne valide pas', await post(c('finance'), `/liquidations/${liquidation.id}/decider`, { valide: true }), 403)
  await exiger(post(c('daf'), `/liquidations/${liquidation.id}/decider`, { valide: true }), 'validation de la liquidation')
  const solde = (await dossier()).ordres[0].liquidation
  controle(`liquidation validée, solde de ${solde.solde} F`, solde.statut === 'VALIDEE' && solde.solde > 0 && solde.solde === solde.indemnites + 12000 - solde.avance, solde)

  section(`${p.nom} — solde et clôture`)
  await regler(c, mission, 'RELIQUAT')
  const clos = await donnees(post(c('daf'), `/dossiers/${mission}/clore`), 'clôture')
  egal('DOSSIER CLOS, empreinte intacte', [clos.restes, clos.cloture.intacte], [[], true])
  egal('réglé au franc près', clos.synthese.regle, clos.synthese.indemnites + clos.synthese.frais)
  controle('dossier complet en PDF', estPdf(await get(c('daf'), `/dossiers/${mission}/pdf`)))
  statut('un dossier clos ne reçoit plus rien', await post(c('agent'), `/carnet/${mission}/passages`, { sens: 'DEPART', date: jour(0) }), 422)
}

async function mener(p) {
  section(`${p.nom} — connexions et référentiels`)
  const c = (nom) => `${nom}@${p.domaine}`
  for (const nom of ['agent', 'responsable', 'finance', 'daf', 'direction', 'superadmin']) await connecter(c(nom))
  const moi = (await exiger(get(c('agent'), '/auth/me'), 'profil')).json.data
  const refs = (await exiger(get(c('agent'), '/referentiels'), 'référentiels')).json.data
  controle('zones et prises en charge de l’organisation', refs.zones.some((z) => z.code === p.zone) && refs.types.some((t) => t.code === p.type))

  section(`${p.nom} — demande`)
  const saisie = {
    objet: `Recette pilote ${RUN}`, contexte: 'Suivi trimestriel des ouvrages.', destination: 'Parakou', zone_code: p.zone,
    date_depart: jour(-1), date_retour: jour(1), projet_id: null, moyen_transport: 'Véhicule de service', autres_frais: 15000,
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
  await clore(p, c, mission.id)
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
    for (const chemin of [`/demandes/${voisin.demande}`, `/carnet/${voisin.mission}`, `/documents/${voisin.document}/pdf`, `/carnet/${voisin.mission}/depenses`]) {
      statut(`${f.agent} ne voit pas ${chemin}`, await get(f.agent, chemin), 404)
    }
    statut(`le dossier ${voisin.mission} reste chez le voisin`, await get(f.agent.replace('agent@', 'daf@'), `/dossiers/${voisin.mission}`), 404)
  }
  terminer('Trois organisations pilotes')
}
main().catch((e) => { console.error(e); process.exit(1) })

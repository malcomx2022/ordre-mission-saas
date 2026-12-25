#!/usr/bin/env node
/*
 * Critère de sortie du lot 4 : un deuxième pays s'ouvre une fois ses analyses consignées, et une
 * organisation y mène une mission de la demande au dossier clos — numéros, opérateur et devise de
 * ce pays, ordre en anglais, saisies faites sans réseau, dépense en euros, règles d'un bailleur.
 *
 * Le pays choisi, la Guinée, n'a rien en commun avec le Bénin : ni devise, ni opérateur, ni forme
 * de numéro. Les analyses consignées ici sont FICTIVES : le script prouve que l'application suit le
 * pays, pas que la plateforme peut légalement y servir quelqu'un. Rejouable.
 *   API_URL=http://127.0.0.1:8000 node scripts/recette/deuxieme-pays.cjs
 */
const { randomUUID } = require('crypto')
const { API, PDF_FACTICE, section, controle, egal, statut, refus, get, post, put, exiger, connecter, envoyerFormulaire, attendreApi, estPdf, terminer } = require('./lib.cjs')

const jour = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10)
const RUN = Date.now().toString(36)
const DOMAINE = `gn-${RUN}.demo.test`
const SECRET = `Recette-${RUN}-GN!7a`
const X = 'exploitant@demo.test'
const c = (nom) => `${nom}@${DOMAINE}`
/** Numéro fictif, au format du pays. */
const NUMERO = `62${String(Date.now() % 1e7).padStart(7, '0')}`
const donnees = async (promesse, libelle) => (await exiger(promesse, libelle)).json.data
const piece = (nom) => ({ champ: 'fichier', nom: `${nom}.pdf`, type: 'application/pdf', contenu: Buffer.concat([PDF_FACTICE, Buffer.from(`% ${nom} ${RUN}\n`)]) })

/** Premier accès : le mot de passe remis par un autre se remplace avant tout. */
async function premierAcces(email, motDePasse, definitif) {
  await connecter(email, motDePasse)
  await exiger(post(email, '/auth/mot-de-passe/changer', { current_password: motDePasse, password: definitif, password_confirmation: definitif }), `mot de passe de ${email}`)
  await connecter(email, definitif)
}

async function ouvrirPays() {
  section('Ouvrir un deuxième pays')
  await connecter(X)
  const etat = async () => (await donnees(get(X, '/plateforme/pays'), 'pays')).find((p) => p.code === 'GN')
  const organisation = { code: `guinee-${RUN}`, nom: 'Développement rural (démonstration)', sigle: 'DRG', pays: 'GN', modele: 'ONG', admin_name: 'Administration', admin_email: c('superadmin') }
  // Rejoué sur la même base, le pays peut être resté ouvert : on repart d'un pays fermé.
  if ((await etat()).ouvert) await exiger(post(X, '/plateforme/pays/GN/fermer', { motif: 'Nouvelle exécution de la recette' }), 'fermeture')
  refus('pays fermé : aucune organisation', await post(X, '/plateforme/organisations', organisation), 'n’est pas encore ouverte dans ce pays', { contient: true })
  statut('sans analyses, le pays ne s’ouvre pas', await post(X, '/plateforme/pays/GN/ouvrir', {}), 422)
  await exiger(post(X, '/plateforme/pays/GN/ouvrir', {
    juridique_par: 'Cabinet fictif', juridique_le: jour(-20), juridique_reference: `FICTIF-${RUN}`, securite_par: 'Auditeur fictif', securite_le: jour(-10),
    conclusions: 'Recette automatique : aucune analyse réelle n’a été faite.',
  }), 'ouverture')
  const pays = await etat()
  egal('pays ouvert, ses analyses gardées', [pays.ouvert, pays.historique[0].juridique_reference], [true, `FICTIF-${RUN}`])
  refus('un modèle propre au Bénin ne se transpose pas', await post(X, '/plateforme/organisations', { ...organisation, modele: 'ADMINISTRATION_BJ' }), 'Ce modèle ne convient pas au pays choisi.')
  return donnees(post(X, '/plateforme/organisations', organisation), 'création de l’organisation')
}

async function equiper(motDePasse) {
  section('Équiper l’organisation')
  const A = c('superadmin')
  await premierAcces(A, motDePasse, SECRET)
  const { pays } = await donnees(get(A, '/admin/parametres/application'), 'réglages')
  egal('devise et opérateurs du pays', [pays.devise, pays.operateurs.map((o) => o.code)], ['GNF', ['ORANGE', 'MTN']])

  const bailleur = await donnees(post(A, '/referentiels/bailleurs', { code: 'FONDS', libelle: 'Fonds fictif', natures: ['CARBURANT'], justificatif_obligatoire: true, pieces: ['Liste de présence signée'] }), 'bailleur')
  const projet = await donnees(post(A, '/referentiels/projets', { code: 'RURAL', libelle: 'Appui rural', bailleur_id: bailleur.id, budget: 50000000 }), 'projet')
  for (const [zone, taux] of [['NATIONAL', 400000], ['INTERNATIONAL', 900000]]) await exiger(post(A, '/baremes', { categorie: 'AGENT', zone_code: zone, type_prise_en_charge: 'NUITEE', taux_journalier: taux }), 'barème')

  const agent = (matricule, telephone, plus = {}) => post(A, '/agents', { nom: 'CAMARA', prenoms: matricule, matricule: `${matricule}-${RUN}`, categorie: 'AGENT', telephone, operateur: 'ORANGE', ...plus })
  statut('un numéro béninois est refusé', await agent('GN-0', '0197000102'), 422)
  statut('un opérateur absent du pays est refusé', await agent('GN-0', NUMERO, { operateur: 'MOOV' }), 422)
  const responsable = await donnees(agent('GN-1', `61${NUMERO.slice(2)}`), 'responsable')
  const missionnaire = await donnees(agent('GN-2', NUMERO, { responsable_id: responsable.id }), 'missionnaire')

  const comptes = [['agent', 'MISSIONNAIRE', missionnaire.id], ['responsable', 'RESPONSABLE', responsable.id], ['finance', 'AGENT_FINANCIER'], ['daf', 'DAF'], ['direction', 'DG']]
  for (const [nom, role, fiche] of comptes) await exiger(post(A, '/admin/users', { name: `Compte ${nom}`, email: c(nom), password: SECRET, role, fonction: nom, agent_id: fiche ?? null }), `compte ${nom}`)
  await Promise.all(comptes.map(([nom]) => premierAcces(c(nom), SECRET, `${SECRET}-${nom}`)))

  const { modeles } = await donnees(get(A, '/modeles-om'), 'modèles').then((d) => ({ modeles: d.modeles ?? d }))
  const m = modeles[0]
  await exiger(put(A, `/modeles-om/${m.id}`, { nom: m.nom, contenu: { ...(m.brouillon ?? m.publiee).contenu, langue: 'en' } }), 'modèle en anglais')
  await exiger(post(A, `/modeles-om/${m.id}/publier`), 'publication')
  egal('modèle d’ordre publié en anglais', ((await donnees(get(A, '/modeles-om'), 'modèles')).modeles ?? (await donnees(get(A, '/modeles-om'), 'modèles')))[0].publiee.contenu.langue, 'en')
  return { projet: projet.id, missionnaire: missionnaire.id }
}

async function autoriser({ projet, missionnaire }) {
  section('Demande préparée sans réseau, puis autorisée')
  const brouillon = { objet: `Deuxième pays ${RUN}`, destination: 'Kindia', zone_code: 'NATIONAL', date_depart: jour(-2), date_retour: jour(0), participants: [], etapes: [], livrables: [], cle_saisie: randomUUID() }
  const [d1, d2] = [await donnees(post(c('agent'), '/demandes', brouillon), 'brouillon'), await donnees(post(c('agent'), '/demandes', brouillon), 'brouillon rejoué')]
  egal('envoyé deux fois, un seul brouillon', d2.id, d1.id)
  const saisie = {
    ...brouillon, contexte: 'Suivi des ouvrages.', projet_id: projet, autres_frais: 1500000,
    participants: [{ agent_id: missionnaire, role: 'PARTICIPANT', type_prise_en_charge: 'NUITEE' }],
    etapes: [{ lieu: 'Kindia', date_arrivee: jour(-2), date_depart: jour(0), activites: 'Visite', contact_nom: 'Chef d’antenne' }],
  }
  delete saisie.cle_saisie
  await exiger(put(c('agent'), `/demandes/${d1.id}`, saisie), 'demande complétée')
  await exiger(post(c('agent'), `/demandes/${d1.id}/soumettre`), 'envoi')
  for (const nom of ['responsable', 'daf']) await exiger(post(c(nom), `/demandes/${d1.id}/decider`, { decision: 'APPROUVEE' }), `accord de ${nom}`)
  const { mission } = await donnees(get(c('agent'), `/demandes/${d1.id}`), 'demande')
  controle('ordre émis en PDF', estPdf(await get(c('agent'), `/documents/${mission.ordres[0].documents[0].id}/pdf`)))
  controle('attestation à faire signer, en anglais', estPdf(await get(c('agent'), `/carnet/${mission.id}/attestation-vierge?langue=en`)))
  return { mission: mission.id, ordre: mission.ordres[0].id }
}

/** État signé, fichier de l'opérateur du pays, relevé rapproché. */
async function regler(mission, tranche) {
  const etat = await donnees(post(c('superadmin'), `/missions/${mission}/etat/recapituler`, { tranche }), 'récapitulatif')
  await exiger(post(c('superadmin'), `/etats/${etat.id}/controler`), 'contrôle')
  await exiger(post(c('daf'), `/etats/${etat.id}/viser`), 'visa')
  await exiger(put(c('direction'), `/etats/${etat.id}/numero`, { numero: `${RUN}-${tranche}` }), 'numéro')
  await exiger(post(c('direction'), `/etats/${etat.id}/approuver`), 'approbation')
  await exiger(post(c('finance'), '/paiements/lots/generer', { mission_id: mission, tranche, operateur: 'ORANGE' }), 'fichier Orange')
  const [lot] = await donnees(get(c('finance'), `/paiements/lots?mission_id=${mission}&tranche=${tranche}&operateur=ORANGE`), 'lots')
  const releve = `Numéro;Montant;Statut;Référence\n224${NUMERO};${lot.montant_total};Successful;OM-${RUN}-${lot.id}\n`
  const r = await donnees(envoyerFormulaire(c('finance'), `/paiements/lots/${lot.id}/releve`, {}, [{ champ: 'fichier', nom: 'releve.csv', type: 'text/csv', contenu: Buffer.from(releve) }]), 'relevé')
  egal(`${tranche} : l’indicatif du pays est reconnu dans le relevé`, r.versements.map((v) => v.proposition), ['PAYE'])
  await exiger(post(c('finance'), `/paiements/lots/${lot.id}/rapprocher`, { releve_id: r.releve.id, decisions: [{ versement_id: r.versements[0].versement_id, paye: true }] }), 'rapprochement')
  return lot.montant_total
}

async function terrain(mission, ordre) {
  section('Saisies faites sans réseau')
  const saisi_le = new Date(Date.now() - 26 * 3600000).toISOString()
  const passage = { sens: 'ARRIVEE', date: jour(-2), cle_saisie: randomUUID(), hors_connexion: true, saisi_le }
  const p1 = await donnees(post(c('agent'), `/carnet/${mission}/passages`, passage), 'passage')
  const p2 = await donnees(post(c('agent'), `/carnet/${mission}/passages`, passage), 'passage rejoué')
  egal('envoyé deux fois, un seul passage', p2.id, p1.id)
  controle('déclaré hors connexion : les deux heures sont gardées', p1.hors_connexion && Math.abs(new Date(p1.declare_le) - new Date(saisi_le)) < 1500 && new Date(p1.enregistre_le) - new Date(saisi_le) > 25 * 3600000, p1)
  controle('jamais présenté comme vérifié', p1.resultat !== 'CORROBORE', p1.resultat)
  statut('une heure à venir est refusée', await post(c('agent'), `/carnet/${mission}/passages`, { ...passage, cle_saisie: randomUUID(), saisi_le: new Date(Date.now() + 7200000).toISOString() }), 422)
  await exiger(post(c('responsable'), `/presences/ordres/${ordre}/valider`, { sens: 'ARRIVEE', date: jour(-2), motif: 'Confirmé par téléphone avec l’antenne' }), 'validation motivée')
  await exiger(post(c('responsable'), `/presences/ordres/${ordre}/attestation`), 'attestation versée')

  const rapport = { depart_reel: jour(-2), retour_reel: jour(0), activites: 'Six ouvrages visités.', resultats: 'Cinq conformes.', difficultes: null, recommandations: null }
  const enLigne = await donnees(put(c('agent'), `/carnet/${mission}/rapport`, { ...rapport, version: 0 }), 'rapport')
  const horsLigne = { ...rapport, activites: 'Texte écrit sans réseau.', hors_connexion: true, saisi_le }
  statut('le rapport écrit ailleurs n’est pas écrasé', await put(c('agent'), `/carnet/${mission}/rapport`, { ...horsLigne, version: 0, cle_saisie: randomUUID() }), 409)
  const garde = await donnees(put(c('agent'), `/carnet/${mission}/rapport`, { ...horsLigne, version: enLigne.rapport.version, cle_saisie: randomUUID() }), 'version choisie')
  egal('la personne a choisi sa version', [garde.rapport.activites, garde.rapport.hors_connexion], [horsLigne.activites, true])
  await exiger(post(c('agent'), `/carnet/${mission}/rapport/soumettre`), 'envoi du rapport')
  const [cr] = await donnees(get(c('responsable'), '/comptes-rendus?statut=SOUMIS'), 'comptes rendus')
  await exiger(post(c('responsable'), `/comptes-rendus/${cr.id}/decider`, { decision: 'VALIDE' }), 'rapport validé')
}

async function depenser(mission, ordre) {
  section('Dépense en euros et règles du bailleur')
  const declarer = (nature, libelle, plus) => envoyerFormulaire(c('agent'), `/carnet/${mission}/depenses`, { nature, libelle, date_depense: jour(-1), ...plus }, [piece(libelle)])
  refus('sans cours enregistré, rien n’est converti', await declarer('CARBURANT', 'Plein', { devise: 'EUR', montant_origine: '50.00', montant: 1 }), 'Aucun cours n’est enregistré pour EUR', { contient: true })
  await exiger(post(c('finance'), '/taux-change', { devise: 'EUR', taux: '9350.5', date_effet: jour(-5), source: 'Cours fictif de la recette' }), 'cours')
  const plein = await donnees(declarer('CARBURANT', 'Plein', { devise: 'EUR', montant_origine: '50.00', montant: 1 }), 'dépense en euros')
  egal('converti au cours du jour, par le serveur', [plein.montant, plein.devise_origine, Number(plein.montant_origine), Number(plein.taux)], [467525, 'EUR', 50, 9350.5])
  const repas = await donnees(declarer('AUTRE', 'Location de salle', { montant: 200000 }), 'dépense hors financement')
  for (const d of [plein, repas]) await exiger(post(c('finance'), `/depenses/${d.id}/verifier`, { accepte: true, montant_retenu: d.montant }), 'vérification')
  const { depenses } = await donnees(get(c('finance'), `/liquidations/ordres/${ordre}`), 'compte')
  egal('remboursées toutes deux, imputées selon les règles', ['CARBURANT', 'AUTRE'].map((n) => depenses.find((d) => d.nature === n)).map((d) => [d.statut, d.charge]), [['ACCEPTEE', 'BAILLEUR'], ['ACCEPTEE', 'ORGANISATION']])
}

async function clore(mission, ordre, avance) {
  section('Liquidation, solde et clôture')
  const l = await donnees(post(c('finance'), `/liquidations/ordres/${ordre}`, { jours_retenus: 3 }), 'liquidation')
  await exiger(post(c('daf'), `/liquidations/${l.id}/decider`, { valide: true }), 'validation')
  const dossier = () => donnees(get(c('daf'), `/dossiers/${mission}`), 'dossier')
  for (const x of (await dossier()).ordres[0].preuves) await exiger(post(c('finance'), `/preuves/${x.id}/accepter`), 'preuve')
  const solde = await regler(mission, 'RELIQUAT')
  egal('avance et solde font le compte exact', avance + solde, 3 * 400000 + 467525 + 200000)
  refus('le bailleur attend sa pièce', await post(c('daf'), `/dossiers/${mission}/clore`), 'Liste de présence signée', { contient: true })
  const { livrables } = await donnees(get(c('agent'), `/carnet/${mission}`), 'carnet')
  await exiger(envoyerFormulaire(c('agent'), `/carnet/${mission}/livrables`, { livrable_id: livrables.find((x) => x.intitule === 'Liste de présence signée').id }, [piece('presence')]), 'pièce remise')
  const clos = await donnees(post(c('daf'), `/dossiers/${mission}/clore`), 'clôture')
  egal('DOSSIER CLOS DANS LE DEUXIÈME PAYS', [clos.restes, clos.cloture.intacte], [[], true])
  controle('dossier en PDF', estPdf(await get(c('daf'), `/dossiers/${mission}/pdf`)))

  section('Restitution')
  const [v] = await donnees(get(c('daf'), '/rapports/bailleurs'), 'ventilation')
  egal('imputé au bailleur, laissé à l’organisation, reste au budget', [v.impute, v.organisation, v.reste], [1667525, 200000, 50000000 - 1667525])
  const a = await donnees(get(c('daf'), '/analyses'), 'analyses')
  egal('prévu et réalisé', [a.arretees, a.realise], [1, 1867525])
}

async function main() {
  console.log(`Deuxième pays sur ${API} (exécution ${RUN})`)
  await attendreApi()
  const { mot_de_passe: motDePasse } = await ouvrirPays()
  const contexte = await equiper(motDePasse)
  const { mission, ordre } = await autoriser(contexte)
  section('Avance par l’opérateur du pays')
  const avance = await regler(mission, 'AVANCE')
  await terrain(mission, ordre)
  await depenser(mission, ordre)
  await clore(mission, ordre, avance)

  section('Étanchéité et fermeture')
  await connecter('daf@ong.demo.test')
  statut('une organisation du Bénin ne voit pas ce dossier', await get('daf@ong.demo.test', `/dossiers/${mission}`), 404)
  await exiger(post(X, '/plateforme/pays/GN/fermer', { motif: 'Fin de la recette' }), 'fermeture')
  statut('pays fermé : l’organisation en place continue', await get(c('daf'), `/dossiers/${mission}`), 200)
  terminer('Deuxième pays')
}
main().catch((e) => { console.error(e); process.exit(1) })

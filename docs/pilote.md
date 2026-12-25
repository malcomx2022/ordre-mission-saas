# Préparer et conduire le pilote

Trois organisations de nature différente, suivies de près, avec de vraies missions. Les paiements passent par les
fichiers MTN et Moov : aucun prestataire n'est nécessaire.

## 1. À réunir avant l'installation

| Quoi | Précision |
|------|-----------|
| Un serveur Linux | Point de départ : 2 processeurs, 4 Go de mémoire, 40 Go de disque. Docker et son module *compose* installés. Ports 80 et 443 ouverts, et eux seuls en plus de SSH |
| Un nom de domaine | Un enregistrement **A** vers le serveur. Pas d'enregistrement AAAA (IPv6) : selon la configuration de Docker, tous les visiteurs y prendraient la même adresse et partageraient la même limite de connexion |
| Un service d'envoi d'e-mails | Serveur, port, identifiant, mot de passe, et domaine d'expédition autorisé chez lui (SPF, DKIM). Sans lui, ni invitation ni mot de passe oublié |
| Un lieu de copie extérieur | Chez un autre hébergeur que le serveur, pour les archives |
| Un coffre de mots de passe | Pour la phrase des archives, qui ne doit pas rester seulement sur le serveur |
| Une surveillance externe | N'importe quel service qui appelle une adresse toutes les 5 minutes et prévient par SMS ou e-mail |

**Avant toute donnée réelle**, à faire valider par des personnes compétentes dans le pays :

- l'analyse juridique : valeur des ordres et signatures électroniques, règles de paiement, conservation des pièces ;
- la protection des données personnelles : formalités auprès de l'autorité du pays, lieu d'hébergement, information des
  agents (identité, matricule, téléphone, position ponctuelle), contrat avec chaque organisation, durées de conservation ;
- une revue de sécurité indépendante.

## 2. Installer

```bash
git clone https://github.com/malcomx2022/ordre-mission-saas.git
cd ordre-mission-saas/deploiement
./om installer
```

Le script pose ses questions, construit les images, crée la base et ses deux comptes, obtient le certificat HTTPS, envoie un
message d'essai et affiche **une seule fois** votre mot de passe d'exploitant et la phrase des archives. Il s'arrête si un
réglage n'est pas digne d'une production. Une fois un point corrigé dans `application.env` : `./om appliquer`, puis
`./om artisan plateforme:installer` si le compte n'a pas encore été créé (la phrase des archives est dans `archive.cle`).

Ensuite :

1. Connectez-vous, changez le mot de passe, activez la double authentification, rangez les codes de secours.
2. Rangez la phrase des archives dans le coffre.
3. Mettez `https://votre-domaine/up` sous surveillance : cette adresse répond en erreur si l'application, la file d'attente
   ou le planificateur s'arrêtent.
4. Programmez l'archive quotidienne et sa copie (`crontab -e`) :

```cron
30 2 * * * cd /chemin/ordre-mission-saas/deploiement && ./om archiver >> archives.log 2>&1 && rclone copy archives distant:ordre-mission
```

`rclone` n'est qu'un exemple. Les archives du serveur s'effacent après 30 jours (`ARCHIVES_JOURS`).

5. **Restaurez une archive sur un autre serveur avant d'ouvrir** : une sauvegarde jamais restaurée n'en est pas une.
   Sur un serveur vide : `DOMAINE=essai.exemple.tld ./om restaurer <archive>`, puis entrez la phrase. Cette copie contient de
   vraies données et enverrait de vrais e-mails : arrêtez-la et effacez-la après le contrôle (`docker compose down -v`).

## 3. Préparer chaque organisation

À demander avant la première réunion :

- identité : nom, sigle, logo, coordonnées, couleur ;
- agents : `docs/modele-import-agents.xlsx` rempli, avec les numéros Mobile Money et les opérateurs ;
- barème signé en vigueur : catégories, zones, montants ;
- circuit d'approbation réel : qui autorise, qui engage le budget, qui signe, qui remplace en cas d'absence ;
- modèle d'ordre de mission et mentions obligatoires ;
- règles : part d'avance, délai de remise du rapport, pièces exigées, règles des bailleurs ;
- compte émetteur MTN ou Moov, et un relevé récent de chaque opérateur ;
- un référent, et les personnes tenant les rôles sensibles (elles ont besoin d'une application d'authentification).

Puis, dans l'ordre : *Plateforme › Organisations* (création, avec son modèle de départ) ; avec l'administrateur client,
*Paramètres*, *Référentiels*, barème, *Circuit d'approbation*, *Modèles d'ordre* ; import des agents et responsable de
chacun ; invitations. L'ouverture d'un autre pays que celui d'origine suit [docs/pays-devises.md](pays-devises.md).

**Contrôle à blanc**, avec l'organisation, sur une mission fictive au montant minime : demande, approbations, ordre signé et QR,
passage, rapport, justificatifs, validation, fichier de paiement, relevé, clôture. Comparez l'indemnité calculée à celle que
la comptabilité aurait établie, et faites accepter un premier fichier par l'opérateur : ses formats réels n'ont encore
jamais été éprouvés.

## 4. Déroulé proposé

| Étape | Durée indicative | Contenu |
|-------|------------------|---------|
| Préparation | 2 semaines | Installation, restauration d'essai, données, contrôle à blanc |
| Première organisation | 3 semaines | 5 à 10 missions, **en double** avec la procédure habituelle, qui fait foi |
| Trois organisations | 6 semaines | Missions courantes ; point hebdomadaire de 30 minutes avec chaque référent |
| Bilan | 1 semaine | Mesures, prix, décision |

Formation, par rôle et sur ses propres données : agents (45 min : demande, carnet, passage, rapport, installation sur le
téléphone, saisie hors connexion), approbateurs (30 min), finances (1 h 30 : états, fichiers, relevés, liquidation),
administrateur (1 h).

**On ouvre une organisation si** la restauration d'essai a réussi, la surveillance prévient réellement, le contrôle à blanc
donne les montants attendus, et chaque rôle sensible a sa double authentification et son remplaçant.

**On suspend si** une organisation voit une donnée d'une autre, un paiement part en double ou au mauvais numéro, un document
signé change, ou une archive ne se restaure plus. La procédure habituelle reprend alors aussitôt.

## 5. Ce qu'on mesure

Relevez la situation **avant** le pilote, sinon aucun gain ne sera démontrable.

| Indicateur | Où |
|------------|----|
| Délai moyen d'approbation, délai de liquidation, prévu et réalisé | *Rapports › Analyses* |
| Missions clôturées avec rapport ; dossiers aux justificatifs conformes | *Dossiers* |
| Taux de rapprochement automatique | import d'un relevé : lignes rapprochées sans intervention |
| Taux d'échec et de doublon de paiement | états de paiement |
| Part des passages sans position (QR, visa, attestation) | présences |
| Temps de création d'un ordre | chronométré avec 5 utilisateurs, au début et à la fin |
| Coût de service par client | serveur, e-mails, heures d'assistance notées par organisation |
| Volonté de payer | au bilan, plusieurs niveaux de prix présentés aux trois organisations |

Conversion, rétention et marge ne se lisent qu'après le pilote.

## 6. Exploiter

| Besoin | Commande |
|--------|----------|
| Tout va bien ? | `./om etat` |
| Journaux | `./om journaux app` (`file`, `planificateur`, `web`, `base`) |
| Nouvelle version | `./om mettre-a-jour` : construit, sauvegarde, met en pause, migre, contrôle, rouvre |
| L'annuler | `./om revenir` : version **et données** d'avant la mise à jour ; les saisies faites depuis sont perdues |
| Changer un réglage | modifier `application.env`, puis `./om appliquer` |

La plateforme écrit aussi d'elle-même à l'exploitant, une fois par jour et par anomalie : file ou planificateur arrêtés, sauvegarde
de plus de 26 heures, tâches en échec, disque presque plein. Si les e-mails sont eux-mêmes en panne, seule la
surveillance externe prévient.

### Incidents

| Incident | Que faire |
|----------|-----------|
| Site injoignable | `./om etat`, `./om journaux web` ; vérifier le domaine et les ports |
| Paiement « en vérification » | **Ne pas le relancer** : sans réponse n'est pas échec. Attendre le suivi, ou vérifier chez l'opérateur |
| Fichier refusé par l'opérateur | Conserver le fichier et le motif, ne pas le corriger à la main |
| Serveur perdu | Serveur neuf, `./om restaurer <archive>`, domaine redirigé. Perte possible : les saisies depuis la dernière archive. Rapprocher les paiements du jour avant d'en émettre |
| Compte compromis | Désactiver le compte, réinitialiser son mot de passe et sa double authentification, relire le journal d'audit |
| Fuite de données | Suspendre, conserver les journaux, prévenir les organisations et l'autorité compétente dans les délais du pays |

## 7. Fin du pilote

Chaque organisation choisit : continuer, ou partir. À celle qui part, remettez ses documents signés, pièces, états et exports
comptables avant toute suspension. La suppression complète d'une seule organisation n'est pas automatisée, et ses données restent
dans les archives jusqu'à leur expiration : écrivez-le dans le contrat.

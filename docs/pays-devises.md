# Pays, devises, bailleurs et langues

## Ouvrir un pays

L'application connaît des **profils de pays** (`backend/config/pays.php`) : devise, indicatif, forme des numéros, opérateurs Mobile Money,
fuseau, villes. Un profil ne suffit pas à y travailler. Le pays d'origine (`PAIEMENT_PAYS`) est ouvert d'office ; pour chaque autre,
l'exploitant ouvre *Plateforme › Pays* et consigne :

- l'**analyse juridique** : qui l'a rendue, quand, sous quelle référence ;
- l'**analyse de sécurité** : qui, quand ;
- les conclusions et les conditions à respecter.

L'application garde la trace de ces analyses. **Elle ne les fait pas et ne vérifie pas leur contenu** : protection des données,
hébergement, signature, archivage et droit du travail relèvent de personnes compétentes dans chaque pays.

Fermer un pays arrête les inscriptions ; les organisations qui y travaillent continuent. Le pays d'une organisation se choisit à sa création.

### Avant le premier client d'un pays

Les profils livrés viennent de sources publiques et **n'ont pas été éprouvés sur place**. À vérifier avec le premier pilote :
forme des numéros, liste et préfixes des opérateurs, villes. Quand aucun préfixe n'est connu, l'opérateur se choisit à la main.

Les fichiers de paiement MTN et Moov du Bénin suivent le format exigé par ces opérateurs. Ailleurs, l'application produit une **liste
neutre** (`.xlsx` : nom, numéro, montant, devise, référence) : le format attendu par l'opérateur reste à obtenir de lui.
Le paiement par prestataire n'est proposé que pour les opérateurs que le connecteur couvre.

Une devise à centimes ne peut pas être celle d'une organisation : les montants sont des entiers.

## Dépenses en devise étrangère

La personne déclare le montant et la devise de sa facture. Le serveur convertit au dernier cours connu **à la date de la dépense**, puis fige
montant d'origine, cours, date et source. Un cours modifié ensuite ne change aucune dépense déjà déclarée.

- L'euro a une parité fixe avec le franc CFA : aucun cours à saisir.
- Les autres cours s'enregistrent dans *Cours des devises*, avec leur source. **Sans cours, la dépense est refusée** plutôt que convertie au hasard.
- L'arrondi (au plus proche, au-dessus ou en dessous, et son pas) se règle dans *Paramètres*.

Barèmes, avances, états et paiements restent dans la devise de l'organisation.

## Bailleurs

*Référentiels › Bailleurs* : natures de dépense financées, justificatif obligatoire, prise en charge des indemnités, pièces exigées, consignes.
Un projet désigne son bailleur et, s'il y en a un, son budget et ses dates.

**Rembourser et imputer sont deux décisions.** Une dépense hors des règles du bailleur reste remboursée à la personne si le vérificateur
la retient, mais à la charge de l'organisation, avec le motif. Le vérificateur peut écarter une dépense du financement, jamais l'y forcer.
Les pièces exigées s'ajoutent aux livrables de la mission ; le dossier ne se clôt pas sans elles, et une pièce manquante se remet même après la validation du rapport.

*Rapports › Bailleurs* donne, par projet, l'imputé, ce qui reste à l'organisation, l'encours et le solde du budget, puis le détail à exporter en `.xlsx`.

## Analyses

*Rapports › Analyses* compare prévu et réalisé (missions entièrement liquidées), mesure les délais et liste les dépenses par nature.

Les **signalements** relèvent des faits : dépenses identiques, montant très au-dessus de l'habitude, dépense datée hors de la mission,
rapport contredit par un passage constaté.
Ils ne bloquent rien et n'accusent personne ; la comptabilité examine et note sa conclusion. Ce sont des règles fixes, sans IA.

## Langues

L'interface de gestion est en français. Existent aussi en anglais et en portugais :

- l'**ordre de mission** : langue choisie dans *Modèles d'ordre* ; les rubriques sont traduites, pas ce que vous saisissez (titre, mentions, objet) ;
- la **page de vérification** d'un ordre et la **page de l'hôte**, qui suivent la langue du navigateur ;
- l'**attestation de passage**, signée en ligne ou à imprimer.

Textes du serveur : `backend/resources/lang/{en,pt}.json` ; des pages publiques : `frontend/src/utils/langue.ts`. Un test échoue si une
traduction manque. **À faire relire par une personne dont c'est la langue** avant le premier usage officiel.

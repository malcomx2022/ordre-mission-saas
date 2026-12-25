# Le parcours d'une mission

De la demande au rapport validé. La suite, de la présence sur place au dossier clos : [du terrain au dossier clos](terrain-finance.md).

| Étape | Qui | Écran |
|-------|-----|-------|
| Demande : objet, dates, personnes, itinéraire, livrables | le demandeur | *Mes demandes* |
| Décisions successives : approuver, renvoyer pour correction, refuser | les approbateurs du circuit | *À approuver* |
| Ordre de mission émis, un par personne, avec QR code | automatique, à la dernière approbation | *Carnet de mission* |
| Avenant : dates, lieu, itinéraire, avec un motif | le demandeur ; il suit le même circuit | la demande |
| Rapport et livrables | les personnes en mission | *Carnet de mission* |
| Validation du rapport, ou demande de complément | le responsable | *Rapports à valider* |

## Règles tenues par le serveur

- **Personne ne décide pour soi-même**, ni directement ni par délégation. Autoriser la mission, valider le travail et payer
  sont des décisions distinctes.
- **Le circuit publié est figé** : une demande déjà partie garde le sien ; une modification vaut pour les suivantes.
- **Un ordre émis ne change plus.** L'avenant approuvé émet une version suivante ; le QR code de l'ancienne annonce qu'elle est remplacée.
- Une avance déjà engagée n'est pas recalculée par un avenant : l'écart passe au reliquat.
- Deux missions aux mêmes dates pour une même personne déclenchent une **alerte**, pas un blocage.
- La page publique de vérification dit si l'ordre est valable, sans donner aucun montant.

## Ce que chaque organisation règle

Rien n'est propre à une administration ou à un pays dans le code : quatre modèles de départ (administration béninoise,
PME de terrain, ONG, bureau d'études) sont proposés à la création, puis librement modifiés.

- *Référentiels* : catégories, zones, prises en charge, centres de coûts, projets, sites, véhicules.
- *Circuit d'approbation* : étapes par responsable, profil ou personne ; conditions de montant, de zone ou de projet ; essai avant publication.
- *Modèles d'ordre* : titre, numérotation, rubriques, champs exigés, mentions ; aperçu PDF, versions.
- *Barème* : vide à l'inscription. Sans taux, l'envoi d'une demande est refusé plutôt que calculé à zéro.

## Sur le téléphone

L'application s'installe depuis le navigateur (bouton *Installer* de *Mon profil*), en HTTPS. Sans réseau, elle rouvre le carnet et les
ordres **déjà consultés**, QR code compris, et indique la date de la copie. Elle ne conserve aucun montant, efface ses copies à la
déconnexion et après 30 jours.

Trois saisies se font aussi sans réseau : **signaler un passage**, **écrire son rapport**, **préparer une demande** (l'essentiel : objet,
destination, dates). Elles restent sur l'appareil, sous *En attente d'envoi*, et partent au retour du réseau, application ouverte.

- Un passage saisi sans réseau est marqué **déclaré hors connexion** : l'heure du téléphone figure à côté de l'heure de réception, et il
  n'est jamais tenu pour vérifié d'office. La position ne se joint qu'en ligne.
- Un envoi interrompu se rejoue sans doublon.
- Un rapport modifié entre-temps n'est pas écrasé : la personne choisit la version à garder.
- Une saisie refusée reste affichée avec son motif. Au bout de 30 jours, ou à la déconnexion après avertissement, elle est effacée.
- Dépenses, pièces jointes, livrables et envoi du rapport pour validation demandent le réseau.

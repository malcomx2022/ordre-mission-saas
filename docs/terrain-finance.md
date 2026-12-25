# Du terrain au dossier clos

Suite du [parcours d'une mission](parcours-mission.md) : constater la présence, vérifier les dépenses, liquider, régler, clore.

| Étape | Qui | Écran | Permission |
|-------|-----|-------|------------|
| Signaler l'arrivée, joindre une attestation | la personne en mission | *Carnet de mission* | `carnet.consulter` |
| Attester le passage par un lien, sans compte | l'hôte | page reçue `/accueil/{organisation}` | aucune |
| Constater, écarter, valider sans autre preuve | un responsable | *Présences* | `presences.valider` |
| Déclarer une dépense | la personne en mission | *Carnet de mission* | `carnet.consulter` |
| Vérifier une dépense, préparer la liquidation | la comptabilité | *Dépenses*, *Liquidations* | `depenses.verifier` |
| Autoriser un dépassement, valider la liquidation, clore | la direction financière ou générale | *Dépenses*, *Liquidations*, *Dossiers de mission* | `liquidations.valider` |
| Importer le relevé de l'opérateur et décider | la comptabilité | *Rapprochement* | `paiements.confirmer` |

Consulter les comptes et les dossiers demande `liquidations.consulter`.

## Quatre décisions séparées

Autoriser la mission, constater la présence, valider le travail et payer sont quatre décisions distinctes ; aucune n'entraîne la suivante.
Personne ne constate, ne vérifie ni ne valide pour une mission à laquelle il prend part. Qui prépare une liquidation ne la valide pas,
même avec tous les droits.

## Constater la présence

| Moyen | Résultat |
|-------|----------|
| Code temporaire affiché sur place (QR code ou saisie), le jour même et pour ce lieu | constaté |
| Lien remis par un responsable, signé par l'hôte | constaté |
| Lien remis par la personne en mission elle-même | à vérifier |
| Position proche du site prévu et assez précise | constaté |
| Position éloignée, imprécise, ou site sans coordonnées | à vérifier |
| Signalement seul | à justifier : attestation, lien ou validation |
| Validation motivée d'un responsable | constaté |

**Sans GPS ni réseau.** La personne emporte la *feuille à faire signer* (PDF), la fait tamponner, puis au retour signale son arrivée à sa vraie date
et joint la feuille. Si elle n'a rien pu rapporter, ou n'a pas de compte, un responsable valide avec un motif. *Présences › Missions en cours*
montre les missions sans arrivée constatée, y compris celles dont personne n'a rien signalé.

Une arrivée constatée permet de verser l'attestation aux [preuves de mission](preuves-mission.md) ; la comptabilité l'examine comme une autre.

### Position : une collecte limitée

- Coupée par défaut. L'organisation l'active dans *Paramètres › Présence* ; informez d'abord les agents.
- Une seule mesure, au moment du signalement, si la personne coche la case. Jamais de suivi. Un refus n'empêche rien.
- Les coordonnées ne sont montrées qu'à qui constate ; elles n'apparaissent ni au carnet, ni au journal d'audit.
- Elles s'effacent chaque nuit après la durée réglée (90 jours par défaut) par `presence:effacer-positions`, que lance le planificateur. Seule la distance au site demeure.
- La personne peut contester un constat ; il revient alors à l'examen.

Les coordonnées et le périmètre d'un site se règlent dans *Référentiels › Sites*.

## Dépenses et liquidation

- Une dépense porte une pièce, ou l'explication de son absence. Un même fichier ne justifie pas deux dépenses.
- La comptabilité retient tout, partie (avec un motif) ou rien. Au-delà des frais approuvés dans la demande, une **autre personne** autorise.
- La liquidation demande : rapport validé, dépenses décidées, avance réglée.

```
solde = indemnités des jours retenus + dépenses retenues − avance versée
```

- Une mission plus courte réduit les jours payés ; plus longue, elle n'ajoute rien : seul un avenant étend l'autorisation. S'écarter des jours du rapport demande une observation.
- La validation reporte le solde dans le **reliquat** de l'ordre. L'avance engagée ne change pas ; un solde négatif devient un trop-perçu à recouvrer.
- Le paiement garde son [circuit](circuits-validation.md) : preuve acceptée, état signé, fichier de l'opérateur.
- Une liquidation validée s'annule avec un motif tant que son solde n'est ni signé dans un état, ni payé, ni recouvré.

Les ordres établis **hors de la plateforme** gardent leur circuit antérieur, sans liquidation.

## Rapprocher un relevé MTN ou Moov

1. Le lot est généré et son fichier déposé chez l'opérateur.
2. *Rapprochement* : importez le relevé rendu (CSV ou `.xlsx`, 5 Mo et 5 000 lignes au plus). Les colonnes se reconnaissent à leur intitulé ; sinon, vous les désignez.
3. Chaque versement reçoit une proposition : payé, échec, ou à décider (absent, montant différent, doublon, transaction déjà vue, statut inconnu).
4. Vous décidez de **chacun**. S'écarter du relevé demande un motif. Les échecs sortent du lot et repartent dans un lot complémentaire.

Un lot se confirme aussi à la main, sans relevé. Un lot confié à un [prestataire](paiements-abonnements.md) ne se rapproche pas : c'est le
prestataire qui répond, versement par versement.

> Les intitulés et statuts reconnus viennent de libellés courants, pas de relevés réels. Essayez un relevé de chaque opérateur avant la mise en
> service ; les motifs se trouvent dans `App\Services\RapprochementService`.

## Clore

Le dossier réunit demande et visas, ordre signé, passages, rapport, livrables, dépenses, liquidation, versements et comparaison du prévu et du réalisé.
Il affiche en clair ce qui manque et ne se clôt qu'une fois complet. Clos, il est figé par la base de données et scellé par une empreinte,
contrôlée à chaque lecture ; sa synthèse s'exporte en PDF.

## Sur le téléphone

Les passages constatés restent lisibles hors connexion avec le carnet. Les dépenses, qui portent des montants, ne sont **jamais** gardées sur l'appareil.
Un passage se signale sans réseau (voir [Le parcours d'une mission](parcours-mission.md)) ; une dépense se déclare en ligne, à sa date réelle.

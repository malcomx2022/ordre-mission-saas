# Prestataire de paiement, export comptable, abonnements

## Payer par un prestataire

Facultatif : sans prestataire, les fichiers MTN et Moov se déposent comme avant. L'argent part du **compte de l'organisation** chez le
prestataire ; la plateforme ne détient jamais de fonds.

| Qui | Où | Droit |
|-----|----|-------|
| Brancher le compte, saisir les clés | *Administration › Prestataire de paiement* | `parametres.gerer` |
| Transmettre un lot, relire, abandonner | *Paiements › Transmettre*, *Transmissions* | `paiements.transmettre` |

1. Saisissez la clé secrète et le secret des notifications, en environnement d'**essai** d'abord. Les clés sont chiffrées et ne se relisent plus.
2. Chez le prestataire, autorisez l'adresse IP du serveur et déclarez l'adresse de notification affichée à l'écran.
3. Un lot généré se **transmet** au lieu de se déposer. Par défaut, qui l'a généré ne peut pas le transmettre, et personne ne se paie soi-même.

### Pourquoi un versement ne part pas deux fois

- Une seule instruction vivante par versement, garantie par un index unique de la base.
- Le dépôt est d'abord créé, sans argent, sous notre référence. La décision de l'envoyer est écrite en base **avant** l'envoi, une seule fois.
- Ensuite, quoi qu'il arrive (délai dépassé, coupure, redémarrage), l'application **relit** l'état et ne renvoie jamais l'ordre.
- Sans réponse, le paiement est « Réponse attendue » : ni payé, ni refusé, et donc pas payable de nouveau. Une alerte paraît s'il dure.
- Un lot transmis ne se télécharge plus, ne se confirme plus à la main et ne se régénère plus. Les refus repartent dans un lot complémentaire.
- Une notification doit être signée et récente, compte une seule fois, et ne vaut pas paiement : elle déclenche une relecture.
- *Abandonner* interroge d'abord le prestataire. Si l'argent est parti, le paiement est enregistré.

### Ce qui reste à faire avant de payer en réel

Le connecteur FedaPay suit sa documentation ([docs](https://github.com/fedapay/docs), [SDK PHP](https://github.com/fedapay/fedapay-php),
relevés le 25/12/2026). Il a été éprouvé contre un prestataire **fictif**, jamais contre FedaPay. Il faut :

1. un compte d'essai et sa clé secrète `sk_sandbox…` ; depuis le 20/11/2026, FedaPay refuse tout dépôt tant que l'adresse IP du serveur
   n'est pas autorisée dans son tableau de bord. Puis, depuis `backend/` :

   ```bash
   read -rs FEDAPAY_CLE_ESSAI && export FEDAPAY_CLE_ESSAI && php artisan paiement:homologuer
   ```

   La commande crée, envoie, relit et retire des dépôts fictifs, n'écrit rien en base et refuse une clé réelle. Le bac à sable ne connaît
   qu'un mode, `momo_test` : seuls les numéros 64000001 et 66000001 y sont payés ;
2. un petit lot d'essai comprenant un numéro refusé et une notification reçue ;
3. confirmer avec FedaPay les statuts d'un dépôt et l'effet d'un second envoi, que sa documentation ne précise pas ;
4. un premier lot réel d'un seul versement.

Un autre prestataire s'ajoute en écrivant une classe `Connecteur` (`app/Services/Paiement/Prestataires`), sans toucher au reste.

## Export comptable

*Comptabilité*, droit `comptabilite.exporter`. Les comptes proposés suivent le SYSCOHADA : **votre comptable les vérifie** et les enregistre
avant le premier export.

| Fait | Débit | Crédit |
|------|-------|--------|
| Paiement confirmé | personnel | trésorerie MTN ou Moov |
| Liquidation validée | indemnités, frais | personnel |
| Trop-perçu retenu | retenues | personnel |
| Ordre sans liquidation, soldé | indemnités | personnel |

Chaque écriture sort une seule fois. Une opération annulée après son export sort en écriture inverse. Seul le dernier export s'annule, avec
un motif, si le comptable ne l'a pas importé. Un paiement d'essai compris dans l'export est signalé.

## Abonnements

L'exploitant définit offres, prix, limites et modules (*Plateforme › Offres et abonnements*), abonne une organisation et enregistre ses
règlements reçus. Aucun prix n'est livré avec l'application, et ce suivi n'émet pas de facture.

- Une organisation **sans abonnement** n'a aucune limite.
- Passé la période réglée, l'accès complet dure encore `ABONNEMENT_GRACE_JOURS`. Ensuite : plus de nouveau compte, de nouvelle mission ni de
  nouvelle transmission. **Les dossiers en cours restent ouverts** et les paiements partis restent suivis.
- Modifier une offre ne change pas les abonnements en cours.
- Revenu mensuel : abonnements réglés ou en délai de grâce, l'année comptée au douzième, sans les essais.

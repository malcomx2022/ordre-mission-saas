# Preuves de mission — condition du paiement du reliquat

> Mise en service : 02/12/2026. Permission : `paiements.preuves` (profil `AGENT_FINANCIER` par défaut).

## 1. Règle métier

Le **reliquat** d'un OM (30 % par défaut) n'est payé qu'après la **preuve que la mission a eu lieu** :
attestation de présence, compte rendu signé, photos… Un OM peut porter **plusieurs preuves** ; il suffit
d'**une preuve `ACCEPTEE`** par la comptabilité pour débloquer son reliquat.

- L'**avance** n'est jamais concernée.
- Un OM **sans reliquat à payer** (exonéré, part d'avance à 100 %, trop-perçu, reliquat déjà payé,
  OM rejeté/annulé) n'attend aucune preuve : le dépôt est refusé avec ce motif.
- Règle d'or respectée : l'application **conserve et vérifie** les pièces ; elle ne les transmet ni au système
  externe, ni aux opérateurs, ni au prestataire de paiement.

- Pour une mission née d'une demande, une **arrivée constatée** peut être versée comme preuve, et le reliquat attend aussi la
  liquidation validée : [du terrain au dossier clos](terrain-finance.md).

## 2. Qui dépose

| Canal | Qui | Comment |
|-------|-----|---------|
| **Portail agent** `/preuve` (public, sans compte) | l'agent bénéficiaire | code de l'organisation + référence de l'OM + **matricule** ; jeton chiffré de 2 h limité à cet OM |
| **Guichet** (fiche OM › *Preuves de mission*) | la comptabilité (`paiements.preuves`) | pour l'agent qui remet ses pièces sur papier ou par e-mail |

Le PDF de l'OM indique à l'agent l'adresse du portail (`/preuve/{organisation}?om={référence}`, organisation et référence pré-remplies)
dès que l'OM a un reliquat.

**Portail** : un message unique répond à toute identification erronée (on ne révèle pas si la référence
existe) ; limite de 10 requêtes par minute et par adresse IP (`throttle:portail`). Le jeton circule dans
l'en-tête `X-Jeton-Preuve`, jamais dans l'URL. L'agent voit son OM (mission, avance, reliquat et son suivi),
dépose jusqu'à **5 fichiers** (PDF, JPG, PNG, **5 Mo** chacun) en certifiant leur authenticité, et reçoit
un **numéro de dépôt** `DEP-AAAA-NNNNN`. Une fois une preuve acceptée, le formulaire se replie derrière « Ajouter
une pièce » et le portail affiche l'**étape exacte** du reliquat (`reliquat.etape`) sur un parcours
Preuve acceptée → Contrôle de l'état → Visa du DAF → Validation du DG → Fichier de paiement → Versement :

| `etape` | Situation |
|---------|-----------|
| `EN_PREPARATION` | état des reliquats pas encore établi, en brouillon ou rejeté (circuit par OM : OM non validé) |
| `CONTROLE` / `VISE_DAF` | état contrôlé, puis visé par le DAF |
| `AVANCE_A_VERSER` | état validé (circuit par OM : OM validé), mais l'avance de l'OM n'est pas encore confirmée |
| `VALIDE` | état validé par le DG (circuit par OM : OM validé), avance versée — paiement ouvert |
| `FICHIER_TRANSMIS` | versement du reliquat dans un fichier généré, en attente de dépôt |
| `HORS_ETAT` | preuve acceptée après l'établissement de l'état : l'OM n'y figure pas (cf. limite connue, §5) |

`etape` vaut `null` hors du statut `JUSTIFIE`. Le reliquat versé passe à `PAYE` : le parcours reste affiché,
toutes étapes franchies.

Le type est contrôlé d'après le **contenu** du fichier (un faux PDF est refusé), et chaque fichier reçoit
son empreinte **SHA-256**. Les fichiers vivent sur le disque local privé (`storage/app/private/preuves/{mission}/{om}/`),
jamais exposés directement : l'API les sert après contrôle des droits (`om.consulter`).

## 3. Vérification (Finances › Preuves de mission)

File des preuves (onglet « À vérifier » dans l'ordre d'arrivée ; Acceptées, Refusées et Toutes du plus récent au plus ancien, motif d'un refus affiché dans la liste) → écran de vérification : aperçu du fichier (ouvrir, imprimer), rappel de l'OM,
**contrôles automatiques** :

- **référence unique** : une même attestation ne justifie qu'un seul OM (refus si la référence est déjà
  portée par une preuve non refusée d'un autre OM) ;
- **date dans la période** de la mission.

La comptabilité complète référence, date et lieu, puis **accepte** ou **refuse** (motif ≥ 10 caractères,
affiché à l'agent sur le portail, en tête de page tant que le reliquat attend une preuve ; il peut redéposer).
Une preuve refusée porte un encadré rouge (auteur, date, motif) sur l'écran de vérification ; revenir sur ce refus
reste possible, mais « Accepter » demande alors une confirmation. Revenir sur une décision (dans un sens ou
dans l'autre) verse la décision annulée à l'entrée d'audit (`decision_annulee` : statut, auteur, date, motif d'un
refus) ; le journal la signale « Revient sur une décision ». Chaque décision est auditée :
`PREUVE_DEPOT`, `PREUVE_ACCEPTEE`, `PREUVE_REFUSEE`, `PREUVE_SUPPRIMEE`.

**Vérificateur non bénéficiaire** : un compte rattaché à une fiche agent n'accepte, ne refuse ni ne supprime une
preuve de son propre OM (422 `verificateur` : « Vous êtes bénéficiaire de cet ordre de mission (OM …) :
l'acceptation de sa preuve revient à une autre personne. »), SUPER_ADMIN compris. Le dépôt, lui, reste possible.

## 4. Verrou du paiement (`Versement::scopeEligiblesLot`)

Un versement **RELIQUAT** n'est éligible à un fichier MTN/Moov que si :

1. son OM a au moins une preuve `ACCEPTEE` (vaut pour les deux circuits de validation) ;
2. si la mission a un **état des reliquats**, l'OM figure dans son tableau figé : on ne paie que ce que les
   signataires ont vu et signé ;
3. l'**avance** de l'OM est réglée (`CONFIRME`) — ordre des tranches, `OrdreMission::scopeAvanceReglee`. Une avance
   nulle (part d'avance à 0 %) ou absente ne retient rien ; un lot d'avance seulement généré ne suffit pas.

L'aperçu de génération signale les bénéficiaires écartés : `sans_preuve` (« N reliquat(s) retenu(s) faute de preuve »)
et `avance_non_versee` (« N reliquat(s) retenu(s) : l'avance de l'OM n'est pas encore versée »).

## 5. État des reliquats

- Le récapitulatif ne retient que les OM **justifiés** (ou à reliquat ≤ 0, qui ne se paient pas) ; les autres
  figurent dans `exclus` (signalés à l'écran) et ne comptent ni dans le total ni dans le nombre de bénéficiaires.
  Aucun OM justifié → 422.
- Tant que l'état est en `BROUILLON`, l'acceptation d'une preuve le **recale** automatiquement.
- Les preuves acceptées sont **jointes à l'état** : bordereau des pièces (A-1, A-2…) sur le PDF de l'état et
  à l'écran, avec le bouton **« Imprimer l'état + preuves »** qui assemble l'état et toutes ses pièces dans
  un seul PDF (côté navigateur, `utils/dossierPreuves.ts`).
- Dès que l'état est **contrôlé**, ses preuves sont **figées** (ni modification, ni suppression) ; rejeter
  l'état les libère.

**Limite connue** : un OM justifié **après** la signature de l'état des reliquats n'y figure pas et n'est donc
pas payable par cet état. Pour l'intégrer : rejeter l'état (motivé), le récapituler à nouveau, puis refaire le circuit.

## 6. Points d'API

| Méthode | Route | Permission |
|---------|-------|------------|
| POST | `/api/portail/acces` | publique (throttle `portail`) |
| GET | `/api/portail/ordre` | jeton `X-Jeton-Preuve` |
| POST | `/api/portail/preuves` | jeton `X-Jeton-Preuve` |
| GET | `/api/ordres/:id/preuves` | `om.consulter` |
| GET | `/api/preuves/:id/fichier` | `om.consulter` |
| GET | `/api/preuves` · `/api/preuves/:id` | `paiements.preuves` |
| POST | `/api/ordres/:id/preuves` (guichet) | `paiements.preuves` |
| POST | `/api/preuves/:id/accepter` · `/refuser` | `paiements.preuves` |
| DELETE | `/api/preuves/:id` | `paiements.preuves` |

Contrat détaillé : `backend/docs/openapi.yaml` (tags *Preuves de mission*, *Portail agent*).

## 7. Mise en production

- Migration `2026_12_02_090000_create_om_preuves_table` (`php artisan migrate`).
- **Reprise** : les reliquats en attente au moment de la mise à jour sont bloqués jusqu'au dépôt et à
  l'acceptation d'une preuve — prévenir la comptabilité et les agents (lien du portail).
- Les fichiers de preuves se sauvegardent avec `storage/` (hors `db:backup`, comme les PDF et paraphes).
- `FRONTEND_URL` (`config('app.frontend_url')`, à défaut `APP_URL`) doit pointer vers le SPA pour que le lien du portail sur le PDF soit juste.

# Installation et exploitation

> **Le plus simple : `deploiement/om installer`**, qui met tout sur un serveur, HTTPS compris ([docs/pilote.md](pilote.md)).
> Cette page décrit la même installation faite à la main.

Pile : PHP 8.4, PostgreSQL 16 ou plus, Node 22 (construction de l'interface seulement).

## 1. Deux comptes PostgreSQL

Le cloisonnement entre organisations est appliqué par PostgreSQL lui-même (*Row Level Security*).
Un superutilisateur ou un compte `BYPASSRLS` ignore ces règles **sans le signaler** : le compte de
l'application ne doit avoir aucun de ces deux privilèges.

```sql
create role ordre_mission login password '…';
create role ordre_mission_sauvegarde login bypassrls password '…' in role ordre_mission;
create database ordre_mission owner ordre_mission;
```

Le second compte ne sert qu'à `db:backup` et `db:restore`, qui doivent lire toutes les organisations.
`pg_dump` et `psql` doivent être installés sur le serveur, en version au moins égale à celle de la base.

**PgBouncer.** L'organisation courante est une variable de *session* PostgreSQL, posée au début de
chaque requête et remise à zéro ensuite. Utilisez le mode `session`. Le mode `transaction` est
**interdit** : une connexion partagée porterait l'organisation d'une autre requête.

## 2. Serveur

```bash
cd backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

À régler dans `.env` en production :

| Variable | Valeur |
|----------|--------|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL`, `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` | adresses réelles, en `https://` |
| `DB_*`, `DB_SAUVEGARDE_*` | les deux comptes ci-dessus |
| `FORCER_HTTPS`, `COOKIE_SECURISE` | `true` |
| `PROXYS_DE_CONFIANCE` | adresses du proxy qui porte le HTTPS, s'il parle HTTP à PHP. Vide, l'application croit être en HTTP et confond tous les visiteurs ; `*` seulement si le serveur n'est joignable que par lui |
| `TENTATIVES_CONNEXION`, `TENTATIVES_PAR_ADRESSE` | essais par minute, pour un compte (5) et pour une adresse Internet (60), que tout un bureau partage |
| `MFA_OBLIGATOIRE` | `true` |
| `WORKFLOW_SEPARATION_TACHES`, `WORKFLOW_VALIDATION_PAR_OM` | `true`, `false` |
| `PAIEMENT_TESTS` | `false` : un paiement d'essai solde un ordre sans verser d'argent |
| `PAIEMENT_PAYS` | pays d'origine de la plateforme, ouvert d'office (`bj`) ; les autres pays s'ouvrent dans l'application (`docs/pays-devises.md`) |
| `PAIEMENT_DEVISE` | devise des abonnements facturés par la plateforme |
| `ABONNEMENT_PREAVIS_JOURS`, `ABONNEMENT_GRACE_JOURS` | préavis de l'échéance et tolérance après la fin de la période réglée (15 et 15) |
| `MTN_COMPTE` | vide : chaque organisation règle le sien |
| `INSCRIPTION_OUVERTE` | `false` si vous seul créez les organisations ; `true` exige un envoi d'e-mails qui fonctionne |
| `EXPLOITANT_EMAIL`, `EXPLOITANT_NAME` | votre compte d'exploitant |

L'interface et l'API doivent partager le même domaine principal (`app.exemple.tld` et
`api.exemple.tld`) : le cookie de session est `SameSite=Lax`.

> **`APP_KEY` se sauvegarde hors du serveur.** Elle chiffre les secrets (double authentification, SMTP)
> et scelle les signatures. Perdue, les états déjà signés ne se vérifient plus.

```bash
php artisan migrate --force
php artisan plateforme:installer   # crée l'exploitant, affiche son mot de passe une seule fois
php artisan plateforme:verifier --courriel=vous@exemple.tld   # à chaque mise en ligne ; code 1 = ne pas ouvrir
```

Ne lancez jamais `db:seed` en production : il crée les organisations de démonstration.

Planificateur : suivi des paiements transmis chaque minute, sauvegarde à 2 h, effacement des positions échues à 3 h, échéances d'abonnement
à 4 h, purge des jetons. File d'attente : elle porte les ordres de paiement, sans elle aucun ne part.

```cron
* * * * * cd /chemin/backend && php artisan schedule:run >> /dev/null 2>&1
```

```bash
php artisan queue:work --queue=paiements,etats,default --tries=3
```

Surveillance : `/up` répond en erreur, en production, si la file ou le planificateur se taisent. `php artisan plateforme:sante`
détaille sauvegardes, tâches en échec et disque ; le planificateur envoie ces anomalies à l'exploitant.

## 3. Interface

```bash
cd frontend
npm ci
npm run build
```

Déposez `dist/` sur le serveur web, renvoyez toute adresse inconnue vers `index.html`, et indiquez
l'adresse de l'API dans `dist/runtime-config.js` (modifiable sans reconstruire).

`index.html`, `sw.js` et `runtime-config.js` se servent avec `Cache-Control: no-cache` ; les fichiers de `assets/`, dont le
nom change à chaque version, peuvent rester en cache un an. Un `sw.js` gardé en cache retarderait les mises à jour sur les
téléphones. L'installation et le carnet hors connexion exigent **HTTPS**.

## 4. Première organisation

1. L'exploitant se connecte, change son mot de passe et active la double authentification.
2. *Plateforme › Organisations › Nouvelle organisation*, avec son modèle de départ : le mot de passe de l'administrateur client n'est affiché qu'une fois.
3. Cet administrateur règle *Paramètres › Organisation* (nom, coordonnées, couleur) et *Paramètres › Paiements*
   (compte émetteur MTN), saisit son barème, relit ses *Référentiels*, son *Circuit d'approbation* et ses *Modèles
   d'ordre*, puis invite ses utilisateurs : chacun choisit son mot de passe depuis l'e-mail reçu.
4. Il rattache chaque compte à sa fiche agent et donne à chaque agent son responsable : sans eux, ni carnet ni première étape du circuit.

L'exploitant voit l'identité et le nombre de comptes de chaque organisation, jamais ses missions ni ses paiements.
En revanche, une **sauvegarde contient toutes les organisations** : la protéger comme la base elle-même.

## 5. Sauvegardes

```bash
php artisan db:backup --compress
php artisan db:restore <fichier>
```

Les fichiers sont dans `storage/app/backups`. Copiez-les hors du serveur, avec `storage/app/private`
(preuves et signatures), qu'une sauvegarde de base ne contient pas. Une restauration remplace **toutes** les
organisations ; restaurer un seul client n'est pas pris en charge.

`scripts/recette/sauvegarde.sh` vérifie l'aller-retour complet sur une base jetable.

## 6. Téléphone perdu

- Un code de secours remplace le code du téléphone, une fois.
- Sinon, un autre administrateur de l'organisation : *Utilisateurs › Réinitialiser la double authentification*.

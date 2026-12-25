# Ordres de mission

Application en ligne, partagée par plusieurs organisations, pour mener une mission de bout en bout : demande,
circuit d'approbation, ordre avec QR code, carnet sur téléphone, présence constatée, rapport validé ; et pour en régler les frais : avance, dépenses,
liquidation, états, paiement Mobile Money par fichier ou par prestataire, jusqu'au dossier clos et à l'export comptable. Elle reprend aussi les ordres établis hors de la plateforme.

- **Serveur** : Laravel 12, PHP 8.4, PostgreSQL — `backend/`
- **Interface** : Vue 3, TypeScript, Tailwind, responsive, installable — `frontend/`

## Principes

- **Une organisation ne voit jamais les données d'une autre.** Chaque ligne porte son organisation et PostgreSQL
  refuse le reste, même si un écran ou une requête oublie de filtrer. Un test tente le croisement sur chaque route.
- **Chaque organisation a ses règles** : catégories, zones, circuit et modèles d'ordre se règlent à l'écran, d'après l'un des
  quatre modèles de départ.
- **L'exploitant n'est pas un client.** Il crée et suspend les organisations et gère les sauvegardes, sans accès
  aux missions ni aux paiements.
- **L'application ne détient jamais d'argent.** Elle produit les fichiers à déposer chez l'opérateur, ou ordonne le paiement au
  prestataire de l'organisation, depuis le compte de celle-ci. Un paiement sans réponse se relit, il ne se renvoie jamais.
- **La position est un indice, jamais une condition** : coupée par défaut, elle ne bloque rien quand elle manque.
- **Un pays s'ouvre, il ne se suppose pas** : devise, numéros et opérateurs suivent le pays de l'organisation, une fois ses analyses
  juridique et de sécurité consignées.
- **Une saisie faite sans réseau reste une déclaration** : elle porte les deux heures et n'est jamais présentée comme vérifiée.
- Double authentification pour qui signe, paie ou administre ; session dans un cookie illisible par la page.

## Démarrer en local

Prérequis : PHP 8.4, Composer, Node 22, PostgreSQL 16.

```bash
psql -U postgres -c "create role om login createdb password 'om'" -c 'create database ordre_mission owner om' 
```

```bash
cd backend && composer install && cp .env.example .env && php artisan key:generate
```

Dans `backend/.env` : `DB_USERNAME=om`, `DB_PASSWORD=om`. Puis :

```bash
php artisan migrate --seed && php artisan serve
```

```bash
cd frontend && npm ci && npm run dev
```

L'interface répond sur <http://localhost:5173>. Comptes de démonstration (mot de passe `password`) :

| Compte | Espace |
|--------|--------|
| `exploitant@demo.test` | plateforme |
| `superadmin@demo.test`, `gestion@`, `controle@`, `daf@`, `dg@`, `finance@`, `lecteur@` | Agence de Démonstration Nord |
| les mêmes en `@sud.demo.test` | seconde organisation de démonstration |
| `agent@`, `responsable@`, `daf@`, `direction@`, `finance@`, `superadmin@` + `mairie.demo.test`, `pme.demo.test` ou `ong.demo.test` | trois organisations pilotes, une par modèle, prêtes pour une première demande |

## Tests

```bash
createdb -U postgres -O om om_test
```

```bash
cd backend && vendor/bin/pest --parallel
```

```bash
cd frontend && npm run test:unit -- --run && npm run build
```

Recette sur l'API réelle et sauvegarde : [`scripts/recette`](scripts/recette/README.md).

## Documentation

- [Préparer et conduire le pilote](docs/pilote.md) : mise en ligne sur un serveur, exploitation, incidents
- [Installation et exploitation](docs/installation.md)
- [Le parcours d'une mission](docs/parcours-mission.md)
- [Du terrain au dossier clos](docs/terrain-finance.md) : présence, dépenses, liquidation, rapprochement, clôture
- [Prestataire de paiement, export comptable, abonnements](docs/paiements-abonnements.md)
- [Pays, devises, bailleurs, analyses et langues](docs/pays-devises.md)
- [Circuits de validation](docs/circuits-validation.md) · [Preuves de mission](docs/preuves-mission.md) · [Avenants](docs/amendement-om.md)
- [Rôles et permissions](docs/rbac-flexible.md) · [Part d'avance](docs/parametrage-part-avance.md) · [Exercice](docs/annee-fiscale.md) · [Catégories](docs/categories-indice.md)
- API : `backend/docs/openapi.yaml`

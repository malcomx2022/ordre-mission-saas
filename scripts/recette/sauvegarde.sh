#!/usr/bin/env bash
# Aller-retour réel d'une sauvegarde sur une base JETABLE : migre, sème les deux
# organisations, sauvegarde, altère, restaure, puis vérifie données et cloisonnement.
#
#   PGPASSWORD_ADMIN=… ADMIN=postgres ./scripts/recette/sauvegarde.sh
#
# Crée puis supprime la base et les comptes préfixés om_recette_.
set -euo pipefail
cd "$(dirname "$0")/../../backend"

HOTE=${DB_HOST:-127.0.0.1}
ADMIN=${ADMIN:-postgres}
MDP=$(head -c 18 /dev/urandom | od -An -tx1 | tr -d ' \n')
admin() { PGPASSWORD="${PGPASSWORD_ADMIN:-}" psql -h "$HOTE" -U "$ADMIN" -d "${2:-postgres}" -v ON_ERROR_STOP=1 -qtAc "$1"; }
nettoyer() {
    admin 'drop database if exists om_recette_base' || true
    admin 'drop role if exists om_recette_sauvegarde' || true
    admin 'drop role if exists om_recette_app' || true
    rm -rf "$TRAVAIL"
}
TRAVAIL=$(mktemp -d)
nettoyer 2>/dev/null; mkdir -p "$TRAVAIL"
trap nettoyer EXIT

admin "create role om_recette_app login password '$MDP'"
admin "create role om_recette_sauvegarde login bypassrls password '$MDP' in role om_recette_app"
admin 'create database om_recette_base owner om_recette_app'

export APP_ENV=testing APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" CACHE_STORE=array QUEUE_CONNECTION=sync LOG_CHANNEL=stderr
export DB_CONNECTION=pgsql DB_HOST="$HOTE" DB_DATABASE=om_recette_base DB_USERNAME=om_recette_app DB_PASSWORD="$MDP"
export DB_SAUVEGARDE_USERNAME=om_recette_sauvegarde DB_SAUVEGARDE_PASSWORD="$MDP"
export LARAVEL_STORAGE_PATH="$TRAVAIL/storage"
mkdir -p "$TRAVAIL"/storage/{app/private,app/backups,framework/{cache/data,views,sessions},logs}

compter() { PGPASSWORD="$MDP" psql -h "$HOTE" -U om_recette_sauvegarde -d om_recette_base -qtAc 'select (select count(*) from organisations), (select count(*) from agents), (select count(*) from versements), (select count(*) from audit_logs)'; }

php artisan migrate --force --quiet
php artisan db:seed --force --quiet
php artisan plateforme:verifier
AVANT=$(compter)
php artisan db:backup --compress
FICHIER=$(basename "$(ls "$TRAVAIL"/storage/app/backups/*.gz)")
PGPASSWORD="$MDP" psql -h "$HOTE" -U om_recette_sauvegarde -d om_recette_base -qc 'delete from versements'
[ "$(compter)" != "$AVANT" ]
# En-tête d'un pg_dump plus récent que le serveur : la restauration doit l'accepter.
ARCHIVE="$TRAVAIL/storage/app/backups/$FICHIER"
{ echo 'SET transaction_timeout = 0;'; gunzip -c "$ARCHIVE"; } | gzip > "$ARCHIVE.n" && mv "$ARCHIVE.n" "$ARCHIVE"
php artisan db:restore "$FICHIER" --force --sans-sauvegarde
APRES=$(compter)
echo "avant  : $AVANT"; echo "après  : $APRES"
[ "$AVANT" = "$APRES" ]
# Les règles et le propriétaire reviennent avec les données ; sans organisation, rien n'est lisible.
php artisan plateforme:verifier
php artisan migrate --force --quiet
[ "$(PGPASSWORD="$MDP" psql -h "$HOTE" -U om_recette_app -d om_recette_base -qtAc 'select count(*) from agents')" = 0 ]
echo 'Sauvegarde et restauration conformes.'

#!/bin/sh
# Les réglages viennent de l'environnement du serveur : ils se mettent en cache au démarrage, pas dans l'image.
set -e
cd /srv/app
mkdir -p storage/app/private storage/app/public storage/app/backups storage/framework/cache/data storage/framework/sessions /tmp/vues storage/fonts storage/logs
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan event:cache --quiet
exec "$@"

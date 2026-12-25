#!/usr/bin/env bash
# Répétition générale de docs/pilote.md, avec les vraies images et ./om : installer, ouvrir une première
# organisation, archiver, PERDRE le serveur, restaurer, mettre à jour, revenir en arrière.
#
# Occupe les ports 80, 443 et 8025, et DÉTRUIT les données du projet Docker « om-repetition ».
#   bash scripts/recette/mise-en-ligne.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
RACINE=$PWD
TRAVAIL=$(mktemp -d)
export COMPOSE_PROJECT_NAME=om-repetition
export COMPOSE_FILE="compose.yml:compose.repetition.yml${COMPOSE_EN_PLUS:+:$COMPOSE_EN_PLUS}"

# Copie de travail : aucun réglage de répétition ne se mêle à une vraie installation.
git ls-files -co --exclude-standard | tar -cf - -T - | tar -C "$TRAVAIL" -xf -
cd "$TRAVAIL/deploiement"
finir() {
    local code=$?
    if [ $code != 0 ]; then ss -tanu | grep -E ':(80|443) ' || true; docker compose logs --tail 60 app file planificateur web base || true; fi
    docker stop -t 1 om-repetition-occupant >/dev/null 2>&1 || true
    docker compose down -v --remove-orphans >/dev/null 2>&1 || true
    rm -rf "$TRAVAIL"
    exit $code
}
trap finir EXIT

controle() { # libellé, commande…
    local l=$1; shift
    if "$@" >"$TRAVAIL/sortie" 2>&1; then echo "  [OK] $l"; else echo "  [ÉCART] $l"; cat "$TRAVAIL/sortie"; exit 1; fi
}
echoue() { ! "$@"; }
recette() {
    docker compose cp web:/data/caddy/pki/authorities/local/root.crt "$TRAVAIL/ca.crt" >/dev/null 2>&1
    NODE_EXTRA_CA_CERTS="$TRAVAIL/ca.crt" API_URL=https://localhost node "$RACINE/scripts/recette/mise-en-ligne.cjs" "$@"
}
en_vie() { # le planificateur et la file donnent signe de vie en une minute environ
    for _ in $(seq 50); do
        if curl -fsS --cacert "$TRAVAIL/ca.crt" https://localhost/up >/dev/null 2>&1; then return 0; fi
        sleep 2
    done
    return 1
}

export DOMAINE=localhost EXPLOITANT_NAME='Exploitant Pilote' EXPLOITANT_EMAIL=exploitant@pilote.test
export MAIL_HOST=courriel MAIL_PORT=1025 MAIL_USERNAME='' MAIL_PASSWORD='' MAIL_FROM_ADDRESS=ne-pas-repondre@pilote.test
export NOUVELLE_VERSION=repetition-2 SANS_TELECHARGER=1 OUI=1

echo '== Installation'
# Un autre service sur le port 443 : refus immédiat, rien n'est laissé derrière.
docker run -d --rm --name om-repetition-occupant -p 127.0.0.1:443:8025 axllent/mailpit:v1.27 >/dev/null
sleep 1
controle 'port déjà occupé : installation refusée' echoue ./om installer
docker stop -t 1 om-repetition-occupant >/dev/null
controle 'rien n’a été installé' test ! -e base.env
./om installer | tee "$TRAVAIL/installation"
MOT_DE_PASSE_PROVISOIRE=$(sed -n 's/^Mot de passe temporaire (affiché une seule fois) : //p' "$TRAVAIL/installation")
export MOT_DE_PASSE_PROVISOIRE
PREMIERE=$(sed -n 's/^VERSION=//p' .env)
controle 'réglages illisibles des autres comptes du serveur' test "$(stat -c %a application.env)" = 600
controle 'une seconde installation est refusée' echoue ./om installer

recette ouvrir "$TRAVAIL/etat.json"
recette ecrans "$TRAVAIL/etat.json"
docker compose exec -T app sh -c 'echo piece > storage/app/private/piece-temoin'

echo; echo '== Exploitation'
controle 'planificateur et file en vie (/up)' en_vie
controle 'archive chiffrée' ./om archiver "$TRAVAIL/archives"
controle 'plateforme en ordre' ./om etat
ARCHIVE=$(ls "$TRAVAIL"/archives/*.enc)
controle 'archive illisible sans la phrase' echoue tar -tzf "$ARCHIVE"

echo; echo '== Serveur perdu'
PHRASE=$(cat archive.cle)
docker compose down -v >/dev/null 2>&1
rm -f .env base.env application.env archive.cle
echo mauvaise > archive.cle
controle 'une mauvaise phrase ne restaure rien' echoue ./om restaurer "$ARCHIVE"
echo "$PHRASE" > archive.cle
controle 'restauration sur un serveur vide' env SANS_CONSTRUIRE=1 VERSION="$PREMIERE" ./om restaurer "$ARCHIVE"
controle 'les fichiers déposés aussi' docker compose exec -T app grep -q piece storage/app/private/piece-temoin
recette retrouver "$TRAVAIL/etat.json"

echo; echo '== Mise à jour, puis retour'
controle 'mise à jour' ./om mettre-a-jour
controle 'version suivante en service' grep -q '^VERSION=repetition-2$' .env
controle 'retour à la version précédente' ./om revenir
controle 'service rouvert, planificateur et file en vie' en_vie
recette retrouver "$TRAVAIL/etat.json"

echo; echo 'Mise en ligne : répétition conforme.'

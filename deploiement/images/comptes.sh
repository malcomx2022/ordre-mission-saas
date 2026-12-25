#!/bin/bash
# Premier démarrage de la base : deux comptes, dont aucun n'est superutilisateur (cf. docs/installation.md).
set -euo pipefail
psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -v app="$DB_PASSWORD" -v sauvegarde="$DB_SAUVEGARDE_PASSWORD" <<'SQL'
create role ordre_mission login password :'app';
create role ordre_mission_sauvegarde login bypassrls password :'sauvegarde' in role ordre_mission;
create database ordre_mission owner ordre_mission;
SQL

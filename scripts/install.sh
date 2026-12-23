#!/usr/bin/env bash
#
# Installe une plateforme VIDE (aucun cours, aucun compte sauf l'administrateur),
# puis applique la configuration URDFS : thème, réglages, rôles et droits,
# plateforme (cache, Jobe), arborescence et cours de la maquette, volumes horaires.
#
# Pour reprendre la plateforme existante (comptes, cours, notes), utiliser à la
# place migrer-depuis-hub.sh ou restauration.sh.
#
#   ./scripts/install.sh
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/_commun.sh"

: "${MOODLE_ADMIN_PASSWORD:?Renseigner MOODLE_ADMIN_PASSWORD dans .env}"
: "${MOODLE_ADMIN_EMAIL:?Renseigner MOODLE_ADMIN_EMAIL dans .env}"

docker compose up -d
attendre_moodle

if moodle_php -r 'define("CLI_SCRIPT",1); require "/var/www/html/config.php"; exit($DB->get_manager()->table_exists("config") ? 0 : 1);' 2>/dev/null; then
  echo "Moodle est déjà installé dans cette base : installation ignorée."
else
  echo "== Installation de Moodle (quelques minutes)"
  moodle_php /var/www/html/admin/cli/install_database.php --agree-license --lang=fr \
    --fullname="${MOODLE_SITE_NAME}" --shortname="URDFS" \
    --adminuser="${MOODLE_ADMIN_USER:-admin}" --adminpass="$MOODLE_ADMIN_PASSWORD" \
    --adminemail="$MOODLE_ADMIN_EMAIL"
fi

echo "== Thème URDFS"
moodle_php /var/www/html/admin/cli/cfg.php --name=theme --set=urdfs
moodle_php /var/www/html/admin/cli/upgrade.php --non-interactive >/dev/null

echo "== Configuration URDFS"
for s in setup_reglages_site setup_roles setup_responsable_pedagogique setup_calendrier setup_badges setup_rgpd setup_performance setup_examens_en_ligne setup_mobile; do
  echo "-- $s"; moodle_php "/opt/urdfs-scripts/$s.php" | tail -2
done
for s in create_role_tuteur setup_droits_matrice setup_plateforme setup_maquettes setup_promotions setup_volumes setup_actualites setup_documents; do
  echo "-- $s"; moodle_php "/var/www/html/public/theme/urdfs/cli/$s.php" --apply | tail -2
done
moodle_php /opt/urdfs-scripts/reseau_interne.php --subnet="${MOODLE_SUBNET:-172.31.250.0/24}" --apply | tail -1
moodle_php /var/www/html/admin/cli/purge_caches.php

echo
echo "Plateforme installée : $MOODLE_URL (administrateur : ${MOODLE_ADMIN_USER:-admin})"

#!/usr/bin/env bash
#
# Restaure une sauvegarde (base + fichiers) produite par sauvegarde.sh ou
# migrer-depuis-hub.sh. REMPLACE la base et les fichiers actuels.
#
#   ./scripts/restauration.sh <moodle_db_XXX.dump> <moodle_data_XXX.tar.gz> [ancienne_url]
#
# ancienne_url : si la sauvegarde vient d'une autre adresse (ex.
# https://moodle.urdfs.dev), elle est remplacée par MOODLE_URL dans toute la base.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/_commun.sh"

if [ $# -lt 2 ]; then
  echo "Usage : $0 <base.dump> <moodledata.tar.gz> [ancienne_url]" >&2
  ls -1 "$BACKUP_DIR" 2>/dev/null | sed 's/^/  /' >&2 || true
  exit 1
fi
DB_ARCHIVE="$1"; DATA_ARCHIVE="$2"; OLD_URL="${3:-}"
for f in "$DB_ARCHIVE" "$DATA_ARCHIVE"; do [ -f "$f" ] || { echo "ERREUR : $f introuvable." >&2; exit 1; }; done

echo "La base et les fichiers actuels de $MOODLE_URL vont être REMPLACÉS."
if [ -z "${URDFS_OUI:-}" ]; then
  read -r -p "Continuer ? Tapez « oui » : " REP
  [ "$REP" = "oui" ] || { echo "Annulé."; exit 1; }
fi

docker compose up -d db redis
for _ in $(seq 1 60); do
  docker compose exec -T db pg_isready -U "$MOODLE_DB_USER" -d "$MOODLE_DB_NAME" >/dev/null 2>&1 && break; sleep 2
done
docker compose stop cron moodle >/dev/null 2>&1 || true

echo "1/4 Base de données"
docker compose exec -T db psql -q -U "$MOODLE_DB_USER" -d postgres \
  -c "DROP DATABASE IF EXISTS \"$MOODLE_DB_NAME\" WITH (FORCE);" -c "CREATE DATABASE \"$MOODLE_DB_NAME\";"
docker compose exec -T db pg_restore -U "$MOODLE_DB_USER" -d "$MOODLE_DB_NAME" --no-owner --no-privileges \
  --exit-on-error < "$DB_ARCHIVE"

echo "2/4 Fichiers (moodledata)"
docker compose run --rm --no-deps -T --entrypoint sh moodle -c \
  'find /var/www/moodledata -mindepth 1 -delete && tar -xzf - -C /var/www && chown -R www-data:www-data /var/www/moodledata' \
  < "$DATA_ARCHIVE"

echo "3/4 Démarrage"
docker compose up -d
attendre_moodle

if [ -n "$OLD_URL" ] && [ "$OLD_URL" != "$MOODLE_URL" ]; then
  echo "4/4 Adresse : $OLD_URL -> $MOODLE_URL"
  moodle_php /var/www/html/public/admin/tool/replace/cli/replace.php \
    --search="$OLD_URL" --replace="$MOODLE_URL" --shorten --non-interactive >/dev/null
else
  echo "4/4 Adresse inchangée"
fi
moodle_php /var/www/html/admin/cli/purge_caches.php
echo "Restauration terminée : $MOODLE_URL"

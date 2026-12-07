#!/usr/bin/env bash
#
# Sauvegarde complète : base PostgreSQL + fichiers (moodledata).
#
# Les deux sont indissociables et portent le MÊME horodatage : une base sans
# ses fichiers (ou l'inverse) donne une plateforme incohérente. Les caches,
# sessions et fichiers temporaires de moodledata ne sont pas sauvegardés :
# Moodle les recrée.
#
#   ./scripts/sauvegarde.sh
#
# Dossier et durée de conservation : URDFS_BACKUP_DIR et URDFS_BACKUP_KEEP (.env).
# Copier ensuite le dossier HORS de la machine (voir docs/deploiement.md).
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/_commun.sh"

STAMP="$(date +%Y-%m-%d_%H-%M-%S)"
DB_FILE="$BACKUP_DIR/moodle_db_$STAMP.dump"
DATA_FILE="$BACKUP_DIR/moodle_data_$STAMP.tar.gz"
mkdir -p "$BACKUP_DIR"

if ! docker compose exec -T db pg_isready -U "$MOODLE_DB_USER" -d "$MOODLE_DB_NAME" >/dev/null 2>&1; then
  echo "ERREUR : la base (conteneur db) ne répond pas." >&2
  exit 1
fi

echo "1/2 Base de données -> $DB_FILE"
docker compose exec -T db pg_dump -U "$MOODLE_DB_USER" -d "$MOODLE_DB_NAME" -Fc --no-owner > "$DB_FILE.part"
mv "$DB_FILE.part" "$DB_FILE"

echo "2/2 Fichiers (moodledata) -> $DATA_FILE"
docker compose exec -T moodle tar -czf - -C /var/www \
  --exclude=moodledata/cache --exclude=moodledata/localcache --exclude=moodledata/sessions \
  --exclude=moodledata/temp --exclude=moodledata/trashdir moodledata > "$DATA_FILE.part"
mv "$DATA_FILE.part" "$DATA_FILE"

find "$BACKUP_DIR" -maxdepth 1 -name 'moodle_*' -mtime +"$KEEP_DAYS" -print -delete | sed 's/^/Supprimée (ancienne) : /'
echo "Terminé : $(du -h "$DB_FILE" | cut -f1) de base, $(du -h "$DATA_FILE" | cut -f1) de fichiers."

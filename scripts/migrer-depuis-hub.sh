#!/usr/bin/env bash
#
# Duplique la plateforme Moodle qui tourne dans le Hub (conteneurs lms-moodle
# et urdfs.postgres) vers cette plateforme autonome :
#
#   1. export de la base urdfs_moodle et des fichiers (moodledata) du Hub ;
#   2. restauration ici (restauration.sh), adresse remplacée par MOODLE_URL ;
#   3. connexion par la page de Moodle (renvoi vers Keycloak coupé), sauf si
#      MOODLE_OIDC_ISSUER_URL est renseigné ;
#   4. réseau interne autorisé (Jobe, Ollama).
#
# Le Hub n'est PAS modifié : il continue de tourner tel quel. Les archives
# exportées restent dans le dossier des sauvegardes (point de retour).
#
#   ./scripts/migrer-depuis-hub.sh [ancienne_url]     (défaut : https://moodle.urdfs.dev)
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/_commun.sh"

OLD_URL="${1:-https://moodle.urdfs.dev}"
HUB_DB_CONTAINER="${HUB_DB_CONTAINER:-urdfs.postgres}"
HUB_MOODLE_CONTAINER="${HUB_MOODLE_CONTAINER:-lms-moodle}"
HUB_DB_NAME="${HUB_DB_NAME:-urdfs_moodle}"

for c in "$HUB_DB_CONTAINER" "$HUB_MOODLE_CONTAINER"; do
  docker inspect -f '{{.State.Running}}' "$c" 2>/dev/null | grep -q true \
    || { echo "ERREUR : le conteneur du Hub $c ne tourne pas." >&2; exit 1; }
done

STAMP="$(date +%Y-%m-%d_%H-%M-%S)"
mkdir -p "$BACKUP_DIR"
DB_FILE="$BACKUP_DIR/moodle_db_hub_$STAMP.dump"
DATA_FILE="$BACKUP_DIR/moodle_data_hub_$STAMP.tar.gz"

echo "== Export depuis le Hub ($OLD_URL)"
docker exec "$HUB_DB_CONTAINER" pg_dump -U postgres -d "$HUB_DB_NAME" -Fc --no-owner > "$DB_FILE.part"
mv "$DB_FILE.part" "$DB_FILE"
docker exec "$HUB_MOODLE_CONTAINER" tar -czf - -C /var/www \
  --exclude=moodledata/cache --exclude=moodledata/localcache --exclude=moodledata/sessions \
  --exclude=moodledata/temp --exclude=moodledata/trashdir moodledata > "$DATA_FILE.part"
mv "$DATA_FILE.part" "$DATA_FILE"
echo "   base : $(du -h "$DB_FILE" | cut -f1), fichiers : $(du -h "$DATA_FILE" | cut -f1)"

echo "== Restauration dans la plateforme autonome ($MOODLE_URL)"
URDFS_OUI=1 "$PROJECT_DIR/scripts/restauration.sh" "$DB_FILE" "$DATA_FILE" "$OLD_URL"

echo "== Connexion"
if [ -n "${MOODLE_OIDC_ISSUER_URL:-}" ]; then
  moodle_php /var/www/html/public/theme/urdfs/cli/setup_sso.php --apply | grep -E "Termine|rreur" || true
else
  # Plus de renvoi automatique vers Keycloak : la page de connexion de Moodle s'affiche.
  moodle_php /var/www/html/public/theme/urdfs/cli/setup_sso.php --disable --apply | tail -1
  moodle_php /opt/urdfs-scripts/sans_keycloak.php --apply
fi

echo "== Réseau interne"
moodle_php /opt/urdfs-scripts/reseau_interne.php --subnet="${MOODLE_SUBNET:-172.31.250.0/24}" --apply | tail -1
moodle_php /var/www/html/admin/cli/purge_caches.php

echo
echo "Plateforme dupliquée : $MOODLE_URL"
echo "Archives de départ : $DB_FILE et $DATA_FILE"

# shellcheck shell=bash
# Fonctions communes aux scripts shell de la plateforme (source, ne s'exécute pas seul).
#
# - se place dans le dossier du projet, d'où qu'on lance le script ;
# - lit .env (fins de ligne Windows tolérées) ;
# - résout le dossier des sauvegardes (URDFS_BACKUP_DIR, relatif au projet).

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_DIR"

if [ ! -f .env ]; then
  echo "ERREUR : fichier .env introuvable dans $PROJECT_DIR (cp .env.example .env)" >&2
  exit 1
fi
set -a
# shellcheck disable=SC1090
source <(sed 's/\r$//' .env)
set +a

BACKUP_DIR="${URDFS_BACKUP_DIR:-./sauvegardes}"
case "$BACKUP_DIR" in /*) ;; *) BACKUP_DIR="$PROJECT_DIR/${BACKUP_DIR#./}" ;; esac
KEEP_DAYS="${URDFS_BACKUP_KEEP:-14}"

# Commande PHP de Moodle dans le conteneur, en www-data.
moodle_php() { docker compose exec -T -u www-data moodle php "$@"; }

# Attend que Moodle réponde en ligne de commande (base prête, code présent).
attendre_moodle() {
  for _ in $(seq 1 60); do
    docker compose exec -T -u www-data moodle php -r 'exit(0);' >/dev/null 2>&1 && return 0
    sleep 2
  done
  echo "ERREUR : le conteneur moodle ne répond pas." >&2
  return 1
}

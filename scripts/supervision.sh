#!/usr/bin/env bash
#
# URDFS - Supervision de la plateforme Moodle.
#
# Vérifie :
#   - que chaque service tourne et que son contrôle de santé est bon
#     (moodle, cron, cron-adhoc, db, redis, proxy) ;
#   - que le site répond en HTTPS ;
#   - l'état interne de Moodle (scripts/etat_plateforme.php) : cron, contrôles
#     intégrés, tâches en échec, file d'attente, espace disque ;
#   - la mémoire du Redis des sessions ;
#   - l'âge de la dernière sauvegarde (moins de 26 h).
#
# Affiche un bilan ; code de sortie 1 s'il y a une alerte. Si
# URDFS_ALERTE_EMAIL est renseigné dans .env, envoie le bilan par mail en cas
# d'alerte (par le serveur SMTP de Moodle). Une même alerte n'est renvoyée
# qu'une fois par jour.
#
# Usage :
#   ./scripts/supervision.sh
# Cron du serveur (toutes les 15 minutes) :
#   */15 * * * * /chemin/vers/urdfs-moodle/scripts/supervision.sh >> /var/log/urdfs-supervision.log 2>&1

set -uo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/mnt/wsl/docker-desktop/cli-tools/usr/bin"
# shellcheck source=scripts/_commun.sh
source "$(dirname "${BASH_SOURCE[0]}")/_commun.sh"

BILAN=""
ALERTES=0
ok()     { BILAN+="OK     $*"$'\n'; }
alerte() { BILAN+="ALERTE $*"$'\n'; ALERTES=$((ALERTES + 1)); }

# --- Services -----------------------------------------------------------------
for svc in proxy moodle cron cron-adhoc db redis; do
  id=$(docker compose ps -q "$svc" 2>/dev/null)
  if [ -z "$id" ]; then
    alerte "Service $svc : arrêté"
    continue
  fi
  etat=$(docker inspect -f '{{.State.Status}} {{if .State.Health}}{{.State.Health.Status}}{{end}}' "$id")
  case "$etat" in
    "running healthy" | "running ") ok "Service $svc : $etat" ;;
    "running starting") ok "Service $svc : démarrage en cours" ;;
    *) alerte "Service $svc : $etat" ;;
  esac
done

# --- Site en HTTPS ---------------------------------------------------------------
if [ -n "${MOODLE_URL:-}" ]; then
  code=$(curl -sk -o /dev/null -m 20 -w '%{http_code} %{time_total}' "$MOODLE_URL/login/index.php")
  case "${code%% *}" in
    200|303) ok "Site $MOODLE_URL : HTTP ${code%% *} en ${code##* } s" ;;
    *) alerte "Site $MOODLE_URL : HTTP ${code%% *}" ;;
  esac
fi

# --- État interne de Moodle -------------------------------------------------------
interne=$(docker compose exec -T -u www-data moodle php /opt/urdfs-scripts/etat_plateforme.php 2>&1)
BILAN+="$interne"$'\n'
ALERTES=$((ALERTES + $(grep -c '^ALERTE' <<<"$interne")))

# --- Redis des sessions -------------------------------------------------------------
mem=$(docker compose exec -T redis redis-cli info memory 2>/dev/null | tr -d '\r')
used=$(sed -n 's/^used_memory:\([0-9]*\)/\1/p' <<<"$mem")
max=$(sed -n 's/^maxmemory:\([0-9]*\)/\1/p' <<<"$mem")
if [ -n "$used" ] && [ -n "$max" ] && [ "$max" -gt 0 ]; then
  pct=$((used * 100 / max))
  if [ "$pct" -lt 80 ]; then ok "Redis (sessions) : $pct % de la mémoire"; else alerte "Redis (sessions) : $pct % de la mémoire (pleine = connexions impossibles)"; fi
else
  alerte "Redis (sessions) : pas de réponse"
fi

# --- Sauvegardes -----------------------------------------------------------------
dernier=$(ls -t "$BACKUP_DIR"/moodle_db_*.dump 2>/dev/null | head -1)
if [ -z "$dernier" ]; then
  alerte "Sauvegarde : aucune dans $BACKUP_DIR"
else
  age=$(( ($(date +%s) - $(stat -c %Y "$dernier")) / 3600 ))
  if [ "$age" -lt 26 ]; then ok "Sauvegarde : $(basename "$dernier") (il y a $age h)"; else alerte "Sauvegarde : la dernière date de $age h ($(basename "$dernier"))"; fi
fi

# --- Bilan ---------------------------------------------------------------------------
echo "=== Supervision Moodle URDFS - $(date '+%Y-%m-%d %H:%M') ==="
printf '%s' "$BILAN"
[ "$ALERTES" -eq 0 ] && { echo "Tout est en ordre."; exit 0; }
echo "$ALERTES alerte(s)."

# Alerte par mail, une fois par jour pour un même ensemble d'alertes.
if [ -n "${URDFS_ALERTE_EMAIL:-}" ]; then
  empreinte=$(grep '^ALERTE' <<<"$BILAN" | sed 's/[0-9]//g' | md5sum | cut -c1-12)
  marque="/tmp/urdfs-supervision-$empreinte-$(date +%F)"
  if [ ! -f "$marque" ]; then
    if docker compose exec -T -u www-data -e MESSAGE="$BILAN" moodle php /opt/urdfs-scripts/test_mail.php \
        --to="$URDFS_ALERTE_EMAIL" --sujet="[Moodle URDFS] $ALERTES alerte(s) de supervision" >/dev/null; then
      touch "$marque"
      echo "Alerte envoyée à $URDFS_ALERTE_EMAIL."
    else
      echo "Alerte NON envoyée (serveur de messagerie ?)."
    fi
  fi
fi
exit 1

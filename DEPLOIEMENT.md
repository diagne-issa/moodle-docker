# Déployer Moodle URDFS

Du serveur nu à la plateforme en ligne. Compter une demi-journée, dont une bonne
part d'attente (construction de l'image, transfert des données).

## 1. Ce qu'il faut avant de commencer

| Élément | Qui le fournit | Détail |
|---|---|---|
| Serveur Linux (Ubuntu 22.04/24.04 ou Debian 12) | DSI | 4 Go de mémoire minimum, 8 Go avec l'IA locale ; 2 processeurs ; 50 Go de disque |
| Nom de domaine | DSI | Ex. `lms.urdfs.sn`, qui pointe vers l'adresse IP du serveur (enregistrement DNS A) |
| Ports 80 et 443 ouverts | DSI | Pour le HTTPS et son certificat Let's Encrypt |
| Serveur SMTP de l'université | Service informatique | Hôte et port ; sans lui, pas de « mot de passe oublié » ni de notifications |
| Accès au dépôt Git | Équipe | Pour récupérer ce projet |

## 2. Préparer le serveur

```bash
# Docker et le plugin compose (méthode officielle)
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker "$USER"     # puis se reconnecter

git clone <url-du-depot> urdfs-moodle
cd urdfs-moodle
cp .env.example .env
```

Compléter `.env` :

| Variable | Valeur de production |
|---|---|
| `MOODLE_DOMAIN` | `lms.urdfs.sn` (le nom choisi) |
| `MOODLE_URL` | `https://lms.urdfs.sn` |
| `ACME_EMAIL` | adresse de l'équipe (alertes du certificat) |
| `HTTP_PORT`, `HTTPS_PORT` | `80`, `443` |
| `MOODLE_DB_PASSWORD` | long et aléatoire : `python3 -c "import secrets; print(secrets.token_urlsafe(32))"` |
| `MOODLE_SMTP_HOSTS` | `smtp.urdfs.sn:587` (exemple) |
| `COMPOSE_PROFILES` | `coderunner,antivirus` (+ `ia` si 8 Go) |

```bash
docker compose build
```

## 3. Mettre les données en place

**Reprendre la plateforme de développement** (comptes, cours, notes, réglages) :

1. Sur le poste de développement, produire les deux archives. Depuis ce projet :
   `./scripts/migrer-depuis-hub.sh` (duplique le Moodle du Hub et laisse les
   archives `moodle_db_hub_*.dump` et `moodle_data_hub_*.tar.gz` dans `sauvegardes/`).
2. Copier ces deux fichiers sur le serveur (`scp`), dans `sauvegardes/`.
3. Sur le serveur :
   ```bash
   ./scripts/restauration.sh sauvegardes/moodle_db_hub_XXX.dump sauvegardes/moodle_data_hub_XXX.tar.gz https://moodle.urdfs.dev
   docker compose exec -u www-data moodle php /opt/urdfs-scripts/sans_keycloak.php --apply
   docker compose exec -u www-data moodle php /opt/urdfs-scripts/reseau_interne.php --subnet=172.31.250.0/24 --apply
   ```

**Ou partir d'une plateforme vide** : `./scripts/install.sh`.

## 4. Vérifier

- `https://lms.urdfs.sn` s'ouvre avec un cadenas valide (Let's Encrypt).
- Connexion administrateur, puis *Administration du site → Notifications* : aucune alerte bloquante.
- *Administration du site → Serveur → Tâches → Tâches planifiées* : le cron tourne (dernière exécution < 2 min).
- *Mot de passe oublié* avec un compte de test : l'e-mail arrive.
- Un cours, un devoir, le relevé de notes, l'emploi du temps s'affichent.

## 5. Sauvegardes (avant d'ouvrir aux utilisateurs)

```bash
./scripts/sauvegarde.sh                      # test manuel
crontab -e                                   # puis ajouter, chaque nuit à 2 h :
0 2 * * * /chemin/vers/urdfs-moodle/scripts/cron-sauvegarde.sh
```

Les archives doivent aussi partir **hors du serveur** (autre machine, stockage de
l'université) : une sauvegarde sur le même disque ne protège pas d'une panne du serveur.
Restaurer : `./scripts/restauration.sh <base.dump> <fichiers.tar.gz>`.

## 6. Mettre à jour

```bash
git pull
docker compose build && docker compose up -d
docker compose exec -u www-data moodle php /var/www/html/admin/cli/upgrade.php --non-interactive
docker compose exec -u www-data moodle php /var/www/html/admin/cli/purge_caches.php
```

Toujours faire une sauvegarde juste avant.

## 7. Connexion

- **Sans Keycloak** (par défaut) : page de connexion de Moodle. Les comptes repris
  du Hub n'ont pas de mot de passe Moodle : chacun utilise « Mot de passe oublié ».
- **Avec Keycloak** (quand le Hub sera en ligne) : renseigner `MOODLE_OIDC_ISSUER_URL`,
  `MOODLE_OIDC_CLIENT_ID`, `MOODLE_OIDC_CLIENT_SECRET`, puis
  `docker compose exec -u www-data moodle php /var/www/html/public/theme/urdfs/cli/setup_sso.php --apply`.

## Dépannage rapide

| Symptôme | Cause probable |
|---|---|
| Avertissement de certificat | Le nom ne pointe pas encore vers le serveur, ou port 80 fermé : Let's Encrypt n'a pas pu valider. `docker compose logs proxy` |
| Boucle de redirection | `MOODLE_URL` ne correspond pas à l'adresse tapée (http/https, port) |
| « Database connection failed » | `MOODLE_DB_PASSWORD` changé après la création de la base : la base garde l'ancien |
| Aucun e-mail | `MOODLE_SMTP_HOSTS` vide ou serveur injoignable depuis le conteneur |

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
| Clé Google Agenda (facultatif) | Équipe | Fichier JSON du compte de service, voir [section 8](#8-google-agenda-facultatif) |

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
| `MOODLE_SMTP_SECURE` | `tls` (port 587) ou `ssl` (port 465) |
| `MOODLE_SMTP_USER`, `MOODLE_SMTP_PASS` | compte d'envoi fourni par le service informatique |
| `MOODLE_NOREPLY` | `noreply@urdfs.edu.sn` (adresse d'expédition des notifications) |
| `URDFS_ALERTE_EMAIL` | adresse de l'équipe technique (alertes de supervision) |
| `MOODLE_DIVERT_EMAILS` | **vide** en production (en recette : une adresse qui reçoit tous les e-mails) |
| `MOODLE_MAIL_LOGO_URL` | **vide** en production : l'icône des e-mails (`theme/urdfs/pix/logo-mail.png`, sur fond blanc plein) est servie par le site. Sur le poste de développement, le réglage `urdfsmaillogo` de la base pointe vers un service de conversion d'images (images.weserv.nl) : le retirer avec `php admin/cli/cfg.php --name=urdfsmaillogo --unset` |

Les noms du Hub sont aussi acceptés : `MOODLE_SMTP_HOST` + `MOODLE_SMTP_PORT`,
`MOODLE_SMTP_PASSWORD`, `MOODLE_SMTP_STARTTLS` / `MOODLE_SMTP_SSL` (true/false),
`MOODLE_SMTP_FROM`. Exemple validé : relais Google `smtp-relay.gmail.com:587`,
STARTTLS, compte d'envoi authentifié, expéditeur `no-reply@urdfs.edu.sn`.
| `COMPOSE_PROFILES` | `coderunner,antivirus` (+ `ia` si 8 Go) |
| `URDFS_GOOGLE_KEY` | `/opt/urdfs/secrets/google-agenda.json` (facultatif, voir section 8) |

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

## 5 bis. Messagerie et supervision

Tester le serveur SMTP (le message doit arriver dans la boîte indiquée) :

```bash
docker compose exec -T -u www-data moodle php /opt/urdfs-scripts/test_mail.php --to=adresse@urdfs.edu.sn
```

Supervision toutes les 15 minutes (services, site, cron, tâches en échec,
disque, Redis, âge de la sauvegarde ; mail à `URDFS_ALERTE_EMAIL` en cas
d'alerte, une fois par jour) :

```bash
crontab -e                                   # puis ajouter :
*/15 * * * * /chemin/vers/urdfs-moodle/scripts/supervision.sh >> /var/log/urdfs-supervision.log 2>&1
```

Le cron de Moodle tourne dans deux conteneurs : `cron` (tâches planifiées,
relancé chaque minute) et `cron-adhoc` (tâches ponctuelles). Chacun a un
contrôle de santé visible dans `docker compose ps`. Les réglages
correspondants sont appliqués par `scripts/setup_performance.php`.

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

## 7 bis. Application mobile

`install.sh` lance `scripts/setup_mobile.php`. Il enregistre l'adresse de la feuille de style
(`mobilecssurl`) d'après `wwwroot` : le relancer si l'adresse du site change. Ensuite :

1. Sur un téléphone, installer l'application « Moodle », saisir l'adresse publique du site et se
   connecter : la page de connexion URDFS s'ouvre dans le navigateur, puis revient à l'application.
2. Notifications : **Administration du site › Généralités › Mobile › Notifications** inscrit le site
   sur apps.moodle.com (compte gratuit, à créer par l'URDFS).

## 8. Google Agenda (facultatif)

Chaque créneau de l'emploi du temps devient un événement Google Agenda : le groupe de la classe
est invité et la salle est réservée. Sans cette étape, les créneaux partent aux groupes par
invitation e-mail, et tout le reste fonctionne.

Déjà fait côté Google (décembre 2026) :

| Élément | Valeur |
|---|---|
| Projet Google Cloud | `urdfs-moodle-agenda` (API Google Calendar activée) |
| Compte de service | `moodle-agenda@urdfs-moodle-agenda.iam.gserviceaccount.com` |
| ID client (délégation) | `105166219098082436462` |
| Champs d'application délégués | `calendar.events`, `calendar.freebusy` |
| Compte organisateur | `support.cfs@urdfs.edu.sn` |

**Où est la clé.** Un seul exemplaire, sur le poste de développement :
`~/secrets/urdfs/google-agenda.json` (dossier en 700). Elle n'est ni dans Git, ni dans Moodle,
ni dans les sauvegardes. Si elle est perdue, on n'essaie pas de la retrouver : on en crée une
nouvelle (Cloud Console, compte de service, onglet *Clés*) et on supprime l'ancienne.

**La mettre sur le serveur :**

```bash
# Sur le serveur
sudo mkdir -p /opt/urdfs/secrets && sudo chmod 700 /opt/urdfs/secrets && sudo chown "$USER" /opt/urdfs/secrets

# Depuis le poste de développement (copie chiffrée par SSH)
scp ~/secrets/urdfs/google-agenda.json <utilisateur>@<serveur>:/opt/urdfs/secrets/google-agenda.json

# Sur le serveur : lisible dans le conteneur (le dossier, lui, reste fermé)
chmod 644 /opt/urdfs/secrets/google-agenda.json
```

Puis `URDFS_GOOGLE_KEY=/opt/urdfs/secrets/google-agenda.json` dans `.env`, et :

```bash
docker compose up -d moodle cron
docker compose exec -u www-data moodle php /var/www/html/public/local/urdfs/cli/google_agenda.php --sujet=support.cfs@urdfs.edu.sn --essai
```

La commande doit afficher « Jeton d'accès : obtenu », les salles « accessible », et l'essai
« Création OK … Suppression OK » (événement sans invité, aussitôt supprimé).

**Mettre en service**, dans *Administration du site › Plugins › Plugins locaux › Outils URDFS* :

1. Cocher **Activer Google Agenda**, en laissant **Mode test** coché ; mettre son adresse dans
   **Adresse de test**.
2. Planifier un créneau d'une classe pilote : l'événement « [TEST] … » arrive dans l'agenda de
   l'organisateur et à l'adresse de test.
3. Décocher **Mode test** : les créneaux suivants invitent le groupe de la classe et la salle.

Ne pas activer Google Agenda sur un poste de développement relié à la vraie clé : les créneaux de
test iraient dans le vrai agenda de l'organisateur.

## Dépannage rapide

| Symptôme | Cause probable |
|---|---|
| Avertissement de certificat | Le nom ne pointe pas encore vers le serveur, ou port 80 fermé : Let's Encrypt n'a pas pu valider. `docker compose logs proxy` |
| Boucle de redirection | `MOODLE_URL` ne correspond pas à l'adresse tapée (http/https, port) |
| « Database connection failed » | `MOODLE_DB_PASSWORD` changé après la création de la base : la base garde l'ancien |
| Aucun e-mail | `MOODLE_SMTP_HOSTS` vide ou serveur injoignable depuis le conteneur |
| Google Agenda : « Clé … introuvable ou illisible » | `URDFS_GOOGLE_KEY` vide ou faux, fichier pas en 644, ou conteneur pas relancé après le changement de `.env` |
| Google Agenda : `unauthorized_client` | Délégation absente ou champs d'application différents (admin.google.com › Sécurité › Commandes des API) |
| Google Agenda : `invalid_grant` | Compte organisateur inconnu ou suspendu, ou heure du serveur décalée |

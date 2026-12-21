# Architecture Docker

Deux services applicatifs, un volume de fichiers et des montages depuis le disque, branchés sur
l'infrastructure du Hub URDFS. Avec une subtilité sur le conteneur cron qui a coûté plusieurs heures.

## Les deux services applicatifs

Orchestrés par `docker-compose.yml`, projet Compose `moodle-docker` (nom figé : volume et
conteneurs gardent leur nom). Les deux services rejoignent `urdfs-dev-network`, partagé avec
Traefik, Keycloak et PostgreSQL.

| Service | Image | Rôle |
|---|---|---|
| `moodle` | `lms-moodle:local` | Serveur web + PHP. Construit depuis le `Dockerfile` local. Servi par le Traefik du Hub sur `https://moodle.urdfs.dev`, sans port publié sur l'hôte. |
| `moodle-cron` | `lms-moodle:local` | Boucle qui exécute `admin/cli/cron.php` toutes les 60 secondes. Indispensable : notifications, inscriptions par cohorte, rapports, purges programmées. |

La base `urdfs_moodle` et le compte `urdfs_moodle_user` sont créés par
`postgres-bootstrap` dans le projet Compose `infrastructure`. Démarrer l'infrastructure et attendre
la fin de ce bootstrap avant Moodle. L'application utilise `postgres` comme hôte sur le réseau
partagé ; elle ne lance ni ne supprime son propre conteneur PostgreSQL.

Le retrait de l'ancien service PostgreSQL ne migre pas ses données. Son ancien volume demeure
indépendant : sauvegarder la base puis l'importer dans l'instance partagée avant de reprendre une
installation Moodle existante.

De même, si la base partagée `moodle` a déjà été créée ou utilisée, le passage à `urdfs_moodle`
ne transfère pas ses tables : la renommer ou sauvegarder/restaurer son contenu avant de relancer Moodle.

!!! note "Servi par Traefik, en HTTPS"

    Les étiquettes `traefik.*` du service `moodle` déclarent la route `moodle.urdfs.dev` sur le
    point d'entrée HTTPS du Traefik du Hub ; Traefik termine le HTTPS et transmet en HTTP au
    conteneur. L'adresse du site (`MOODLE_WWWROOT`, lue par `config.php`) doit être exactement
    `https://moodle.urdfs.dev`, sinon Moodle génère des URL invalides et les redirections tournent
    en boucle. Le port `8090` utilisé au début du projet a été supprimé.

## Persistance : ce qui survit, ce qui disparaît

#### Volumes nommés

- `moodledata` : fichiers déposés, caches, sessions

La base est persistée dans le volume `postgres_data` géré par l'infrastructure URDFS. Un
`docker compose --env-file ../../.env --env-file .env down -v` lancé depuis le dossier Moodle supprime uniquement `moodledata` ; il
n'affecte pas la base partagée.

Le volume Moodle survit à `docker compose --env-file ../../.env --env-file .env down` et est détruit par `down -v`.
#### Montages depuis le disque

- `./config.php`
- `./theme/urdfs` → `public/theme/urdfs`
- `./plugins/auth_urdfs` → `public/auth/urdfs`
- `./docker/urdfs-ca.ini` → configuration PHP (confiance dans l'autorité locale)
- `../../infrastructure/traefik/certs` → `/etc/urdfs-certs`, certificats du Hub (lecture seule)

Éditables directement : le changement est visible sans reconstruire l'image.

!!! warning "Les montages sont les mêmes dans les DEUX conteneurs"

    `moodle` et `moodle-cron` partagent exactement les mêmes montages. Ce n'est pas de la redondance :
    le cron reconstruit la table des composants (`moodledata/cache/core_component.php`). S'il ne voit pas
    un thème ou un plugin monté, il génère une table incomplète et le site tombe, par exemple avec
    `Class "theme_moove\util\settings" not found` du temps du thème Moove : une panne intermittente
    particulièrement pénible à diagnostiquer, puisqu'elle survient plusieurs minutes après un
    déploiement apparemment réussi.

## Version figée

Le `Dockerfile` reçoit `MOODLE_BRANCH` depuis `.env`. Cette variable pointe sur le **tag** `v5.1.10`,
pas sur une branche.

```bash
# .env
MOODLE_BRANCH=v5.1.10
```

Auparavant elle suivait une branche mobile. Une simple reconstruction de l'image a fait passer le
site de 5.1.5 à 5.1.6 sans intervention, en cassant au passage un chemin SCSS codé en dur. Avec un
tag, la même commande produit toujours exactement la même version.

!!! tip "Monter de version plus tard"

    Changer le tag dans `.env`, sauvegarder les volumes, puis
    `docker compose --env-file ../../.env --env-file .env build --no-cache && docker compose --env-file ../../.env --env-file .env up -d`. Moodle détecte la nouvelle version et
    propose la mise à niveau de la base. Toujours tester sur une copie d'abord.

## `config.php`

Ce fichier existe sur le disque et est monté dans les conteneurs. Il vivait initialement dans le
système de fichiers éphémère du conteneur et disparaissait à chaque `docker compose --env-file ../../.env --env-file .env down`, obligeant
à tout réinstaller.

```php
$CFG->dbtype    = getenv('MOODLE_DB_TYPE')     ?: 'pgsql';
$CFG->dbhost    = getenv('MOODLE_DB_HOST')     ?: 'postgres';
$CFG->dbname    = getenv('MOODLE_DB_NAME')     ?: 'urdfs_moodle';
$CFG->dbuser    = getenv('MOODLE_DB_USER')     ?: 'urdfs_moodle_user';
$CFG->dbpass    = getenv('MOODLE_DB_PASSWORD') ?: '';

$CFG->wwwroot   = getenv('MOODLE_WWWROOT')   ?: 'http://localhost:8090';
// Derrière Traefik, qui termine le HTTPS : sans sslproxy, Moodle croirait
// recevoir du HTTP et redirigerait en boucle.
$CFG->sslproxy  = strpos($CFG->wwwroot, 'https://') === 0;
$CFG->dataroot  = getenv('MOODLE_DATA_ROOT') ?: '/var/www/moodledata';

require_once(__DIR__ . '/lib/setup.php');
```

**Aucun secret n'y figure** : toutes les valeurs viennent de `.env`, transmises aux conteneurs par
`docker-compose.yml`. Le fichier peut donc être versionné sans rien exposer.

### Courriels et débogage

Deux réglages comptent pour une démonstration. Ils sont aujourd'hui enregistrés dans la base (réglages
du site), et non dans `config.php` :

- `noemailever = 1` : sans serveur SMTP, chaque remise de devoir déclenchait une erreur d'envoi
  bloquante. Ce réglage fait avaler silencieusement les courriels.
- débogage désactivé (`debug = 0`) : supprime les traces rouges affichées en pleine page.
  Indispensable devant un public.

!!! warning "Pour développer, remettre le débogage"

    En phase de mise au point, *Administration du site → Développement → Débogage* (ou
    `$CFG->debug = 32767;` et `$CFG->debugdisplay = 1;` ajoutés temporairement dans `config.php`)
    fait apparaître les erreurs PHP exactes. Ne surtout pas laisser ces valeurs pour une
    démonstration ou en production.

## Le dossier du projet

```text
urdfs-hub/integrations/moodle/
├── docker-compose.yml   Les deux services applicatifs, routage Traefik, réseau partagé
├── Dockerfile           Image Moodle, version épinglée, plugins tiers
├── .env                 Variables : version, base, admin, connexion Keycloak (non versionné)
├── config.php           Configuration Moodle, montée dans les conteneurs
├── php.ini              Limites d'upload, mémoire
├── docker/urdfs-ca.ini  Confiance PHP dans l'autorité HTTPS locale
├── theme/urdfs/         Le thème URDFS, le cœur du travail (et ses scripts cli/)
├── plugins/auth_urdfs/  Plugin de connexion par le Hub
└── scripts/             Scripts CLI idempotents
```

!!! note "Travailler dans le bon dossier"

    Seul le dossier **cloné depuis le dépôt Git** est monté dans les conteneurs : c'est celui que
    Docker lit. Une copie du projet posée ailleurs sur le disque n'est pas montée, et toute
    modification qui y est faite reste sans effet, cause classique du « pourquoi mes changements ne
    s'appliquent pas ». En cas de doute : `docker compose --env-file ../../.env --env-file .env config` affiche les chemins réellement
    montés.

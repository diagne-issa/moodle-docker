# Moodle URDFS

Plateforme d'apprentissage de l'Université Rose Dieng France-Sénégal : Moodle 5.1,
thème URDFS, plugin `local_urdfs` (relevé de notes, emploi du temps, volumes horaires).

Ce projet est **autonome** : il ne dépend pas du Hub. Proxy HTTPS, base de données,
cache et tâches planifiées tournent dans ses propres conteneurs ; tous les réglages
sont dans un seul fichier `.env`.

## Démarrer

```bash
cp .env.example .env        # puis compléter : mots de passe, adresse, SMTP
docker compose build        # construit l'image Moodle (10 à 20 min la première fois)
```

Ensuite, **une** des deux voies :

| Voie | Commande | Résultat |
|---|---|---|
| Reprendre la plateforme existante | `./scripts/migrer-depuis-hub.sh` (depuis le poste qui fait tourner le Hub) ou `./scripts/restauration.sh <base.dump> <fichiers.tar.gz> <ancienne_url>` | Comptes, cours, notes, réglages repris, adresse remplacée |
| Plateforme vide | `./scripts/install.sh` | Moodle installé et configuré URDFS (maquette, rôles, volumes), sans comptes ni contenus |

Le guide complet, du serveur nu à la mise en ligne : [DEPLOIEMENT.md](DEPLOIEMENT.md).

## Sur un poste de développement

Avec `MOODLE_URL=https://moodle.localhost:8443` (ports 8080/8443), Let's Encrypt ne peut pas
délivrer de certificat. Pour éviter l'avertissement du navigateur, créer un certificat mkcert
(autorité locale déjà reconnue par Windows) dans `certs-local/` et un `docker-compose.override.yml`
qui le donne à Traefik. Ces deux éléments sont ignorés par git et n'existent jamais sur le serveur.

```bash
mkdir -p certs-local && cd certs-local
mkcert.exe -cert-file moodle-local.crt -key-file moodle-local.key moodle.localhost localhost 127.0.0.1
```

`certs-local/tls.yml` déclare ce certificat (et renvoie `https://localhost:8443` vers
`https://moodle.localhost:8443`) ; la surcharge ajoute `--providers.file.filename=/certs-local/tls.yml`
aux options du proxy et monte `./certs-local`.

## Au quotidien

```bash
docker compose ps                         # état des services
docker compose logs -f moodle             # journal de Moodle
./scripts/sauvegarde.sh                   # sauvegarde base + fichiers
docker compose exec -u www-data moodle php /var/www/html/admin/cli/purge_caches.php
```

## Contenu

| Dossier | Rôle |
|---|---|
| `Dockerfile`, `php.ini`, `config.php` | Image Moodle 5.1.10 et ses plugins (version figée) |
| `docker-compose.yml` | Proxy HTTPS (Traefik + Let's Encrypt), Moodle, cron, PostgreSQL 17, Redis ; options Jobe, Ollama, ClamAV |
| `theme/urdfs/` | Thème URDFS (interface FR/EN, espaces par profil, vitrine publique) |
| `plugins/local_urdfs`, `plugins/auth_urdfs` | Outils URDFS ; connexion par le Hub (facultative) |
| `scripts/` | Installation, migration, sauvegarde, restauration, réglages |
| `docs/` | Documentation détaillée (site MkDocs) |
| `reference/keycloak-login/` | Thème de la page de connexion du Hub, modèle pour celle de Moodle |

## Connexion

Sans Keycloak (`MOODLE_OIDC_ISSUER_URL` vide), on se connecte par la page de Moodle.
Les comptes repris du Hub définissent leur mot de passe par « Mot de passe oublié » :
le serveur e-mail (`MOODLE_SMTP_HOSTS`) doit être configuré.

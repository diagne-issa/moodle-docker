# Lancer la plateforme

Les commandes du quotidien, et le réflexe qui évite de perdre une heure sur un changement qui
« ne marche pas ».

## Prérequis

La plateforme tourne entièrement dans Docker, et le fonctionnement est **identique sur Windows,
macOS et Linux**. Elle s'appuie sur l'infrastructure du Hub URDFS : Traefik la sert en HTTPS et
Keycloak gère la connexion.

| Système | À installer |
|---|---|
| Windows | [Docker Desktop](https://www.docker.com/products/docker-desktop/) et Git |
| macOS | [Docker Desktop](https://www.docker.com/products/docker-desktop/) et Git |
| Linux | Docker Engine, le plugin Compose et Git |

Côté Hub, trois éléments doivent être en place, comme décrit dans le guide de démarrage du Hub :

- l'infrastructure du Hub démarrée (Traefik, PostgreSQL, Keycloak et le réseau `urdfs-dev-network`) ;
- les paramètres partagés `URDFS_MOODLE_DB_PASSWORD`, `OIDC_ISSUER_URL`,
  `MOODLE_OIDC_CLIENT_SECRET` et `MOODLE_BASE_URL` définis dans le `.env` racine du Hub ;
  ils ne doivent pas être recopiés dans `integrations/moodle/.env` ;
- le **HTTPS local** créé avec mkcert (guide « HTTPS local avec mkcert » du Hub) ;
- l'hôte `moodle.urdfs.dev` déclaré dans le fichier `hosts` (`127.0.0.1 moodle.urdfs.dev`),
  sous Windows dans `C:\Windows\System32\drivers\etc\hosts`.

!!! note "Vérifier que Docker est prêt"

    `docker --version` puis `docker compose version` doivent répondre sans erreur. Sous Windows et
    macOS, Docker Desktop doit être lancé avant toute commande.

## Récupérer le projet

Les fichiers de configuration et adaptations URDFS de Moodle sont rangés dans
`integrations/moodle/` du monorepo Hub :

```bash
git clone <URL-DU-HUB> urdfs-hub
cd urdfs-hub/integrations/moodle
```

Toutes les commandes de cette documentation se lancent **depuis le dossier `integrations`**.

!!! tip "Quel terminal utiliser"

    Windows : PowerShell, le Terminal Windows ou WSL. macOS et Linux : le terminal du système. Les
    commandes `docker compose` sont les mêmes partout.

## Créer son fichier .env

Étape obligatoire, à faire **une seule fois** après le clone. Les identifiants de la base et du
compte administrateur ne sont pas versionnés : chacun crée les siens en partant du modèle fourni.

```bash
cp .env.example .env
```

Ouvrez ensuite `.env` et remplacez les valeurs propres à Moodle, notamment le mot de passe
administrateur. Le mot de passe PostgreSQL est `URDFS_MOODLE_DB_PASSWORD`, défini une seule fois
dans le `.env` racine ; Compose le transmet au conteneur sous le nom `MOODLE_DB_PASSWORD`.
Le bootstrap PostgreSQL de l'infrastructure crée automatiquement le compte et la base Moodle.
Le sous-réseau Docker ne se configure pas dans ce fichier : le script SSO détecte lui-même
l'adresse de Keycloak.

| Variable | Valeur en développement |
|---|---|
| `MOODLE_BASE_URL` (Hub) | `https://moodle.urdfs.dev` ; fournit aussi le `wwwroot` de Moodle |
| `OIDC_ISSUER_URL` (Hub, transmis comme `MOODLE_OIDC_ISSUER_URL`) | `https://auth.urdfs.dev/realms/urdfs` |
| `MOODLE_OIDC_CLIENT_ID` (Hub) | `urdfs-moodle` |
| `MOODLE_OIDC_CLIENT_SECRET` (Hub) | Secret du client OIDC Moodle |
| `URDFS_MOODLE_DB_PASSWORD` (Hub) | Mot de passe PostgreSQL Moodle |
| `URDFS_CA_BUNDLE` | `/etc/urdfs-certs/ca-bundle.pem` |

!!! warning "Ne jamais versionner son .env"

    Le fichier est volontairement listé dans `.gitignore`. Il contient des mots de passe :
    s'il part sur GitHub, ils sont exposés à tous ceux qui ont accès au dépôt. Le fichier
    `config.php` de Moodle ne contient d'ailleurs aucun secret, il lit ces variables.

## Démarrage

```bash
docker compose --env-file ../../.env --env-file .env up -d

# Vérifier les conteneurs Moodle ; PostgreSQL se vérifie dans le projet infrastructure
docker compose --env-file ../../.env --env-file .env ps
```

La plateforme est ensuite accessible sur **https://moodle.urdfs.dev**, servie par le Traefik du
Hub. Aucun port n'est publié directement par Moodle.

!!! note "Premier démarrage"

    La toute première fois, Docker construit l'image : comptez plusieurs minutes. Les démarrages
    suivants sont quasi instantanés.

    Avant Moodle, démarrez l'infrastructure URDFS et attendez la réussite du service
    `postgres-bootstrap` ; il crée la base `urdfs_moodle` et le compte `urdfs_moodle_user`.

## Installer la base la première fois

Sur une machine neuve, la base est vide et Moodle n'a encore aucune table. **Ne passez pas par
l'assistant web** : il est manuel, non reproductible, et demande de ressaisir des informations que
`.env` contient déjà. Une seule commande suffit.

```bash
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle php /var/www/html/admin/cli/install_database.php \
  --agree-license \
  --fullname="Université Rose Dieng France-Sénégal" \
  --shortname="URDFS" \
  --adminuser=admin \
  --adminemail=admin@urdfs.sn \
  --adminpass='…'
```

Moodle crée alors toutes ses tables et le compte administrateur, en lisant la connexion à la base
dans `config.php`, qui la tient lui-même de `.env`. Rien à saisir, rien à deviner.

!!! tip "Deux causes d'échec fréquentes"

    Le mot de passe administrateur doit respecter la politique de Moodle : au moins huit caractères,
    avec une majuscule, un chiffre et un caractère spécial. Sinon la commande s'arrête sans message
    très explicite.     Et si la connexion à la base échoue, vérifiez que l'infrastructure est démarrée et que
    `URDFS_MOODLE_DB_PASSWORD` est défini dans le `.env` racine du Hub et transmis par Compose.

!!! warning "Si l'assistant web s'affiche malgré tout"

    C'est que `config.php` n'a pas été trouvé. Le serveur de base de données à saisir est
    alors `postgres`, le nom du service Docker, et <strong>jamais</strong>
    `localhost` : Moodle tourne dans un conteneur et joint PostgreSQL par le réseau interne.
    Les autres champs reprennent les valeurs de `.env`, avec `mdl_` comme préfixe
    de tables.

Ensuite, appliquer la configuration du projet, dans cet ordre :

```bash
# Rôles et permissions
cat scripts/setup_roles.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php

# Arborescence Espace > Cluster > Programme > Niveau > Semestre > UE
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/seed_structure.php --apply

# Rôle Tuteur, puis relancer setup_roles.php pour que le technopédagogue puisse l'attribuer
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/create_role_tuteur.php --apply
cat scripts/setup_roles.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php

# Réglages du site (langue, notation, performance)
cat scripts/setup_reglages_site.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php

# Forum des actualités de l'accueil public
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/setup_actualites.php --apply

# Connexion unique par le Hub (Keycloak)
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/setup_sso.php --apply

# Purge finale
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle php /var/www/html/admin/cli/purge_caches.php
```

Pour reprendre dans le Hub des comptes déjà créés dans Moodle, voir
[Connexion unique](../technique/sso.md#reprendre-les-comptes-moodle).

## Les commandes du quotidien

| Besoin | Commande |
|---|---|
| Appliquer une modification de style ou de template | `docker compose --env-file ../../.env --env-file .env exec -u www-data -w /var/www/html/public moodle php ../admin/cli/purge_caches.php` |
| Exécuter un script du dossier `scripts/` | `cat scripts/NOM.php \| docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php` |
| Voir les erreurs PHP en direct | `docker compose --env-file ../../.env --env-file .env logs -f moodle` |
| Ouvrir un shell dans le conteneur | `docker compose --env-file ../../.env --env-file .env exec -u www-data moodle bash` |
| Redémarrer un seul service | `docker compose --env-file ../../.env --env-file .env restart moodle` |
| Arrêter sans rien perdre | `docker compose --env-file ../../.env --env-file .env down` |
| Repartir de zéro <span class="badge no">destructif</span> | `docker compose --env-file ../../.env --env-file .env down -v` |

!!! warning "down et down -v n'ont rien à voir"

    `down` arrête les conteneurs Moodle mais conserve ses fichiers. `down -v` **supprime le volume
    moodledata**. La base PostgreSQL partagée est gérée par l'infrastructure et n'est pas supprimée
    par cette commande.

## Le réflexe : purger les caches

!!! tip "Après toute modification dans theme/urdfs/"

    SCSS, mustache ou PHP : il faut purger les caches. Sans ça, Moodle continue de servir la version
    compilée précédente et on croit à tort que le changement n'a pas fonctionné. C'est de loin la
    première cause de « mais je viens de le modifier ».

```bash
docker compose --env-file ../../.env --env-file .env exec -u www-data -w /var/www/html/public moodle php ../admin/cli/purge_caches.php
```

Un raccourci fait gagner du temps quand on l'utilise souvent :

```bash
# macOS / Linux / WSL : à ajouter dans ~/.bashrc ou ~/.zshrc
alias mpurge='docker compose --env-file ../../.env --env-file .env exec -u www-data -w /var/www/html/public moodle php ../admin/cli/purge_caches.php'
```

```powershell
# Windows PowerShell : à ajouter dans le profil ($PROFILE)
function mpurge { docker compose --env-file ../../.env --env-file .env exec -u www-data -w /var/www/html/public moodle php ../admin/cli/purge_caches.php }
```

## Vider le cache navigateur aussi

Le CSS compilé est servi avec une URL versionnée, mais en cas de doute : ++ctrl+shift+r++ pour un
rechargement forcé.

!!! tip "Tester un autre rôle sans se déconnecter"

    Ouvrir une **fenêtre de navigation privée** et s'y connecter avec le compte étudiant ou enseignant.
    La session administrateur reste ouverte dans la fenêtre normale, ce qui permet de corriger et de
    vérifier en parallèle.

## Vérifier que tout va bien

1. **Les conteneurs Moodle tournent**

    `docker compose --env-file ../../.env --env-file .env ps` : `lms-moodle` et `lms-moodle-cron` doivent être *Up*. Vérifier
    `postgres` et `postgres-bootstrap` avec Compose depuis la racine du Hub.

2. **La page d'accueil répond**

    [https://moodle.urdfs.dev](https://moodle.urdfs.dev) affiche la vitrine URDFS (offre de
    formation, actualités), avec un cadenas et sans avertissement de certificat. « Connexion » mène
    à la page de connexion « URDFS LMS » du Hub.

3. **Le cron tourne**

    `docker compose --env-file ../../.env --env-file .env logs --tail 20 moodle-cron` : une exécution toutes les 60 secondes. C'est lui qui
    porte les inscriptions par cohorte et les notifications.

4. **Aucune erreur PHP**

    `docker compose --env-file ../../.env --env-file .env logs --tail 50 moodle`.

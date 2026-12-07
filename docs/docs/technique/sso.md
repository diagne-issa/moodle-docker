# Connexion unique (Hub URDFS)

Moodle ne gère plus ses propres connexions : il utilise la page de connexion du Hub URDFS (Keycloak).
Un seul compte, une seule page, pour toutes les plateformes de l'université.

## Où vit Moodle

Moodle est un logiciel externe intégré au Hub. Sa configuration et ses adaptations URDFS se
trouvent dans `urdfs-hub/integrations/moodle` ; le code du produit Moodle est téléchargé par Docker.

| Élément | Valeur |
|---|---|
| Adresse | `https://moodle.urdfs.dev`, servie en HTTPS par le Traefik du Hub (HTTP redirige) |
| Réseau | `urdfs-dev-network`, partagé avec Traefik et Keycloak |
| Nom de projet Compose | `moodle-docker`, figé : volumes et conteneurs gardent leur nom |
| Port 8090 | supprimé |

Sous Windows, ajouter `127.0.0.1 moodle.urdfs.dev` au fichier
`C:\Windows\System32\drivers\etc\hosts`, comme les autres hôtes du Hub.

## Comment la connexion fonctionne

1. **Clic sur « Connexion »**

    `/login/index.php` renvoie aussitôt vers Keycloak (`auth.urdfs.dev`). C'est le rôle du plugin
    `auth_urdfs` (`plugins/auth_urdfs`, monté dans `auth/urdfs`).

2. **Page de connexion du Hub**

    Thème `urdfs` de Keycloak. Le logo ramène à l'accueil de l'application d'origine : Moodle pour
    un utilisateur venu de Moodle (`baseUrl` du client `urdfs-moodle`).

3. **Retour dans Moodle**

    Le service OAuth 2 natif (`auth_oauth2`, émetteur « URDFS ») reçoit l'identité. Un compte Moodle de
    même adresse e-mail est relié automatiquement ; sinon un compte est créé.

4. **Déconnexion**

    `auth_urdfs` déconnecte aussi de Keycloak, faute de quoi « Connexion » reconnecterait aussitôt.
    Pour le client Moodle, Keycloak valide automatiquement la confirmation requise car Moodle ne
    conserve pas le jeton d'identité. Le formulaire est soumis immédiatement et l'écran intermédiaire
    est masqué pendant le traitement ; l'utilisateur revient directement sur Moodle. Les autres
    clients gardent leur confirmation de déconnexion.

!!! warning "Accès de secours"

    `https://moodle.urdfs.dev/login/index.php?manuel=1` affiche le formulaire Moodle, pour le compte
    administrateur local. Pour revenir entièrement à la connexion Moodle :
    `setup_sso.php --disable --apply`.

## La page de connexion

C'est la même page Keycloak pour toutes les plateformes (thème `urdfs` du Hub), mais elle se
présente selon l'application d'origine. Depuis Moodle (client `urdfs-moodle`), elle affiche
« URDFS **LMS** », « Accédez à votre espace d'apprentissage » et un texte sur les cours ; depuis le
Hub, « URDFS **HUB** ». Les textes LMS sont les clés `lms_*` de
`infrastructure/keycloak/themes/urdfs/login/messages/`.

Les autres pages de Keycloak suivent la même présentation, par une mise en page commune
(`urdfs-layout.ftl`) : choix d'un nouveau mot de passe (`login-update-password.ftl`, première
connexion d'un compte repris de Moodle), confirmation de déconnexion (`logout-confirm.ftl`),
information (`info.ftl`) et erreur (`error.ftl`).

## Reprendre les comptes Moodle

Keycloak ne sait pas lire les mots de passe de Moodle (chiffrés en `sha512-crypt`). Les comptes
sont donc recréés dans Keycloak avec un **mot de passe provisoire** ; chacun choisit le sien à la
première connexion. Le compte Moodle est relié par l'adresse e-mail : cours, notes et historique
sont conservés.

```bash
# Depuis la racine du Hub
./infrastructure/keycloak/import-moodle-users.sh
```

| Étape | Fichier |
|---|---|
| Export des comptes actifs, sans mot de passe | `theme/urdfs/cli/export_users_keycloak.php` |
| Création dans Keycloak, mot de passe provisoire | `urdfs-hub/infrastructure/keycloak/import-users.py` |
| Mots de passe provisoires à transmettre | `urdfs-hub/infrastructure/keycloak/imports/moodle-mots-de-passe-<date>.csv` (non versionné, lisible par son seul propriétaire) |

Le type de compte du Hub découle des rôles Moodle :

| Rôle Moodle | `account_type` / `org_role` |
|---|---|
| Administrateur du site | `ADMIN` / `NONE` |
| Technopédagogue, manager, responsable pédagogique | `STAFF` / `PATS` |
| Enseignant, enseignant non éditeur, tuteur | `STAFF` / `PER` |
| Étudiant, sans rôle | `LEARNER` / `NONE` |

Un compte déjà présent dans Keycloak (même identifiant ou même e-mail) n'est jamais modifié : il
garde son mot de passe Hub, et Moodle le relie par l'e-mail. Le script est relançable : il ne crée
que les comptes manquants.

## Mise en place

Côté Hub, le client Keycloak `urdfs-moodle` est créé par `infrastructure/keycloak/configure-keycloak.sh`
dès que `MOODLE_OIDC_CLIENT_SECRET` est défini dans `urdfs-hub/.env`. Le même fichier racine
centralise aussi `OIDC_ISSUER_URL`, `MOODLE_OIDC_CLIENT_ID` et `URDFS_MOODLE_DB_PASSWORD`.
Compose transmet `OIDC_ISSUER_URL` à Moodle sous le nom `MOODLE_OIDC_ISSUER_URL`. Ne recopiez
pas ces variables dans `integrations/moodle/.env`.

Côté Moodle, gardez dans `integrations/moodle/.env` les paramètres propres à l'application. Depuis
`integrations/moodle/`, les deux fichiers doivent être chargés pour chaque commande Compose :

```bash
docker compose --env-file ../../.env --env-file .env up -d
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle php admin/cli/upgrade.php --non-interactive
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/setup_sso.php --apply
```

Le script crée l'émetteur « URDFS » par découverte OIDC, et active `oauth2` puis `urdfs` dans la
liste des méthodes d'authentification. Il est idempotent.

Le client Moodle reprend les réglages d'interface de `urdfs-hub-bff` : le lien d'inscription et
le fournisseur Google public sont masqués sur l'écran Keycloak. Le fournisseur Google des comptes
URDFS reste disponible.

!!! note "HTTPS obligatoire, y compris en local"

    Moodle refuse tout émetteur OAuth 2 en HTTP (`issuer::validate_baseurl`), sans réglage pour
    l'éviter : les jetons circuleraient en clair. Le Hub de développement sert donc tout en HTTPS, avec
    un certificat mkcert (guide de démarrage du Hub, « Activer le HTTPS local »). Moodle fait confiance
    à l'autorité mkcert par `docker/urdfs-ca.ini`, qui pointe `curl.cainfo` sur `URDFS_CA_BUNDLE` (le
    dossier `infrastructure/traefik/certs` du Hub est monté dans `/etc/urdfs-certs`). Derrière Traefik,
    `$CFG->sslproxy` est activé dès que l'adresse du site est en `https://`. `setup_sso.php` vérifie
    que l'émetteur est en HTTPS avant toute modification.

    Pour constater le refus de Moodle avec un émetteur en HTTP :

    ```bash
    docker compose --env-file ../../.env --env-file .env exec -u www-data moodle php -r 'define("CLI_SCRIPT", true); require "/var/www/html/config.php"; \core\session\manager::set_user(get_admin()); try { \core\oauth2\api::create_issuer((object)["name" => "URDFS (test HTTP)", "image" => "", "baseurl" => "http://auth.urdfs.dev/realms/urdfs", "clientid" => "urdfs-moodle", "clientsecret" => "x", "showonloginpage" => 2, "requireconfirmation" => 0, "enabled" => 0]); } catch (Throwable $e) { echo $e->getMessage(), "\n"; }'
    ```

!!! note "Réseau Docker et sécurité de Moodle"

    Moodle refuse par défaut les requêtes vers les adresses privées. En développement, le script
    résout automatiquement l'adresse IPv4 de l'émetteur Keycloak (`auth.urdfs.dev`) et n'autorise
    que cette adresse (`/32`) dans la plage privée bloquée. Il n'y a pas de sous-réseau à recopier
    dans `.env` : les réseaux Docker peuvent avoir des plages différentes selon les machines.
    Relancez `setup_sso.php --apply` après avoir recréé l'infrastructure ou Keycloak, afin de
    recalculer l'adresse. En production, l'adresse Keycloak étant publique, aucune exception n'est
    ajoutée.

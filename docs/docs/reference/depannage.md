# Dépannage

Les pannes déjà rencontrées sur ce projet, leur cause réelle et leur correctif. Toutes ont été
diagnostiquées et résolues.

## Méthode de diagnostic

1. **Les conteneurs tournent-ils ?**

    `docker compose --env-file ../../.env --env-file .env ps` : les trois doivent être *Up*.

2. **Quelle est l'erreur exacte ?**

    `docker compose --env-file ../../.env --env-file .env logs -f moodle`, puis reproduire l'action qui échoue.

3. **Est-ce un cache ?**

    Purger les caches Moodle, puis recharger avec ++ctrl+shift+r++.

4. **Est-ce la session ?**

    Tester dans une fenêtre de navigation privée.

5. **Est-ce une permission ?**

    Relancer `setup_roles.php`, purger, puis se déconnecter et se reconnecter.

!!! tip "Neuf fois sur dix"

    C'est un cache non purgé, ou une modification faite dans un autre dossier que celui monté par
    Docker (une copie du projet restée sur le disque). Vérifier ces deux points avant de chercher plus
    loin.

## Affichage et thème

| Symptôme | Cause | Correctif |
|---|---|---|
| Une modification n'a aucun effet | CSS compilé en cache, ou fichier édité hors du dossier monté | Purger les caches ; vérifier qu'on travaille dans le dépôt cloné |
| Page blanche après édition d'un template | Balise `{{#js}}` / `{{/js}}` déséquilibrée, ou bloc placé dans un commentaire mustache | Vérifier l'appairage des balises ; `docker compose --env-file ../../.env --env-file .env logs -f moodle` |
| Des pages entières deviennent inaccessibles | `$THEME->layouts` défini : il remplace tous les layouts hérités | Laisser le tableau vide dans `theme/urdfs/config.php` |
| Toute la compilation SCSS échoue | `@import url("https://…")` : scssphp le prend pour un fichier local | Charger les polices par `<link>` dans `standard_head_html()` |
| Encadrés blancs vides un peu partout | `.form-control-feedback` contient des espaces : `:empty` ne matche pas | `display:none` global, réaffiché sur `.is-invalid ~` |
| Un bouton collé au tableau qui le suit | Moodle n'applique aucune marge entre les deux | Règle transverse du palier 32 : `.btn ~ table, .btn ~ .table-responsive { margin-top:1.5rem }` |
| Deux zones de dépôt de fichiers superposées | `.dndupload-target` forcé en `display:flex` alors qu'il doit rester masqué jusqu'au survol | Ne styler que l'apparence, jamais l'affichage ; `.fm-content-wrapper` en `position:relative` |

## Docker et infrastructure

| Symptôme | Cause | Correctif |
|---|---|---|
| `Class "theme_moove\util\settings" not found` | Le conteneur cron ne voyait pas les thèmes et régénérait une table de composants incomplète | Monter les thèmes dans `moodle-cron` aussi, puis purger les caches |
| `config.php` disparaît après `down` | Le fichier vivait dans le système de fichiers éphémère du conteneur | Créer le fichier sur le disque et le monter dans les deux services |
| Moodle s'est mis à jour tout seul | `MOODLE_BRANCH` pointait sur une branche mobile | Épingler le tag `v5.1.10` dans `.env` |
| Redirections en boucle | `MOODLE_BASE_URL` dans le `.env` racine ne correspond pas à l'adresse servie, ou `sslproxy` inactif derrière Traefik | Corriger `MOODLE_BASE_URL` dans le `.env` racine ; Compose le transmet à Moodle comme `MOODLE_WWWROOT`. `config.php` active `sslproxy` dès que l'adresse est en `https://` |
| Les inscriptions par cohorte n'arrivent jamais | Le conteneur cron ne tourne pas | `docker compose --env-file ../../.env --env-file .env logs --tail 20 moodle-cron` ; redémarrer le service |

## Connexion et HTTPS

| Symptôme | Cause | Correctif |
|---|---|---|
| `http://moodle.urdfs.dev` affiche « 404 Site not found » de Laravel Herd | Herd occupe le port 80 de Windows : la redirection de Traefik vers HTTPS n'est jamais atteinte | Arrêter Herd (`herd stop`), ou ouvrir directement `https://moodle.urdfs.dev` |
| `ERR_CERT_AUTHORITY_INVALID` dans le navigateur | L'autorité mkcert n'est pas reconnue par le navigateur | `mkcert -install` côté Windows, puis redémarrer complètement le navigateur (guide « HTTPS local avec mkcert » du Hub) |
| « Seules les connexions sécurisées https sont autorisées » en configurant OAuth 2 | Moodle refuse un émetteur en HTTP | `OIDC_ISSUER_URL` dans le `.env` racine (transmis comme `MOODLE_OIDC_ISSUER_URL`) doit être en `https://` ; Keycloak doit être servi en HTTPS |
| Moodle ne joint pas Keycloak (erreur de certificat ou adresse bloquée) | `ca-bundle.pem` absent, ou l'adresse résolue de Keycloak a changé depuis le dernier setup SSO | Vérifier `URDFS_CA_BUNDLE` et appliquer de nouveau `setup_sso.php --apply` |
| « Nom d'utilisateur ou mot de passe invalide » avec les identifiants Moodle | Le compte n'existe pas encore dans Keycloak : les mots de passe Moodle n'y sont pas repris | Reprendre les comptes avec `import-moodle-users.sh` du Hub, puis se connecter avec le mot de passe provisoire |
| Page de confirmation de déconnexion Keycloak depuis Moodle | Le client Moodle n'a pas encore reçu sa configuration `urdfs.skip.logout.confirmation` | Relancer `keycloak-config` pour appliquer la configuration du client Moodle, puis vérifier que le navigateur est bien revenu sur le bon client |
| Besoin d'entrer sans passer par Keycloak | Keycloak arrêté, ou compte administrateur local | `https://moodle.urdfs.dev/login/index.php?manuel=1` |

### Adresse Keycloak ou réseau Docker modifié

Le sous-réseau Docker peut varier selon les machines : aucune plage IP n'est à configurer dans
`.env`. `setup_sso.php` résout l'adresse actuelle de l'émetteur et n'autorise que cette adresse
dans la plage privée de Moodle. Si le réseau Docker ou le conteneur Keycloak/Traefik est recréé,
relancez le setup depuis le dossier Moodle :

```bash
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/setup_sso.php --apply
```

Le script recalcule et remplace l'exception précédente. Il n'est pas nécessaire de supprimer
PostgreSQL ni les volumes. En production, si Keycloak est joint à une adresse publique, aucune
exception n'est ajoutée.

## Rôles et permissions

| Symptôme | Cause | Correctif |
|---|---|---|
| « Accès refusé » sur une page attendue | Capability manquante dans la liste Allow | Ajouter la capability dans `setup_roles.php`, relancer, purger, se reconnecter |
| Import CSV refusé | `moodle/site:uploadusers` absent | Ajouté à la liste Allow du technopédagogue |
| « Utilisateurs en ligne » refusé | `report/loglive:view` et `report/log:viewlive` absents | Ajoutés à la liste Allow |
| Erreur *Invalid context id specified* | URL sans paramètre `contextid` | Utiliser `/cohort/edit.php?contextid=1` |
| Un enseignant voit le menu étudiant | La détection ne testait que le cours courant | Repli sur « enseigne-t-il au moins un cours ? » dans `theme_urdfs_is_teacher()` |
| Un compte de pilotage apparaît comme étudiant | Il avait été ajouté à une cohorte de classe | `add_students_to_cohort.php` exclut désormais admins et technopédagogues |
| Une modification de rôle ne prend pas | Les permissions sont en cache dans la session | L'utilisateur doit se déconnecter et se reconnecter |

## Contenu et affichage des données

| Symptôme | Cause | Correctif |
|---|---|---|
| Deux tableaux de bord superposés | Plusieurs méthodes de *hero* s'affichaient pour le même utilisateur | Tests d'exclusion mutuelle + garde `urdfs_is_mycourses_page()` |
| Erreurs à la remise d'un devoir | Aucun serveur SMTP configuré | `noemailever=1`, `debug=0`, `debugdisplay=0` |
| `column "…" does not exist` en PostgreSQL | Guillemets doubles dans une requête SQL | Utiliser des paramètres liés `?` |
| Le journal en direct affiche 100 lignes | Valeur codée en dur dans `report_loglive` : aucun paramètre d'URL n'existe | Hauteur du cadre bornée en CSS, défilement interne, en-tête figée (palier 33) |
| Pagination affichée deux fois | Moodle place une pagination avant *et* après le tableau | Masquage global de celle du haut via `ul.pagination:has(~ table)` |
| Un tableau déborde de la page | Trop de colonnes pour la largeur disponible | Palier 29 : le cadre défile horizontalement, la page ne bouge pas |

## Reprendre après une longue interruption

Démarrer d'abord l'infrastructure du Hub (Traefik, Keycloak), puis :

```bash
cd <chemin-vers>/urdfs-hub/integrations/moodle
docker compose --env-file ../../.env --env-file .env up -d
docker compose --env-file ../../.env --env-file .env ps
docker compose --env-file ../../.env --env-file .env logs --tail 30 moodle
docker compose --env-file ../../.env --env-file .env exec -u www-data -w /var/www/html/public moodle php ../admin/cli/purge_caches.php
```

Puis ouvrir [https://moodle.urdfs.dev](https://moodle.urdfs.dev) et vérifier que l'accueil
affiche bien l'identité URDFS, et que « Connexion » mène à la page « URDFS LMS » du Hub.

# Scripts d'automatisation

Les scripts CLI du projet vivent à deux endroits : `scripts/`, envoyés à PHP par l'entrée standard,
et `theme/urdfs/cli/`, livrés avec le thème. Tous sont idempotents : les relancer ne duplique rien.

## Inventaire

| Script | Emplacement | Rôle | Écrit ? |
|---|---|---|---|
| `setup_roles.php` | `scripts/` | Rôle Technopédagogue, matrice d'attribution, durcissement de l'Enseignant | Oui |
| `setup_responsable_pedagogique.php` | `scripts/` | Rôle Responsable pédagogique, attribuable sur catégorie | Oui |
| `create_role_tuteur.php` | `theme/urdfs/cli/` | Rôle Tuteur et qui peut l'attribuer | Avec `--apply` |
| `seed_structure.php` | `theme/urdfs/cli/` | Arborescence Espace › Cluster › Programme › Niveau › Semestre › UE, rangement des cours | Avec `--apply` |
| `setup_sso.php` | `theme/urdfs/cli/` | Connexion unique via Keycloak (émetteur OAuth 2, auth_oauth2 + auth_urdfs). Voir [Connexion unique](sso.md) | Avec `--apply` |
| `export_users_keycloak.php` | `theme/urdfs/cli/` | Exporte les comptes actifs (sans mot de passe) pour les reprendre dans Keycloak ; appelé par `import-moodle-users.sh` du Hub. Voir [Connexion unique](sso.md#reprendre-les-comptes-moodle) | Non (lecture seule) |
| `setup_actualites.php` | `theme/urdfs/cli/` | Crée le forum « Annonces du site » qui alimente les actualités de l'accueil | Avec `--apply` |
| `rename_formations.php` | `theme/urdfs/cli/` | Renomme les programmes abrégés (`BUT GIM`…) avec leur intitulé complet | Avec `--apply` |
| `setup_reglages_site.php` | `scripts/` | Réglages globaux, mode concepteur de thème désactivé | Oui |
| `setup_rgpd.php` | `scripts/` | Politique de confidentialité et conditions d'utilisation à accepter, registre des données, contact du délégué, journaux 1 an. Voir [Données personnelles](rgpd-registre.md) | Oui |
| `setup_performance.php` | `scripts/` | Cache sur fichiers (Redis en option), cron relancé chaque minute, badges une fois par heure, 3 tâches ad hoc en parallèle | Oui |
| `setup_examens_en_ligne.php` | `scripts/` | Safe Exam Browser : modèle « Examen URDFS » et réglages du module, pour les tests en ligne sécurisés | Oui |
| `setup_mobile.php` | `scripts/` | Application mobile : service mobile, connexion par le navigateur du téléphone, feuille de style URDFS | Oui |
| `etat_plateforme.php` | `scripts/` | État interne de Moodle (cron, contrôles, tâches en échec, disque), appelé par `supervision.sh` | Lecture seule |
| `supervision.sh` | `scripts/` | Supervision complète, alerte par mail (`URDFS_ALERTE_EMAIL`). À mettre dans le cron du serveur | Lecture seule |
| `test_mail.php` | `scripts/` | Test du serveur SMTP : `--to=adresse` | Envoie un mail |
| `setup_calendrier.php` | `scripts/` | Réglages et export du calendrier | Oui |
| `setup_badges.php` | `scripts/` | Activation des badges | Oui |
| `add_students_to_cohort.php` | `scripts/` | Ajoute les comptes `@urdfs.edu.sn` à une cohorte | Oui |
| `create_teacher.php` | `scripts/` | Compte enseignant de démonstration | Oui |
| `create_demo_content.php` | `scripts/` | Page, forum et devoir du cours vitrine | Oui |
| `set_student_password.php` | `scripts/` | Mot de passe d'un compte étudiant de test | Oui |
| `verifier_role_technopedagogue.php` | `scripts/` | État des droits du Technopédagogue | Avec `-e APPLIQUER=1` |
| `verifier_cours.php` | `scripts/` | Pourquoi une activité n'apparaît pas | Avec `-e AFFICHER=1` |
| `verifier_apres_migration.php` | `scripts/` | Références orphelines après migration de l'arborescence | Avec `-e APPLIQUER=1` |
| `sauvegarde.sh`, `restauration.sh`, `cron-sauvegarde.sh` | `scripts/` | Sauvegarde et restauration, voir plus bas | Oui |
| `setup_offre_formation.php` | `scripts/` | <span class="badge no">Retiré</span> Remplacé par `seed_structure.php` | Refuse de s'exécuter |
| `setup_pilote_dataia.php` | `scripts/` | <span class="badge no">Retiré</span> Remplacé par `seed_structure.php` | Refuse de s'exécuter |

!!! warning "Scripts retirés"

    `setup_offre_formation.php` et `setup_pilote_dataia.php` construisaient
    l'ancienne arborescence `Année scolaire › Cycle › Niveau › Formation › UE`. Ils sont
    réduits à un message d'erreur, avec un code de sortie non nul, qui renvoie vers
    `seed_structure.php`. Les fichiers sont gardés pour qu'une ancienne commande, copiée d'une
    note ou d'un historique, échoue de façon visible au lieu de recréer la branche
    `2026-2027`.

## Comment les exécuter

### Scripts du dossier `scripts/`

```bash
# Depuis le dossier integrations du Hub
cat scripts/NOM_DU_SCRIPT.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php
```

!!! note "Pourquoi cat … | docker compose --env-file ../../.env --env-file .env exec -T"

    Cette forme envoie le script sur l'entrée standard de PHP dans le conteneur. Elle évite d'avoir à
    monter le dossier `scripts/` et fonctionne quel que soit l'emplacement du fichier. Le `-T` désactive
    l'allocation d'un pseudo-terminal, indispensable pour que le *pipe* passe correctement.

Les options se passent en variables d'environnement : `-e APPLIQUER=1`, `-e COURS=7`.

### Scripts du thème `theme/urdfs/cli/`

Le dossier du thème est monté dans le conteneur, les scripts s'y lancent par leur chemin. Ils
fonctionnent en **simulation par défaut** : ils affichent ce qu'ils feraient sans rien écrire.

```bash
# Simulation
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/NOM_DU_SCRIPT.php

# Exécution
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/NOM_DU_SCRIPT.php --apply
```

## Les scripts PHP

#### `setup_roles.php` <span class="badge neutral">essentiel</span>

Crée ou met à jour le rôle Technopédagogue, applique les listes Allow et Prevent, verrouille la
matrice d'attribution contre l'escalade de privilèges, et durcit le rôle Enseignant. Se termine par
`purge_all_caches()`.

**À relancer après toute évolution des permissions.** Voir la page
[Rôles & permissions](roles.md).

#### `seed_structure.php` <span class="badge neutral">essentiel</span>

Crée les trois espaces (`FORMATION-INITIALE`, `FORMATION-CONTINUE`, `CERTIFICATS`), les clusters,
les programmes, leurs niveaux et leurs semestres, et les UE déclarées. Range ensuite les cours
existants dans leur UE d'après le début de leur intitulé, puis supprime l'ancienne branche
`2026-2027` si elle ne contient plus aucun cours. Ne crée ni cours ni cohortes. Voir
[Architecture pédagogique](pedagogie.md).

#### `create_role_tuteur.php`

Crée le rôle Tuteur à partir de l'enseignant non éditeur : correction, notation, forums et rapports,
aucune modification du cours. Par défaut, Manager et Technopédagogue peuvent l'attribuer
(`--assigners` pour changer la liste). Voir [Le rôle Tuteur](roles.md#le-role-tuteur).

#### `add_students_to_cohort.php`

Ajoute les comptes `@urdfs.edu.sn` à une cohorte. **Exclut explicitement** les administrateurs et les
technopédagogues, détectés par `has_capability('moodle/course:create', $syscontext, $u->id)`, et
les retire s'ils y figuraient déjà. La cohorte doit exister au préalable.

#### `create_teacher.php`

Crée un compte enseignant de démonstration (`prof.diop`) et lui attribue le rôle *Enseignant* sur les
cours du pilote. Aucun mot de passe n'est écrit dans le script : à la création, il en génère un
aléatoire, l'affiche une seule fois et impose son changement à la première connexion. Pour choisir
le mot de passe : `docker compose exec -T -e URDFS_PASSWORD='…' -u www-data moodle php`.

#### `create_demo_content.php`

Ajoute une page, un forum et un devoir au cours d'Algorithmique, et active le suivi d'achèvement.
C'est ce contenu qui permet de démontrer le cycle remise → correction → note.

#### `set_student_password.php`

Définit le mot de passe d'un compte étudiant, pour pouvoir tester l'espace étudiant sans passer par
la procédure de réinitialisation par courriel, impossible ici puisqu'il n'y a pas de serveur SMTP.
Aucun mot de passe n'est écrit dans le script : il en génère un aléatoire et l'affiche une seule fois.
Le compte et le mot de passe se choisissent par variables d'environnement :

```bash
cat scripts/set_student_password.php | docker compose --env-file ../../.env --env-file .env exec -T \
  -e URDFS_EMAIL=prenom.nom@urdfs.edu.sn -e URDFS_PASSWORD='…' -u www-data moodle php
```

## Les scripts shell de sauvegarde

Trois fichiers, à lancer depuis le dossier `integrations`.

#### `sauvegarde.sh` <span class="badge neutral">essentiel</span>

Exporte la base PostgreSQL et archive le volume `moodledata`. Les deux fichiers portent le **même
horodatage** : restaurer l'un sans l'autre donnerait une plateforme incohérente, la base
référençant des fichiers absents.

Destination et rétention se règlent par variables d'environnement : `URDFS_BACKUP_DIR`
(défaut `~/sauvegardes-urdfs`) et `URDFS_BACKUP_KEEP` (défaut 14 jours).

#### `restauration.sh`

Sans argument, liste les archives disponibles. Avec un horodatage, restaure la paire correspondante.
Demande de saisir `RESTAURER` avant d'agir, arrête les services, restaure, puis relance et purge les
caches.

#### `cron-sauvegarde.sh`

Enveloppe de `sauvegarde.sh` destinée à la planification automatique. Elle journalise chaque
exécution et signale les échecs.

## Automatiser la sauvegarde

!!! warning "Ne jamais appeler sauvegarde.sh directement depuis cron"

    Cron n'ouvre pas un shell de connexion : il ne lit ni `.bashrc` ni `.profile`,
    et son `PATH` se limite à `/usr/bin:/bin`. La commande `docker` de
    Docker Desktop n'y figure pas. La tâche échoue alors sur un `docker: command not found`,
    en silence, et on ne s'en aperçoit que le jour où l'on a besoin d'une sauvegarde.

    C'est exactement pour cela que `cron-sauvegarde.sh` existe : il rétablit un environnement
    complet avant d'appeler le script de sauvegarde.

1. **Rendre le script exécutable**

    ```bash
    chmod +x scripts/cron-sauvegarde.sh
    ```

2. **Le tester à la main d'abord**

    Ne jamais planifier une commande qu'on n'a pas vue réussir.
    ```bash
    ./scripts/cron-sauvegarde.sh && echo "OK"
    ```

3. **Vérifier que le service cron tourne**

    Sous WSL il est souvent à l'arrêt au démarrage.
    ```bash
    sudo service cron status || sudo service cron start
    ```

4. **Ajouter la tâche**

    `crontab -e`, puis une ligne. Chemin **absolu** obligatoire.
    ```
    0 2 * * * /chemin/vers/urdfs-hub/integrations/moodle/scripts/cron-sauvegarde.sh
    ```

5. **Contrôler le lendemain**

    ```bash
    tail -n 40 ~/sauvegardes-urdfs/sauvegarde.log
    ls -lh ~/sauvegardes-urdfs/
    ```

!!! note "WSL n'est pas un serveur"

    Sous WSL, cron ne s'exécute que si la distribution est lancée. Une sauvegarde planifiée à 2 h ne
    partira pas si le poste est éteint. C'est acceptable en développement ; en production, la
    planification devra vivre sur le serveur, qui lui reste allumé.

!!! warning "Une copie sur la même machine n'est pas une sauvegarde"

    Si le disque tombe, la plateforme et ses sauvegardes disparaissent ensemble. Copier régulièrement le
    dossier `~/sauvegardes-urdfs` vers un autre support reste indispensable. C'est un point
    identifié comme bloquant pour la V1.

## Écrire un nouveau script

Le squelette commun :

```php
<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;

// … le travail …

purge_all_caches();
echo "OK.\n";
```

### Les trois règles

1. **Idempotence.** Toujours vérifier l'existence avant de créer. Un script qu'on n'ose pas relancer
   est un script inutilisable.
2. **Paramètres liés en SQL.** Jamais de concaténation.
3. **Sortie explicite.** Un `echo` par étape : c'est la seule trace disponible quand quelque chose se
   passe mal.

!!! warning "Attention aux guillemets en PostgreSQL"

    PostgreSQL interprète les guillemets doubles comme des *identifiants de colonne* :
    `WHERE name = "Algorithmique"` échoue avec `column "Algorithmique" does not exist`. Toujours passer
    par des paramètres liés (`?`), jamais par de la concaténation de chaînes.

```php
// Faux : PostgreSQL cherche une colonne nommée "Algorithmique"
$DB->get_record_sql('SELECT * FROM {course} WHERE fullname = "Algorithmique"');

// Correct
$DB->get_record_sql('SELECT * FROM {course} WHERE fullname = ?', ['Algorithmique']);
```

# Rôles & permissions

Masquer un bouton ne protège rien. Chaque restriction est un *Prevent* sur une capability Moodle, et
la matrice d'attribution empêche toute escalade de privilèges.

## Un seul script fait foi

La configuration complète tient dans `scripts/setup_roles.php`, idempotent : on peut le relancer
autant de fois que nécessaire sans effet de bord.

```bash
# Depuis le dossier integrations du Hub
cat scripts/setup_roles.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php
```

!!! tip "Pourquoi un script plutôt que l'interface"

    Configurer les rôles à la main dans l'administration fonctionne, mais rien n'en garde trace :
    impossible de savoir *pourquoi* une capability a été accordée, ni de reproduire la configuration sur
    une autre instance. Le script est la source de vérité, commenté et versionné.

## Le rôle Technopédagogue

Créé à partir de l'archétype `manager`, qui fournit un jeu de capabilities pédagogiques cohérent,
puis **restreint**. Attribuable aux niveaux système, catégorie et cours.

```php
$roleid = create_role(
    'Technopédagogue',
    'technopedagogue',
    'Gestion pédagogique de la plateforme…',
    'manager'
);
set_role_contextlevels($roleid, [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE]);
```

#### Interdit <span class="badge no">Prevent</span>

- `moodle/site:config`
- `moodle/site:configview`
- `moodle/role:manage`
- `moodle/role:override`
- `moodle/role:safeoverride`
- `moodle/site:maintenanceaccess`
- `moodle/webservice:managealltokens`
#### Autorisé <span class="badge ok">Allow</span>

- **Cours** : créer, modifier, supprimer, visibilité, activités, cours masqués
- **Catégories** : gérer, voir les masquées
- **Comptes** : créer, modifier, import CSV, voir les détails complets
- **Inscriptions** : attribution de rôles, inscription manuelle et désinscription
- **Notes** : voir tout, modifier, voir les notes masquées
- **Sauvegarde / restauration** : réutiliser un cours d'une année sur l'autre
- **Supervision** : entrer dans tout cours sans y être inscrit, voir sections et activités masquées, accéder à tous les groupes
- **Rapports** : journaux, journal en direct, participation, progression, plan du cours, analyses
- **Cohortes** : voir, gérer, affecter

## Protection contre l'escalade de privilèges

C'est le point le plus important du dispositif. Sans lui, tout le reste serait contournable en une
minute : il suffirait au technopédagogue de s'attribuer le rôle Manager pour récupérer
`site:config`.

```php
// On repart d'une matrice propre pour ce rôle.
$targets = ['editingteacher', 'teacher', 'tuteur', 'student'];
$DB->delete_records('role_allow_assign', ['roleid' => $roleid]);

foreach ($targets as $tsn) {
    if ($t = $DB->get_record('role', ['shortname' => $tsn])) {
        core_role_set_assign_allowed($roleid, $t->id);
    }
}
```

Un technopédagogue peut donc nommer un enseignant ou un tuteur, ou inscrire un étudiant, mais il ne
peut **pas** attribuer, ni à lui-même ni à personne, le rôle Manager ou Administrateur.

| Le technopédagogue peut attribuer… | Statut |
|---|---|
| Enseignant (`editingteacher`) | <span class="badge ok">Autorisé</span> |
| Enseignant non éditeur (`teacher`) | <span class="badge ok">Autorisé</span> |
| Tuteur (`tuteur`) | <span class="badge ok">Autorisé</span> |
| Étudiant (`student`) | <span class="badge ok">Autorisé</span> |
| Responsable de classe (`responsableclasse`) | <span class="badge ok">Autorisé</span> |
| Manager | <span class="badge no">Refusé</span> |
| Technopédagogue | <span class="badge no">Refusé</span> |
| Administrateur | <span class="badge no">Refusé</span> |

## Le rôle Responsable pédagogique

Il assure le suivi opérationnel **d'une ou plusieurs formations précises**, là où le technopédagogue
pilote l'ensemble de la plateforme.

```bash
cat scripts/setup_responsable_pedagogique.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php
```

### La distinction ne tient pas aux droits, mais au contexte

C'est le point à comprendre, et il évite bien des malentendus.

| | Technopédagogue | Responsable pédagogique |
|---|---|---|
| Portée | Toute la plateforme | Les formations qui lui sont confiées |
| Attribué au niveau | Système | Catégorie |
| Créer et supprimer des cours | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Créer des comptes | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Consulter les notes | <span class="badge ok">Oui</span> | <span class="badge ok">Oui</span> |
| **Modifier** les notes | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Rapports et exports | <span class="badge ok">Oui</span> | <span class="badge ok">Oui</span> |
| Contacter enseignants et étudiants | <span class="badge ok">Oui</span> | <span class="badge ok">Oui</span> |
| Réglages techniques | <span class="badge no">Non</span> | <span class="badge no">Non</span> |

Le cloisonnement est **structurel** : le rôle est déclaré attribuable uniquement sur une catégorie
ou un cours, jamais au niveau système. Personne ne peut donc lui donner une portée globale, même par
erreur. Filtrer l'affichage n'aurait rien protégé, puisqu'il aurait suffi de saisir l'URL d'un autre
cours.

!!! warning "Il ne modifie jamais les notes"

    `moodle/grade:edit`, `mod/assign:grade` et `mod/quiz:grade` sont en
    <i>Prevent</i>. Il consulte, exporte et alerte ; la correction reste la responsabilité de
    l'enseignant. C'est une garantie pédagogique autant qu'une règle de sécurité.

### Un responsable, plusieurs formations

C'est le cas courant, et Moodle le gère par la **hiérarchie des catégories**. Le périmètre se règle
en choisissant le niveau où l'on attribue le rôle.

| Besoin | Où attribuer |
|---|---|
| Il suit **tout un espace** | Sur la catégorie de l'espace, par exemple *Formations initiales*. Il hérite de tout ce qu'elle contient. |
| Il suit **tout un cluster** | Sur la catégorie du cluster, par exemple *Industrie & Systèmes Manufacturiers*. |
| Il suit **tout un programme** | Sur la catégorie du programme, par exemple *Licence professionnelle Data & IA*. Tous ses niveaux. C'est le périmètre le plus courant. |
| Il suit **une seule classe** | Sur la catégorie du niveau, par exemple *L1* sous *Licence professionnelle Data & IA*. |

Les attributions s'additionnent : un même utilisateur peut porter le rôle sur autant de catégories
que nécessaire, et il verra l'union de ces périmètres.

### Attribuer le rôle

La manipulation diffère de celle du technopédagogue, et c'est volontaire.

1. **Ouvrir la catégorie concernée**

    <i>Cours → Catégories</i>, puis cliquer sur l'espace, le cluster, le programme ou le niveau selon le
    périmètre voulu.

2. **Aller dans l'attribution des rôles**

    Menu de la catégorie, <i>Permissions → Attribuer des rôles</i>.

3. **Choisir Responsable pédagogique**

    Sélectionner l'utilisateur dans la colonne de droite, puis <b>Ajouter</b>.

4. **Répéter si nécessaire**

    Une attribution par catégorie dont il est responsable.

5. **Faire reconnecter l'utilisateur**

    Sans déconnexion puis reconnexion, sa session conserve les anciennes permissions.

!!! note "Jamais depuis les rôles système"

    Ne pas passer par <i>Administration du site → Utilisateurs → Permissions → Attribuer des rôles
    système</i> : cette page est réservée au technopédagogue. Le rôle Responsable pédagogique n'y
    apparaît d'ailleurs pas, par construction.

Le technopédagogue peut nommer lui-même les responsables, sans solliciter l'administrateur.

### Son espace dans le thème

Le thème choisit l'espace à afficher d'après les **capabilities** de l'utilisateur. Or le responsable
n'en possède aucune au niveau système, puisque c'est justement ce qui le cloisonne : il tombait donc
dans l'espace étudiant.

La détection se fait maintenant sur son **attribution de rôle**, dans `theme_urdfs_is_responsable()`,
quel que soit le contexte. Il obtient sa propre navigation (ses formations, calendrier, messagerie)
et un tableau de bord qui affiche son périmètre : formations suivies, cours concernés, étudiants.

## Le rôle Tuteur

Il accompagne les étudiants **dans un cours** : animation des forums, correction et notation des
devoirs et des tests, suivi de la progression. Il ne touche jamais au contenu du cours.

```bash
# Simulation par défaut ; ajouter --apply pour exécuter
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/create_role_tuteur.php
```

Le script `theme/urdfs/cli/create_role_tuteur.php` crée le rôle à partir de l'archétype
**enseignant non éditeur** (`teacher`), puis fixe ses droits. Il est idempotent : relancé, il
réapplique les mêmes listes. Un rôle déjà créé à la main sous un autre nom court se reprend avec
`--shortname=nom_court`.

| | Enseignant | Tuteur |
|---|---|---|
| Attribué au niveau | Cours | Cours ou activité |
| Créer, modifier, déplacer des activités | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Ajouter une activité (`*:addinstance`) | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Corriger et noter devoirs et tests | <span class="badge ok">Oui</span> | <span class="badge ok">Oui</span> |
| Modifier le carnet de notes (`grade:edit`, `grade:manage`) | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Participer aux forums | <span class="badge ok">Oui</span> | <span class="badge ok">Oui</span> |
| Rapports du cours (journaux, participation, progression, achèvement) | <span class="badge ok">Oui</span> | <span class="badge ok">Oui</span> |
| Banque de questions, sauvegarde, restauration | <span class="badge ok">Oui</span> | <span class="badge no">Non</span> |
| Attribuer des rôles | <span class="badge no">Non</span> | <span class="badge no">Non</span> |

### Qui le nomme

Par défaut, le script autorise **Manager** et **Technopédagogue** à attribuer le rôle Tuteur.
L'enseignant n'en fait pas partie : `moodle/role:assign` lui est retiré (voir
[Durcissement du rôle Enseignant](#durcissement-du-role-enseignant)), une autorisation dans la
matrice ne lui servirait à rien. La liste se change avec `--assigners=manager,technopedagogue`. Le
script retire au passage toute autorisation d'attribuer le Tuteur qui n'est pas dans cette liste.

!!! warning "Ordre des scripts"

    `setup_roles.php` repart d'une matrice vide pour le technopédagogue, puis y remet
    `editingteacher`, `teacher`, `tuteur` et `student`. Le
    Tuteur n'y est repris que s'il existe déjà : sur une installation neuve, lancer
    `create_role_tuteur.php --apply`, puis relancer `setup_roles.php` n'enlève rien.

Pour nommer un tuteur : dans le cours, <i>Participants → Inscrire des utilisateurs</i>, rôle
<i>Tuteur</i>. Comme pour tout changement de rôle, l'utilisateur doit se reconnecter.

## Durcissement du rôle Enseignant

Un enseignant travaille **dans** ses cours. Tout ce qui touche à leur existence, à leur composition
ou aux règles du jeu relève du technopédagogue, qui a la vision d'ensemble du catalogue.

| Ce qui lui est retiré | Pourquoi |
|---|---|
| `moodle/course:create`, `moodle/category:manage`, `moodle/course:delete` | La structure du catalogue doit rester cohérente entre tous les opérateurs |
| `moodle/role:assign`, `role:override`, `role:safeoverride` | Il ne distribue pas de rôles, même dans son cours. Sinon il pourrait s'adjoindre un co-enseignant hors procédure, ou modifier les permissions de son cours |
| `enrol/manual:enrol`, `:manage`, `:unenrol` | La classe vient de sa cohorte. Inscrire, suspendre ou désinscrire à la main désaligne le cours de la scolarité |
| `enrol/*:config`, `moodle/course:enrolconfig` | Il ne modifie pas les méthodes d'inscription du cours |
| `moodle/cohort:assign`, `cohort:manage` | Les classes se gèrent au niveau de la plateforme, pas du cours |
| `moodle/course:reset` | « Réinitialiser le cours » efface remises, notes et messages de tous les étudiants, en une confirmation |

Ce qu'il conserve entièrement : créer et modifier ses activités et ses ressources, corriger, noter,
gérer ses groupes de TD, sauvegarder et restaurer son cours, consulter tous ses rapports.

!!! note "Il voit toujours, il ne modifie plus"

    La consultation des inscriptions reste ouverte : un enseignant peut vérifier comment un étudiant est
    arrivé dans son cours. C'est l'action qui est fermée, pas l'information.

!!! tip "Le Super Administrateur n'est jamais touché"

    Aucun script ne réduit les droits d'un compte `siteadmin`. Le durcissement porte uniquement sur les
    rôles Technopédagogue et Enseignant. Un administrateur conserve l'intégralité de ses accès en toutes
    circonstances.

## Attribuer le rôle

1. **Ouvrir la page d'attribution**

    Administration du site → Utilisateurs → Permissions → *Attribuer des rôles système*.

2. **Choisir Technopédagogue**

    Puis sélectionner l'utilisateur dans la colonne de droite et cliquer sur **Ajouter**.

3. **Faire reconnecter l'utilisateur**

    Les permissions sont mises en cache dans la session. Sans déconnexion / reconnexion, l'utilisateur
    continue de voir son ancien espace.

!!! warning "Après chaque modification de rôle"

    Le script se termine par `purge_all_caches()`, mais cela ne suffit pas : l'utilisateur concerné doit
    **se déconnecter puis se reconnecter** pour que sa session prenne les nouvelles permissions. C'est la
    cause la plus fréquente de « j'ai ajouté la capability mais rien n'a changé ».

## Ajouter une capability

Quand une page renvoie « Accès refusé » alors qu'elle devrait être accessible :

1. **Identifier la capability manquante**

    Le nom apparaît généralement dans le message d'erreur, ou dans la documentation Moodle de la page
    concernée.

2. **L'ajouter dans le tableau `$allow`**

    Fichier `scripts/setup_roles.php`, avec un commentaire expliquant à quoi elle sert.

3. **Relancer le script**

    `cat scripts/setup_roles.php | docker compose --env-file ../../.env --env-file .env exec -T -u www-data moodle php`

4. **Purger, puis se reconnecter**

    Et vérifier que la page est bien accessible.

Exemples réels rencontrés sur ce projet :

| Page en erreur | Capability ajoutée |
|---|---|
| Importer des utilisateurs (CSV) | `moodle/site:uploadusers` |
| Utilisateurs en ligne | `report/loglive:view`, `report/log:viewlive` |
| Liste complète des utilisateurs | `moodle/user:viewalldetails` |

## Cahier de texte et fiche de vacations : qui voit, qui écrit

| Profil | Cahier de texte | Fiche de vacations |
|---|---|---|
| Enseignant(e), tuteur(rice) | Consulte et **remplit** | Consulte et remplit (par le cahier) sa propre fiche |
| Responsable de classe | Consulte et **remplit** | <span class="badge no">Aucun accès</span> |
| Étudiant(e) | Consulte | <span class="badge no">Aucun accès</span> |
| Administration, technopédagogue | Consulte | Consulte la fiche de chaque intervenant(e) |
| Responsable pédagogique | Consulte (ses formations) | Consulte (ses formations) |

La consultation de la fiche propose trois listes : **Formation**, **Niveau** (ceux de la formation choisie)
et **Intervenant(e)** (enseignant(e)s et tuteur(rice)s des cours retenus). Le contrôle se fait dans
`theme_urdfs_can_fill_cahier()` (`lib.php`) et en tête de `heures.php`.

### Le rôle Responsable de classe

L'étudiant(e) délégué(e) d'une classe garde son rôle étudiant et reçoit en plus le rôle
**Responsable de classe** (`responsableclasse`), créé par `setup_droits_matrice.php`. Il l'autorise à
écrire dans le cahier de texte.

- **Où l'attribuer** : dans un cours (*Participants → Attribuer des rôles*), ou sur la catégorie du
  niveau (*Catégorie → Attribuer des rôles*) pour tous les cours de ce niveau.
- **Qui l'attribue** : l'enseignant(e), le responsable pédagogique, le technopédagogue, le gestionnaire.
- Le cahier interdit la saisie au rôle étudiant par **Prevent** (et non **Prohibit**) : une interdiction
  absolue bloquerait aussi le ou la délégué(e), qui a les deux rôles.

!!! info "Séances saisies par le ou la délégué(e)"

    Une séance saisie par le responsable de classe est rattachée au **créneau de l'emploi du temps**
    du même cours et du même jour (voir [Volumes horaires et emploi du temps](emploi-du-temps.md)) :
    elle compte pour l'intervenant(e) de ce créneau, avec la mention « Saisie par le responsable de
    classe ». Sans créneau correspondant, elle compte pour chaque enseignant(e) du cours. Les
    délégué(e)s n'apparaissent pas dans la liste des intervenant(e)s.

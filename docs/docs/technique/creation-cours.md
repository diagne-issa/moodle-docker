# Créer et organiser un cours

Règle unique de création. Elle s'applique à tout cours ouvert sur la plateforme, sans exception,
afin que le catalogue reste cohérent quel que soit l'opérateur et quelle que soit l'année.

## Principe

Un cours n'existe jamais seul. Il occupe une position précise dans une arborescence de catégories,
et reçoit ses étudiants par une cohorte, jamais par inscription individuelle.

Trois décisions sont donc prises **avant** de créer le cours : sa catégorie de rattachement, son nom
abrégé, et la cohorte qui l'alimentera. Les revenir après coup est possible mais coûteux : le nom
abrégé apparaît dans les journaux, les exports de notes et les sauvegardes.

## Schéma de référence

```mermaid
flowchart TB
  E["Étage 1 · Espace<br/><b>Formations initiales</b>"] --> C["Étage 2 · Cluster<br/><b>Intelligence Artificielle & Données</b>"]
  C --> P["Étage 3 · Programme<br/><b>Licence professionnelle Data & IA</b>"]
  P --> N["Étage 4 · Niveau<br/><b>L1</b>"]
  N --> S["Étage 5 · Semestre<br/><b>S1</b>"]
  S --> U["Étage 6 · UE<br/><b>UE1 Informatique</b>"]
  U --> EC["EC · cours<br/><b>Algorithmique</b><br/>DATA-L1-ALGO-2026"]
  CO["Classe · cohorte<br/><b>L1-DATA-2026</b><br/>Synchronisation · rôle Étudiant"] -- "alimente" --> EC
  EQ["Équipe<br/><b>Enseignant</b><br/>Inscription manuelle · rôle Enseignant"] -- "alimente" --> EC
```

Les six étages sont des **catégories imbriquées**, et l'élément constitutif (EC) est le cours
lui-même. La classe est une **cohorte**, objet distinct qui vit au niveau du système. Le lien entre
les deux est la méthode d'inscription « synchronisation des cohortes ».

Le niveau se place **sous** le programme. Chaque niveau d'un programme correspond exactement à une
classe : la L1 de Data & IA, pas Data & IA en général.

!!! note "Formations continues et certificats"

    Un certificat n'a ni niveau ni semestre : `Certificats › Domaine › Certificat`, et ses
    cours se rangent directement dans la catégorie du certificat. Une seule cohorte par session.
    L'espace `FORMATION-CONTINUE` est encore vide.

## Conventions de nommage

Le respect de ces formats conditionne la lisibilité des exports, des journaux et des sauvegardes.

### Catégories

| Étage | Format | Exemple |
|---|---|---|
| Espace | Un des trois, numéro d'identification fixe | `Formations initiales` (`FORMATION-INITIALE`), `Formations continues` (`FORMATION-CONTINUE`), `Certificats` (`CERTIFICATS`) |
| Cluster (domaine) | Intitulé exact du domaine sur le site de l'université, sans le mot « Cluster » | `Industrie & Systèmes Manufacturiers` |
| Programme | Intitulé exact publié sur le site | `BUT Management de la Logistique et des Transports (MLT)` |
| Niveau | Code de niveau seul | `L1` … `L3`, `BUT 1` … `BUT 3`, `M1`, `M2` |
| Semestre | `S<n>`, numérotation continue sur le programme | `S1` … `S6` |
| UE | `UE<n> Intitulé` | `UE1 Informatique` |

Seuls les trois espaces existent à la racine. Un programme qui ne trouve pas son cluster est un
programme dont le rattachement doit être tranché avant sa création.

Le semestre suit la numérotation du programme, pas celle de l'année : la L2 contient `S3` et `S4`.

Les UE reprennent l'intitulé de la **maquette pédagogique**, sans reformulation. C'est ce qui permet
à un enseignant de retrouver son cours sans traduction mentale.

### Cours

| Champ | Format | Exemple |
|---|---|---|
| Nom complet | Intitulé pédagogique, en clair | `Algorithmique` |
| Nom abrégé | `FILIÈRE-NIVEAU-MATIÈRE-ANNÉE` | `DATA-L1-ALGO-2026` |
| Numéro d'identification | Code interne de la scolarité, s'il existe | `INF-1042` |

!!! note "Pourquoi l'année figure dans le nom abrégé"

    Moodle impose l'unicité du nom abrégé sur toute la plateforme. Sans millésime, le cours
    d'algorithmique de la promotion suivante ne pourrait pas être créé sans renommer le précédent. Avec
    le millésime, les deux coexistent et l'historique reste consultable.

### Cohortes

Format `NIVEAU-FILIÈRE-ANNÉE`, contexte **Système**.

| Identifiant | Signification |
|---|---|
| `L1-DATA-2026` | Licence 1 Data & IA, promotion 2026 |
| `M1-CYBER-2026` | Master 1 Cybersécurité, promotion 2026 |
| `CERT-CBP-2026` | Certificat Cybersécurité des Biens et Personnes, promotion 2026 |

Le contexte Système est obligatoire : une cohorte créée dans une catégorie n'est utilisable que dans
cette catégorie, ce qui interdit tout cours mutualisé entre formations.

## Mode opératoire

Profil requis : **technopédagogue**. L'enseignant ne crée pas de cours, cette capability lui est
retirée. Voir [Rôles & permissions](roles.md).

1. **Vérifier l'existence de la catégorie d'accueil**

    <i>Cours → Catégories</i>, en descendant Espace → Cluster → Programme → Niveau → Semestre → UE. Les
    cinq premiers étages sont produits par `seed_structure.php`. Le sixième, l'UE, est à créer à partir
    de la maquette pédagogique s'il manque : un cours rangé provisoirement dans le semestre n'y reste
    jamais provisoirement.

2. **Vérifier l'existence de la cohorte**

    <i>Classes / Cohortes</i>. Une cohorte par promotion et par classe, jamais par cours.

3. **Créer le cours**

    <i>Cours → Créer un cours</i>. Renseigner le nom complet, le nom abrégé selon la convention, et
    sélectionner la catégorie de l'<b>UE</b> comme catégorie de cours, dernier étage de
    l'arborescence.

4. **Définir les dates**

    Date de début au premier jour effectif de l'enseignement. Elle conditionne l'affichage du cours dans
    « Mes cours » et le calcul des rapports d'activité.

5. **Rattacher la cohorte**

    Dans le cours : <i>Participants → Méthodes d'inscription → Ajouter une méthode → Synchronisation des
    cohortes</i>. Choisir la cohorte, rôle <i>Étudiant</i>.

6. **Inscrire l'enseignant**

    <i>Participants → Inscrire des utilisateurs</i>, rôle <i>Enseignant</i>. Un cours peut en compter
    plusieurs : ils disposent alors des mêmes droits sur ce cours. Un accompagnateur qui corrige sans
    modifier le cours reçoit le rôle <i>Tuteur</i>, voir [Rôles & permissions](roles.md#le-role-tuteur).

7. **Contrôler**

    Ouvrir <i>Participants</i> : les étudiants doivent apparaître avec la mention « Synchronisation des
    cohortes » en méthode d'inscription, et l'enseignant avec « Inscriptions manuelles ».

!!! warning "Si les étudiants n'apparaissent pas immédiatement"

    La synchronisation est portée par le cron, qui s'exécute toutes les minutes. Contrôler le conteneur
    avant de conclure à une erreur de configuration :
    ```bash
    docker compose --env-file ../../.env --env-file .env logs --tail 20 moodle-cron
    ```

## Liste de contrôle

À vérifier avant d'ouvrir le cours aux étudiants.

| Point | Attendu |
|---|---|
| Catégorie de rattachement | L'UE, jamais le semestre, le niveau, le programme, le cluster ni l'espace |
| Nom abrégé | Conforme au format, millésime inclus |
| Unicité du nom abrégé | Aucun conflit avec une promotion antérieure |
| Méthode d'inscription | Synchronisation des cohortes, rôle Étudiant |
| Inscriptions manuelles d'étudiants | Aucune |
| Enseignant | Au moins un, rôle Enseignant |
| Date de début | Renseignée, cohérente avec le calendrier |
| Visibilité | Masqué tant que le contenu n'est pas prêt |

## Erreurs à éviter

#### Inscrire les étudiants un par un

Sur une promotion de 40 étudiants et 8 cours, cela représente 320 opérations manuelles, et autant
d'occasions de se tromper de promotion. La sortie d'un étudiant impose ensuite le même travail en
sens inverse.
#### Ranger le cours dans le semestre

L'étage UE est sauté, et la structure de la maquette pédagogique disparaît. Les cours d'un semestre
se retrouvent en liste plate, sans regroupement par unité d'enseignement.
#### Omettre le millésime

Le cours de la promotion suivante ne peut plus être créé sans renommer le précédent, ce qui casse
les liens et fausse l'historique.
#### Créer une cohorte dans une catégorie

Elle devient invisible depuis les autres catégories, ce qui interdit tout cours mutualisé entre deux
formations.

## Cas particuliers

| Situation | Traitement |
|---|---|
| Cours mutualisé entre deux formations | Un seul cours, rattaché à l'UE la plus pertinente, avec **deux** méthodes de synchronisation, une par cohorte |
| Formation sans découpage en UE | Créer malgré tout une UE unique, par exemple `UE1 Enseignements`. L'étage n'est jamais sauté |
| Étudiant redoublant | Retrait de l'ancienne cohorte, ajout à la nouvelle. Les inscriptions suivent automatiquement |
| Auditeur libre, hors promotion | Inscription manuelle, rôle Étudiant. C'est la seule dérogation admise |
| Nouvelle promotion | Nouvelles cohortes millésimées, cours dupliqués par sauvegarde puis restauration dans la même UE, nouveau millésime dans le nom abrégé |
| Archivage d'une promotion | Masquer les cours de l'année. Rien n'est supprimé, les contenus restent consultables par l'administration |

## Création en masse

Pour l'ouverture d'une offre complète, la création manuelle n'est pas tenable. Le script
`theme/urdfs/cli/seed_structure.php` produit les espaces, les clusters, les programmes, leurs niveaux
et leurs semestres, ainsi que les UE déclarées, en respectant les conventions ci-dessus. Il ne crée
ni les cours ni les cohortes : ils restent à la charge du technopédagogue.

```bash
# Simulation par défaut ; ajouter --apply pour exécuter
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/seed_structure.php
```

Il est idempotent : les espaces sont retrouvés par leur numéro d'identification, les autres
catégories par leur nom sous leur parent. Le script peut donc être relancé après ajout d'un programme.
Voir [Scripts d'automatisation](scripts.md) et [Architecture pédagogique](pedagogie.md).

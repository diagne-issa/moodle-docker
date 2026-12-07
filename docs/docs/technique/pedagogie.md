# Architecture pédagogique

La structure académique est portée par les catégories et les cohortes de Moodle, sans aucun plugin
supplémentaire.

## La hiérarchie

```text
Espace                         Formations initiales · Formations continues · Certificats
  └─ Cluster                   ex. Intelligence Artificielle & Données
       └─ Programme            ex. Licence professionnelle Data & IA
            └─ Niveau          L1, L2, L3 / BUT 1, BUT 2, BUT 3
                 └─ Semestre   S1 … S6
                      └─ UE    ex. UE1 Informatique
                           └─ EC (= cours)       ex. Algorithmique
                                ├─ Classe (cohorte)  ex. L1-DATA-2026
                                └─ Enseignants       inscription manuelle
```

Les six premiers étages sont des **catégories de cours** imbriquées. L'élément constitutif (EC) est
le **cours** Moodle lui-même. La classe est une **cohorte**, objet distinct qui vit au niveau du
système. Le lien entre les deux est la méthode d'inscription « synchronisation des cohortes ».

Les trois espaces sont les seules catégories de la racine. Ils portent un numéro d'identification
fixe, qui les retrouve quel que soit leur libellé :

| Espace | Numéro d'identification |
|---|---|
| Formations initiales | `FORMATION-INITIALE` |
| Formations continues | `FORMATION-CONTINUE` |
| Certificats | `CERTIFICATS` |

Ce que cet ordre apporte.

Le **cluster** regroupe les programmes d'un même champ disciplinaire. C'est l'échelle à laquelle
l'établissement pilote son offre, et celle à laquelle on confie un périmètre à un responsable.

Le **niveau** est sous le programme. Le programme apparaît donc une seule fois, avec ses années
d'études en dessous. Chaque nœud de niveau d'un programme correspond exactement à une classe, donc à
une cohorte : la L1 de Data & IA.

Le **semestre** et l'**UE** reproduisent la maquette pédagogique. Aucun cours n'est rangé
directement dans un niveau ou un semestre : il appartient toujours à une unité d'enseignement, dont
il est un élément constitutif.

L'**année scolaire** ne figure plus dans l'arborescence. Elle est portée par le millésime du nom
abrégé des cours et de l'identifiant des cohortes.

Les clusters sont les **domaines** du site de l'université, avec exactement le même intitulé et sans
le mot « Cluster » : Intelligence Artificielle & Données, Santé Globale & Biotechnologie,
Agroécologie & Agro-Transformation, Matériaux & Fabrication Numérique, Industrie & Systèmes
Manufacturiers, Écosystèmes Entrepreneuriaux & Innovation Territoriale. Les programmes reprennent de
même les intitulés et les présentations publiés sur le site.

Les **certificats** n'ont ni niveau ni semestre : `Certificats › Domaine › Certificat`, et leurs
cours se rangent directement dans le certificat. Les **masters** ont deux niveaux, `M1` et `M2`
(`S1` à `S4`). La branche *Formations continues* est encore vide.

## Pourquoi des cohortes plutôt que des inscriptions manuelles

#### Étanchéité
Un étudiant de L1-2026 ne voit jamais les cours de L2, et deux promotions successives restent
totalement séparées.
#### Une action, tout un groupe
Ajouter un étudiant à `L1-DATA-2026` l'inscrit automatiquement à *tous* les cours liés à cette
cohorte.
#### Réversible
Le retirer de la cohorte le désinscrit partout, sans avoir à passer sur chaque cours.

Avec des inscriptions manuelles, chaque nouvel étudiant demanderait autant d'opérations qu'il y a de
cours dans sa formation. Sur une promotion de 40 étudiants et 8 cours, cela représente 320
inscriptions à saisir, et autant d'occasions de se tromper de promotion.

## Mécanique technique

1. **Créer la cohorte**

    `Classes / Cohortes → Créer une cohorte`. Le contexte est le système (`?contextid=1`) pour que la
    cohorte soit utilisable dans toutes les catégories.

2. **Lier la cohorte au cours**

    Dans chaque cours : `Participants → Méthodes d'inscription → Ajouter une méthode → Synchronisation
    des cohortes`. Choisir la cohorte et le rôle *Étudiant*.

3. **Laisser le cron travailler**

    La synchronisation est portée par `enrol_cohort_sync()`, déclenchée par le cron, d'où l'importance
    du conteneur `moodle-cron`.

!!! note "Si les inscriptions n'apparaissent pas"

    Vérifier que le conteneur cron tourne : `docker compose --env-file ../../.env --env-file .env logs --tail 20 moodle-cron`. Une exécution
    doit apparaître toutes les 60 secondes. Sans cron, la cohorte est bien enregistrée mais aucun
    étudiant n'est réellement inscrit au cours.

## Convention de nommage

`NIVEAU-FILIÈRE-ANNÉE`

| Identifiant | Signification |
|---|---|
| `L1-DATA-2026` | Licence 1 Data & IA, promotion 2026 |
| `BUT1-GIM-2026` | BUT 1 Génie Industriel et Maintenance, promotion 2026 |
| `CERT-CBP-2026` | Certificat Cybersécurité des Biens et Personnes, promotion 2026 |

Cette convention rend les cohortes triables et filtrables dans les listes, et permet de repérer d'un
coup d'œil la promotion concernée dans les journaux d'activité.

## État actuel

| Élément | État |
|---|---|
| Cohorte pilote `L1-DATA-2026` | <span class="badge ok">18 étudiants</span> |
| Cours rattachés | <span class="badge ok">4 cours synchronisés</span> |
| Contenus de démonstration | <span class="badge ok">Page, forum, devoir</span> |
| Cycle remise → correction → note | <span class="badge ok">Vérifié de bout en bout</span> |
| Visioconférence BigBlueButton | <span class="badge wip">Serveur de démonstration</span> |
| Arborescence Espace › Cluster › Programme | <span class="badge ok">6 domaines, 12 programmes, 2 certificats</span> |

!!! tip "Exclusion automatique du personnel"

    Le script `add_students_to_cohort.php` exclut explicitement les administrateurs et les
    technopédagogues, et les retire de la cohorte s'ils y figuraient déjà. Sans ce garde-fou, un compte
    de pilotage se retrouvait inscrit comme étudiant et voyait son espace basculer.

## Créer l'arborescence

`theme/urdfs/cli/seed_structure.php` crée les trois espaces, les clusters, les programmes, leurs
niveaux et leurs semestres, puis les UE déclarées. Il range ensuite les cours existants dans leur UE,
d'après le début de leur intitulé.

```bash
# Simulation : affiche ce qui serait fait, n'écrit rien
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/seed_structure.php

# Exécution
docker compose --env-file ../../.env --env-file .env exec -u www-data moodle \
  php /var/www/html/public/theme/urdfs/cli/seed_structure.php --apply
```

La structure reprend l'offre publiée sur le site de l'université (octobre 2026) : les domaines et
les programmes se déclarent dans les tableaux `$initiales` et `$certificats` du script, les UE à
l'intérieur de chaque programme. Un programme déjà présent ailleurs dans l'espace, sous un ancien
cluster ou un ancien nom déclaré, est **déplacé et renommé avec ses cours**, jamais dupliqué ; un
ancien cluster devenu vide est supprimé. La présentation du site n'est copiée dans la description de
la catégorie que si celle-ci est vide. Les UE et les cours restent principalement le
travail du technopédagogue, puisqu'ils viennent de la maquette pédagogique et changent d'une année
sur l'autre.

Le script est idempotent. Les espaces sont retrouvés par leur numéro d'identification, les autres
catégories par leur nom sous leur parent : le relancer après avoir ajouté un programme ne crée aucun
doublon. Renommer une catégorie à la main, en revanche, la fait recréer au passage suivant.

Il ne crée **pas** les cohortes. Elles se créent dans *Classes / Cohortes*, en contexte Système,
selon la convention ci-dessus.

!!! warning "Ancienne arborescence"

    La branche `2026-2027` de l'ancien schéma (Année › Cycle › Niveau › Formation › UE) est
    supprimée par le script **seulement si elle ne contient plus aucun cours**. Sinon il la conserve et
    indique combien il en reste, à ranger à la main. Un rôle attribué sur une catégorie supprimée
    disparaît avec elle : relancer ensuite `scripts/verifier_apres_migration.php` et refaire
    ces attributions au bon niveau. Voir [Rôles &amp; permissions](roles.md).

Les anciens scripts `setup_offre_formation.php` et `setup_pilote_dataia.php` sont retirés : ils
refusent de s'exécuter et renvoient vers `seed_structure.php`. Voir
[Scripts d'automatisation](scripts.md).

## Passer d'une année scolaire à la suivante

L'arborescence ne change pas d'une année sur l'autre : seuls les cours et les cohortes portent le
millésime.

1. **Créer les cohortes millésimées**

    Un nouveau millésime, jamais une réutilisation de l'ancienne cohorte : `L1-DATA-2027`.

2. **Dupliquer les cours**

    <i>Sauvegarde</i> du cours de l'année précédente, puis <i>Restauration</i> dans la même UE. Renommer
    le nom abrégé avec le nouveau millésime, et rattacher la nouvelle cohorte.

3. **Masquer les cours de l'année précédente**

    Les contenus restent consultables par les enseignants et l'administration, et disparaissent de la
    vue des étudiants.

## Visioconférence

!!! note "BigBlueButton est intégré à Moodle"

    Le module `mod_bigbluebuttonbn` est livré avec Moodle depuis la version 4.0 : rien à installer. Il
    pointe actuellement sur le serveur de démonstration public, suffisant pour la présentation, mais
    **à remplacer par un serveur dédié** en production. Le serveur de test n'offre aucune garantie de
    disponibilité ni de confidentialité, et limite la durée des sessions.

Les enregistrements apparaissent sous l'activité une fois la session terminée *et* le cron passé. Un
délai de quelques minutes est normal.

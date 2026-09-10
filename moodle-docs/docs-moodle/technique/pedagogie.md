---
icon: material/school
---

<div class="page-head" markdown="1">
<p class="crumb">Technique · 07</p>

# Architecture pédagogique

La structure académique est portée par les catégories et les cohortes de Moodle, sans aucun plugin
supplémentaire.
</div>

## La hiérarchie

<div class="tree">
<b>Année scolaire</b>                 <i>ex. 2026-2027</i>
  └─ <b>Cycle</b>                     <i>LICENCE · MASTER · CERTIFICATIONS</i>
       └─ <b>Niveau</b>               <i>L1, L2, L3 / M1, M2</i>
            └─ <b>Formation</b>       <i>ex. Licence Data &amp; IA</i>
                 └─ <b>UE</b>         <i>ex. UE1 Fondamentaux</i>
                      └─ <b>Cours</b>            <i>ex. Algorithmique</i>
                           ├─ <b>Classe (cohorte)</b>  <i>ex. L1-DATA-2026</i>
                           └─ <b>Enseignants</b>       <i>inscription manuelle</i>
</div>

Les cinq premiers niveaux sont des **catégories de cours** imbriquées. La classe est une **cohorte**,
objet distinct qui vit au niveau du système. Le lien entre les deux est la méthode d'inscription
« synchronisation des cohortes ».

Trois conséquences de cet ordre, qui expliquent le choix.

L'année scolaire est **à la racine**. Une promotion occupe une branche entière : l'archiver revient à
masquer une catégorie, ouvrir l'année suivante revient à dupliquer cette branche.

Le niveau est **au-dessus de la formation**. La même formation apparaît donc une fois par niveau, ce
qui correspond à la façon dont la scolarité travaille : on gère la L1 de Data & IA, pas Data & IA en
général. Chaque nœud de formation correspond exactement à une classe, donc à une cohorte.

L'UE porte les cours. Aucun cours n'est rangé directement dans une formation : il appartient toujours
à une unité d'enseignement, comme dans la maquette pédagogique.

Les certificats n'ont pas de niveau. Leur formation se place directement sous **CERTIFICATIONS**, et
la suite ne change pas.

## Pourquoi des cohortes plutôt que des inscriptions manuelles

<div class="grid g3" markdown="1">
<div class="tile green" markdown="1">
#### Étanchéité
Un étudiant de L1-2026 ne voit jamais les cours de L2, et deux promotions successives restent
totalement séparées.
</div>
<div class="tile green" markdown="1">
#### Une action, tout un groupe
Ajouter un étudiant à `L1-DATA-2026` l'inscrit automatiquement à *tous* les cours liés à cette
cohorte.
</div>
<div class="tile green" markdown="1">
#### Réversible
Le retirer de la cohorte le désinscrit partout, sans avoir à passer sur chaque cours.
</div>
</div>

Avec des inscriptions manuelles, chaque nouvel étudiant demanderait autant d'opérations qu'il y a de
cours dans sa formation. Sur une promotion de 40 étudiants et 8 cours, cela représente 320
inscriptions à saisir, et autant d'occasions de se tromper de promotion.

## Mécanique technique

<ol class="steps" markdown="1">
<li markdown="1"><b>Créer la cohorte</b>
`Classes / Cohortes → Créer une cohorte`. Le contexte est le système (`?contextid=1`) pour que la
cohorte soit utilisable dans toutes les catégories.</li>
<li markdown="1"><b>Lier la cohorte au cours</b>
Dans chaque cours : `Participants → Méthodes d'inscription → Ajouter une méthode → Synchronisation
des cohortes`. Choisir la cohorte et le rôle *Étudiant*.</li>
<li markdown="1"><b>Laisser le cron travailler</b>
La synchronisation est portée par `enrol_cohort_sync()`, déclenchée par le cron, d'où l'importance
du conteneur `moodle-cron`.</li>
</ol>

<div class="note" markdown="1">
<b>Si les inscriptions n'apparaissent pas</b>
Vérifier que le conteneur cron tourne : `docker compose logs --tail 20 moodle-cron`. Une exécution
doit apparaître toutes les 60 secondes. Sans cron, la cohorte est bien enregistrée mais aucun
étudiant n'est réellement inscrit au cours.
</div>

## Convention de nommage

`NIVEAU-FILIÈRE-ANNÉE`

| Identifiant | Signification |
|---|---|
| `L1-DATA-2026` | Licence 1 Data & IA, promotion 2026 |
| `L1-GIM-2026` | Licence 1 Génie Industriel & Maintenance, promotion 2026 |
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
| Catalogue complet : 3 cycles, 21 formations | <span class="badge wip">Script prêt, à exécuter</span> |

<div class="tip" markdown="1">
<b>Exclusion automatique du personnel</b>
Le script `add_students_to_cohort.php` exclut explicitement les administrateurs et les
technopédagogues, et les retire de la cohorte s'ils y figuraient déjà. Sans ce garde-fou, un compte
de pilotage se retrouvait inscrit comme étudiant et voyait son espace basculer.
</div>

## Le catalogue de formations

`scripts/setup_offre_formation.php` crée l'ossature de l'offre : l'année scolaire, **3 cycles**, les
niveaux, et les **21 formations** réparties sur leurs niveaux, avec une cohorte par classe. Soit 52
catégories et 43 cohortes.

```bash
cat scripts/setup_offre_formation.php | docker compose exec -T -u www-data moodle php
```

Le script s'arrête à la formation. Les **UE** et les **cours** ne sont pas créés : ils viennent de la
maquette pédagogique, varient d'une formation à l'autre et changent d'une année sur l'autre. C'est le
travail du technopédagogue. Une formation peut néanmoins déclarer ses UE dans le tableau `$offre`,
via une clé `ue`, pour les obtenir automatiquement.

Le script est idempotent : chaque catégorie est identifiée par son numéro d'identification, jamais
par son nom. On peut donc le relancer après avoir ajouté une formation au catalogue, sans risque de
doublon.

Il assure aussi la reprise de l'existant. Une catégorie trouvée sous un autre parent est **déplacée**
avec ses cours, jamais dupliquée. Le pilote Data & IA, créé par un script antérieur avec ses propres
identifiants, est adopté : ses quatre cours et sa cohorte `L1-DATA-2026` sont conservés. Les
catégories de l'ancienne arborescence devenues vides sont signalées mais conservées. Pour les
supprimer :

```bash
cat scripts/setup_offre_formation.php | \
  docker compose exec -T -e SUPPRIMER_ANCIENNES=1 -u www-data moodle php
```

Les branches se vident par le bas. Deux passages peuvent être nécessaires pour retirer une
arborescence complète.

<div class="warn" markdown="1">
<b>Rôles attribués sur une ancienne catégorie</b>
Un responsable pédagogique rattaché à une catégorie supprimée perd son périmètre. Le script liste ces
attributions avant de supprimer : les relire dans la sortie et les refaire au bon niveau de la
nouvelle arborescence. Voir [Rôles &amp; permissions](roles.md).
</div>

## Numérotation des catégories

Le numéro d'identification reprend le chemin complet, ce qui le rend lisible et unique sans effort.

| Étage | Format | Exemple |
|---|---|---|
| Année scolaire | `AN-<millésime>` | `AN-2026` |
| Cycle | `AN-<millésime>-<cycle>` | `AN-2026-LIC` |
| Niveau | `AN-<millésime>-<cycle>-<niveau>` | `AN-2026-LIC-L1` |
| Formation | `… -<filière>` | `AN-2026-LIC-L1-DATA` |
| UE | `… -UE<n>` | `AN-2026-LIC-L1-DATA-UE1` |

C'est ce numéro, et non le nom affiché, qui rend les scripts relançables. Le modifier à la main casse
l'idempotence.

## Passer d'une année scolaire à la suivante

<ol class="steps" markdown="1">
<li markdown="1"><b>Créer la catégorie de la nouvelle année</b>
À la racine, à côté de l'année en cours. Le plus simple est d'adapter le millésime en tête de
<code>setup_offre_formation.php</code> et de relancer le script : toute l'ossature est reconstruite
sous la nouvelle année, sans toucher à la précédente.</li>
<li markdown="1"><b>Créer les cohortes millésimées</b>
Un nouveau millésime, jamais une réutilisation de l'ancienne cohorte. Le script s'en charge.</li>
<li markdown="1"><b>Dupliquer les cours</b>
<i>Sauvegarde</i> du cours de l'année précédente, puis <i>Restauration</i> dans la nouvelle
catégorie. Renommer le nom abrégé avec le nouveau millésime, et rattacher la nouvelle cohorte.</li>
<li markdown="1"><b>Masquer l'année précédente</b>
Masquer la catégorie de l'année suffit : les contenus restent consultables par les enseignants et
l'administration, et disparaissent de la vue des étudiants.</li>
</ol>

## Visioconférence

<div class="note" markdown="1">
<b>BigBlueButton est intégré à Moodle</b>
Le module `mod_bigbluebuttonbn` est livré avec Moodle depuis la version 4.0 : rien à installer. Il
pointe actuellement sur le serveur de démonstration public, suffisant pour la présentation, mais
**à remplacer par un serveur dédié** en production. Le serveur de test n'offre aucune garantie de
disponibilité ni de confidentialité, et limite la durée des sessions.
</div>

Les enregistrements apparaissent sous l'activité une fois la session terminée *et* le cron passé. Un
délai de quelques minutes est normal.

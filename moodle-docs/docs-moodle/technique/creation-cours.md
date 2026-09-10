---
icon: material/sitemap
---

<div class="page-head" markdown="1">
<p class="crumb">Référence · 15</p>

# Créer et organiser un cours

Règle unique de création. Elle s'applique à tout cours ouvert sur la plateforme, sans exception,
afin que le catalogue reste cohérent quel que soit l'opérateur et quelle que soit l'année.
</div>

## Principe

Un cours n'existe jamais seul. Il occupe une position précise dans une arborescence de catégories,
et reçoit ses étudiants par une cohorte, jamais par inscription individuelle.

Trois décisions sont donc prises **avant** de créer le cours : sa catégorie de rattachement, son nom
abrégé, et la cohorte qui l'alimentera. Les revenir après coup est possible mais coûteux : le nom
abrégé apparaît dans les journaux, les exports de notes et les sauvegardes.

## Schéma de référence

<div class="schema">
  <div class="sch-flow">

    <div class="sch-box">
      <span class="lbl">Étage 1 · Année scolaire</span>
      <span class="val">2026-2027</span>
    </div>
    <div class="sch-link"></div>

    <div class="sch-box">
      <span class="lbl">Étage 2 · Cycle</span>
      <span class="val">LICENCE</span>
    </div>
    <div class="sch-link"></div>

    <div class="sch-box">
      <span class="lbl">Étage 3 · Niveau</span>
      <span class="val">L1</span>
    </div>
    <div class="sch-link"></div>

    <div class="sch-box">
      <span class="lbl">Étage 4 · Formation</span>
      <span class="val">Licence Data &amp; IA</span>
    </div>
    <div class="sch-link"></div>

    <div class="sch-box">
      <span class="lbl">Étage 5 · UE</span>
      <span class="val">UE1 Fondamentaux</span>
    </div>
    <div class="sch-link"></div>

    <div class="sch-box is-course">
      <span class="lbl">Cours</span>
      <span class="val">Algorithmique</span>
      <span class="sub">DATA-L1-ALGO-2026</span>
    </div>

    <div class="sch-caption">Alimenté par</div>

    <div class="sch-feed">
      <div class="sch-box is-cohort">
        <span class="lbl">Classe · cohorte</span>
        <span class="val">L1-DATA-2026</span>
        <span class="sub">Synchronisation · rôle Étudiant</span>
      </div>
      <div class="sch-box is-team">
        <span class="lbl">Équipe</span>
        <span class="val">Enseignant</span>
        <span class="sub">Inscription manuelle · rôle Enseignant</span>
      </div>
    </div>

  </div>
</div>

Les cinq étages sont des **catégories imbriquées**. La classe est une **cohorte**, objet distinct qui
vit au niveau du système. Le lien entre les deux est la méthode d'inscription « synchronisation des
cohortes ».

Le niveau se place **au-dessus** de la formation. La même formation apparaît donc une fois par
niveau, et chaque nœud de formation correspond exactement à une classe : la L1 de Data & IA, pas Data
& IA en général.

<div class="note" markdown="1">
<b>Le cas des certificats</b>
Un certificat ne comporte pas de niveau : la session dure une année. Sa formation se place donc
directement sous <b>CERTIFICATIONS</b>, et la suite ne change pas. Une seule cohorte par session.
</div>

## Conventions de nommage

Le respect de ces formats conditionne la lisibilité des exports, des journaux et des sauvegardes.

### Catégories

| Étage | Format | Exemple |
|---|---|---|
| Année scolaire | `AAAA-AAAA` | `2026-2027` |
| Cycle | Un des trois libellés, en capitales | `LICENCE`, `MASTER`, `CERTIFICATIONS` |
| Niveau | Code de niveau seul | `L1`, `L2`, `L3`, `M1`, `M2` |
| Formation | Intitulé du diplôme | `Licence Data & IA` |
| UE | `UE<n> Intitulé` | `UE1 Fondamentaux` |

Seules les années scolaires existent à la racine, et seuls les trois cycles existent sous une année.
Une formation qui ne trouve pas son cycle est une formation dont le rattachement doit être tranché
avant sa création.

Les UE reprennent l'intitulé de la **maquette pédagogique**, sans reformulation. C'est ce qui permet
à un enseignant de retrouver son cours sans traduction mentale.

### Cours

| Champ | Format | Exemple |
|---|---|---|
| Nom complet | Intitulé pédagogique, en clair | `Algorithmique` |
| Nom abrégé | `FILIÈRE-NIVEAU-MATIÈRE-ANNÉE` | `DATA-L1-ALGO-2026` |
| Numéro d'identification | Code interne de la scolarité, s'il existe | `INF-1042` |

<div class="note" markdown="1">
<b>Pourquoi l'année figure dans le nom abrégé</b>
Moodle impose l'unicité du nom abrégé sur toute la plateforme. Sans millésime, le cours
d'algorithmique de la promotion suivante ne pourrait pas être créé sans renommer le précédent. Avec
le millésime, les deux coexistent et l'historique reste consultable.
</div>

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

<ol class="steps" markdown="1">
<li markdown="1"><b>Vérifier l'existence de la catégorie d'accueil</b>
<i>Cours → Catégories</i>, en descendant Année scolaire → Cycle → Niveau → Formation → UE. Les quatre
premiers étages sont produits par le script de catalogue. Le cinquième, l'UE, est à créer à partir de
la maquette pédagogique s'il manque : un cours rangé provisoirement dans la formation n'y reste
jamais provisoirement.</li>

<li markdown="1"><b>Vérifier l'existence de la cohorte</b>
<i>Classes / Cohortes</i>. Une cohorte par promotion et par classe, jamais par cours.</li>

<li markdown="1"><b>Créer le cours</b>
<i>Cours → Créer un cours</i>. Renseigner le nom complet, le nom abrégé selon la convention, et
sélectionner la catégorie de l'<b>UE</b> comme catégorie de cours, dernier étage de
l'arborescence.</li>

<li markdown="1"><b>Définir les dates</b>
Date de début au premier jour effectif de l'enseignement. Elle conditionne l'affichage du cours dans
« Mes cours » et le calcul des rapports d'activité.</li>

<li markdown="1"><b>Rattacher la cohorte</b>
Dans le cours : <i>Participants → Méthodes d'inscription → Ajouter une méthode → Synchronisation des
cohortes</i>. Choisir la cohorte, rôle <i>Étudiant</i>.</li>

<li markdown="1"><b>Inscrire l'enseignant</b>
<i>Participants → Inscrire des utilisateurs</i>, rôle <i>Enseignant</i>. Un cours peut en compter
plusieurs : ils disposent alors des mêmes droits sur ce cours.</li>

<li markdown="1"><b>Contrôler</b>
Ouvrir <i>Participants</i> : les étudiants doivent apparaître avec la mention « Synchronisation des
cohortes » en méthode d'inscription, et l'enseignant avec « Inscriptions manuelles ».</li>
</ol>

<div class="warn" markdown="1">
<b>Si les étudiants n'apparaissent pas immédiatement</b>
La synchronisation est portée par le cron, qui s'exécute toutes les minutes. Contrôler le conteneur
avant de conclure à une erreur de configuration :
```bash
docker compose logs --tail 20 moodle-cron
```
</div>

## Liste de contrôle

À vérifier avant d'ouvrir le cours aux étudiants.

| Point | Attendu |
|---|---|
| Catégorie de rattachement | L'UE, jamais la formation, le niveau, le cycle ni l'année |
| Nom abrégé | Conforme au format, millésime inclus |
| Unicité du nom abrégé | Aucun conflit avec une promotion antérieure |
| Méthode d'inscription | Synchronisation des cohortes, rôle Étudiant |
| Inscriptions manuelles d'étudiants | Aucune |
| Enseignant | Au moins un, rôle Enseignant |
| Date de début | Renseignée, cohérente avec le calendrier |
| Visibilité | Masqué tant que le contenu n'est pas prêt |

## Erreurs à éviter

<div class="grid g2" markdown="1">
<div class="card" style="border-top:3px solid #ef4444" markdown="1">
#### Inscrire les étudiants un par un

Sur une promotion de 40 étudiants et 8 cours, cela représente 320 opérations manuelles, et autant
d'occasions de se tromper de promotion. La sortie d'un étudiant impose ensuite le même travail en
sens inverse.
</div>
<div class="card" style="border-top:3px solid #ef4444" markdown="1">
#### Ranger le cours dans la formation

L'étage UE est sauté, et la structure de la maquette pédagogique disparaît. Les cours d'une formation
se retrouvent en liste plate, sans regroupement par unité d'enseignement.
</div>
<div class="card" style="border-top:3px solid #ef4444" markdown="1">
#### Omettre le millésime

Le cours de la promotion suivante ne peut plus être créé sans renommer le précédent, ce qui casse
les liens et fausse l'historique.
</div>
<div class="card" style="border-top:3px solid #ef4444" markdown="1">
#### Créer une cohorte dans une catégorie

Elle devient invisible depuis les autres catégories, ce qui interdit tout cours mutualisé entre deux
formations.
</div>
</div>

## Cas particuliers

| Situation | Traitement |
|---|---|
| Cours mutualisé entre deux formations | Un seul cours, rattaché à l'UE la plus pertinente, avec **deux** méthodes de synchronisation, une par cohorte |
| Formation sans découpage en UE | Créer malgré tout une UE unique, par exemple `UE1 Enseignements`. L'étage n'est jamais sauté |
| Étudiant redoublant | Retrait de l'ancienne cohorte, ajout à la nouvelle. Les inscriptions suivent automatiquement |
| Auditeur libre, hors promotion | Inscription manuelle, rôle Étudiant. C'est la seule dérogation admise |
| Nouvelle promotion | Nouvelle catégorie d'année scolaire, nouvelles cohortes millésimées, cours dupliqués par sauvegarde puis restauration |
| Archivage d'une promotion | Masquer la catégorie de l'année. Rien n'est supprimé, les contenus restent consultables par l'administration |

## Création en masse

Pour l'ouverture d'une offre complète, la création manuelle n'est pas tenable. Le script
`setup_offre_formation.php` produit l'ossature jusqu'à la formation, et une cohorte par classe, en
respectant les conventions ci-dessus. Les UE et les cours restent à la charge du technopédagogue,
puisqu'ils viennent de la maquette pédagogique.

```bash
cat scripts/setup_offre_formation.php | docker compose exec -T -u www-data moodle php
```

Il est idempotent : chaque catégorie est identifiée par son numéro d'identification et non par son
nom, le script peut donc être relancé après ajout d'une formation au catalogue. Une formation trouvée
sous un autre parent est déplacée, pas dupliquée. Voir [Scripts d'automatisation](scripts.md) et
[Architecture pédagogique](pedagogie.md).

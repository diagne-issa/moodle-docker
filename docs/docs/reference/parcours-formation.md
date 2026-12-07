# Parcours de gestion d'une formation

Vue d'ensemble : comment une formation vit sur la plateforme, de sa structuration jusqu'au suivi des
résultats, et quel rôle intervient à chaque étape.

## Comment lire cette page

Elle répond à **qui fait quoi, et dans quel ordre**. Elle ne détaille aucune manipulation : chaque
étape renvoie vers le mode d'emploi ou la procédure correspondante.

| Type de page | Répond à |
|---|---|
| **Parcours** (cette page) | Qui intervient, à quel moment |
| **Mode d'emploi** | Ce que peut faire un rôle, et comment utiliser son espace |
| **Procédure** | Comment réaliser une opération précise, étape par étape |

## Qui fait quoi

| Rôle | Intervient sur |
|---|---|
| <span class="badge neutral">Technopédagogue</span> | Structuration de l'offre, création des cours, pilotage global |
| <span class="badge neutral">Responsable pédagogique</span> | Organisation et suivi d'une formation, classes, affectations |
| <span class="badge neutral">Enseignant</span> | Contenu de ses cours, correction, évaluation |
| <span class="badge neutral">Étudiant</span> | Apprentissage, activités, remises |

## Le parcours

1. **Structuration de la formation**

    <span class="badge neutral">Technopédagogue</span>
    Le programme est créé dans l'arborescence : espace, domaine, programme, niveau, semestre, UE, par
    `seed_structure.php`. C'est le squelette dans lequel tout le reste viendra se ranger.
    [Architecture pédagogique →](../technique/pedagogie.md)

2. **Organisation de la formation**

    <span class="badge neutral">Responsable pédagogique</span>
    Le responsable reçoit la formation en charge et en assure le suivi opérationnel. Son périmètre est
    fixé par le niveau auquel son rôle est attribué.
    [Mode d'emploi Responsable pédagogique →](../utiliser/responsable.md)

3. **Organisation des classes**

    <span class="badge neutral">Responsable pédagogique</span>
    Les classes sont constituées sous forme de cohortes, une par promotion. C'est l'objet qui portera
    les inscriptions.
    [Architecture pédagogique →](../technique/pedagogie.md)

4. **Affectation des étudiants**

    <span class="badge neutral">Responsable pédagogique</span>
    Les étudiants sont rattachés à leur classe. Leur appartenance à la cohorte les inscrit ensuite
    automatiquement à tous les cours de la formation.
    [Mode d'emploi Technopédagogue → Créer une classe](../utiliser/technopedagogue.md)

5. **Création et organisation des cours**

    <span class="badge neutral">Technopédagogue</span> <span class="badge neutral">Responsable pédagogique</span>
    Les cours sont créés, nommés selon la convention, rattachés à la bonne catégorie et reliés à la
    cohorte de la classe. La répartition entre les deux rôles dépend des droits retenus.
    [Procédure Créer et organiser un cours →](../technique/creation-cours.md)

6. **Affectation des enseignants**

    <span class="badge neutral">Responsable pédagogique</span>
    Chaque cours reçoit son ou ses enseignants. Un cours peut en compter plusieurs, avec les mêmes
    droits.
    [Rôles & permissions →](../technique/roles.md)

7. **Alimentation du cours**

    <span class="badge neutral">Enseignant</span>
    L'enseignant construit son cours : ressources, documents, vidéos, activités, devoirs, tests,
    contenus interactifs, visioconférences.
    [Mode d'emploi Enseignant →](../utiliser/enseignant.md)

8. **Apprentissage**

    <span class="badge neutral">Étudiant</span>
    L'étudiant consulte les cours et les ressources, réalise les activités, passe les tests, remet ses
    devoirs et participe aux classes virtuelles.
    [Mode d'emploi Étudiant →](../utiliser/etudiant.md)

9. **Correction et évaluation**

    <span class="badge neutral">Enseignant</span>
    L'enseignant récupère les travaux remis, corrige, rédige un feedback et attribue la note. L'étudiant
    la consulte dès qu'elle est enregistrée.
    [Mode d'emploi Enseignant → Corriger un devoir](../utiliser/enseignant.md)

10. **Suivi de la formation**

    <span class="badge neutral">Responsable pédagogique</span>
    Progression, résultats, assiduité, activité des cours, repérage des étudiants en difficulté. Le
    responsable consulte et alerte, il ne modifie pas les notes.
    [Mode d'emploi Responsable pédagogique →](../utiliser/responsable.md)

11. **Pilotage pédagogique**

    <span class="badge neutral">Technopédagogue</span>
    Vue consolidée de la plateforme : volumes d'inscriptions, cours actifs, enseignants, étudiants. Les
    constats alimentent les arbitrages de l'année suivante.
    [Mode d'emploi Technopédagogue →](../utiliser/technopedagogue.md)

## Deux principes du modèle

#### L'enseignant ne crée pas ses cours

La création relève du technopédagogue et du responsable pédagogique, qui ont la vision d'ensemble du
catalogue. L'enseignant travaille **dans** un cours déjà rangé au bon endroit et déjà relié à la
bonne classe.
#### Les étudiants ne sont pas inscrits un par un

L'inscription passe par la cohorte de la classe. Une seule affectation rattache l'étudiant à tous
les cours de sa formation, et son retrait le désinscrit partout.

## Le cycle annuel

Les étapes 3 à 6 se rejouent à chaque nouvelle promotion : nouvelle cohorte millésimée, nouveaux
cours. L'arborescence de l'étape 1, elle, ne change pas d'une année sur l'autre : l'année n'y figure
pas, elle est portée par le millésime des cours et des cohortes. Les étapes 7 à 10 constituent le rythme de l'année.

Les cours de l'année précédente sont conservés en lecture, ce qui permet de comparer les résultats
d'une promotion à l'autre.

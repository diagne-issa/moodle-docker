# Guide du technopédagogue

Le technopédagogue pilote la vie pédagogique de la plateforme. Il ne touche jamais aux réglages
techniques. C'est volontaire, et c'est verrouillé au niveau des permissions.

## Son espace

À la connexion, le technopédagogue arrive sur un tableau de bord de pilotage : bandeau de bienvenue,
quatre indicateurs clés, histogramme des inscriptions sur six mois, et une carte d'actions rapides
placée à côté du graphique.

| Groupe de menu | Contient |
|---|---|
| Pilotage | Tableau de bord |
| Pédagogie | Cours, Catégories, Contrôle qualité des cours, Badges, Attestations |
| Utilisateurs | Utilisateurs, Classes / Cohortes (créer, importer CSV) |
| Notes | Notes par étudiant, Notes par cours |
| Scolarité | Emploi du temps, Cahier de texte, Examens et notes, Vie étudiante, Intervenant(e)s (entrées dépliables) |
| Analyse | Bilan de semestre, Statistiques |
| Système | Rapports (journaux d'activité, utilisateurs en ligne) |
| Organisation | Calendrier, Messages, Podcasts |

Les pages de scolarité sont décrites dans le [guide du responsable pédagogique](responsable.md) et
dans [Scolarité et administration](administration.md).

## Créer une classe et y inscrire les étudiants

C'est l'opération de rentrée. Elle se fait une fois par promotion.

1. **Créer la cohorte**

    `Classes / Cohortes → Créer une cohorte`. Nom lisible (« L1 Data 2026 »), identifiant selon la
    convention (`L1-DATA-2026`), contexte : Système.

2. **Importer les étudiants**

    `Classes / Cohortes → Importer (CSV)`. Colonnes minimales : `username, password, firstname,
    lastname, email`. Ajouter une colonne `cohort1` contenant l'identifiant de la cohorte pour les y
    inscrire directement.

    La connexion passe par le Hub URDFS : chaque étudiant doit aussi avoir un compte URDFS (Keycloak),
    avec **la même adresse e-mail**. À sa première connexion, Moodle relie les deux comptes par cette
    adresse ; le mot de passe du fichier CSV ne sert plus. Voir [Connexion unique](../technique/sso.md).

3. **Créer les cours**

    `Cours → Créer un cours`, en le rangeant dans la bonne catégorie (espace → domaine → programme →
    niveau → semestre → UE). Le cours vit dans l'UE, dernier étage. Voir
    [Créer et organiser un cours](../technique/creation-cours.md).

4. **Lier la cohorte au cours**

    Dans le cours : `Participants → Méthodes d'inscription → Ajouter une méthode → Synchronisation des
    cohortes`. Choisir la cohorte, rôle *Étudiant*.

5. **Nommer l'enseignant**

    `Participants → Inscrire des utilisateurs`, rôle *Enseignant*.

6. **Vérifier**

    Ouvrir `Participants` : la liste doit afficher les étudiants avec la mention « Synchronisation des
    cohortes » dans la colonne des méthodes d'inscription.

!!! tip "Préparer le fichier CSV"

    Enregistrer en **CSV UTF-8** (pas en `.xlsx`), première ligne = en-têtes exacts en minuscules, pas de
    ligne vide en fin de fichier, pas de cellule fusionnée. Une erreur de chargement vient presque
    toujours de l'encodage ou d'un en-tête mal orthographié.

### Exemple de fichier

```csv
username,password,firstname,lastname,email,cohort1
awa.ndiaye,Urdfs2026!,Awa,Ndiaye,awa.ndiaye@urdfs.edu.sn,L1-DATA-2026
moussa.fall,Urdfs2026!,Moussa,Fall,moussa.fall@urdfs.edu.sn,L1-DATA-2026
```

!!! note "Le délai de synchronisation"

    L'inscription par cohorte est portée par une tâche planifiée qui s'exécute toutes les minutes. Si les
    étudiants n'apparaissent pas immédiatement dans le cours, patienter une minute et recharger.

## Ajouter un étudiant en cours d'année

1. `Utilisateurs → Ajouter un utilisateur`, ou import CSV d'une seule ligne.
2. `Classes / Cohortes` → ouvrir la cohorte → **Affecter** → ajouter l'étudiant.

Il est automatiquement inscrit à tous les cours de sa classe. Aucune autre action n'est nécessaire.

## Contrôler la qualité d'un cours

**Contrôle qualité des cours** : avant l'ouverture, vérifier chaque cours avec la grille (présentation,
objectifs, plan, ressources, activités, évaluation, calendrier, cahier de texte, accessibilité, liens).
Des indices sont calculés automatiquement ; le critère **accessibilité** compte les vidéos sans
sous-titres et les images sans texte alternatif. Un cours « à améliorer » est signalé à ses
enseignant(e)s avec le commentaire.

## Renseigner la fiche des étudiant(e)s

Date et lieu de naissance, IPE, date d'inscription et **sexe** (Féminin / Masculin) s'importent par
**Utilisateurs › Importer des utilisateurs**, avec les colonnes `username`,
`profile_field_datenaissance`, `profile_field_lieunaissance`, `profile_field_ipe`,
`profile_field_dateinscription`, `profile_field_sexe`. Ils servent au certificat d'inscription, au
relevé de notes et aux statistiques.

## Suivre l'activité

| Outil | Quand l'utiliser |
|---|---|
| **Rapports → Journaux d'activité** | Recherche précise : filtrable par cours, utilisateur, date et type d'événement. C'est la vue à privilégier. |
| **Rapports → Utilisateurs en ligne** | Surveillance temps réel de la dernière heure, actualisée toutes les 60 secondes. Non filtrable. |
| Dans un cours : **Rapports → Achèvement d'activité** | Progression détaillée par étudiant et par activité. |
| Dans un cours : **Rapports → Participation** | Qui a consulté quoi, et qui n'a rien consulté. |

!!! note "Le journal en direct affiche 100 lignes"

    Cette valeur est fixée dans le cœur de Moodle et n'est pas paramétrable. Le cadre du tableau est
    borné en hauteur avec défilement interne, pour que la page reste lisible sans perdre de données.

## Superviser un cours sans y être inscrit

Le technopédagogue possède `moodle/course:view` au niveau système : il peut ouvrir n'importe quel
cours, voir les sections et activités masquées, accéder à tous les groupes et consulter les notes,
**sans avoir besoin de s'y inscrire**.

C'est important : s'inscrire dans un cours pour le consulter fausse les statistiques de participation
et fait apparaître un compte de pilotage dans la liste des participants.

## Ce que le technopédagogue ne peut pas faire

Et c'est normal :

- Réglages du site, plugins, apparence, serveur, sécurité
- Mode maintenance
- Gestion et surcharge des rôles
- Jetons de services web
- Attribuer un rôle Manager, Technopédagogue ou Administrateur

Ces zones relèvent du super administrateur. Une tentative d'accès direct par l'URL renvoie *Accès
refusé*. La restriction est réelle, pas cosmétique.

!!! tip "Si une page légitime est refusée"

    C'est qu'une capability manque dans la liste Allow. Le correctif est décrit dans
    [Rôles & permissions → Ajouter une capability](../technique/roles.md#ajouter-une-capability). Cela
    s'est produit trois fois sur ce projet : import CSV, utilisateurs en ligne, liste complète des
    utilisateurs.


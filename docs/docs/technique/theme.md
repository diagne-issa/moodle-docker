# Le thème `theme_urdfs`

Thème enfant de Boost. Il ne remplace pas Moodle : il l'habille et ajoute une navigation propre à
l'URDFS, sans jamais toucher au cœur.

## Arborescence

```text
theme/urdfs/
├── config.php          Déclaration du thème, parent = boost
├── version.php         Numéro de version du plugin
├── settings.php        Réglages exposés dans l'administration
├── lib.php             Pipeline SCSS + arbres de navigation par rôle
├── catalogue.php       Page vitrine publique d'un espace, domaine ou programme
├── actualites.php      Page publique des actualités (liste et article)
├── classes/output/
│   └── core_renderer.php  Sidebar, tableaux de bord, vitrine, classes de rôle
├── scss/
│   ├── _variables.scss    Palette, typographie, rayons, injecté AVANT Bootstrap
│   └── _custom.scss       ~7 600 lignes, organisées en « paliers »
├── cli/                Scripts d'administration (arborescence, rôle tuteur, SSO…)
├── templates/
│   ├── core/loginform.mustache        Page de connexion sur mesure (secours)
│   └── theme_boost/drawers.mustache   Layout principal + JS de la sidebar
├── fonts/             Plus Jakarta Sans + Inter en local (woff2)
├── lang/fr, lang/en   Chaînes de langue
└── pix/               Logos et icônes URDFS
```

## Le pipeline SCSS

Moodle compile le SCSS en trois temps, et `lib.php` se branche sur chacun d'eux en **déléguant** au
parent plutôt qu'en codant les chemins en dur. C'est ce qui rend le thème résistant aux mises à
jour.

1. **Pre-SCSS : `theme_urdfs_get_pre_scss()`**

    Injecte `_variables.scss` *avant* Bootstrap. Redéfinir `$primary` ici recolore automatiquement
    boutons, liens, badges et alertes partout dans Moodle, sans écrire une seule règle CSS.

2. **Main SCSS : `theme_urdfs_get_main_scss_content()`**

    Délègue à `theme_boost_get_main_scss_content()` : on récupère l'intégralité du CSS de Boost, tel
    quel, quelle que soit sa version.

3. **Extra SCSS : `theme_urdfs_get_extra_scss()`**

    Ajoute `_custom.scss` *après* tout le reste, donc avec la priorité finale. C'est là que vit la
    couche URDFS.

!!! warning "Ne jamais coder un chemin en dur"

    Le thème appelait autrefois `file_get_contents('theme/boost/scss/pre.scss')`. Ce chemin a changé à
    la montée de version et la compilation a échoué. En appelant `theme_boost_get_pre_scss()`, c'est
    Moodle qui résout le chemin : le thème ne peut plus casser sur une réorganisation de fichiers.

!!! warning "Piège du compilateur SCSS de Moodle"

    `scssphp` interprète `@import url("https://…")` comme un fichier local et fait échouer **toute** la
    compilation. Les polices Google ne peuvent donc pas être importées en SCSS : elles sont chargées par
    des balises `<link>` injectées dans `standard_head_html()`, et les fichiers `.woff2` sont embarqués
    dans `fonts/`.

## Organisation de `_custom.scss`

Le fichier est découpé en « paliers » numérotés, chacun précédé d'un bloc de commentaire qui explique
*pourquoi* la règle existe. Pour repérer une section, chercher `PALIER`.

| Paliers | Contenu |
|---|---|
| 1 – 5 | Fondations, coquille de page, sidebar sur mesure, tableau de bord |
| 6 – 12 | Gestion des cours, catégories, tableaux, listes, carnet de notes |
| 13 – 19 | Formulaires, modales, blocs, réglages, mode sombre, profil |
| 20 – 26 | Activités, calendrier, page de connexion, accueil, administration |
| 27 (a → g) | Micro-finitions : BigBlueButton, pastilles de compteur, espaces enseignant et technopédagogue, sidebar libellé/chevron |
| 28 | Respiration globale du contenu |
| 29 | Tableaux larges : défilement dans leur cadre, en-tête figée |
| 30 – 31 | Interface de correction des devoirs, gestionnaire de fichiers |
| 32 | Boutons d'action collés au contenu, correctif transverse |
| 33 | Rapports de journaux : liste courte qui défile |

!!! tip "Règle de travail"

    Un défaut d'affichage qui se répète sur plusieurs pages se corrige dans les paliers 28+, avec une
    règle transverse portée sur `#region-main` : jamais page par page. Le *scoping* sur `#region-main`
    est essentiel : sans lui, une règle destinée aux boutons du contenu peut repeindre la sidebar
    entière.

## Les templates surchargés

| Fichier | Ce qu'il fait |
|---|---|
| `core/loginform.mustache` | Formulaire de connexion propre à Moodle, utilisé seulement en secours (`/login/index.php?manuel=1`) depuis que la connexion passe par le Hub. Carte de connexion URDFS : titre, sous-titre, libellés visibles, « se souvenir de moi », mot de passe oublié, bouton vert. Le `logintoken`, le champ d'ancre et le bloc `{{#js}}` d'origine sont préservés ; les retirer casse l'authentification. |
| `theme_boost/drawers.mustache` | Layout principal. Injecte `output.urdfs_sidebar`, l'accueil public et les tableaux de bord de chaque profil. Contient le JS de la sidebar : repli mémorisé en `localStorage`, accordéon des sous-menus, drawer mobile, recherche dans le menu. |

!!! warning "Ne jamais définir $THEME->layouts"

    Dans `config.php`, déclarer `$THEME->layouts` *remplace* l'intégralité des layouts hérités de Boost
    au lieu de les compléter. Résultat : des pages entières deviennent inaccessibles. Le tableau est
    volontairement laissé vide, avec un commentaire d'avertissement dans le fichier.

## Le renderer

`classes/output/core_renderer.php` étend `\theme_boost\output\core_renderer` et ajoute :

- `standard_head_html()` : injecte les polices et les métadonnées URDFS ;
- `body_attributes()` : pose une classe `urdfs-role-admin`, `-responsable`, `-tuteur`, `-teacher`,
  `-student` ou `-guest` sur le `<body>`, ce qui permet de styler selon le profil en CSS pur ;
- `urdfs_sidebar()` : construit la navigation en choisissant l'arbre selon le rôle ;
- les méthodes de tableau de bord (`urdfs_dashboard_hero`, `urdfs_techno_hero`,
  `urdfs_responsable_hero`, `urdfs_teacher_hero`, `urdfs_student_hero`), chacune ne s'affichant que
  pour son profil ;
- l'accueil public et les pages de la vitrine (voir plus bas).

### Détection du rôle

```php
is_siteadmin()                        // → arbre Administrateur
theme_urdfs_is_technopedagogue()      // → arbre Technopédagogue
theme_urdfs_is_responsable()          // → arbre Responsable pédagogique
theme_urdfs_is_tuteur()               // → arbre Tuteur
theme_urdfs_is_teacher()              // → arbre Enseignant
sinon                                 // → arbre Étudiant
```

Le responsable pédagogique et le tuteur sont détectés par leur **attribution de rôle**, et non par
une capability au niveau système : leurs rôles sont attribués sur une catégorie ou sur un cours.
Un tuteur qui est aussi enseignant éditeur dans un cours garde l'espace enseignant.

`theme_urdfs_is_technopedagogue()` teste `moodle/course:create` au niveau système, capability
caractéristique du rôle. `theme_urdfs_is_teacher()` vérifie d'abord le cours courant, puis, hors
d'un cours, retombe sur « l'utilisateur enseigne-t-il au moins un cours ? ». Sans ce repli, un
enseignant voyait le menu étudiant dès qu'il quittait ses cours.

!!! note "L'ordre des tests compte"

    Il est volontairement du plus spécifique au plus général, et chaque fonction commence par exclure
    `is_siteadmin()`. Sans ces exclusions, un administrateur déclenchait aussi les branches
    technopédagogue et enseignant, et se retrouvait avec plusieurs tableaux de bord empilés.

## Les navigations

#### Technopédagogue

- **Pilotage** : Tableau de bord
- **Pédagogie** : Cours, Catégories
- **Utilisateurs** : Utilisateurs, Classes / Cohortes
- **Suivi** : Rapports
- **Organisation** : Calendrier, Messages
#### Administrateur

- **Pilotage** : Tableau de bord
- **Gestion** : Utilisateurs, Cours
- **Suivi** : Rapports, Calendrier
- **Système** : Réglages, Plugins, Apparence, Serveur, Sécurité
#### Enseignant

- Tableau de bord
- Mes cours : sous-menu *dynamique*, une entrée par cours enseigné
- Mes étudiants, Devoirs à corriger
- Calendrier, Messages
#### Responsable pédagogique

- **Pilotage** : Tableau de bord, Mes formations (une entrée par catégorie confiée)
- **Suivi pédagogique** : Tous les cours, rapports
- **Organisation** : Calendrier, Messages
#### Tuteur

- **Pilotage** : Tableau de bord, Mes cours
- **Accompagnement** : Étudiants, Devoirs à corriger, Carnet de notes, Rapports (une entrée par cours)
- **Organisation** : Calendrier, Messages
#### Étudiant

- Tableau de bord
- Mes cours
- Calendrier
- Mes notes
- Messages

!!! tip "Libellé cliquable, chevron séparé"

    Sur les entrées à sous-menu, le libellé est un lien qui **navigue** vers la page principale, et le
    chevron est un bouton distinct qui **déplie**. Avant cette séparation, cliquer sur « Cours » ne
    faisait qu'ouvrir le sous-menu, sans jamais mener à la liste des cours, un comportement contre-intuitif
    signalé pendant les tests.

## Les tableaux de bord

| Profil | Contenu |
|---|---|
| Technopédagogue | Bandeau de bienvenue, 4 indicateurs clés, histogramme des inscriptions sur 6 mois, et carte « actions rapides » côte à côte avec le graphique. |
| Enseignant | Bandeau à liseré vert, 4 statistiques, **« Travaux à corriger »** calculé via `count_submissions_need_grading()`, et échéances à venir. |
| Responsable pédagogique | Son périmètre : formations suivies, cours concernés, étudiants. |
| Étudiant | Bandeau personnalisé, cours en cours, progression, prochaines échéances. |
| Administrateur | Vue de pilotage technique, réservée à `is_siteadmin()`. |

Chaque méthode commence par un test d'exclusion. Le garde-fou `urdfs_is_mycourses_page()` évite par
ailleurs que le tableau de bord ne se duplique sur `/my/courses.php`, qui partage le même layout.

## La vitrine publique

L'accueil et les pages de présentation de l'offre s'adressent d'abord au visiteur non connecté : ce
sont des pages de communication, pas des outils de gestion.

| Page | Rendu par | Contenu |
|---|---|---|
| Accueil (`/`) | `urdfs_frontpage_hero()` | Bandeau avec appel à l'action et chiffres clés ; les trois espaces en cartes simples (titre, accroche, bouton) ; les trois dernières actualités ; bandeau de connexion |
| Espace (`/theme/urdfs/catalogue.php?id=…`) | `urdfs_catalogue_page()` | Les domaines en cartes pleine largeur qui se déplient sur place pour montrer leurs formations |
| Domaine, programme | `urdfs_catalogue_page()` | Liste des formations du domaine ; ou niveaux › semestres › UE › EC d'un programme |
| Actualités (`/theme/urdfs/actualites.php`, `?d=…`) | `urdfs_news_page()` | Liste paginée des annonces, ou un article avec « Autres actualités » |

Toutes ces pages partagent le même en-tête en bandeau marine (fil d'Ariane, type de page, titre,
description). Les liens de l'accueil mènent à `catalogue.php`, et non à `course/index.php` : la page
catégorie de Moodle reste celle des utilisateurs connectés. Tout est calculé depuis les catégories :
un programme ajouté par `seed_structure.php` apparaît sans toucher au thème.

### Peu de pages, des cartes qui se déplient

Pour limiter les redirections, la page d'un espace affiche ses domaines en accordéon : un clic sur la
carte ou sur son bouton rond la déplie, et la carte précédemment ouverte se referme. Chaque formation
y apparaît en ligne (durée, type, nombre de cours, présentation courte) avec un bouton
« En savoir plus » vers sa page. Un espace encore vide, comme les formations continues, se déplie
directement sur l'accueil pour annoncer son ouverture, sans mener à une page vide. Une ancre
`#domaine-<id>` ouvre le domaine voulu. Sans JavaScript, l'accordéon reste utilisable (une carte à la
fois dans les navigateurs récents, plusieurs sinon).

### Ce que l'on règle sans code

- **Les textes de présentation** d'un domaine ou d'un programme : champ *Description* de sa
  catégorie, dans *Cours → Gestion des cours et catégories → Modifier*. `seed_structure.php` y
  recopie ceux du site de l'université quand le champ est vide, et ne les écrase jamais ensuite.
- **Les actualités** : ce sont les *Annonces du site*, forum natif de la page d'accueil, créé par
  `theme/urdfs/cli/setup_actualites.php`. On publie et on modifie dans le forum (un compte autorisé
  voit un bouton **Publier une actualité**) ; la vitrine les présente sur sa propre page. La
  première image d'une annonce sert de vignette, et les dates d'affichage du forum sont respectées.

Les cours ne sont cliquables que pour un utilisateur connecté qui y a accès. Un visiteur voit la
structure et les intitulés, avec une invitation à se connecter. La visibilité suit celle de Moodle :
une catégorie ou un cours masqué n'apparaît pas.

## Langues : français et anglais

La plateforme est proposée en **français** et en **anglais**. Le sélecteur de langue apparaît dans
l'en-tête public et dans le menu utilisateur (réglages `langmenu = 1` et `langlist = fr,en`, posés par
`scripts/setup_reglages_site.php`). L'anglais est fourni avec Moodle : aucun paquet à télécharger.

Tous les textes du thème (menus, tableaux de bord, vitrine, actualités, *Mes classes*, fiche de
vacations, templates) passent par les fichiers de langue :

| Fichier | Rôle |
|---|---|
| `lang/fr/theme_urdfs.php` | Textes français (formes inclusives : enseignant(e), étudiant(e)…) |
| `lang/en/theme_urdfs.php` | Traduction anglaise, mêmes identifiants |

Dans le code PHP, un texte s'écrit `theme_urdfs_str('cle')` (raccourci de `get_string()`, défini dans
`lib.php`), avec une valeur à insérer si besoin : `theme_urdfs_str('membersince', $date)` pour
« Membre depuis {$a} ». Dans un template : `{{#str}}cle, theme_urdfs{{/str}}`.

!!! tip "Ajouter ou modifier un texte"

    - **Nouveau texte dans le code** : ajouter la clé dans les **deux** fichiers de langue, puis vider
      les caches. Une clé absente du fichier anglais s'affiche en français ; absente des deux, elle
      s'affiche entre crochets (`[[cle]]`).
    - **Changer un libellé sans toucher au code** : *Administration du site → Langue →
      Personnalisation de la langue*, composant `theme_urdfs`. La modification survit aux mises à jour.

Ce qui ne se traduit pas tout seul :

- **le contenu des cours** (titres, consignes, pages) reste dans la langue où il a été écrit. Pour un
  cours bilingue, activer le filtre *Contenu multilingue* et écrire les deux versions ;
- **le PDF de la fiche de vacations** reste en français : c'est la reproduction du document officiel ;
- **la page de connexion** est servie par Keycloak (thème `urdfs-moodle`, ses propres messages FR/EN).

## Page de connexion (design du Hub)

Les pages de connexion de Moodle reprennent la page de connexion du Hub (thème Keycloak
`urdfs-base` / `urdfs-moodle`) : en-tête avec logo, nom de la plateforme, bouton de langue
et mode clair/sombre ; carte de connexion à gauche ; présentation de la plateforme à droite ;
pied de page. Elles s'affichent même sans Keycloak (plateforme autonome).

| Fichier | Rôle |
|---|---|
| `config.php` | Mise en page `login` du thème (les autres mises en page restent celles de Boost) |
| `layout/login.php` | Contexte : feuilles de style, logo, bascule FR/EN, en-tête de carte des pages secondaires |
| `templates/login.mustache` | Structure de la page (classes identiques au thème Keycloak) |
| `templates/core/loginform.mustache` | Contenu de la carte de connexion (champs, œil du mot de passe, fournisseurs d'identité) |
| `login/variables.css`, `keycloak-base.css`, `login.css`, `plateforme.css` | Styles **copiés tels quels** du thème Keycloak (`reference/keycloak-login/`) |
| `login/moodle.css` | Ajustements propres à Moodle (conflits avec Boost, mode sombre, formulaires) |

Ces feuilles ne sont chargées **que** par les pages de mise en page `login` : connexion,
mot de passe oublié, nouveau mot de passe, inscription. Le reste de Moodle n'est pas touché.

- **Mot de passe oublié** et les autres pages secondaires reçoivent un en-tête de carte (icône
  et titre de la page) et des formulaires au style du Hub.
- **Mode sombre** : même bouton et même cookie (`urdfs_theme`) que la vitrine et le Hub.
- **Langue** : le bouton FR/EN recharge la page avec `?lang=` ; il n'apparaît que si le
  sélecteur de langue est activé (`langmenu`).
- **Contacter le support** mène au formulaire de contact de Moodle (`/user/contactsitesupport.php`).
- **Keycloak réactivé** (`setup_sso.php --apply`) : le bouton « Se connecter avec URDFS »
  apparaît sous le formulaire, au style des boutons « Se connecter avec Google » du Hub.

!!! tip "Faire évoluer le design"

    Si la connexion du Hub change, recopier ses feuilles depuis
    `infrastructure/keycloak/themes/urdfs-base/login/resources/css/` du Hub vers `login/`, puis
    vérifier `login/moodle.css`. Les textes sont dans les fichiers de langue (clés `login_*`).

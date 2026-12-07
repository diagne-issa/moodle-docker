# Journal des décisions

Les choix structurants du projet, et ce qui les a motivés. Utile pour reprendre le projet dans six
mois, ou pour le défendre devant un jury.

## Moodle intégré au Hub URDFS

**Contexte.** Le projet vivait seul dans `lms-plateform/moodle-docker`, servi sur
`http://localhost:8090`, avec ses propres comptes.

**Problème.** L'université construit un Hub qui regroupe toutes ses plateformes autour d'une même
identité (Keycloak) et d'un même point d'entrée (Traefik). Un Moodle isolé obligeait chaque
utilisateur à gérer un compte de plus, et restait à l'écart des conventions communes.

**Décision.** Ranger le projet dans le Hub sous `integrations`, emplacement prévu par le
monorepo pour les logiciels externes : le Hub ne contient que la configuration et les adaptations
URDFS, jamais le code de Moodle. Moodle rejoint le réseau `urdfs-dev-network` et est servi par le
Traefik du Hub sur `moodle.urdfs.dev` ; le port `8090` disparaît. Le nom du projet Compose est figé
(`moodle-docker`) pour que volumes et conteneurs survivent au déplacement.

**Contrepartie.** Moodle dépend désormais de l'infrastructure du Hub pour être joignable : Traefik
et Keycloak doivent tourner.

## Connexion unique par Keycloak

**Problème.** Des comptes propres à Moodle, avec leurs mots de passe, en double de ceux du Hub.

**Décision.** Brancher Moodle sur Keycloak par son service OAuth 2 natif (`auth_oauth2`), sans
plugin tiers. Un petit plugin maison, `auth_urdfs`, ajoute les deux gestes manquants : la page de
connexion Moodle renvoie directement vers celle du Hub, et la déconnexion ferme aussi la session
Keycloak. Les comptes existants sont reliés par l'adresse e-mail ; ceux qui n'existaient que dans
Moodle sont recréés dans Keycloak avec un mot de passe provisoire. Le formulaire Moodle reste
accessible en secours (`?manuel=1`).

**Contrepartie.** Keycloak ne sait pas relire les mots de passe de Moodle : chacun choisit un
nouveau mot de passe à sa première connexion. Moodle ne conservant pas le jeton d'identité, son
client Keycloak valide automatiquement la confirmation de déconnexion ; les autres clients gardent
leur confirmation. La page de connexion du Hub se présente « URDFS LMS » quand on vient de Moodle.

## HTTPS dès le développement, avec mkcert

**Problème.** Moodle refuse tout fournisseur OAuth 2 en HTTP (`issuer::validate_baseurl`), sans
réglage pour l'éviter. Avec Keycloak en `http://auth.urdfs.dev`, la connexion unique ne pouvait
pas être activée en local.

**Décision.** Servir tout le Hub en HTTPS en développement, avec un certificat créé sur chaque poste
par mkcert. Moodle fait confiance à l'autorité locale par `docker/urdfs-ca.ini`. Le script SSO
résout l'adresse de Keycloak et n'exclut que cette IP des protections contre les adresses privées,
sans dépendre du sous-réseau Docker choisi sur le poste.

**Contrepartie.** Une étape de plus à l'installation d'un poste : installer mkcert, créer le
certificat, construire le bundle des conteneurs. Un autre serveur local qui occupe le port 80
(Laravel Herd par exemple) empêche la redirection HTTP vers HTTPS.

## Une vitrine publique plutôt que les pages de Moodle

**Problème.** Un visiteur non connecté voyait les pages catégories de Moodle, outils de gestion
pensés pour les utilisateurs connectés.

**Décision.** Le thème rend son propre accueil public et des pages de présentation de l'offre
(`catalogue.php`) et des actualités (`actualites.php`), calculées depuis les catégories et le forum
« Annonces du site ». Les domaines et programmes reprennent les intitulés et présentations du site
de l'université. Les cartes se déplient sur place pour limiter les redirections.

**Contrepartie.** Ces pages vivent dans le thème : toute évolution de l'offre passe par
`seed_structure.php` ou par les descriptions des catégories, jamais par du code de page.

## Espace, cluster, programme : l'arborescence calquée sur l'offre

**Contexte.** L'arborescence `Année scolaire → Cycle → Niveau → Formation → UE → Cours`, décrite
plus bas, était construite par `setup_offre_formation.php` et `setup_pilote_dataia.php`.

**Problème.** Elle ne correspondait pas à la façon dont l'établissement présente et pilote son offre :
par type de formation (initiale, continue, certifiante), puis par cluster et par programme. Un même
programme était éclaté en autant de nœuds que de niveaux, sous des cycles différents, et le semestre,
unité réelle de la maquette, n'existait pas. L'année à la racine obligeait enfin à reconstruire
toute l'ossature chaque rentrée.

**Décision.** Passer à `Espace → Cluster → Programme → Niveau → Semestre → UE → EC`, l'EC étant le
cours. Trois espaces à la racine, identifiés par `FORMATION-INITIALE`, `FORMATION-CONTINUE` et
`CERTIFICATS`. L'année sort de l'arborescence : elle n'est plus portée que par le millésime des noms
abrégés et des cohortes. La structure est créée par `theme/urdfs/cli/seed_structure.php`, en
simulation par défaut. Les deux anciens scripts sont neutralisés : ils refusent de s'exécuter et
renvoient vers le nouveau, pour qu'aucune ancienne commande ne recrée la branche `2026-2027`.

**Contrepartie.** Six étages à parcourir avant de créer un cours. Archiver une promotion ne se fait
plus en masquant une catégorie : on masque ses cours. Les catégories autres que les espaces sont
retrouvées par leur nom sous leur parent, si bien qu'un renommage manuel les fait recréer au passage
suivant du script.

**Complément (octobre 2026).** Les clusters prennent le nom des domaines du site de l'université,
sans le préfixe « Cluster », et l'offre complète du site est reprise : 12 programmes en formation
initiale et 2 certificats (ECT2M, bioproduction). Une seule source de vérité pour l'intitulé d'une formation, le site, et
une vitrine LMS qui présente la même chose que lui.

## L'année scolaire à la racine, l'UE au contact du cours <span class="badge neutral">remplacée</span>

*Remplacée par la décision précédente. Conservée pour l'historique.*

**Contexte.** Le catalogue était rangé par domaine disciplinaire : *Numérique*, *Santé*,
*Agriculture*, *Industrie*, *Services*. L'année n'apparaissait que dans les noms abrégés et les
identifiants de cohortes, et rien ne représentait les unités d'enseignement.

**Problème.** Rien ne matérialisait une promotion. Archiver une année revenait à retrouver ses cours
un par un dans plusieurs catégories, et ouvrir l'année suivante à les recréer à l'unité. Le domaine,
lui, ne servait qu'au classement : personne ne l'utilisait pour travailler. Et la maquette
pédagogique, qui structure réellement l'enseignement, n'apparaissait nulle part.

**Décision.** Passer à `Année scolaire → Cycle → Niveau → Formation → UE → Cours`. Le domaine
disparaît. Chaque étage rend une opération triviale : masquer une année archive une promotion, le
nœud de formation correspond exactement à une classe donc à une cohorte, et l'UE reproduit la
maquette là où les enseignants la cherchent.

**Contrepartie.** Cinq étages à parcourir avant de créer un cours, et une formation qui apparaît une
fois par niveau. Le nom abrégé conserve son millésime : Moodle impose l'unicité sur toute la
plateforme, que l'année figure ou non dans l'arborescence.

## Thème enfant plutôt que retouches sur `theme_moove`

**Contexte.** Les premières personnalisations modifiaient directement un thème tiers installé depuis
un dépôt externe.

**Problème.** Chaque mise à jour de ce thème aurait tout effacé. Les modifications étaient dispersées
entre plusieurs fichiers appartenant à quelqu'un d'autre, impossibles à isoler ou à réappliquer.

**Décision.** Créer `theme_urdfs`, thème enfant de Boost. Le code URDFS est isolé, survit aux mises à
jour et se versionne proprement. C'est l'approche des universités qui déploient Moodle à grande
échelle.

## Tout dans le code, rien dans la base

**Problème.** Les réglages faits via *Administration → Apparence* vivent en base de données. Ils ne
sont ni versionnés, ni reproductibles, et disparaissent à la moindre réinstallation.

**Décision.** Aucune personnalisation via l'interface d'administration. Palette, typographie,
navigation, templates : tout est dans `theme/urdfs/`. Une réinstallation complète restitue l'identité
visuelle sans aucune manipulation.

## Version de Moodle figée sur le tag `v5.1.6`

**Problème.** Le `Dockerfile` suivait une branche mobile. Une reconstruction de l'image a fait passer
le site de 5.1.5 à 5.1.6 sans intervention, en cassant au passage un chemin SCSS codé en dur.

**Décision.** Épingler le tag. La même commande produit désormais toujours exactement la même
version. Les montées de version deviennent des décisions explicites, pas des accidents.

## Cible de production : Moodle 5.3 LTS, attendue en octobre 2026

**Contexte.** Le développement a démarré sur Moodle 5.1, version courante au moment du lancement du
projet.

**Problème.** 5.1 est une version de transition. Ses correctifs fonctionnels s'arrêtent le
5 octobre 2026 et ses correctifs de sécurité en avril 2027. Ce n'est pas une base sur laquelle
installer une université pour plusieurs années. Redescendre vers l'actuelle LTS 4.5 n'est pas une
option : Moodle ne migre sa base que vers le haut, et 4.5 ne reçoit déjà plus que des correctifs de
sécurité.

**Décision.** Poursuivre le développement sur 5.1, puis **mettre en production sur 5.3 LTS** dès sa
sortie, prévue en octobre 2026. Une LTS offre environ deux ans de support et c'est la version que
visent les auteurs de plugins tiers.

**Conséquence.** La montée se résume à changer `MOODLE_BRANCH` dans `.env`, reconstruire l'image et
lancer `upgrade.php`. Le thème, les rôles et les scripts suivent sans réécriture, précisément parce
que tout vit dans un thème enfant et des scripts idempotents. La montée sera testée sur une copie
avant toute application en production.

## Plugins installés par le `Dockerfile`, pas par l'interface web

**Problème.** Un plugin installé depuis l'interface d'administration vit dans l'image du conteneur.
Il disparaît à la première reconstruction, et rien n'indique à un collègue quelle version installer.

**Décision.** Chaque plugin est cloné dans le `Dockerfile`, sur une branche figée. L'installation
devient reproductible à l'identique pour toute l'équipe et survit aux reconstructions. Après ajout,
`upgrade.php` crée les tables du plugin.

**À savoir.** Le champ `$plugin->requires` d'un plugin déclare une version **minimale** de Moodle.
Une branche prévue pour 5.0 s'installe donc sans problème sur 5.1, alors qu'une branche 5.2 serait
refusée. C'est pourquoi Custom certificate est installé depuis `MOODLE_500_STABLE`, faute de branche
5.1 publiée.

## Déléguer aux fonctions SCSS du parent

**Problème.** Le thème appelait `file_get_contents('theme/boost/scss/pre.scss')`. Ce chemin a changé
à la montée de version, et la compilation a échoué avec un avertissement PHP en pleine page.

**Décision.** Appeler `theme_boost_get_pre_scss()` et `theme_boost_get_main_scss_content()`. C'est
Moodle qui résout les chemins : le thème ne peut plus casser sur une réorganisation de fichiers.

## Permissions réelles plutôt que masquage d'interface

**Problème.** Cacher une entrée de menu en CSS ne protège rien : l'URL reste accessible en la tapant
directement.

**Décision.** Chaque restriction du technopédagogue est un *Prevent* sur la capability correspondante,
et la matrice `role_allow_assign` l'empêche de s'attribuer un rôle supérieur. Le masquage d'interface
ne sert qu'au confort visuel, jamais à la sécurité.

## Cohortes plutôt qu'inscriptions manuelles

**Problème.** Avec des inscriptions manuelles, chaque nouvel étudiant demande autant d'opérations
qu'il y a de cours, et rien n'empêche les mélanges entre promotions.

**Décision.** La cohorte est l'unité « classe ». Une seule action inscrit un étudiant à tous les cours
de sa formation, et aucune fuite entre années n'est possible.

## Thèmes montés aussi dans le conteneur cron

**Problème.** Le site tombait par intermittence avec `Class "theme_moove\util\settings" not found`,
plusieurs minutes après un déploiement apparemment réussi.

**Cause.** Le cron reconstruit la table des composants de Moodle. Sans accès aux thèmes, il générait
une table incomplète qui écrasait la bonne.

**Décision.** Les deux conteneurs partagent exactement les mêmes montages.

## `config.php` sur le disque, monté dans les conteneurs

**Problème.** Le fichier vivait dans le système de fichiers éphémère du conteneur et disparaissait à
chaque `docker compose --env-file ../../.env --env-file .env down`, obligeant à relancer l'installation complète.

**Décision.** Créer le fichier sur le disque et le monter dans `moodle` et `moodle-cron`.

## Ne jamais définir `$THEME->layouts`

**Problème.** Une tentative de surcharger un seul layout a rendu des pages entières inaccessibles.

**Cause.** Déclarer `$THEME->layouts` *remplace* l'intégralité des layouts hérités au lieu de les
compléter.

**Décision.** Tableau laissé vide, avec un commentaire d'avertissement dans le fichier. Les
ajustements de mise en page passent par le CSS et les templates.

## Correctifs globaux, jamais page par page

**Problème.** Les mêmes défauts revenaient sur des dizaines de pages Moodle : boutons collés aux
tableaux, encadrés blancs vides, tableaux qui débordent de la page.

**Décision.** Les paliers 28 à 33 de `_custom.scss` regroupent des règles transverses portées sur
`#region-main`, qui règlent chaque famille de défaut d'un seul geste. Le *scoping* est obligatoire :
une règle non scopée avait un jour repeint la sidebar entière en bleu.

## Vérifier avant d'affirmer

**Contexte.** Pour raccourcir la liste du journal en direct, un paramètre `?perpage=10` a été ajouté
à l'URL. Sans effet : le paramètre n'existe pas dans `report_loglive`, la valeur de 100 lignes étant
codée en dur dans le renderable.

**Décision.** Lire la source du composant concerné avant de supposer qu'un paramètre existe. Le
correctif retenu, borner la hauteur du cadre avec défilement interne, ne dépend d'aucune supposition
sur le cœur de Moodle.

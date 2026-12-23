# Reste à faire

Ce qui est acquis, ce qui doit être fait avant la démonstration, et les chantiers qui attendent la
version suivante.

## Avant la démonstration

- [ ] Relancer `setup_roles.php` pour les dernières capabilities, puis purger les caches
- [ ] Parcourir la plateforme avec un compte de chaque rôle, dans une fenêtre privée
- [ ] Vérifier qu'un étudiant ne peut atteindre aucune page d'administration par URL directe
- [ ] Préparer le parcours de démonstration de bout en bout

### Parcours de démonstration suggéré

1. **La vitrine publique**

    Sans être connecté : l'accueil aux couleurs de l'URDFS, les trois espaces de formation, les
    domaines qui se déplient, la page d'un programme avec ses niveaux, semestres et UE.

2. **La connexion unique**

    « Connexion » mène à la page du Hub, présentée « URDFS LMS » : un seul compte pour toutes les
    plateformes de l'université.

3. **L'espace technopédagogue**

    Tableau de bord de pilotage, indicateurs, histogramme des inscriptions. Ouvrir la liste des cohortes
    pour montrer la structure par classe.

4. **L'espace enseignant**

    Fenêtre privée. Tableau de bord avec « Travaux à corriger », puis ouvrir un devoir et corriger une
    copie.

5. **L'espace étudiant**

    Autre fenêtre privée. Montrer que la note vient d'apparaître dans « Mes notes ».

6. **La sécurité**

    Depuis le compte étudiant, taper une URL d'administration : « Accès refusé ». C'est l'argument le plus
    convaincant du projet.

!!! tip "Préparer trois fenêtres à l'avance"

    Une fenêtre normale connectée en technopédagogue, deux fenêtres privées pour l'enseignant et
    l'étudiant. Basculer entre elles est bien plus fluide que de se déconnecter à chaque fois devant le
    public.

## Déjà en place

- [x] Thème enfant `theme_urdfs` actif, charte appliquée sur toutes les pages
- [x] Accueil public et pages de présentation de l'offre et des actualités
- [x] Offre de formation du site reprise : 6 domaines, 12 programmes, 2 certificats
- [x] Une navigation et un tableau de bord par profil, dont tuteur et responsable pédagogique
- [x] Connexion unique par le Hub URDFS (Keycloak), comptes Moodle repris
- [x] Plateforme intégrée au Hub (`integrations`), servie en HTTPS par Traefik
- [x] Rôle Technopédagogue créé et verrouillé contre l'escalade de privilèges
- [x] Rôle Enseignant durci
- [x] Cohorte pilote de 18 étudiants, synchronisée sur 4 cours
- [x] Cycle remise → correction → note vérifié de bout en bout
- [x] Visioconférence BigBlueButton fonctionnelle, enregistrement compris
- [x] Version de Moodle figée, configuration persistante
- [x] Correctifs d'affichage transverses sur les tableaux, formulaires et gestionnaire de fichiers
- [x] Emploi du temps : salles, cours en ligne ou hybrides, diffusion aux classes, grille étudiante
- [x] Emploi du temps relié à Google Agenda (testé en mode test, à mettre en service)
- [x] Documents : certificat d'inscription, attestation de service fait, cahier de texte
- [x] Réclamations de notes (périodes ouvertes par le responsable) et réclamations générales
- [x] Podcasts : épisodes audio par cours, formation ou plateforme, écoute en ligne ou hors connexion
- [x] Ma séance : cahier de texte (documents joints compris), appel, fiche de vacations signée
- [x] Examens : sessions, convocations, saisie et verrouillage des notes, jury, diplômes avec QR code
- [x] Notes : contrôle continu 40 % et examen 60 %, totaux sur 20
- [x] Examens en ligne : modèle Safe Exam Browser « Examen URDFS »
- [x] Données personnelles : politiques à accepter, registre des traitements, durées de conservation
- [x] Supervision, cron, messagerie SMTP et e-mails aux couleurs de l'URDFS
- [x] Signature du DIC sur le certificat d'inscription et l'attestation de service fait (à activer)
- [x] Audit d'accessibilité et contrôle des vidéos sans sous-titres ([Accessibilité](../technique/accessibilite.md))
- [x] Guides par profil et plan de formation des équipes
- [x] Cette documentation

## Après la version 1

### Montée vers Moodle 5.3 LTS
Version cible pour la mise en production, attendue en octobre 2026. Environ deux ans de support, et
c'est la version que visent les auteurs de plugins. La montée consiste à changer `MOODLE_BRANCH`,
reconstruire l'image et lancer `upgrade.php`, après un test sur une copie.

<span class="badge no">Avant la mise en production</span>
### Serveur BigBlueButton dédié
Le serveur public de démonstration ne convient pas à un usage réel : aucune garantie de
disponibilité, aucune confidentialité, durée de session limitée.

<span class="badge no">Bloquant pour la production</span>
### Serveur SMTP
Fait : relais Google Workspace (`smtp-relay.gmail.com`), testé. En production, vider
`MOODLE_DIVERT_EMAILS` et `MOODLE_DIVERT_EXCEPT` (redirection des e-mails de développement) et retirer
le réglage `urdfsmaillogo` : voir `DEPLOIEMENT.md`.

<span class="badge wip">Au déploiement</span>
### Nom de domaine de production
Le développement est déjà en HTTPS (`https://moodle.urdfs.dev`, certificat mkcert). Reste à
définir l'adresse de production, servie par le Traefik de production du Hub avec un certificat
Let's Encrypt. La configuration de production du Hub provisionne maintenant le client Keycloak
`urdfs-moodle` ; il reste à valider son déploiement avec l'adresse Moodle retenue.

<span class="badge no">Bloquant pour la production</span>
### Sauvegardes hors machine
Les scripts de sauvegarde exportent la base partagée et `moodledata`. Il reste à planifier leur
exécution sur le serveur de production et à stocker les archives hors de la machine hôte.

<span class="badge no">Bloquant pour la production</span>

### Google Agenda en production
Copier la clé du compte de service sur le serveur (`DEPLOIEMENT.md`, section 8), essai sur une
classe pilote en mode test, puis décocher le mode test. Reste aussi l'adresse de ressource de la
salle SC003, et le renommage de SCOO1/SCOO2 en SC001/SC002 dans la console Google.

<span class="badge wip">Au déploiement</span>
### Signature du DIC
En place : nom, image de la signature et du cachet dans les réglages du plugin URDFS, imprimés sur le
certificat d'inscription et l'attestation de service fait quand **Signer les documents** est coché.
Reste à recevoir la signature du DIC et son accord écrit.

<span class="badge wip">Au déploiement</span>

### Coefficients de la Licence Data & IA et du Master MRIS
Les maquettes de ces deux formations n'ont pas de coefficients : le relevé affiche les EC sans
coefficient. Reste à obtenir le tableau officiel et à le reporter dans
`theme/urdfs/presets/maquettes/2026-2027.json`.

<span class="badge no">Données à fournir</span>

### Anti-plagiat
Rien n'est installé. Moodle s'appuie sur un service externe payant (Compilatio, très utilisé dans
les universités francophones, ou Turnitin), avec son plugin et un abonnement de l'université.

<span class="badge neutral">Décision à prendre</span>

### Application mobile Moodle
La plateforme est prête pour l'application officielle « Moodle » (`scripts/setup_mobile.php`) :
service mobile activé, connexion par le navigateur du téléphone, couleurs URDFS
(`theme/urdfs/mobile/app.css`). Reste à faire, une fois la plateforme en ligne :

- essayer l'application sur Android et iOS avec l'adresse publique (HTTPS) ;
- inscrire le site sur apps.moodle.com pour les notifications sur téléphone (compte gratuit,
  limites de l'offre gratuite à vérifier) ;
- activer, si on le souhaite, la bannière « Ouvrir dans l'application » (`enablesmartappbanners`).

Les pages propres à l'URDFS (Ma séance, Mes examens, Mes documents…) s'ouvrent dans le navigateur
intégré à l'application.

<span class="badge wip">Configuré, à tester en recette</span>

### Compétences et portfolio
Les référentiels de compétences sont activés dans Moodle mais vides. Pour les BUT, importer le
référentiel national (compétences et apprentissages critiques) par **Administration › Compétences ›
Importer un référentiel** (CSV), puis relier les compétences aux cours.

<span class="badge neutral">Si les BUT l'exigent</span>

## Ordre de priorité suggéré

1. **Sauvegardes**

    Avant tout le reste. Une plateforme sans sauvegarde n'est pas en production, quelle que soit la
    qualité du reste.

2. **Nom de domaine de production**

    Condition d'accès depuis l'extérieur, et prérequis de plusieurs autres chantiers.

3. **Serveur SMTP**

    Sans courriel, aucun étudiant ne peut réinitialiser son mot de passe seul, et la charge retombe
    entièrement sur le technopédagogue.

4. **Serveur BigBlueButton**

    Dès que les cours en visioconférence deviennent réguliers.

5. **Montée vers Moodle 5.3 LTS**

    Après un test complet sur une copie.

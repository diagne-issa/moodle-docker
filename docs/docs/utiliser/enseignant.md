# Guide de l'enseignant

L'enseignant travaille dans ses cours. Sa navigation est construite dynamiquement à partir des cours
où il enseigne réellement.

## Son tableau de bord

- Bandeau de bienvenue à liseré vert, et quatre statistiques de synthèse
- **Travaux à corriger** : nombre de remises en attente, détaillé par devoir
- Prochaines échéances de ses cours

!!! note "« Travaux à corriger » est calculé en direct"

    Le chiffre vient de `count_submissions_need_grading()`, la même méthode que Moodle utilise en
    interne. Il est donc toujours exact, y compris après une remise tardive.

### Sa navigation

- Tableau de bord
- **Mes cours** : sous-menu dynamique, une entrée par cours enseigné
- Mes étudiants, Devoirs à corriger
- Calendrier, Messages

Moodle n'offre pas de page globale « tous mes devoirs » ou « tous mes étudiants » : ces vues sont
reconstituées par cours dans le menu.

## Ajouter du contenu à un cours

1. **Activer le mode édition**

    Interrupteur en haut à droite de la page du cours.

2. **Ajouter une activité ou une ressource**

    Dans la section voulue. Les plus utilisés : *Fichier*, *Page*, *Devoir*, *Test*, *Forum*,
    *BigBlueButton*.

3. **Régler les paramètres**

    Pour un devoir : date de remise, type de remise (fichier ou texte en ligne), notation sur 20, et
    éventuellement les conditions d'achèvement.

4. **Enregistrer et revenir au cours**

    L'activité apparaît dans la section, et l'échéance remonte automatiquement dans le calendrier des
    étudiants.

!!! tip "Déposer un fichier"

    Le glisser-déposer fonctionne directement sur la page du cours en mode édition : le fichier devient
    une ressource sans passer par le formulaire. Le gestionnaire de fichiers a été retravaillé pour que
    la zone de dépôt ne chevauche plus le contenu qui la suit.

## Corriger un devoir

1. **Ouvrir le devoir**

    Puis **Voir tous les travaux remis**.

2. **Repérer les remises**

    La colonne *Statut* affiche « Remis pour évaluation » en vert pour les travaux en attente.

3. **Noter**

    Bouton **Note** sur la ligne de l'étudiant. Saisir la note et le feedback.

4. **Enchaîner**

    **Enregistrer et afficher le suivant** pour passer à la copie suivante sans revenir à la liste.

L'interface de correction a été retravaillée : panneaux latéraux décalés pour ne pas passer sous la
barre de navigation, en-tête façon fil d'Ariane, formulaire forcé sur deux colonnes, et tableau de
remises défilant dans son cadre avec en-tête figée.

!!! note "Notification à l'étudiant"

    Dans cet environnement de démonstration, les courriels sont désactivés (`noemailever`). L'étudiant
    voit sa note en se connectant, mais ne reçoit pas de message. En production, avec un serveur SMTP
    configuré, la notification part automatiquement.

## Lancer une visioconférence

1. **Ajouter l'activité**

    Mode édition → *Ajouter une activité* → **BigBlueButton**.

2. **Régler la séance**

    Nom, description, date et heure. Activer l'enregistrement si la séance doit être consultable après
    coup.

3. **Rejoindre**

    Le jour venu, ouvrir l'activité et cliquer sur **Rejoindre la session**. L'enseignant entre en
    modérateur, les étudiants en participants.

4. **Retrouver l'enregistrement**

    Il apparaît sous l'activité quelques minutes après la fin de la séance, une fois le cron passé.

## Suivre ses étudiants

- **Participants** : la liste de sa classe, avec les rôles et le dernier accès
- **Notes** : carnet de notes du cours, exportable
- **Rapports → Achèvement d'activité** : qui a terminé quoi
- **Rapports → Participation** : qui n'a rien consulté depuis N jours

## Prendre les présences

Le plugin **Présence** s'ajoute comme n'importe quelle activité, par *Ajouter une activité ou
ressource → Présence*. Une seule activité suffit pour tout le cours.

1. **Créer les séances**

    Dans l'activité, onglet <i>Sessions</i>, puis <i>Ajouter une session</i>. Une séance récurrente
    peut être générée pour tout le semestre en une fois.

2. **Saisir les présences**

    Cliquer sur la date de la séance. Chaque étudiant se coche en P, R, E ou A, pour présent, retard,
    excusé ou absent, avec une remarque facultative.

3. **Exporter**

    Onglet <i>Rapport</i>, puis export en tableur pour la scolarité.

## Délivrer une attestation

L'activité **Certificat personnalisé** génère un PDF nominatif. Elle s'ajoute comme les autres,
puis se compose par le bouton **Modifier le certificat** : nom de l'étudiant, intitulé du cours,
date, logo de l'université.

!!! warning "Toujours poser une condition de délivrance"

    Par défaut, l'attestation est téléchargeable dès le premier jour, par n'importe quel étudiant
    inscrit, même s'il n'a rien fait. Cela vide le document de sa valeur.

    Dans les réglages de l'activité, section <i>Restreindre l'accès</i>, exigez une condition réelle :
    l'<b>achèvement du cours</b>, une <b>note minimale</b>, ou une <b>date</b> de fin de session. Le
    bouton de téléchargement n'apparaîtra alors qu'aux étudiants qui remplissent la condition.

## Publier un podcast

Menu **Organisation → Podcasts**, puis **Nouvel épisode** : un titre, un thème (cours, révisions,
orientation…), le cours visé et le fichier audio (MP3 conseillé, 100 Mo au plus).

- **Prévenir les étudiants** : les inscrits du cours reçoivent une notification à la publication.
- **Brouillon** : décochez *Publier maintenant* pour préparer l'épisode sans qu'il soit visible.
- Sous chaque épisode, le nombre d'étudiants qui l'ont écouté.

!!! tip "Un fichier léger"

    Pour de la voix, un MP3 mono à 64 kbit/s suffit : environ 0,5 Mo par minute. Un épisode de
    20 minutes pèse alors 10 Mo, ce qui reste raisonnable sur un forfait mobile.

## Les limites du rôle

!!! note "Ce que l'enseignant ne peut pas faire"

    Créer un cours, supprimer un cours, gérer les catégories. Ces opérations passent par le
    technopédagogue, qui a la vision d'ensemble du catalogue et évite les doublons ou les cours rangés
    dans la mauvaise formation.

    Attribuer des rôles, inscrire ou désinscrire des étudiants à la main, modifier les méthodes
    d'inscription ou réinitialiser le cours. Pour se faire aider d'un accompagnateur qui corrige sans
    modifier le cours, l'enseignant demande au technopédagogue de lui attribuer le rôle **Tuteur**.
    Voir [Rôles & permissions](../technique/roles.md).


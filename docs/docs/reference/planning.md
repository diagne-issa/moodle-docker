# Planning du projet

Ce qui est livré, ce qui vient ensuite, et dans quel ordre. Chaque phase indique ce qu'elle apporte,
ce qu'elle exige comme prérequis, et ce qu'elle coûte.

## Vue d'ensemble

| Phase | Objet | État |
|---|---|---|
| **V0** | Plateforme démontrable, identité URDFS, rôles, documentation | <span class="badge wip">En cours</span> |
| **V1** | Mise en production : sécurité, disponibilité, comptes | <span class="badge neutral">À venir</span> |
| **V2** | Enrichissement pédagogique | <span class="badge neutral">À venir</span> |
| **V3** | Conformité et industrialisation | <span class="badge neutral">À venir</span> |
| **Options** | Décisions budgétaires à porter en direction | <span class="badge no">Arbitrage</span> |

!!! note "Principe de séquencement"

    Une phase ne commence pas tant que la précédente n'est pas stable. L'erreur classique consiste à
    enrichir la pédagogie avant d'avoir sécurisé la production : on accumule alors des fonctionnalités
    sur une base qui n'est pas fiable.

## V0 - Plateforme démontrable <span class="badge wip">En cours</span>

L'objectif est de prouver la faisabilité et de rendre la plateforme méconnaissable d'un Moodle
standard, avec un modèle de permissions réel.

### Acquis

- [x] Thème enfant `theme_urdfs` appliqué à l'ensemble des pages
- [x] Six profils avec navigation et tableau de bord dédiés (dont tuteur et responsable pédagogique)
- [x] Rôle Technopédagogue verrouillé contre l'escalade de privilèges
- [x] Cohorte pilote synchronisée, cycle remise, correction, note vérifié
- [x] Visioconférence fonctionnelle sur serveur de démonstration
- [x] Plugins Présence et Attestations installés par le `Dockerfile`
- [x] Documentation complète et multiplateforme
- [x] Scripts de sauvegarde et de restauration, restauration testée avec succès
- [x] Code partagé sur dépôt privé, sans aucun secret versionné
- [x] Rôles et capabilities appliqués par script
- [x] Offre de formation du site en place : 6 domaines, 12 programmes, 2 certificats
- [x] Accueil public, pages de présentation de l'offre et actualités
- [x] Intégration au Hub URDFS (`integrations`), HTTPS local avec mkcert
- [x] Connexion unique par Keycloak, comptes Moodle repris dans le Hub

### Reste à faire pour clore la V0

- [x] Sauvegarde automatique programmée dans `crontab` (chaque nuit à 2 h)
- [ ] Déposer le favicon URDFS dans `theme/urdfs/pix/` et dans la documentation
- [x] Thème `moove` retiré (montage et dossier)
- [ ] Vérifier la mise en forme des pages Présence et Attestations
- [ ] Parcourir la plateforme avec un compte de chaque rôle, en fenêtre privée
- [ ] Vérifier qu'un étudiant n'atteint aucune page d'administration par URL directe
- [ ] Préparer le parcours de démonstration de bout en bout
- [ ] Fusionner la branche `feat/urdfs-v0` dans `main`

!!! note "Reporté volontairement"

    Le <b>mode sombre</b> a été écarté de la V0. Le code existe dans le thème mais reste désactivé : il
    sera repris quand l'identité claire sera définitivement stabilisée.

## V1 - Mise en production <span class="badge neutral">À venir</span>

Rien de ce qui suit n'est optionnel. Tant que ces points ne sont pas traités, la plateforme reste
une maquette convaincante, pas un service dont dépendent des étudiants.

#### 1. Sauvegardes hors machine
Les scripts existent et la restauration est testée. Il reste à les exécuter sur le serveur de
production et à **déposer les archives ailleurs que sur la machine hôte**. Une sauvegarde stockée
sur le serveur qu'elle protège ne protège de rien.

<span class="badge no">Bloquant</span>
#### 2. Nom de domaine de production
Le reverse proxy (Traefik du Hub) et le HTTPS sont en place en développement. Reste l'adresse de
production, avec un certificat Let's Encrypt renouvelé automatiquement. Prérequis de l'application
mobile et de tout accès extérieur.

<span class="badge no">Bloquant</span>
#### 3. Serveur SMTP
Rend à Moodle ses notifications : remises, corrections, messages, et réinitialisation autonome des
mots de passe. Sans lui, cette charge retombe entièrement sur le technopédagogue.

<span class="badge no">Bloquant</span>
#### 4. Moodle 5.3 LTS
Version cible de la production, attendue en octobre 2026. Environ deux ans de support, et la
version que visent les auteurs de plugins. La montée se teste d'abord sur une copie.

<span class="badge no">Bloquant</span>
#### 5. Serveur BigBlueButton dédié
Le serveur public actuel n'offre ni disponibilité garantie, ni confidentialité, et limite la durée
des sessions. À héberger soi-même ou chez un prestataire spécialisé.

<span class="badge wip">Dès que la visio devient régulière</span>
#### 6. Rattachement à l'annuaire
Fait en développement : la connexion passe par Keycloak, l'identité commune du Hub URDFS. Les
comptes suivent le cycle de vie géré dans Keycloak : un compte désactivé perd son accès à Moodle.
Reste à le reporter en production.

<span class="badge ok">En place en développement</span>

## V2 - Enrichissement pédagogique <span class="badge neutral">À venir</span>

Une fois la plateforme fiable, on l'enrichit. Tout ce qui suit est **gratuit**.

1. **Déploiement des présences**

    Le plugin est installé. Il reste à définir la pratique : qui saisit, à quelle fréquence, quels
    statuts, quels exports pour la scolarité.

2. **Attestations de suivi**

    Concevoir le modèle d'attestation aux couleurs de l'URDFS, et définir les conditions de délivrance.

3. **Contenus interactifs H5P**

    Déjà présent dans le cœur de Moodle. Relève de la formation des enseignants, pas de l'installation.

4. **Rapports de pilotage**

    Le générateur de rapports intégré depuis Moodle 4.0 couvre l'essentiel. À configurer selon les
    indicateurs attendus par la direction.

5. **Modèles de cours**

    Un cours type par niveau, dupliqué à chaque rentrée, pour garantir une structure homogène.

## V3 - Conformité et industrialisation <span class="badge neutral">À venir</span>

#### Environnement de préproduction
Une copie du serveur pour tester les montées de version et les nouveaux plugins avant la
production. Condition d'une exploitation sereine dans la durée.
#### Protection des données
Conditions d'utilisation et politique de confidentialité avec traçabilité des consentements,
gérées nativement par Moodle. Politique de conservation et d'archivage des comptes.
#### Accessibilité
Audit et corrections. L'exigence est réglementaire pour un établissement, et le thème ayant été
fortement personnalisé, il doit être vérifié spécifiquement.
#### Antivirus sur les dépôts
Analyse des fichiers téléversés par ClamAV. Mesure de durcissement, pertinente dès que des
centaines d'étudiants déposent des documents.
#### Supervision
Surveillance de la disponibilité, de l'espace disque, des erreurs et de l'exécution du cron, qui
porte les inscriptions par cohorte et les notifications.
#### Support et formation
Processus de support pour enseignants et étudiants, et formation à partir de cette documentation.

## Options budgétaires <span class="badge no">Arbitrage direction</span>

Ces quatre points ne sont pas des chantiers techniques mais des décisions de dépense.

| Option | Ce que cela apporte | Coût |
|---|---|---|
| **Anti-plagiat** | Contrôle des travaux rendus, via Compilatio, Turnitin ou équivalent | Abonnement, souvent au nombre d'étudiants |
| **Application mobile de marque** | L'app aux couleurs et au nom de l'URDFS sur les stores | Abonnement Moodle, tarif sur demande |
| **Notifications SMS** | Alertes critiques par SMS | Facturation au message, via un agrégateur |
| **Hébergement** | Serveur, domaine, serveur BigBlueButton | Récurrent, socle de la V1 |

!!! tip "Sur les notifications"

    Le courriel et les notifications push de l'application Moodle sont <b>gratuits</b> et couvrent
    l'essentiel du besoin. Le SMS ne se justifie que pour un usage critique et rare. Pour le Sénégal,
    passer par un agrégateur local est préférable aux fournisseurs internationaux, notamment pour
    enregistrer un identifiant d'expéditeur affichant « URDFS » plutôt qu'un numéro inconnu.

## Ce qui est gratuit, ce qui est payant

Pour couper court à l'ambiguïté la plus fréquente.

Sont **gratuits** : Moodle, le thème URDFS, tous les plugins pédagogiques utilisés, l'intégration
BigBlueButton, l'application mobile générique, les notifications par courriel et push,
l'authentification par annuaire.

Sont **payants** : l'hébergement et le nom de domaine, le serveur BigBlueButton ou son hébergement,
éventuellement un service SMTP, et les quatre options ci-dessus si elles sont retenues.

La distinction utile n'est pas entre logiciel libre et logiciel propriétaire, mais entre le
**logiciel**, gratuit ici, et le **service** qui le fait tourner, qui a toujours un coût.

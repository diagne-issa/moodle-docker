# local_urdfs - Outils URDFS

Fonctions propres à la plateforme Moodle de l'URDFS qui ne relèvent pas du thème.

## Rappel avant les séances de cours

La tâche planifiée « Rappels avant les séances de cours » (toutes les 10 minutes) prévient les
participants d'une séance du plugin **Présence** avant qu'elle commence :

- **qui** : les étudiants de la séance (ou de son groupe) et les enseignants qui font l'appel ;
- **quand** : par défaut la veille (24 h avant) et une heure avant ; réglable dans
  *Administration du site › Plugins › Plugins locaux › Outils URDFS* ;
- **comment** : notification Moodle (cloche), e-mail et application mobile. Chacun peut couper un
  canal dans *Préférences › Préférences de notification › Rappel avant une séance de cours*.

Chaque rappel n'est envoyé qu'une fois par séance et par délai (table `local_urdfs_rappels`).

Exemple : « Rappel : Mathématiques pour l'IA, demain (14:00) ».

## Google Agenda (emploi du temps)

`classes/google_agenda.php` : chaque créneau devient un événement Google Agenda (groupe de la classe
et salle invités) au lieu d'une invitation par e-mail. Désactivé et en mode test par défaut ;
réglages dans *Outils URDFS*, vérification :

```bash
docker compose exec -u www-data moodle php /var/www/html/public/local/urdfs/cli/google_agenda.php --essai
```

La clé du compte de service reste hors du dépôt (`URDFS_GOOGLE_KEY`, voir `DEPLOIEMENT.md`).

## Réclamations

`classes/reclamation.php`, page `/theme/urdfs/reclamations.php` : réclamations de notes (pendant une
période ouverte pour une formation, un niveau ou un semestre) et générales (services, locaux…).
Tables `local_urdfs_reclam_campagne`, `local_urdfs_reclamation` ; pièces jointes servies par
`local_urdfs_pluginfile()` ; notifications « Réclamations ».

## Podcasts

`classes/podcast.php`, page `/theme/urdfs/podcasts.php` : épisodes audio pour toute la plateforme, une
formation (catégorie, avec ses sous-catégories) ou un cours. Publication par l'administration et les
technopédagogues (partout), les responsables pédagogiques (leurs formations) et les enseignants (leurs
cours) ; brouillons ; notification « Nouvel épisode de podcast » aux inscrits concernés. Tables
`local_urdfs_podcast`, `local_urdfs_podcast_ecoute` (une ligne par auditeur) ; fichier audio servi par
`local_urdfs_pluginfile()` avec lecture par plages d'octets (avance rapide) ou téléchargement.

## Installation

Le dossier est monté dans le conteneur par `docker-compose.yml`
(`./plugins/local_urdfs:/var/www/html/public/local/urdfs`), puis :

```bash
docker compose exec -u www-data moodle php /var/www/html/admin/cli/upgrade.php --non-interactive
```

Lancer la tâche à la main (test) :

```bash
docker compose exec -u www-data moodle php /var/www/html/admin/cli/scheduled_task.php --execute='\local_urdfs\task\rappel_seances'
```

## E-mails en développement

En développement, Moodle envoie ses e-mails à **Mailpit** (service `mailpit`), qui les garde sans
jamais les délivrer : lecture sur http://localhost:8025. En production, `MOODLE_SMTP_HOSTS` désigne
le vrai serveur d'envoi.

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

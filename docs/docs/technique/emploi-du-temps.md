# Volumes horaires et emploi du temps

Chaque cours a un **volume horaire** tiré de la maquette. On le répartit entre ses
**intervenant(e)s**, puis on planifie les **créneaux** dans l'emploi du temps. Le cahier de
texte et la fiche de vacations s'appuient sur cet emploi du temps.

## Volumes horaires

Les volumes sont des champs de cours (catégorie **Maquette**, *Administration du site → Cours →
Champs personnalisés de cours*) : Volume CM, TD, TP, TPE, Volume total et Coefficient. Ils sont
visibles de tous et verrouillés (seule l'administration les modifie à la main).

Ils se remplissent depuis la maquette de l'année : chaque cours dont l'identifiant est un code EC
reçoit les valeurs de cet EC.

Le **volume total** compte les heures encadrées, celles qu'on attribue aux intervenant(e)s et qu'on
planifie : **CM + TD + TP**, plus le projet ou le stage (la part du VHT de la maquette au-delà de
CM + TD + TP + TPE). Le **TPE** (travail personnel de l'étudiant) est affiché mais n'en fait pas
partie. Exemple : CM 6 + TD 10 + TPE 4 (VHT 20 dans la maquette) donne un volume total de **16 h**.

Si le volume d'un cours baisse alors que des heures sont déjà attribuées, la page Emploi du temps
signale le dépassement (« Les heures attribuées (20 h) dépassent le volume total du cours
(16 h, hors TPE)… ») : on réduit alors les heures d'un(e) intervenant(e).

```bash
docker exec -u www-data lms-moodle php /var/www/html/public/theme/urdfs/cli/setup_volumes.php --apply
```

Le script est idempotent : relancé, il ne réécrit que ce qui a changé. En 2026-2027 : 335 cours,
dont 19 sans volume dans la maquette.

## Affecter un cours à un(e) intervenant(e)

Page **Emploi du temps** (`/theme/urdfs/emploi.php`), pour l'administration, le technopédagogue et
le responsable pédagogique (ses formations) : choisir un cours, puis **Affecter** un(e)
intervenant(e) avec un nombre d'heures.

- Un cours peut avoir plusieurs intervenant(e)s ; la somme des heures attribuées ne dépasse pas le
  volume total du cours.
- L'intervenant(e) est inscrit(e) comme enseignant(e) du cours s'il ou elle ne l'est pas déjà.
- Les heures attribuées ne peuvent pas descendre sous les heures déjà planifiées.

La page affiche pour le cours : **volume total, attribué, reste à attribuer, planifié, reste à
planifier**, et pour chaque intervenant(e) : attribué, planifié, restant.

## Planifier les créneaux

Un créneau = date, heure de début, durée, type (CM, TD, TP, TPE, Examen), intervenant(e), avec
répétition possible sur plusieurs semaines. Chaque créneau crée la **séance du plugin Présence** du
cours (l'activité « Présence » est créée si le cours n'en a pas) : appel, calendrier et rappels
suivent.

Refusé :

- un créneau qui dépasse les heures restantes de l'intervenant(e) ;
- un créneau qui chevauche un autre créneau du même intervenant(e), dans n'importe quel cours.

Supprimer un créneau supprime sa séance Présence, sauf si l'appel a déjà été fait.

Les enseignant(e)s et tuteur(rice)s voient **Mon emploi du temps** : leurs heures par cours
(attribuées, planifiées, restantes) et leurs prochains créneaux. Les étudiant(e)s voient aussi
**Mon emploi du temps** : la grille de la semaine de leurs cours, avec la salle (ou « En ligne ») et
l'enseignant(e).

Depuis le calendrier Moodle, un clic sur un créneau ouvre sa modification (planification) ou la
semaine qui le contient (enseignant(e), étudiant(e)).

## Lieu : salle, en ligne ou hybride

Chaque créneau a un mode :

- **Présentiel** : une salle de la liste ;
- **En ligne** : la salle BigBlueButton du cours (« Classe virtuelle », créée au besoin, avec
  enregistrement) ou un lien collé à la main (Meet, Zoom…) ;
- **Hybride** : une salle et un lien.

Refusé en plus : une salle déjà prise par un autre créneau Moodle, et, quand Google Agenda est
activé, une salle déjà réservée dans Google (réunion ou autre réservation hors Moodle).

Les salles et les adresses de diffusion se gèrent sur `/theme/urdfs/salles.php` (administration,
technopédagogue). Liste initiale : `theme/urdfs/cli/setup_salles.php --apply` (16 salles, adresses
de ressources Google de la DSI ; SCOO1/SCOO2 de la console Google sont nommées SC001/SC002).

## Diffusion aux classes

Chaque classe (catégorie de niveau, ex. MLT › BUT 1) a une adresse Google Groupes, par exemple
`but-mlt-2026@urdfs.edu.sn`. Chaque créneau lui est envoyé :

- **par défaut**, en invitation d'agenda par e-mail (fichier ICS, même identifiant à chaque envoi :
  une modification met à jour l'événement, une suppression l'annule) ;
- **avec Google Agenda activé**, en vrai événement (ci-dessous), sans e-mail de Moodle.

| Classe | Adresse |
|---|---|
| MLT BUT 1 / BUT 2 | but-mlt-2026 / but-mlt-2025 |
| GIM BUT 1 / BUT 2 | but-gim-2026 / but-gim-2025 |
| GB-BMB BUT 1 | but-gb-bmb-2026 |

## Google Agenda

Un compte de service Google, avec délégation au niveau du domaine, agit au nom d'un compte
organisateur (`support.cfs@urdfs.edu.sn`). Pour chaque créneau, il crée, met à jour ou annule un
événement de son agenda, avec pour invités le **groupe de la classe** et la **salle** (ressource
Google : réservée, ou refusée si elle est prise).

- **Réglages** : *Administration du site › Plugins › Plugins locaux › Outils URDFS* : activer,
  compte organisateur, chemin de la clé, **mode test** (coché par défaut : événements « [TEST] »,
  ni groupe ni salle invités), adresse de test.
- **Clé** : fichier JSON hors du dépôt, monté en lecture seule (`URDFS_GOOGLE_KEY` dans `.env`
  → `/run/secrets/google-agenda.json`). Jamais enregistrée dans Moodle. Emplacement et mise en
  place sur le serveur : `DEPLOIEMENT.md`, section 8.
- **Vérification** :
  `docker compose exec -u www-data moodle php /var/www/html/public/local/urdfs/cli/google_agenda.php --essai`
- **Identifiant d'événement** : dérivé du créneau et de l'adresse du site, si bien que le
  développement et la production ne se marchent pas dessus.
- **En cas d'échec de Google** (réseau, droits) : le créneau est quand même enregistré, et un
  avertissement s'affiche.

Guide pas à pas de la configuration côté Google (pour la DSI) : projet Cloud, compte de service,
clé, délégation (`calendar.events`, `calendar.freebusy`), groupes.

!!! warning "Piège connu"

    Moodle règle `arg_separator.output` sur `&amp;` : tout `http_build_query()` vers une API
    externe doit passer le séparateur explicitement (`http_build_query($data, '', '&')`), sinon
    Google répond « invalid_request : Bad Request ».

## Cahier de texte et fiche de vacations

- Une séance saisie par le **responsable de classe** est rattachée au créneau du même cours, le même
  jour, dont l'heure de début est la plus proche (à 45 minutes près) : elle compte pour
  l'intervenant(e) de ce créneau. Sans créneau correspondant, elle compte pour chaque enseignant(e)
  du cours.
- La fiche de vacations affiche aussi les **heures attribuées** et le **reste à faire**.

## Données

| Table | Contenu |
|---|---|
| `local_urdfs_affectation` | cours, intervenant(e), heures attribuées |
| `local_urdfs_creneau` | cours, intervenant(e), séance Présence, début, durée (minutes), type, mode, salle, lien, version de l'invitation |
| `local_urdfs_salle` | nom, adresse de ressource Google, active |
| `local_urdfs_diffusion` | catégorie de classe, adresse de diffusion |

Logique : `local_urdfs\emploi` (`plugins/local_urdfs/classes/emploi.php`) et
`local_urdfs\google_agenda` (`plugins/local_urdfs/classes/google_agenda.php`).

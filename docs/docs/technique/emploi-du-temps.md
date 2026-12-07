# Volumes horaires et emploi du temps

Chaque cours a un **volume horaire** tiré de la maquette. On le répartit entre ses
**intervenant(e)s**, puis on planifie les **créneaux** dans l'emploi du temps. Le cahier de
texte et la fiche de vacations s'appuient sur cet emploi du temps.

## Volumes horaires

Les volumes sont des champs de cours (catégorie **Maquette**, *Administration du site → Cours →
Champs personnalisés de cours*) : Volume CM, TD, TP, TPE, Volume total et Coefficient. Ils sont
visibles de tous et verrouillés (seule l'administration les modifie à la main).

Ils se remplissent depuis la maquette de l'année : chaque cours dont l'identifiant est un code EC
reçoit les valeurs de cet EC. Le volume total est celui de la maquette, sinon la somme CM + TD + TP + TPE.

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
(attribuées, planifiées, restantes) et leurs prochains créneaux.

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
| `local_urdfs_creneau` | cours, intervenant(e), séance Présence, début, durée (minutes), type |

Logique : `local_urdfs\emploi` (`plugins/local_urdfs/classes/emploi.php`).

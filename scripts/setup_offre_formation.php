<?php
/**
 * URDFS - SCRIPT RETIRE. Ne s'execute plus.
 *
 * Creait l'ossature complete de l'offre de formation (categories et cohortes).
 * Il construisait l'ancienne arborescence
 *   Annee scolaire > Cycle > Niveau > Formation > UE > Cours
 * abandonnee au profit de
 *   Espace > Cluster > Programme > Niveau > Semestre > UE > EC (= cours)
 * avec trois racines : FORMATION-INITIALE, FORMATION-CONTINUE, CERTIFICATS.
 *
 * Le relancer recreerait l'ancienne branche « 2026-2027 » a cote de la
 * nouvelle. Le fichier est conserve pour que les anciennes commandes
 * echouent de facon explicite plutot que silencieuse.
 *
 * Remplacant (depuis integrations/moodle/) :
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/seed_structure.php
 *   (simulation par defaut, ajouter --apply pour executer)
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

fwrite(STDERR,
    "ERREUR : setup_offre_formation.php est retire et ne s'execute plus.\n"
    . "L'arborescence est desormais creee par theme/urdfs/cli/seed_structure.php :\n"
    . "  docker compose exec -u www-data moodle \\\n"
    . "    php /var/www/html/public/theme/urdfs/cli/seed_structure.php [--apply]\n"
    . "Voir docs/moodle/docs/technique/scripts.md (dépôt du Hub).\n"
);
exit(1);

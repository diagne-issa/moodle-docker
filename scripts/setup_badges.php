<?php
/**
 * URDFS - Activation des badges.
 *
 * Les badges sont natifs dans Moodle mais desactives par defaut sur ce
 * site. Ils recompensent un parcours : achever tous les cours d'une UE,
 * atteindre un taux d'assiduite, obtenir une note minimale.
 *
 * Deux portees :
 *   - badge de SITE   : decerne hors d'un cours, gere par le
 *                       technopedagogue (assiduite annuelle, parcours
 *                       complet d'une formation) ;
 *   - badge de COURS  : decerne dans un cours, gere par l'enseignant.
 *
 * Conforme a la regle du projet : la configuration vit dans le code.
 *
 * Idempotent.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/setup_badges.php | docker compose exec -T -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $CFG, $DB;

$reglages = [
    // Fonctionnalite badges, cote site.
    'enablebadges'            => 1,
    // Autorise les badges definis a l'interieur d'un cours.
    'badges_allowcoursebadges' => 1,
    // Duree de vie du lien de verification d'un badge, en jours.
    'badges_badgesalt'        => get_config('moodle', 'badges_badgesalt') ?: 'urdfs' . random_string(8),
];

foreach ($reglages as $nom => $valeur) {
    $actuel = get_config('moodle', $nom);
    if ((string) $actuel === (string) $valeur) {
        echo "= $nom : deja a « $valeur »\n";
        continue;
    }
    set_config($nom, $valeur);
    echo "+ $nom : « $actuel » -> « $valeur »\n";
}

// Les badges sont delivres par une tache planifiee : sans cron, un badge
// se configure mais ne se decerne jamais. On le verifie ici plutot que
// de laisser le technopedagogue chercher pourquoi rien n'arrive.
$tache = $DB->get_record('task_scheduled', ['classname' => '\core\task\badges_cron_task']);
if ($tache && (int) $tache->disabled === 1) {
    $DB->set_field('task_scheduled', 'disabled', 0, ['id' => $tache->id]);
    echo "+ tache planifiee « badges_cron_task » reactivee.\n";
} else if ($tache) {
    echo "= tache planifiee « badges_cron_task » deja active.\n";
} else {
    echo "! tache « badges_cron_task » introuvable : verifier la version de Moodle.\n";
}

purge_all_caches();

echo "\nOK. Badges actives.\n";
echo "Technopedagogue : Pedagogie > Badges > Ajouter un badge (badge de site).\n";
echo "Enseignant      : Pedagogie > Badges, ou depuis le cours (badge de cours).\n";
echo "Etudiant        : Apprentissage > Mes badges.\n";

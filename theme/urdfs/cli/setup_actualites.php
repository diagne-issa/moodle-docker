<?php
/**
 * URDFS - active les ACTUALITES de l'accueil public.
 *
 * Les actualites sont les « Annonces du site », forum natif de Moodle rattache
 * a la page d'accueil. Le theme affiche les 3 dernieres sur l'accueil
 * (core_renderer::urdfs_frontpage_hero). Ce script cree ce forum s'il manque
 * et le rend visible : le contenu, lui, se publie depuis l'interface.
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent.
 *
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/setup_actualites.php --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false], ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$forum = $DB->get_record('forum', ['course' => SITEID, 'type' => 'news']);
if ($forum) {
    echo "Annonces du site : existe (forum {$forum->id}).\n";
} else {
    echo "Annonces du site : absent -> creation.\n";
    if ($apply) {
        // Cree le forum et son module de cours si necessaire.
        $forum = forum_get_course_forum(SITEID, 'news');
    }
}

if ($forum) {
    $cm = get_coursemodule_from_instance('forum', $forum->id, SITEID);
    if ($cm && !$cm->visible) {
        echo "Forum masque -> rendu visible.\n";
        if ($apply) {
            set_coursemodule_visible($cm->id, 1);
        }
    }
}

// Nombre d'actualites retenu par Moodle pour l'accueil (le theme en affiche 3).
if ((int)get_config('core', 'newsitems') < 3) {
    echo "newsitems -> 3\n";
    if ($apply) {
        set_config('newsitems', 3);
    }
}

echo $apply ? "\nTermine. Publier : Accueil du site > Annonces du site > Ajouter une annonce.\n"
            : "\nSimulation terminee. Relancez avec --apply.\n";

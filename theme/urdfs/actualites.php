<?php
/**
 * URDFS - page publique des actualites : la liste, ou un article (?d=).
 *
 * Les actualites sont les « Annonces du site » (forum natif de la page
 * d'accueil). Cette page les presente dans la vitrine, a la place de la
 * vue forum de Moodle ; on les publie et les modifie toujours dans le forum.
 *
 *   /theme/urdfs/actualites.php          liste paginee (?page=)
 *   /theme/urdfs/actualites.php?d=<id>   un article
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');

$discussionid = optional_param('d', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);

if (!empty($CFG->forcelogin)) {
    require_login();
}

$params = $discussionid ? ['d' => $discussionid] : ($page ? ['page' => $page] : []);
$PAGE->set_url(new moodle_url('/theme/urdfs/actualites.php', $params));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('news', 'theme_urdfs') . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading(get_string('news', 'theme_urdfs'));
$PAGE->add_body_class('urdfs-vitrine');

// Rendu avant header() : la page d'un article ajuste son titre.
$html = $OUTPUT->urdfs_news_page($discussionid, $page);

echo $OUTPUT->header();
echo $html;
echo $OUTPUT->footer();

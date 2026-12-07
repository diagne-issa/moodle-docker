<?php
/**
 * URDFS - page vitrine publique d'une categorie de l'offre
 * (espace, cluster, programme, niveau...).
 *
 * Remplace, pour les liens de l'accueil, la page course/index.php de
 * Moodle, qui est un outil de gestion et non une page de presentation.
 * Accessible sans connexion (sauf si le site impose la connexion) ; ne
 * montre que les categories et les cours visibles par l'utilisateur.
 *
 *   /theme/urdfs/catalogue.php?id=<id de la categorie>
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');

$id = required_param('id', PARAM_INT);

if (!empty($CFG->forcelogin)) {
    require_login();
}

$PAGE->set_url(new moodle_url('/theme/urdfs/catalogue.php', ['id' => $id]));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');

// get() refuse une categorie masquee a qui n'a pas le droit de la voir.
$cat = core_course_category::get($id, IGNORE_MISSING);
if (!$cat) {
    throw new moodle_exception('unknowncategory');
}

$PAGE->set_context($cat->get_context());
$PAGE->set_title($cat->get_formatted_name() . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($cat->get_formatted_name());
$PAGE->add_body_class('urdfs-vitrine');

echo $OUTPUT->header();
echo $OUTPUT->urdfs_catalogue_page($cat);
echo $OUTPUT->footer();

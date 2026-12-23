<?php
/**
 * URDFS - Archivage de fin d'année, conservation des données et purge
 * (administration du site).
 *
 *   /theme/urdfs/archivage.php
 *   /theme/urdfs/archivage.php?export=resultats   archive CSV des résultats
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\conservation;

require_login(null, false);
require_capability('moodle/site:config', context_system::instance());
$home = new moodle_url('/theme/urdfs/archivage.php');
$PAGE->set_url($home);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('arc_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;

if (optional_param('export', '', PARAM_ALPHA) === 'resultats') {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer('semicolon');
    $csv->set_filename('archive-resultats-' . \local_urdfs\documents::annee());
    $csv->add_data(['Matricule', 'Nom', 'Prénom', 'Semestre', 'Session', 'Date du jury', 'Statut du jury', 'Moyenne', 'Points de jury',
        'ECTS', 'ECTS acquis', 'Décision', 'Mention']);
    foreach (conservation::export_resultats() as $row) {
        $csv->add_data(conservation::csv_ligne($row));
    }
    $csv->download_file();
    exit;
}

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'purger') {
        $n = array_sum(conservation::purger());
        redirect($home, theme_urdfs_str('arc_purge_ok', $n), null, $ok);
    }
    if ($action === 'supprimertest') {
        $test = conservation::donnees_test();
        $n = 0;
        foreach (optional_param_array('session', [], PARAM_INT) as $sid) {
            if (isset($test['sessions'][$sid])) {
                \local_urdfs\examen::supprimer_session(\local_urdfs\examen::session($sid));
                $n++;
            }
        }
        require_once($CFG->dirroot . '/course/lib.php');
        foreach (optional_param_array('cm', [], PARAM_INT) as $cmid) {
            if (isset($test['activites'][$cmid])) {
                course_delete_module($cmid);
                $n++;
            }
        }
        redirect($home, theme_urdfs_str('arc_test_ok', $n), null, $ok);
    }
    redirect($home);
}

$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-arc">';

// Archivage de fin d'année.
$out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('arc_archive') . '</h3><p class="urdfs-stu-muted">'
    . theme_urdfs_str('arc_archive_desc') . '</p><div class="urdfs-exam-actions">'
    . '<a class="btn btn-primary" href="' . (new moodle_url($home, ['export' => 'resultats']))->out() . '"><i class="fa-solid fa-file-csv me-1"'
    . ' aria-hidden="true"></i>' . theme_urdfs_str('arc_export') . '</a>'
    . '<a class="btn btn-outline-secondary" href="' . (new moodle_url('/admin/settings.php', ['section' => 'automated']))->out() . '">'
    . theme_urdfs_str('arc_sauvegardes') . '</a></div></section>';

// Conservation.
$apercu = conservation::apercu();
$rows = '';
foreach ($apercu as $k => $n) {
    $rows .= '<tr><td>' . theme_urdfs_str('arc_type_' . $k) . '</td><td><strong>' . $n . '</strong></td></tr>';
}
$total = array_sum($apercu);
$out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('arc_conservation') . '</h3><p class="urdfs-stu-muted">'
    . theme_urdfs_str('arc_conservation_desc', (object) ['ans' => conservation::annees(),
        'date' => userdate(conservation::limite(), get_string('strftimedatefullshort'))]) . ' <a href="'
    . (new moodle_url('/admin/settings.php', ['section' => 'local_urdfs']))->out() . '">' . theme_urdfs_str('arc_reglage') . '</a></p>'
    . '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr><th>' . theme_urdfs_str('arc_donnees')
    . '</th><th>' . theme_urdfs_str('arc_a_purger') . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
    . ($total ? '<form method="post" action="' . $home->out() . '" class="mt-3" onsubmit="return confirm(\''
        . addslashes_js(theme_urdfs_str('arc_purger_conf', $total)) . '\')">' . $sess . '<input type="hidden" name="action" value="purger">'
        . '<button class="btn btn-outline-danger">' . theme_urdfs_str('arc_purger', $total) . '</button></form>'
        : '<p class="urdfs-stu-muted small mt-3 mb-0">' . theme_urdfs_str('arc_rien') . '</p>')
    . '<p class="urdfs-stu-muted small mt-2 mb-0">' . theme_urdfs_str('arc_jamais') . '</p></section>';

// Données de test.
$test = conservation::donnees_test();
$items = '';
foreach ($test['sessions'] as $s) {
    $items .= '<li><label class="d-flex gap-2"><input type="checkbox" name="session[]" value="' . $s->id . '" class="form-check-input">'
        . theme_urdfs_str('arc_session') . ' · ' . s($s->nom) . '</label></li>';
}
foreach ($test['activites'] as $cm) {
    $items .= '<li><label class="d-flex gap-2"><input type="checkbox" name="cm[]" value="' . $cm->id . '" class="form-check-input">'
        . s($cm->nom) . ' <span class="urdfs-stu-muted">(' . s($DB->get_field('course', 'shortname', ['id' => $cm->course])) . ')</span>'
        . '</label></li>';
}
$out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('arc_test') . '</h3><p class="urdfs-stu-muted">'
    . theme_urdfs_str('arc_test_desc') . '</p>'
    . ($items ? '<form method="post" action="' . $home->out() . '" onsubmit="return confirm(\'' . addslashes_js(theme_urdfs_str('arc_test_conf'))
        . '\')">' . $sess . '<input type="hidden" name="action" value="supprimertest"><ul class="list-unstyled">' . $items . '</ul>'
        . '<button class="btn btn-outline-danger">' . theme_urdfs_str('arc_test_supprimer') . '</button></form>'
        : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('arc_test_aucun') . '</p>') . '</section>';
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

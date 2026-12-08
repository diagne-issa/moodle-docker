<?php
/**
 * URDFS - Salles et adresses de diffusion (emploi du temps).
 *
 * - Salles : celles proposées à la planification d'un créneau (présentiel ou
 *   hybride). Une salle retirée n'est plus proposée ; les créneaux passés la gardent.
 * - Diffusion : adresse e-mail (Google Groupes) de chaque classe. Chaque créneau
 *   d'un cours de la classe y est envoyé en invitation d'agenda.
 *
 * Réservé à l'administration et aux technopédagogues.
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

require_login(null, false);
$syscontext = context_system::instance();
if (!is_siteadmin() && !theme_urdfs_is_technopedagogue()) {
    throw new required_capability_exception($syscontext, 'moodle/site:config', 'nopermissions', '');
}

$PAGE->set_url(new moodle_url('/theme/urdfs/salles.php'));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('salles_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    $error = null;
    if ($action === 'ajoutersalle') {
        $nom = trim(optional_param('nom', '', PARAM_TEXT));
        $email = trim(optional_param('email', '', PARAM_RAW_TRIMMED));
        if ($nom === '') {
            $error = theme_urdfs_str('salles_err_nom');
        } else if ($email !== '' && !validate_email($email)) {
            $error = theme_urdfs_str('salles_err_email');
        } else if ($rec = $DB->get_record('local_urdfs_salle', ['nom' => $nom])) {
            $DB->update_record('local_urdfs_salle', (object) ['id' => $rec->id, 'actif' => 1] + ($email !== '' ? ['email' => $email] : []));
        } else {
            $DB->insert_record('local_urdfs_salle', (object) ['nom' => $nom, 'email' => $email, 'actif' => 1]);
        }
    } else if ($action === 'basculersalle') {
        $rec = $DB->get_record('local_urdfs_salle', ['id' => required_param('salleid', PARAM_INT)], '*', MUST_EXIST);
        $DB->set_field('local_urdfs_salle', 'actif', $rec->actif ? 0 : 1, ['id' => $rec->id]);
    } else if ($action === 'diffusion') {
        foreach (optional_param_array('diff', [], PARAM_RAW_TRIMMED) as $catid => $email) {
            $catid = (int) $catid;
            $email = trim($email);
            if ($email !== '' && !validate_email($email)) {
                $error = theme_urdfs_str('salles_err_email') . ' (' . s($email) . ')';
                continue;
            }
            $rec = $DB->get_record('local_urdfs_diffusion', ['categoryid' => $catid]);
            if ($email === '' && $rec) {
                $DB->delete_records('local_urdfs_diffusion', ['id' => $rec->id]);
            } else if ($email !== '' && !$rec) {
                $DB->insert_record('local_urdfs_diffusion', (object) ['categoryid' => $catid, 'email' => $email]);
            } else if ($email !== '' && $rec->email !== $email) {
                $DB->set_field('local_urdfs_diffusion', 'email', $email, ['id' => $rec->id]);
            }
        }
    }
    redirect($PAGE->url, $error ?? theme_urdfs_str('edt_saved'), null,
        $error ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS);
}

$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt">';
$out .= '<p class="urdfs-cls-intro mb-3"><a href="' . (new moodle_url('/theme/urdfs/emploi.php'))->out() . '">'
    . '<i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>' . theme_urdfs_str('edt_title') . '</a></p>';

// Salles.
$rows = [];
foreach ($DB->get_records('local_urdfs_salle', null, 'actif DESC, nom') as $sa) {
    $used = $DB->count_records_select('local_urdfs_creneau', 'salleid = ? AND timestart > ?', [$sa->id, time()]);
    $rows[] = ['<strong>' . s($sa->nom) . '</strong>' . ($sa->actif ? '' : ' <span class="urdfs-stu-muted">('
            . theme_urdfs_str('salles_retiree') . ')</span>'),
        '<span class="urdfs-stu-muted small">' . s($sa->email) . '</span>', $used,
        '<form method="post">' . $sess . '<input type="hidden" name="action" value="basculersalle">'
            . '<input type="hidden" name="salleid" value="' . $sa->id . '"><button class="btn btn-sm btn-link'
            . ($sa->actif ? ' text-danger' : '') . '">' . theme_urdfs_str($sa->actif ? 'salles_retirer' : 'salles_remettre')
            . '</button></form>'];
}
$out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('salles_salles') . '</h3>'
    . '<p class="urdfs-stu-muted">' . theme_urdfs_str('salles_salles_desc') . '</p>'
    . '<form method="post" class="urdfs-edt-form">' . $sess . '<input type="hidden" name="action" value="ajoutersalle">'
    . '<label>' . theme_urdfs_str('salles_nom') . '<input name="nom" required class="form-control" maxlength="100"></label>'
    . '<label>' . theme_urdfs_str('salles_email') . '<input type="email" name="email" class="form-control"'
    . ' placeholder="…@resource.calendar.google.com"></label>'
    . '<button class="btn btn-primary">' . theme_urdfs_str('salles_ajouter') . '</button></form>'
    . $table([theme_urdfs_str('edt_salle'), theme_urdfs_str('salles_email'), theme_urdfs_str('salles_avenir'), ''], $rows)
    . '</section>';

// Diffusion : une ligne par niveau (classe), groupée par formation.
$diff = $DB->get_records_menu('local_urdfs_diffusion', null, '', 'categoryid, email');
$levels = $DB->get_records_sql("SELECT c.id, c.name, p.name AS programme
                                  FROM {course_categories} c
                                  JOIN {course_categories} p ON p.id = c.parent
                                 WHERE c.depth = 4 AND " . $DB->sql_like('c.name', ':n', false) . "
                              ORDER BY p.name, c.sortorder", ['n' => '%BUT%']);
$levels += $DB->get_records_sql("SELECT c.id, c.name, p.name AS programme
                                   FROM {course_categories} c
                                   JOIN {course_categories} p ON p.id = c.parent
                                  WHERE c.depth = 4 AND " . $DB->sql_like('c.name', ':n', false, true, true) . "
                               ORDER BY p.name, c.sortorder", ['n' => '%BUT%']);
$rows = [];
foreach ($levels as $l) {
    $rows[] = [s(format_string($l->programme)), s(format_string($l->name)),
        '<input type="email" name="diff[' . $l->id . ']" class="form-control form-control-sm" value="' . s($diff[$l->id] ?? '')
            . '" placeholder="but-xxx-2026@urdfs.edu.sn">'];
}
$out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('salles_diffusion') . '</h3>'
    . '<p class="urdfs-stu-muted">' . theme_urdfs_str('salles_diffusion_desc') . '</p>'
    . '<form method="post">' . $sess . '<input type="hidden" name="action" value="diffusion">'
    . $table([theme_urdfs_str('salles_formation'), theme_urdfs_str('edt_classe'), theme_urdfs_str('salles_adresse')], $rows)
    . '<button class="btn btn-primary mt-3">' . theme_urdfs_str('edt_save') . '</button></form></section>';

echo $out . '</div>';
echo $OUTPUT->footer();

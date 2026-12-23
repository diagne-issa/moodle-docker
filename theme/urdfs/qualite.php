<?php
/**
 * URDFS - Grille de contrôle qualité des cours (technopédagogue).
 *
 * - Technopédagogue / administration : cours d'une formation et leur dernier
 *   contrôle ; grille d'un cours avec indices automatiques ; historique.
 * - Enseignant(e) : résultat du contrôle de ses cours.
 *
 *   /theme/urdfs/qualite.php?formation=<id>
 *   /theme/urdfs/qualite.php?courseid=<id>
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\qualite;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$courseid = optional_param('courseid', 0, PARAM_INT);
$formation = optional_param('formation', 0, PARAM_INT);
$home = new moodle_url('/theme/urdfs/qualite.php');
$PAGE->set_url(new moodle_url($home, array_filter(['courseid' => $courseid, 'formation' => $formation])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('qua_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$evaluateur = qualite::peut_evaluer();

if (optional_param('action', '', PARAM_ALPHA) === 'enregistrer' && confirm_sesskey()) {
    $crit = [];
    foreach (qualite::CRITERES as $k) {
        $crit[$k] = optional_param('c_' . $k, '', PARAM_ALPHA);
    }
    $err = qualite::enregistrer($courseid, $crit, optional_param('commentaire', '', PARAM_TEXT));
    redirect(new moodle_url($home, ['courseid' => $courseid]), theme_urdfs_str($err ?? 'qua_ok'), null,
        $err ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS);
}

$jour = fn(int $t) => userdate($t, get_string('strftimedatefullshort'));
$badge = fn(?stdClass $q) => $q ? '<span class="urdfs-recl-st ' . ($q->statut === 'conforme' ? 'is-camp-ouverte' : 'is-fiche-signee') . '">'
    . theme_urdfs_str('qua_st_' . $q->statut) . '</span> <small class="urdfs-stu-muted">' . $jour((int) $q->timecreated) . '</small>'
    : '<span class="urdfs-recl-st is-camp-terminee">' . theme_urdfs_str('qua_st_aucun') . '</span>';
$cours = fn(stdClass $c) => '<strong>' . s($c->idnumber ?: $c->shortname) . '</strong> <span class="urdfs-stu-muted">'
    . format_string($c->fullname) . '</span>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-qua">';

if ($courseid) {
    if (!qualite::peut_voir($courseid)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/course:create', 'nopermissions', '');
    }
    $c = $DB->get_record('course', ['id' => $courseid], 'id, fullname, shortname, idnumber, category', MUST_EXIST);
    $q = qualite::dernier($courseid);
    $ind = qualite::indices($courseid);
    $lignes = '';
    foreach (qualite::CRITERES as $k) {
        $v = $q->criteres[$k] ?? '';
        $hint = isset($ind[$k]) ? '<small class="d-block ' . ($ind[$k][0] ? 'text-success' : 'text-warning') . '"><i class="fa-solid '
            . ($ind[$k][0] ? 'fa-check' : 'fa-triangle-exclamation') . ' me-1" aria-hidden="true"></i>' . s($ind[$k][1]) . '</small>' : '';
        $choix = '';
        foreach (qualite::VALEURS as $val) {
            $choix .= $evaluateur ? '<label class="urdfs-eval-c"><input type="radio" name="c_' . $k . '" value="' . $val . '" required'
                . ($v === $val ? ' checked' : '') . '><span>' . theme_urdfs_str('qua_v_' . $val) . '</span></label>' : '';
        }
        $lignes .= '<div class="urdfs-qua-l"><div><strong>' . theme_urdfs_str('qua_c_' . $k) . '</strong><small class="d-block urdfs-stu-muted">'
            . theme_urdfs_str('qua_d_' . $k) . '</small>' . $hint . '</div><div>' . ($evaluateur ? '<div class="urdfs-eval-choix">' . $choix . '</div>'
                : ($v ? '<span class="urdfs-recl-st ' . ['ok' => 'is-camp-ouverte', 'ko' => 'is-fiche-signee', 'na' => 'is-camp-terminee'][$v] . '">'
                    . theme_urdfs_str('qua_v_' . $v) . '</span>' : '–')) . '</div></div>';
    }
    $out .= '<p class="urdfs-cls-intro mb-3"><a href="' . (new moodle_url($home, ['formation' => \local_urdfs\examen::formation_du_cours($courseid)]))->out()
        . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>' . theme_urdfs_str('qua_retour') . '</a></p>'
        . '<section class="urdfs-edt-card urdfs-eval"><div class="urdfs-recl-top"><h3 class="mb-0">' . $cours($c) . '</h3>' . $badge($q) . '</div>'
        . '<p class="urdfs-stu-muted small"><a href="' . (new moodle_url('/course/view.php', ['id' => $c->id]))->out() . '" target="_blank">'
        . theme_urdfs_str('qua_ouvrir_cours') . '</a></p>'
        . ($evaluateur ? '<form method="post" action="' . $home->out() . '"><input type="hidden" name="sesskey" value="' . sesskey() . '">'
            . '<input type="hidden" name="action" value="enregistrer"><input type="hidden" name="courseid" value="' . $c->id . '">' : '')
        . $lignes . ($evaluateur ? '<div class="urdfs-recl-form mt-3"><label class="urdfs-recl-full">' . theme_urdfs_str('qua_commentaire')
            . '<textarea name="commentaire" rows="3" class="form-control" maxlength="3000">' . s((string) ($q->commentaire ?? ''))
            . '</textarea></label><div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('qua_enregistrer')
            . '</button></div></div></form>' : ($q && $q->commentaire ? '<div class="urdfs-rel-jury mt-3 mb-0">' . nl2br(s($q->commentaire)) . '</div>' : ''))
        . '</section>';
    $hist = $DB->get_records_sql("SELECT q.*, u.firstname, u.lastname FROM {local_urdfs_qualite} q JOIN {user} u ON u.id = q.userid
                                   WHERE q.courseid = ? ORDER BY q.timecreated DESC", [$courseid], 0, 20);
    if (count($hist) > 1) {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sui_historique') . '</h3><ul class="urdfs-exam-list">'
            . implode('', array_map(fn($h) => '<li>' . $jour((int) $h->timecreated) . ' · ' . theme_urdfs_str('qua_st_' . $h->statut) . ' · '
                . s($h->firstname . ' ' . $h->lastname) . '</li>', $hist)) . '</ul></section>';
    }
} else {
    if ($evaluateur) {
        $forms = \local_urdfs\diplome::formations();
        $opts = implode('', array_map(fn($id, $l) => '<option value="' . $id . '"' . ($id === $formation ? ' selected' : '') . '>' . $l
            . '</option>', array_keys($forms), $forms));
        $rows = '';
        if ($formation) {
            foreach (\local_urdfs\evaluation::cours_de($formation) as $c) {
                $q = qualite::dernier((int) $c->id);
                $rows .= '<tr><td>' . $cours($c) . '</td><td>' . $badge($q) . '</td><td><a class="btn btn-sm btn-outline-primary" href="'
                    . (new moodle_url($home, ['courseid' => $c->id]))->out() . '">' . theme_urdfs_str($q ? 'qua_revoir' : 'qua_controler')
                    . '</a></td></tr>';
            }
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('qua_cours') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('qua_cours_desc') . '</p><form method="get" action="' . $home->out() . '" class="urdfs-dem-form mb-3">'
            . '<select name="formation" class="form-select" aria-label="' . s(theme_urdfs_str('dip_choisir')) . '" onchange="this.form.submit()"><option value="">' . theme_urdfs_str('dip_choisir')
            . '</option>' . $opts . '</select></form>'
            . ($rows ? '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr><th>' . theme_urdfs_str('abs_cours')
                . '</th><th>' . theme_urdfs_str('fiche_statut') . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>' : '')
            . '</section>';
    }
    // Enseignant(e) : mes cours.
    $mes = array_filter(enrol_get_users_courses($USER->id, true, 'id, fullname, shortname, idnumber'),
        fn($c) => $c->id != SITEID && \local_urdfs\examen::enseigne((int) $c->id, (int) $USER->id));
    if ($mes) {
        $rows = implode('', array_map(fn($c) => '<tr><td><a href="' . (new moodle_url($home, ['courseid' => $c->id]))->out() . '">'
            . $cours($c) . '</a></td><td>' . $badge(qualite::dernier((int) $c->id)) . '</td></tr>', $mes));
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('qua_mes_cours') . '</h3><div class="urdfs-stu-wrap">'
            . '<table class="urdfs-stu-table urdfs-recl-table"><thead><tr><th>' . theme_urdfs_str('abs_cours') . '</th><th>'
            . theme_urdfs_str('fiche_statut') . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
    }
    if (!$evaluateur && !$mes) {
        $out .= '<section class="urdfs-edt-card"><p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dispo_reserve') . '</p></section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

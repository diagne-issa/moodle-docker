<?php
/**
 * URDFS - Suivi des étudiant(e)s par leur tuteur (tutrice).
 *
 * - Tuteur : étudiant(e)s accompagné(e)s, comptes rendus, nouveau compte rendu.
 * - Responsable pédagogique (ses formations) et administration : comptes rendus,
 *   filtrés par niveau (difficultés en premier).
 * - Étudiant(e) : comptes rendus partagés avec lui (elle).
 *
 *   /theme/urdfs/suivi.php
 *   /theme/urdfs/suivi.php?userid=<étudiant(e)>
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\suivi;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$userid = optional_param('userid', 0, PARAM_INT);
$niveau = optional_param('niveau', '', PARAM_ALPHA);
$home = new moodle_url('/theme/urdfs/suivi.php');
$PAGE->set_url(new moodle_url($home, array_filter(['userid' => $userid, 'niveau' => $niveau])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('sui_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

if (optional_param('action', '', PARAM_ALPHA) === 'enregistrer' && confirm_sesskey()) {
    $d = optional_param('date', '', PARAM_RAW_TRIMMED);
    $t = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) ? make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 12) : 0;
    $res = suivi::enregistrer(['userid' => required_param('userid', PARAM_INT), 'courseid' => optional_param('courseid', 0, PARAM_INT),
        'type' => optional_param('type', '', PARAM_ALPHA), 'timesuivi' => $t, 'objet' => optional_param('objet', '', PARAM_TEXT),
        'compterendu' => optional_param('compterendu', '', PARAM_TEXT), 'actions' => optional_param('actions', '', PARAM_TEXT),
        'niveau' => optional_param('niveau', '', PARAM_ALPHA), 'partage' => optional_param('partage', 0, PARAM_BOOL)]);
    redirect(new moodle_url($home, ['userid' => required_param('userid', PARAM_INT)]),
        theme_urdfs_str(is_int($res) ? 'sui_ok' : $res), null, is_int($res) ? \core\output\notification::NOTIFY_SUCCESS
            : \core\output\notification::NOTIFY_ERROR);
}

$jour = fn(int $t) => userdate($t, get_string('strftimedatefullshort'));
$cls = ['ok' => 'is-camp-ouverte', 'vigilance' => 'is-fiche-signee', 'difficulte' => 'is-dec-ajourne'];
$badge = fn(string $n) => '<span class="urdfs-recl-st ' . $cls[$n] . '">' . theme_urdfs_str('sui_niv_' . $n) . '</span>';
$nom = fn(stdClass $u) => '<strong>' . s(core_text::strtoupper($u->lastname)) . '</strong> ' . s($u->firstname);
$carte = fn(stdClass $s, bool $tuteur = true) => '<article class="urdfs-sui-cr"><div class="urdfs-recl-top"><div><strong>'
    . $jour((int) $s->timesuivi) . ' · ' . theme_urdfs_str('sui_type_' . $s->type) . '</strong>' . ($s->objet ? ' · ' . s($s->objet) : '')
    . ($tuteur && isset($s->tlastname) ? '<small class="d-block urdfs-stu-muted">' . theme_urdfs_str('sui_par') . ' '
        . s($s->tfirstname . ' ' . $s->tlastname) . '</small>' : '') . '</div><div>' . $badge($s->niveau)
    . ($s->partage ? ' <span class="urdfs-recl-st is-camp-terminee">' . theme_urdfs_str('sui_partage_court') . '</span>' : '') . '</div></div>'
    . '<p class="mb-1">' . nl2br(s($s->compterendu)) . '</p>' . ($s->actions ? '<p class="small mb-0"><span class="urdfs-recl-k">'
    . theme_urdfs_str('sui_actions') . '</span> ' . nl2br(s($s->actions)) . '</p>' : '') . '</article>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-sui">';
$etudiants = suivi::etudiants((int) $USER->id);
$equipe = \local_urdfs\evaluation::est_admin() || (bool) \local_urdfs\reclamation::perimetre_responsable();

if ($etudiants && $userid && isset($etudiants[$userid])) {
    // --- Tuteur : un(e) étudiant(e) ------------------------------------------------
    $u = $etudiants[$userid];
    $cours = $DB->get_records_list('course', 'id', $u->cours, 'sortorder', 'id, fullname, shortname, idnumber');
    $opts = '<option value="0">' . theme_urdfs_str('sui_tous_cours') . '</option>' . implode('', array_map(fn($c) => '<option value="'
        . $c->id . '">' . s(($c->idnumber ?: $c->shortname) . ' – ' . format_string($c->fullname)) . '</option>', $cours));
    $sel = fn(array $vals, string $prefix, string $name) => '<select name="' . $name . '" class="form-select">' . implode('',
        array_map(fn($v) => '<option value="' . $v . '">' . theme_urdfs_str($prefix . $v) . '</option>', $vals)) . '</select>';
    $out .= '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
        . theme_urdfs_str('sui_retour') . '</a></p><section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sui_nouveau') . ' · ' . $nom($u)
        . '</h3><form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form"><input type="hidden" name="sesskey"'
        . ' value="' . sesskey() . '"><input type="hidden" name="action" value="enregistrer"><input type="hidden" name="userid" value="' . $u->id . '">'
        . '<label>' . theme_urdfs_str('exam_date') . '<input type="date" name="date" class="form-control" value="' . date('Y-m-d') . '"></label>'
        . '<label>' . theme_urdfs_str('sui_type') . $sel(suivi::TYPES, 'sui_type_', 'type') . '</label>'
        . '<label>' . theme_urdfs_str('sui_niveau') . $sel(suivi::NIVEAUX, 'sui_niv_', 'niveau') . '</label>'
        . '<label class="urdfs-exam-span2">' . theme_urdfs_str('sui_objet') . '<input type="text" name="objet" maxlength="255" class="form-control"></label>'
        . '<label>' . theme_urdfs_str('abs_cours') . '<select name="courseid" class="form-select">' . $opts . '</select></label>'
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('sui_cr') . '<textarea name="compterendu" rows="4" class="form-control" required'
        . ' maxlength="5000"></textarea></label>'
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('sui_actions') . '<textarea name="actions" rows="2" class="form-control"'
        . ' maxlength="2000"></textarea></label>'
        . '<label class="urdfs-recl-full d-flex flex-row gap-2 align-items-center fw-normal"><input type="checkbox" name="partage" value="1"'
        . ' class="form-check-input m-0">' . theme_urdfs_str('sui_partage') . '</label>'
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . get_string('savechanges') . '</button></div></form></section>';
    $hist = suivi::liste(['userid' => $userid, 'tuteurid' => (int) $USER->id]);
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sui_historique') . '</h3>'
        . ($hist ? implode('', array_map(fn($s) => $carte($s, false), $hist)) : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('sui_aucun') . '</p>')
        . '</section>';
} else {
    if ($etudiants) {
        // --- Tuteur : liste --------------------------------------------------------------
        $rows = '';
        foreach ($etudiants as $u) {
            $rows .= '<tr><td><a href="' . (new moodle_url($home, ['userid' => $u->id]))->out() . '">' . $nom($u) . '</a></td><td>'
                . ($u->dernier ? $jour((int) $u->dernier->timesuivi) . ' ' . $badge($u->dernier->niveau) : '<span class="urdfs-stu-muted">'
                    . theme_urdfs_str('sui_jamais') . '</span>') . '</td><td>' . $u->nb . '</td><td><a class="btn btn-sm btn-outline-primary" href="'
                . (new moodle_url($home, ['userid' => $u->id]))->out() . '">' . theme_urdfs_str('sui_rediger') . '</a></td></tr>';
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sui_mes_etudiants') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('sui_mes_etudiants_desc') . '</p><div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table">'
            . '<thead><tr><th>' . theme_urdfs_str('jury_etudiant') . '</th><th>' . theme_urdfs_str('sui_dernier') . '</th><th>'
            . theme_urdfs_str('sui_nb') . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
    }
    if ($equipe) {
        // --- Responsable / administration -------------------------------------------------
        $liste = suivi::liste(array_filter(['niveau' => $niveau, 'userid' => $userid]));
        $nav = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">';
        foreach (array_merge([''], array_reverse(suivi::NIVEAUX)) as $k) {
            $nav .= '<a class="' . ($niveau === $k ? 'is-on' : '') . '" href="' . (new moodle_url($home, array_filter(['niveau' => $k])))->out()
                . '">' . ($k === '' ? theme_urdfs_str('jury_tous') : theme_urdfs_str('sui_niv_' . $k)) . '</a>';
        }
        $nav .= '</nav>';
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sui_equipe') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('sui_equipe_desc') . '</p>' . $nav
            . ($liste ? implode('', array_map(fn($s) => '<div class="urdfs-sui-who">' . $nom($s) . '</div>' . $carte($s), $liste))
                : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('sui_aucun') . '</p>') . '</section>';
    }
    // --- Étudiant(e) : comptes rendus partagés ------------------------------------------
    $partages = array_filter(suivi::liste(['userid' => (int) $USER->id]), fn($s) => (int) $s->userid === (int) $USER->id && $s->partage);
    if ($partages || (!$etudiants && !$equipe)) {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sui_mon_suivi') . '</h3>'
            . ($partages ? implode('', array_map(fn($s) => $carte($s), $partages)) : '<p class="urdfs-stu-muted mb-0">'
                . theme_urdfs_str('sui_aucun_partage') . '</p>') . '</section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

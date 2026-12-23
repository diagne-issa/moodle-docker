<?php
/**
 * URDFS - Report ou annulation d'une séance.
 *
 * - Intervenant(e) : demande de report (nouvelle date) ou d'annulation d'une séance à venir.
 * - Responsable pédagogique (ses formations) et administration : acceptation
 *   (l'emploi du temps est mis à jour, les étudiant(e)s sont prévenu(e)s) ou refus motivé.
 *
 *   /theme/urdfs/reports.php
 *   /theme/urdfs/reports.php?vue=historique
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\report;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$vue = optional_param('vue', '', PARAM_ALPHA);
$home = new moodle_url('/theme/urdfs/reports.php');
$PAGE->set_url(new moodle_url($home, array_filter(['vue' => $vue])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('rep_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;

// --- Actions ----------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'demander') {
        $d = optional_param('date', '', PARAM_RAW_TRIMMED);
        $h = optional_param('heure', '', PARAM_RAW_TRIMMED);
        $t = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && preg_match('/^(\d{1,2}):(\d{2})$/', $h, $n)
            ? make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], (int) $n[1], (int) $n[2]) : 0;
        $err = report::demander(required_param('creneauid', PARAM_INT), optional_param('type', '', PARAM_ALPHA), $t,
            optional_param('motif', '', PARAM_TEXT));
        redirect($home, $err ? theme_urdfs_str($err) : theme_urdfs_str('rep_envoyee'), null, $err ? $ko : $ok);
    }
    $r = $DB->get_record('local_urdfs_report', ['id' => required_param('rid', PARAM_INT)], '*', MUST_EXIST);
    if ($action === 'retirer') {
        report::retirer($r);
        redirect($home, theme_urdfs_str('rep_retiree'), null, $ok);
    }
    if ($action === 'accepter' || $action === 'refuser') {
        $err = report::decider($r, $action === 'accepter', optional_param('reponse', '', PARAM_TEXT));
        $msg = $err === null ? theme_urdfs_str('rep_traitee')
            : (get_string_manager()->string_exists($err, 'theme_urdfs') ? theme_urdfs_str($err) : $err);
        redirect($home, $msg, null, $err ? $ko : $ok);
    }
    redirect($home);
}

// --- Affichage --------------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$quand = fn(int $t) => '<span class="text-nowrap">' . userdate($t, '%a %d %b %Y') . '</span> <span class="text-nowrap">'
    . userdate($t, '%H:%M') . '</span>';
$cours = fn(stdClass $c) => '<div class="urdfs-exam-cours"><strong>' . s($c->idnumber ?: $c->shortname) . '</strong> <span class="urdfs-stu-muted">'
    . format_string($c->fullname) . '</span></div>';
$cls = ['soumise' => 'is-fiche-signee', 'acceptee' => 'is-camp-ouverte', 'refusee' => 'is-dec-ajourne', 'retiree' => 'is-camp-terminee'];
$badge = fn(string $st) => '<span class="urdfs-recl-st ' . $cls[$st] . '">' . theme_urdfs_str('rep_st_' . $st) . '</span>';
$objet = fn(stdClass $r) => '<strong>' . theme_urdfs_str('rep_type_' . $r->type) . '</strong><small class="d-block">'
    . $quand((int) $r->anciendebut) . ($r->type === 'report' ? ' → ' . $quand((int) $r->nouveaudebut) : '') . '</small>'
    . '<small class="d-block urdfs-stu-muted">' . s($r->motif) . '</small>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-rep">';

// Intervenant(e).
$seances = report::mes_seances((int) $USER->id);
$miennes = report::liste(['r.userid = :u'], ['u' => $USER->id], 50);
if ($seances || $miennes) {
    if ($seances) {
        $opts = implode('', array_map(fn($c) => '<option value="' . $c->id . '">' . s(userdate((int) $c->timestart,
            get_string('strftimedatetimeshort', 'langconfig')) . ' · ' . ($c->idnumber ?: $c->shortname) . ' · ' . $c->type) . '</option>',
            $seances));
        $demain = usergetmidnight(time() + 7 * DAYSECS) + 8 * HOURSECS;
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('rep_demander') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('rep_demander_desc') . '</p>'
            . '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess . $hidden(['action' => 'demander'])
            . '<label class="urdfs-exam-span2">' . theme_urdfs_str('rep_seance') . '<select name="creneauid" class="form-select" required>'
            . $opts . '</select></label>'
            . '<label>' . theme_urdfs_str('rep_type') . '<select name="type" class="form-select"><option value="report">'
            . theme_urdfs_str('rep_type_report') . '</option><option value="annulation">' . theme_urdfs_str('rep_type_annulation')
            . '</option></select></label>'
            . '<label>' . theme_urdfs_str('rep_nouvelle_date') . '<input type="date" name="date" class="form-control" value="'
            . userdate($demain, '%Y-%m-%d', 99, false) . '"></label>'
            . '<label>' . theme_urdfs_str('exam_heure') . '<input type="time" name="heure" class="form-control" value="08:00"></label>'
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('rep_motif') . '<textarea name="motif" rows="2" class="form-control"'
            . ' maxlength="1000" required></textarea></label>'
            . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('rep_envoyer')
            . '</button></div></form></section>';
    }
    $rows = array_map(fn($r) => [$cours($r), $objet($r), $badge($r->statut) . ($r->reponse ? '<small class="d-block">'
        . s($r->reponse) . '</small>' : ''), $r->statut === 'soumise' ? '<form method="post" action="' . $home->out() . '">' . $sess
        . $hidden(['action' => 'retirer', 'rid' => $r->id]) . '<button class="btn btn-sm btn-link text-danger">' . theme_urdfs_str('rep_retirer')
        . '</button></form>' : ''], array_values($miennes));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('rep_mes') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('rep_objet'), theme_urdfs_str('fiche_statut'), ''], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('rep_aucune') . '</p>') . '</section>';
}

// Responsable / administration.
if (report::gestionnaire()) {
    $liste = $vue === 'historique'
        ? array_filter(report::liste(["r.statut <> 'soumise'"]), fn($r) => report::peut_traiter((int) $r->courseid))
        : report::a_traiter();
    $nav = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top"><a class="' . ($vue === '' ? 'is-on' : '') . '" href="' . $home->out() . '">'
        . theme_urdfs_str('rep_tab_traiter') . ' <span class="urdfs-tab-n">' . count(report::a_traiter()) . '</span></a><a class="'
        . ($vue === 'historique' ? 'is-on' : '') . '" href="' . (new moodle_url($home, ['vue' => 'historique']))->out() . '">'
        . theme_urdfs_str('rep_tab_historique') . '</a></nav>';
    $rows = [];
    foreach ($liste as $r) {
        $actions = $r->statut === 'soumise'
            ? '<form method="post" action="' . $home->out() . '" class="urdfs-dem-form">' . $sess . $hidden(['rid' => $r->id])
                . '<input type="text" name="reponse" class="form-control form-control-sm" maxlength="500" placeholder="'
                . s(theme_urdfs_str('rep_reponse_ph')) . '">'
                . '<button class="btn btn-sm btn-primary" name="action" value="accepter">' . theme_urdfs_str('rep_accepter') . '</button>'
                . '<button class="btn btn-sm btn-outline-danger" name="action" value="refuser">' . theme_urdfs_str('rep_refuser') . '</button></form>'
            : ($r->reponse ? '<small>' . s($r->reponse) . '</small>' : '');
        $rows[] = ['<strong>' . s(core_text::strtoupper($r->lastname)) . '</strong> ' . s($r->firstname), $cours($r), $objet($r),
            $badge($r->statut), $actions];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('rep_equipe') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('rep_equipe_desc') . '</p>' . $nav
        . ($rows ? $table([theme_urdfs_str('rep_intervenant'), theme_urdfs_str('abs_cours'), theme_urdfs_str('rep_objet'),
            theme_urdfs_str('fiche_statut'), ''], $rows) : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('rep_aucune') . '</p>')
        . '</section>';
}
if (!$seances && !$miennes && !report::gestionnaire()) {
    $out .= '<section class="urdfs-edt-card"><p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('rep_aucune_seance') . '</p></section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

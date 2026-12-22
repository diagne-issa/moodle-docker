<?php
/**
 * URDFS - Évaluation des enseignements.
 *
 * - Étudiant(e) : cours à évaluer pendant une campagne, questionnaire anonyme.
 * - Responsable pédagogique (ses formations) et administration : campagnes
 *   (ouvrir, fermer), participation, résultats.
 * - Enseignant(e) : résultats de ses cours, après la clôture.
 *
 *   /theme/urdfs/evaluations.php
 *   /theme/urdfs/evaluations.php?campagne=<id>&courseid=<id>&repondre=1   questionnaire
 *   /theme/urdfs/evaluations.php?campagne=<id>                            participation
 *   /theme/urdfs/evaluations.php?campagne=<id>&courseid=<id>              résultats
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\evaluation;
use local_urdfs\reclamation;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$campagneid = optional_param('campagne', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$repondre = optional_param('repondre', 0, PARAM_BOOL);

$home = new moodle_url('/theme/urdfs/evaluations.php');
$PAGE->set_url(new moodle_url($home, array_filter(['campagne' => $campagneid, 'courseid' => $courseid, 'repondre' => $repondre])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('eval_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$gestion = evaluation::gestionnaire();

// --- Actions ------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'repondre') {
        $notes = [];
        foreach (evaluation::QUESTIONS as $q) {
            $notes[$q] = optional_param('q_' . $q, 0, PARAM_INT);
        }
        $err = evaluation::repondre($campagneid, $courseid, $notes, optional_param('forts', '', PARAM_TEXT),
            optional_param('ameliorer', '', PARAM_TEXT));
        if ($err === 'eval_err_incomplet') {
            redirect(new moodle_url($home, ['campagne' => $campagneid, 'courseid' => $courseid, 'repondre' => 1]),
                theme_urdfs_str($err), null, $ko);
        }
        redirect($home, theme_urdfs_str($err ?? 'eval_merci'), null, $err ? $ko : $ok);
    }
    if ($action === 'ouvrir' && $gestion) {
        $catid = required_param('categoryid', PARAM_INT);
        $debut = strtotime(optional_param('debut', '', PARAM_RAW_TRIMMED) . ' 00:00');
        $fin = strtotime(optional_param('fin', '', PARAM_RAW_TRIMMED) . ' 23:59:59');
        $err = null;
        if (!evaluation::peut_gerer($catid)) {
            $err = 'recl_err_perimetre';
        } else if (!$debut || !$fin || $fin <= $debut || $fin < time()) {
            $err = 'recl_err_dates';
        }
        if (!$err) {
            $c = (object) ['categoryid' => $catid, 'timestart' => $debut, 'timeend' => $fin, 'annoncee' => 0,
                'usercreated' => $USER->id, 'timecreated' => time()];
            $c->id = $DB->insert_record('local_urdfs_eval_campagne', $c);
            if (evaluation::etat($c) === 'ouverte') {
                evaluation::annoncer($c);
            }
        }
        redirect(new moodle_url($home, [], 'campagnes'), theme_urdfs_str($err ?? 'eval_camp_ouverte'), null, $err ? $ko : $ok);
    }
    if ($action === 'fermer' && $gestion) {
        $c = $DB->get_record('local_urdfs_eval_campagne', ['id' => required_param('cid', PARAM_INT)], '*', MUST_EXIST);
        if (evaluation::peut_gerer((int) $c->categoryid)) {
            $DB->set_field('local_urdfs_eval_campagne', 'timeend', min((int) $c->timeend, time() - 1), ['id' => $c->id]);
        }
        redirect(new moodle_url($home, [], 'campagnes'), theme_urdfs_str('eval_camp_fermee'), null, $ok);
    }
    redirect($home);
}

// --- Affichage -----------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$cours = fn(stdClass $c) => '<strong>' . s($c->idnumber ?: $c->shortname) . '</strong> <span class="urdfs-stu-muted">'
    . format_string($c->fullname) . '</span>';
$jour = fn(int $t) => '<span class="text-nowrap">' . userdate($t, get_string('strftimedatefullshort')) . '</span>';
$etatbadge = fn(stdClass $c) => '<span class="urdfs-recl-st is-camp-' . evaluation::etat($c) . '">'
    . theme_urdfs_str('recl_camp_' . evaluation::etat($c)) . '</span>';
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('eval_retour') . '</a></p>';
$moy = fn(?float $m) => $m === null ? '–' : str_replace('.', ',', sprintf('%.1f', $m));
$campagne = $campagneid ? $DB->get_record('local_urdfs_eval_campagne', ['id' => $campagneid], '*', MUST_EXIST) : null;

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-eval">';

if ($campagne && $courseid && $repondre) {
    // --- Questionnaire -----------------------------------------------------------
    $x = null;
    foreach (evaluation::a_evaluer((int) $USER->id) as $item) {
        if ((int) $item->campagne->id === $campagneid && (int) $item->course->id === $courseid && !$item->fait) {
            $x = $item;
        }
    }
    if (!$x) {
        redirect($home, theme_urdfs_str('eval_err_ferme'), null, $ko);
    }
    $lignes = '';
    foreach (evaluation::QUESTIONS as $i => $q) {
        $choix = '';
        for ($n = 1; $n <= evaluation::ECHELLE; $n++) {
            $choix .= '<label class="urdfs-eval-c"><input type="radio" name="q_' . $q . '" value="' . $n . '" required>'
                . '<span>' . theme_urdfs_str('eval_echelle_' . $n) . '</span></label>';
        }
        $lignes .= '<fieldset class="urdfs-eval-q"><legend><span class="urdfs-eval-n">' . ($i + 1) . '</span>'
            . theme_urdfs_str('eval_q_' . $q) . '</legend><div class="urdfs-eval-choix">' . $choix . '</div></fieldset>';
    }
    $out .= $back . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('eval_form_titre') . '</h3>'
        . '<div class="urdfs-recl-sujet"><span class="urdfs-recl-k">' . theme_urdfs_str('abs_cours') . '</span><span>' . $cours($x->course)
        . '</span><span class="urdfs-recl-k">' . theme_urdfs_str('eval_jusquau') . '</span><strong>' . $jour((int) $x->campagne->timeend)
        . '</strong></div><p class="urdfs-eval-anon"><i class="fa-solid fa-user-secret me-1" aria-hidden="true"></i>'
        . theme_urdfs_str('eval_anonyme', evaluation::min_reponses()) . '</p>'
        . '<form method="post" action="' . $home->out() . '">' . $sess
        . $hidden(['action' => 'repondre', 'campagne' => $campagneid, 'courseid' => $courseid]) . $lignes
        . '<div class="urdfs-recl-form mt-3"><label>' . theme_urdfs_str('eval_forts') . '<textarea name="forts" rows="3" class="form-control"'
        . ' maxlength="2000"></textarea></label><label>' . theme_urdfs_str('eval_ameliorer') . '<textarea name="ameliorer" rows="3"'
        . ' class="form-control" maxlength="2000"></textarea></label>'
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('eval_envoyer')
        . '</button><a class="btn btn-outline-secondary" href="' . $home->out() . '">' . get_string('cancel') . '</a></div></div>'
        . '</form></section>';

} else if ($campagne && $courseid) {
    // --- Résultats d'un cours ------------------------------------------------------
    $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname, shortname, idnumber', MUST_EXIST);
    if (!evaluation::peut_voir_resultats($courseid)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
    }
    $res = evaluation::resultats($campagneid, $courseid);
    $out .= $back . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('eval_resultats') . '</h3>'
        . '<div class="urdfs-recl-sujet"><span class="urdfs-recl-k">' . theme_urdfs_str('abs_cours') . '</span><span>' . $cours($course)
        . '</span><span class="urdfs-recl-k">' . theme_urdfs_str('eval_campagne') . '</span><span>'
        . s(reclamation::libelle_categorie((int) $campagne->categoryid)) . ' · ' . $jour((int) $campagne->timestart) . ' – '
        . $jour((int) $campagne->timeend) . ' ' . $etatbadge($campagne) . '</span></div>';
    if (!evaluation::publiable($campagne, $res->n)) {
        $out .= '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str(evaluation::etat($campagne) !== 'terminee' ? 'eval_attente_fin'
            : 'eval_trop_peu', (object) ['n' => $res->n, 'min' => evaluation::min_reponses()]) . '</p></section>';
    } else {
        $barres = '';
        foreach ($res->questions as $q => $r) {
            $accord = $r->n ? round(($r->rep[3] + $r->rep[4]) / $r->n * 100) : 0;
            $barres .= '<div class="urdfs-eval-r"><div class="urdfs-eval-rq">' . theme_urdfs_str('eval_q_' . $q) . '</div>'
                . '<div class="urdfs-eval-bar"><span style="width:' . ($r->moy ? round($r->moy / evaluation::ECHELLE * 100) : 0) . '%">'
                . '</span></div><div class="urdfs-eval-rv"><strong>' . $moy($r->moy) . '</strong> / ' . evaluation::ECHELLE
                . '<small>' . theme_urdfs_str('eval_accord', $accord) . '</small></div></div>';
        }
        $liste = fn(array $l) => $l ? '<ul class="urdfs-eval-com">' . implode('', array_map(fn($t) => '<li>' . nl2br(s($t)) . '</li>', $l))
            . '</ul>' : '<p class="urdfs-stu-muted">–</p>';
        $out .= '<div class="urdfs-abs-kpis is-3"><div class="urdfs-abs-kpi is-e"><strong>' . $moy($res->global) . '<small> / '
            . evaluation::ECHELLE . '</small></strong><span>' . theme_urdfs_str('eval_moy_generale') . '</span></div>'
            . '<div class="urdfs-abs-kpi"><strong>' . $res->n . '</strong><span>' . theme_urdfs_str('eval_nb_reponses') . '</span></div>'
            . '<div class="urdfs-abs-kpi"><strong>' . $moy($res->questions['global']->moy) . '<small> / ' . evaluation::ECHELLE
            . '</small></strong><span>' . theme_urdfs_str('eval_q_global') . '</span></div></div>'
            . '<div class="urdfs-eval-rs">' . $barres . '</div>'
            . '<div class="urdfs-eval-coms"><div><h4 class="urdfs-recl-h">' . theme_urdfs_str('eval_forts') . '</h4>' . $liste($res->forts)
            . '</div><div><h4 class="urdfs-recl-h">' . theme_urdfs_str('eval_ameliorer') . '</h4>' . $liste($res->ameliorer) . '</div></div>'
            . '</section>';
    }

} else if ($campagne) {
    // --- Participation d'une campagne ------------------------------------------------
    if (!evaluation::est_admin() && !evaluation::peut_gerer((int) $campagne->categoryid)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
    }
    $rows = [];
    $tot = [0, 0];
    foreach (evaluation::participation($campagne) as $c) {
        $pct = $c->inscrits ? round($c->reponses / $c->inscrits * 100) : 0;
        $tot[0] += $c->reponses;
        $tot[1] += $c->inscrits;
        $rows[] = [$cours($c), $c->reponses . ' / ' . $c->inscrits,
            '<span class="urdfs-abs-jauge"><span style="width:' . $pct . '%"></span></span>' . $pct . ' %',
            evaluation::publiable($campagne, $c->reponses)
                ? '<a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url($home, ['campagne' => $campagne->id,
                    'courseid' => $c->id]))->out() . '">' . theme_urdfs_str('eval_voir_resultats') . '</a>'
                : '<span class="urdfs-stu-muted small">' . theme_urdfs_str(evaluation::etat($campagne) !== 'terminee'
                    ? 'eval_en_cours' : 'eval_trop_peu_court') . '</span>'];
    }
    $out .= $back . '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">'
        . s(reclamation::libelle_categorie((int) $campagne->categoryid)) . '</h3>' . $etatbadge($campagne) . '</div>'
        . '<p class="urdfs-stu-muted">' . $jour((int) $campagne->timestart) . ' – ' . $jour((int) $campagne->timeend) . ' · '
        . theme_urdfs_str('eval_taux', (object) ['n' => $tot[0], 'total' => $tot[1],
            'pct' => $tot[1] ? round($tot[0] / $tot[1] * 100) : 0]) . '</p>'
        . ($rows ? $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('eval_nb_reponses'), theme_urdfs_str('eval_participation'), ''],
            $rows) : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('eval_aucun_cours') . '</p>') . '</section>';

} else {
    // --- Accueil ---------------------------------------------------------------------
    $items = evaluation::a_evaluer((int) $USER->id);
    $enseigne = array_filter(enrol_get_users_courses($USER->id, true, 'id'),
        fn($c) => $c->id != SITEID && has_capability('moodle/grade:edit', context_course::instance($c->id)));
    if ($items || (!$gestion && !$enseigne)) {
        $cartes = '';
        foreach ($items as $x) {
            $cartes .= '<div class="urdfs-eval-card' . ($x->fait ? ' is-done' : '') . '"><div>' . $cours($x->course)
                . '<small class="d-block urdfs-stu-muted">' . theme_urdfs_str('eval_jusquau') . ' ' . $jour((int) $x->campagne->timeend)
                . '</small></div>' . ($x->fait
                    ? '<span class="urdfs-recl-st is-j-accepte"><i class="fa-solid fa-check me-1" aria-hidden="true"></i>'
                        . theme_urdfs_str('eval_fait') . '</span>'
                    : '<a class="btn btn-sm btn-primary" href="' . (new moodle_url($home, ['campagne' => $x->campagne->id,
                        'courseid' => $x->course->id, 'repondre' => 1]))->out() . '">' . theme_urdfs_str('eval_evaluer') . '</a>')
                . '</div>';
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('eval_mes_cours') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('eval_intro', evaluation::min_reponses()) . '</p>'
            . ($cartes ?: '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('eval_aucune') . '</p>') . '</section>';
    }

    if ($enseigne) {
        // Retours sur mes cours : campagnes terminées qui couvrent mes cours.
        $rows = [];
        foreach ($DB->get_records_select('local_urdfs_eval_campagne', 'timestart <= ?', [time()], 'timeend DESC', '*', 0, 50) as $c) {
            foreach (evaluation::cours_de((int) $c->categoryid) as $course) {
                if (!isset($enseigne[$course->id])) {
                    continue;
                }
                $n = $DB->count_records('local_urdfs_eval_reponse', ['campagneid' => $c->id, 'courseid' => $course->id]);
                $rows[] = [$cours($course), $jour((int) $c->timestart) . ' – ' . $jour((int) $c->timeend), $etatbadge($c), $n,
                    evaluation::publiable($c, $n) ? '<a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url($home,
                        ['campagne' => $c->id, 'courseid' => $course->id]))->out() . '">' . theme_urdfs_str('eval_voir_resultats') . '</a>'
                        : '<span class="urdfs-stu-muted small">' . theme_urdfs_str(evaluation::etat($c) !== 'terminee' ? 'eval_en_cours'
                            : 'eval_trop_peu_court') . '</span>'];
            }
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('eval_mes_retours') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('eval_mes_retours_desc', evaluation::min_reponses()) . '</p>'
            . ($rows ? $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('eval_periode'), theme_urdfs_str('fiche_statut'),
                theme_urdfs_str('eval_nb_reponses'), ''], $rows)
                : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('eval_aucun_retour') . '</p>') . '</section>';
    }

    if ($gestion || evaluation::est_admin()) {
        // Campagnes : ouvrir, suivre, fermer.
        $scope = is_siteadmin() ? null : reclamation::perimetre_responsable();
        $voir = evaluation::est_admin() ? null : $scope;
        $cats = $DB->get_records_select('course_categories', 'depth BETWEEN 3 AND 5', null, 'sortorder', 'id, depth');
        $opts = '';
        foreach ($cats as $c) {
            if ($scope === null || in_array((int) $c->id, $scope, true)) {
                $opts .= '<option value="' . $c->id . '">' . s(reclamation::libelle_categorie((int) $c->id)) . '</option>';
            }
        }
        $rows = [];
        foreach ($DB->get_records('local_urdfs_eval_campagne', null, 'timeend DESC', '*', 0, 50) as $c) {
            if ($voir !== null && !in_array((int) $c->categoryid, $voir, true)) {
                continue;
            }
            $n = $DB->count_records('local_urdfs_eval_reponse', ['campagneid' => $c->id]);
            $rows[] = ['<a href="' . (new moodle_url($home, ['campagne' => $c->id]))->out() . '">'
                . s(reclamation::libelle_categorie((int) $c->categoryid)) . '</a>', $jour((int) $c->timestart), $jour((int) $c->timeend),
                $etatbadge($c), $n, (evaluation::etat($c) !== 'terminee' && evaluation::peut_gerer((int) $c->categoryid)
                    ? '<form method="post" action="' . $home->out() . '">' . $sess . $hidden(['action' => 'fermer', 'cid' => $c->id])
                        . '<button class="btn btn-sm btn-link text-danger">' . theme_urdfs_str('recl_camp_fermer') . '</button></form>' : '')];
        }
        $out .= '<section class="urdfs-edt-card" id="campagnes"><h3>' . theme_urdfs_str('eval_campagnes') . '</h3>'
            . '<p class="urdfs-stu-muted">' . theme_urdfs_str('eval_campagnes_desc', evaluation::min_reponses()) . '</p>'
            . ($opts ? '<form method="post" action="' . $home->out() . '" class="urdfs-edt-form">' . $sess . $hidden(['action' => 'ouvrir'])
                . '<label class="flex-grow-1">' . theme_urdfs_str('recl_camp_pour') . '<select name="categoryid" class="form-select" required>'
                . $opts . '</select></label>'
                . '<label>' . theme_urdfs_str('recl_camp_debut') . '<input type="date" name="debut" class="form-control" required value="'
                . date('Y-m-d') . '"></label>'
                . '<label>' . theme_urdfs_str('recl_camp_fin') . '<input type="date" name="fin" class="form-control" required value="'
                . date('Y-m-d', time() + 14 * DAYSECS) . '"></label>'
                . '<button class="btn btn-primary">' . theme_urdfs_str('eval_camp_ouvrir') . '</button></form>' : '')
            . ($rows ? $table([theme_urdfs_str('recl_camp_pour'), theme_urdfs_str('recl_camp_debut'), theme_urdfs_str('recl_camp_fin'),
                theme_urdfs_str('fiche_statut'), theme_urdfs_str('eval_nb_reponses'), ''], $rows)
                : '<p class="urdfs-stu-muted mb-0 mt-3">' . theme_urdfs_str('eval_aucune_campagne') . '</p>') . '</section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

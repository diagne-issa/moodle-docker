<?php
/**
 * URDFS - Absences et justificatifs.
 *
 * - Étudiant(e) : ses absences, retards et absences excusées séance par séance,
 *   et le dépôt d'un justificatif (motif, explication, preuves) jusqu'à
 *   48 h après la fin de la séance (réglage local_urdfs/justif_delai).
 * - Enseignant(e)s, responsables pédagogiques, administration : justificatifs
 *   à traiter ; accepté, la séance passe en « Excusé » dans la feuille de présence.
 *
 *   /theme/urdfs/absences.php[?justifier=<séance>|?id=<justificatif>|?vue=traites]
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\assiduite;
use local_urdfs\justificatif;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$syscontext = context_system::instance();

$id = optional_param('id', 0, PARAM_INT);
$justifier = optional_param('justifier', 0, PARAM_INT);
$vue = optional_param('vue', '', PARAM_ALPHA);
$equipe = justificatif::est_equipe();

$home = new moodle_url('/theme/urdfs/absences.php');
$PAGE->set_url(new moodle_url($home, array_filter(['id' => $id, 'justifier' => $justifier, 'vue' => $vue])));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('abs_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$load = function (int $jid) use ($DB): stdClass {
    $j = $DB->get_record('local_urdfs_justif', ['id' => $jid], '*', MUST_EXIST);
    if (!justificatif::peut_voir($j)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:config', 'nopermissions', '');
    }
    return $j;
};

// --- Actions ------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'deposer') {
        $sid = required_param('sessionid', PARAM_INT);
        // Preuves à retirer (modification d'un justificatif encore en attente).
        $row = justificatif::ligne((int) $USER->id, $sid);
        if ($row && $row->j && justificatif::peut_deposer($row)) {
            foreach (optional_param_array('retirer', [], PARAM_INT) as $fid) {
                justificatif::retirer_fichier((int) $row->j->id, (int) $fid);
            }
        }
        $res = justificatif::enregistrer($sid, optional_param('motif', '', PARAM_ALPHA),
            trim(optional_param('commentaire', '', PARAM_TEXT)));
        if (is_string($res)) {
            redirect(new moodle_url($home, ['justifier' => $sid]), theme_urdfs_str($res), null, $ko);
        }
        redirect($home, theme_urdfs_str('abs_depose'), null, $ok);
    }
    if ($action === 'decider') {
        $j = $load(required_param('jid', PARAM_INT));
        $err = justificatif::decider($j, optional_param('decision', '', PARAM_ALPHA),
            trim(optional_param('reponse', '', PARAM_TEXT)));
        redirect($err ? new moodle_url($home, ['id' => $j->id]) : $home,
            theme_urdfs_str($err ?? 'abs_decide_' . optional_param('decision', '', PARAM_ALPHA)), null, $err ? $ko : $ok);
    }
}

// --- Affichage -----------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
// Statut de présence (A, R, E) et statut du justificatif, en badges.
$presence = fn(string $acr) => '<span class="urdfs-recl-st is-abs-' . strtolower($acr) . '">' . theme_urdfs_str('abs_st_' . $acr) . '</span>';
$badge = fn(string $st) => '<span class="urdfs-recl-st is-j-' . $st . '">' . theme_urdfs_str('abs_j_' . $st) . '</span>';
$seance = fn(stdClass $r) => '<span class="text-nowrap">' . userdate($r->sessdate, get_string('strftimedatefullshort')) . '</span> '
    . '<span class="urdfs-stu-muted text-nowrap">' . userdate($r->sessdate, '%H:%M') . ' – '
    . userdate($r->sessdate + $r->duration, '%H:%M') . '</span>';
$cours = fn(stdClass $r) => '<strong>' . s($r->code) . '</strong> <span class="urdfs-stu-muted">' . format_string($r->cours) . '</span>';
$date = fn(int $t) => userdate($t, get_string('strftimedatetimeshort'));
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('abs_retour') . '</a></p>';
$pjs = function (int $jid): string {
    $h = '';
    foreach (justificatif::fichiers($jid) as $f) {
        $h .= '<a class="urdfs-recl-pj" href="' . justificatif::url_fichier($f)->out() . '"><i class="fa-solid fa-paperclip"'
            . ' aria-hidden="true"></i>' . s($f->get_filename()) . '</a>';
    }
    return $h;
};

// Onglets de l'équipe : justificatifs à traiter, traités, assiduité.
$onglets = function (string $actif) use ($home): string {
    $h = '';
    foreach (['' => 'abs_a_traiter', 'traites' => 'abs_traites', 'suivi' => 'abs_suivi'] as $v => $k) {
        $h .= '<a class="' . ($v === $actif ? 'is-on' : '') . '" href="' . (new moodle_url($home, $v ? ['vue' => $v] : []))->out()
            . '">' . theme_urdfs_str($k) . '</a>';
    }
    return '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">' . $h . '</nav>';
};

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-abs">';

if ($justifier) {
    // --- Formulaire : justifier une absence ou un retard --------------------------
    $row = justificatif::ligne((int) $USER->id, $justifier);
    if (!$row || !justificatif::peut_deposer($row)) {
        redirect($home, theme_urdfs_str('abs_err_delai'), null, $ko);
    }
    $j = $row->j;
    $opts = '';
    foreach (justificatif::MOTIFS as $m) {
        $opts .= '<option value="' . $m . '"' . (($j->motif ?? '') === $m ? ' selected' : '') . '>'
            . theme_urdfs_str('abs_motif_' . $m) . '</option>';
    }
    $files = '';
    if ($j) {
        foreach (justificatif::fichiers((int) $j->id) as $f) {
            $files .= '<label class="urdfs-recl-pjrm"><input type="checkbox" name="retirer[]" value="' . $f->get_id() . '"> '
                . theme_urdfs_str('recl_retirer') . ' <a href="' . justificatif::url_fichier($f)->out() . '">'
                . s($f->get_filename()) . '</a></label>';
        }
    }
    $out .= $back . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str($j ? 'abs_modifier_titre' : 'abs_justifier_titre') . '</h3>'
        . '<div class="urdfs-recl-sujet"><span class="urdfs-recl-k">' . theme_urdfs_str('abs_cours') . '</span>' . $cours($row)
        . '<span class="urdfs-recl-k">' . theme_urdfs_str('abs_seance') . '</span><span>' . $seance($row) . ' ' . $presence($row->acronym)
        . '</span><span class="urdfs-recl-k">' . theme_urdfs_str('abs_limite') . '</span><strong>'
        . $date(justificatif::limite($row)) . '</strong></div>'
        . '<form method="post" enctype="multipart/form-data" action="' . $home->out() . '" class="urdfs-recl-form">' . $sess
        . $hidden(['action' => 'deposer', 'sessionid' => $row->sessionid])
        . '<label>' . theme_urdfs_str('abs_motif') . '<select name="motif" class="form-select" required><option value="">'
        . theme_urdfs_str('recl_choisir') . '</option>' . $opts . '</select></label><span></span>'
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('abs_commentaire')
        . '<textarea name="commentaire" class="form-control" rows="4" placeholder="' . s(theme_urdfs_str('abs_commentaire_ph')) . '">'
        . s($j->commentaire ?? '') . '</textarea></label>'
        . ($files ? '<div class="urdfs-recl-full">' . $files . '</div>' : '')
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('abs_preuve') . '<input type="file" name="pj[]" multiple class="form-control"'
        . ' accept=".' . implode(',.', justificatif::PJ_EXT) . '"' . ($j && justificatif::fichiers((int) $j->id) ? '' : ' required') . '>'
        . '<small class="urdfs-stu-muted">' . theme_urdfs_str('abs_preuve_aide', (object) ['n' => justificatif::PJ_MAX,
            'mo' => justificatif::PJ_TAILLE / 1048576, 'ext' => implode(', ', justificatif::PJ_EXT)]) . '</small></label>'
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str($j ? 'abs_enregistrer'
            : 'abs_envoyer') . '</button><a class="btn btn-outline-secondary" href="' . $home->out() . '">' . get_string('cancel')
        . '</a></div></form></section>';

} else if ($id) {
    // --- Fiche d'un justificatif (étudiant(e) ou équipe) --------------------------
    $j = $load($id);
    $s = $DB->get_record('attendance_sessions', ['id' => $j->sessionid], 'sessdate, duration', MUST_EXIST);
    $c = $DB->get_record('course', ['id' => $j->courseid], 'fullname, idnumber, shortname', MUST_EXIST);
    $r = (object) ['sessdate' => $s->sessdate, 'duration' => $s->duration, 'cours' => $c->fullname,
        'code' => $c->idnumber ?: $c->shortname];
    $auteur = core_user::get_user($j->userid);
    $mine = (int) $j->userid === (int) $USER->id;
    $dl = fn(string $k, string $v) => '<div><dt>' . theme_urdfs_str($k) . '</dt><dd>' . $v . '</dd></div>';
    $pj = $pjs((int) $j->id);
    $out .= $back . '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">' . theme_urdfs_str('abs_fiche')
        . '</h3>' . $badge($j->statut) . '</div><dl class="urdfs-recl-dl">'
        . (!$mine ? $dl('abs_etudiant', s(fullname($auteur))) : '')
        . $dl('abs_cours', $cours($r)) . $dl('abs_seance', $seance($r)) . $dl('abs_statut_depot', $presence($j->statutinitial))
        . $dl('abs_motif', s(theme_urdfs_str('abs_motif_' . $j->motif))) . $dl('abs_depose_le', $date((int) $j->timecreated))
        . '</dl>'
        . ($j->commentaire !== '' && $j->commentaire !== null ? '<h4 class="urdfs-recl-h">' . theme_urdfs_str('abs_commentaire')
            . '</h4><div class="urdfs-recl-text">' . nl2br(s($j->commentaire)) . '</div>' : '')
        . ($pj ? '<h4 class="urdfs-recl-h">' . theme_urdfs_str('abs_preuve') . '</h4><div class="urdfs-recl-pjs">' . $pj . '</div>' : '')
        . ($j->statut !== 'soumis' ? '<h4 class="urdfs-recl-h">' . theme_urdfs_str('abs_reponse') . '</h4><div class="urdfs-recl-text">'
            . ($j->reponse ? nl2br(s($j->reponse)) : '<span class="urdfs-stu-muted">–</span>') . '</div><p class="urdfs-stu-muted small">'
            . theme_urdfs_str('abs_traite_par', (object) ['qui' => s(fullname(core_user::get_user($j->traitepar))),
                'quand' => $date((int) $j->timetraite)]) . '</p>' : '');
    if ($j->statut === 'soumis' && justificatif::peut_traiter($j) && !$mine) {
        $out .= '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form mt-3">' . $sess
            . $hidden(['action' => 'decider', 'jid' => $j->id])
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('abs_reponse') . '<textarea name="reponse" class="form-control" rows="3"'
            . ' placeholder="' . s(theme_urdfs_str('abs_reponse_ph')) . '"></textarea></label>'
            . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary" name="decision" value="accepte">'
            . theme_urdfs_str('abs_accepter') . '</button><button class="btn btn-outline-danger" name="decision" value="refuse">'
            . theme_urdfs_str('abs_refuser') . '</button></div>'
            . '<p class="urdfs-recl-full urdfs-stu-muted small mb-0">' . theme_urdfs_str('abs_accepter_aide') . '</p></form>';
    }
    $out .= '</section>';

} else {
    // --- Accueil : mes absences (étudiant(e)) et justificatifs à traiter (équipe) --
    $mes = justificatif::absences((int) $USER->id);
    if (($mes || !$equipe) && $vue !== 'suivi') {
        $nb = ['A' => 0, 'R' => 0, 'E' => 0, 'attente' => 0];
        foreach ($mes as $r) {
            $nb[$r->acronym]++;
            if ($r->j && $r->j->statut === 'soumis') {
                $nb['attente']++;
            }
        }
        $kpi = fn(string $k, int $n, string $cls) => '<div class="urdfs-abs-kpi ' . $cls . '"><strong>' . $n . '</strong><span>'
            . theme_urdfs_str($k) . '</span></div>';
        $out .= '<p class="urdfs-cls-intro">' . theme_urdfs_str('abs_intro', justificatif::delai()) . '</p>'
            . '<div class="urdfs-abs-kpis">' . $kpi('abs_k_absences', $nb['A'], 'is-a') . $kpi('abs_k_retards', $nb['R'], 'is-r')
            . $kpi('abs_k_excusees', $nb['E'], 'is-e') . $kpi('abs_k_attente', $nb['attente'], 'is-w') . '</div>';
        $rows = [];
        foreach ($mes as $r) {
            if ($r->j) {
                $etat = '<a href="' . (new moodle_url($home, ['id' => $r->j->id]))->out() . '">' . $badge($r->j->statut) . '</a>'
                    . (justificatif::peut_deposer($r) ? ' <a class="small" href="' . (new moodle_url($home, ['justifier' => $r->sessionid]))->out()
                        . '">' . theme_urdfs_str('abs_modifier') . '</a>' : '');
            } else if (justificatif::peut_deposer($r)) {
                $etat = '<a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url($home, ['justifier' => $r->sessionid]))->out()
                    . '">' . theme_urdfs_str('abs_justifier') . '</a><span class="urdfs-stu-muted small d-block">'
                    . theme_urdfs_str('abs_jusquau', $date(justificatif::limite($r))) . '</span>';
            } else {
                $etat = '<span class="urdfs-stu-muted small">' . theme_urdfs_str($r->acronym === 'E' ? 'abs_deja_excuse'
                    : 'abs_delai_depasse') . '</span>';
            }
            $rows[] = [$seance($r), $cours($r), $presence($r->acronym), $etat];
        }
        // Par cours : absences comptées face aux seuils.
        $regles = assiduite::regles();
        $niveau = fn(int $n) => '<span class="urdfs-recl-st is-niv' . $n . '">' . theme_urdfs_str('abs_niv' . $n) . '</span>';
        $parcours = [];
        foreach (assiduite::compteurs(null, (int) $USER->id) as $c) {
            $course = $DB->get_record('course', ['id' => $c->courseid], 'fullname, idnumber, shortname');
            if (!$course) {
                continue;
            }
            $pct = min(100, round($c->points / $regles->alerte * 100));
            $parcours[] = [$cours((object) ['code' => $course->idnumber ?: $course->shortname, 'cours' => $course->fullname]),
                $c->absences, $c->retards, $c->excuses,
                '<span class="urdfs-abs-jauge is-niv' . $c->niveau . '"><span style="width:' . $pct . '%"></span></span>'
                . '<strong>' . $c->points . '</strong> <span class="urdfs-stu-muted">/ ' . $regles->alerte . '</span>',
                $niveau($c->niveau)];
        }
        $regle = theme_urdfs_str('abs_regle', (object) ['avert' => $regles->avert, 'alerte' => $regles->alerte,
            'retards' => $regles->retards ? theme_urdfs_str('abs_regle_retards', $regles->retards) : '']);
        if ($parcours) {
            $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('abs_parcours') . '</h3>'
                . '<p class="urdfs-stu-muted">' . $regle . '</p>'
                . $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('abs_k_absences'), theme_urdfs_str('abs_k_retards'),
                    theme_urdfs_str('abs_k_excusees'), theme_urdfs_str('abs_comptees'), ''], $parcours) . '</section>';
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('abs_mes') . '</h3>'
            . ($rows ? $table([theme_urdfs_str('abs_seance'), theme_urdfs_str('abs_cours'), theme_urdfs_str('abs_presence'),
                theme_urdfs_str('abs_justificatif')], $rows)
                : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('abs_aucune') . '</p>') . '</section>';
    }
    if ($equipe && $vue === 'suivi') {
        // --- Assiduité : étudiant(e)s au-delà des seuils, appels non faits ----
        $perimetre = assiduite::perimetre();
        $regles = assiduite::regles();
        $suivis = array_filter(assiduite::compteurs($perimetre), fn($c) => $c->niveau > 0);
        usort($suivis, fn($a, $b) => [$b->niveau, $b->points] <=> [$a->niveau, $a->points]);
        $manquants = assiduite::appels_manquants($perimetre);
        $niveau = fn(int $n) => '<span class="urdfs-recl-st is-niv' . $n . '">' . theme_urdfs_str('abs_niv' . $n) . '</span>';
        $courses = [];
        $rows = [];
        foreach ($suivis as $c) {
            $courses[$c->courseid] ??= $DB->get_record('course', ['id' => $c->courseid], 'id, fullname, idnumber, shortname');
            $u = core_user::get_user($c->userid);
            if (!$u || !$courses[$c->courseid]) {
                continue;
            }
            $co = $courses[$c->courseid];
            $rows[] = ['<a href="' . (new moodle_url('/user/view.php', ['id' => $u->id, 'course' => $co->id]))->out() . '">'
                . s(fullname($u)) . '</a>', $cours((object) ['code' => $co->idnumber ?: $co->shortname, 'cours' => $co->fullname]),
                $c->absences, $c->retards, $c->excuses, '<strong>' . $c->points . '</strong>', $niveau($c->niveau)];
        }
        $mrows = [];
        foreach ($manquants as $m) {
            $mrows[] = [$seance($m), $cours($m), '<a class="btn btn-sm btn-outline-primary" href="'
                . (new moodle_url('/mod/attendance/take.php', ['id' => $m->cmid, 'sessionid' => $m->sessionid, 'grouptype' => 0]))->out()
                . '">' . theme_urdfs_str('abs_faire_appel') . '</a>'];
        }
        $nb2 = count(array_filter($suivis, fn($c) => $c->niveau === 2));
        $kpi = fn(string $k, int $n, string $cls) => '<div class="urdfs-abs-kpi ' . $cls . '"><strong>' . $n . '</strong><span>'
            . theme_urdfs_str($k) . '</span></div>';
        $out .= $onglets('suivi')
            . '<div class="urdfs-abs-kpis is-3">' . $kpi('abs_k_alertes', $nb2, 'is-a') . $kpi('abs_k_avert', count($suivis) - $nb2, 'is-r')
            . $kpi('abs_k_manquants', count($manquants), 'is-w') . '</div>'
            . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('abs_suivi') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('abs_suivi_desc') . ' ' . theme_urdfs_str('abs_regle', (object) ['avert' => $regles->avert,
                'alerte' => $regles->alerte, 'retards' => $regles->retards ? theme_urdfs_str('abs_regle_retards', $regles->retards) : ''])
            . '</p>' . ($rows ? $table([theme_urdfs_str('abs_etudiant'), theme_urdfs_str('abs_cours'), theme_urdfs_str('abs_k_absences'),
                theme_urdfs_str('abs_k_retards'), theme_urdfs_str('abs_k_excusees'), theme_urdfs_str('abs_comptees'), ''], $rows)
                : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('abs_suivi_aucun') . '</p>') . '</section>'
            . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('abs_manquants') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('abs_manquants_desc') . '</p>'
            . ($mrows ? $table([theme_urdfs_str('abs_seance'), theme_urdfs_str('abs_cours'), ''], $mrows)
                : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('abs_manquants_aucun') . '</p>') . '</section>';
    } else if ($equipe) {
        $traites = $vue === 'traites';
        $liste = justificatif::a_traiter($traites ? ['accepte', 'refuse'] : ['soumis'], 100);
        $rows = [];
        foreach ($liste as $j) {
            $voir = (new moodle_url($home, ['id' => $j->id]))->out();
            $rows[] = ['<a href="' . $voir . '">' . s($j->etudiant) . '</a>', $cours($j), $seance($j), $presence($j->statutinitial),
                s(theme_urdfs_str('abs_motif_' . $j->motif)), '<span class="text-nowrap">' . $date((int) $j->timecreated) . '</span>',
                $traites ? $badge($j->statut) : '<a class="btn btn-sm btn-primary" href="' . $voir . '">' . theme_urdfs_str('abs_examiner') . '</a>'];
        }
        $out .= $onglets($traites ? 'traites' : '')
            . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('abs_equipe') . '</h3>'
            . '<p class="urdfs-stu-muted">' . theme_urdfs_str('abs_equipe_desc') . '</p>'
            . ($rows ? $table([theme_urdfs_str('abs_etudiant'), theme_urdfs_str('abs_cours'), theme_urdfs_str('abs_seance'),
                theme_urdfs_str('abs_presence'), theme_urdfs_str('abs_motif'), theme_urdfs_str('abs_depose_le'), ''], $rows)
                : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str($traites ? 'abs_aucun_traite' : 'abs_aucun_a_traiter') . '</p>')
            . '</section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

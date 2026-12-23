<?php
/**
 * URDFS - Examens.
 *
 * - Étudiant(e) : ses épreuves (sessions publiées) et sa convocation (PDF).
 * - Enseignant(e) : épreuves de ses cours, liste d'émargement (PDF), saisie des notes.
 * - Responsable pédagogique (ses formations) et administration : sessions,
 *   épreuves, contrôles de chevauchement, publication des convocations, suivi
 *   de la saisie, relance et verrouillage des notes.
 *
 *   /theme/urdfs/examens.php
 *   /theme/urdfs/examens.php?session=<id>                 une session
 *   /theme/urdfs/examens.php?session=<id>&epreuve=<id>    modifier une épreuve
 *   /theme/urdfs/examens.php?pdf=convocation&session=<id>
 *   /theme/urdfs/examens.php?pdf=emargement&epreuve=<id>
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\evaluation;
use local_urdfs\examen;
use local_urdfs\reclamation;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$sessionid = optional_param('session', 0, PARAM_INT);
$epreuveid = optional_param('epreuve', 0, PARAM_INT);
$pdf = optional_param('pdf', '', PARAM_ALPHA);

$home = new moodle_url('/theme/urdfs/examens.php');
$PAGE->set_url(new moodle_url($home, array_filter(['session' => $sessionid, 'epreuve' => $epreuveid])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('exam_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$nopermission = fn() => new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');

/** Horodatage depuis une date (AAAA-MM-JJ) et une heure (HH:MM), dans le fuseau de l'utilisateur. */
$horodatage = function(string $date, string $heure = '00:00'): int {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d) || !preg_match('/^(\d{1,2}):(\d{2})$/', $heure, $h)) {
        return 0;
    }
    return make_timestamp((int) $d[1], (int) $d[2], (int) $d[3], (int) $h[1], (int) $h[2]);
};

// --- Documents PDF -----------------------------------------------------------------
if ($pdf === 'convocation') {
    $s = examen::session($sessionid);
    $mes = array_filter(examen::mes_epreuves((int) $USER->id), fn($e) => (int) $e->sessionid === (int) $s->id);
    if (!$s->publiee || !$mes) {
        throw $nopermission();
    }
    (new \local_urdfs\examen_pdf())->convocation($USER, $s, $mes, clean_filename('convocation-' . $USER->lastname . '-'
        . $USER->firstname . '.pdf'));
    exit;
}
if ($pdf === 'emargement') {
    $e = $DB->get_record_sql("SELECT e.*, c.fullname, c.shortname, c.idnumber FROM {local_urdfs_exam_epreuve} e
                                JOIN {course} c ON c.id = e.courseid WHERE e.id = ?", [$epreuveid], MUST_EXIST);
    $s = examen::session((int) $e->sessionid);
    if (!examen::peut_voir($s) && !examen::enseigne((int) $e->courseid, (int) $USER->id)) {
        throw $nopermission();
    }
    (new \local_urdfs\examen_pdf())->emargement($s, $e, examen::convoques($e, $s),
        clean_filename('emargement-' . ($e->idnumber ?: $e->shortname) . '.pdf'));
    exit;
}

// --- Actions -----------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'creer') {
        $catid = required_param('categoryid', PARAM_INT);
        $type = optional_param('type', 'normale', PARAM_ALPHA);
        $rec = (object) ['categoryid' => $catid, 'nom' => trim(optional_param('nom', '', PARAM_TEXT)),
            'type' => in_array($type, examen::TYPES, true) ? $type : 'normale',
            'timestart' => $horodatage(optional_param('debut', '', PARAM_RAW_TRIMMED)),
            'timeend' => $horodatage(optional_param('fin', '', PARAM_RAW_TRIMMED), '23:59'),
            'saisielimite' => $horodatage(optional_param('limite', '', PARAM_RAW_TRIMMED), '23:59'),
            'publiee' => 0, 'verrou' => 0, 'usercreated' => $USER->id, 'timecreated' => time(), 'timemodified' => time()];
        $err = null;
        if (!examen::peut_gerer($catid)) {
            $err = 'recl_err_perimetre';
        } else if ($rec->nom === '') {
            $err = 'exam_err_nom';
        } else if (!$rec->timestart || !$rec->timeend || $rec->timeend < $rec->timestart) {
            $err = 'recl_err_dates';
        }
        if ($err) {
            redirect(new moodle_url($home, [], 'sessions'), theme_urdfs_str($err), null, $ko);
        }
        $id = $DB->insert_record('local_urdfs_exam_session', $rec);
        redirect(new moodle_url($home, ['session' => $id]), theme_urdfs_str('exam_session_creee'), null, $ok);
    }

    $s = examen::session(required_param('session', PARAM_INT));
    if (!examen::peut_gerer((int) $s->categoryid)) {
        throw $nopermission();
    }
    $back = new moodle_url($home, ['session' => $s->id]);
    switch ($action) {
        case 'epreuve':
            $old = ($eid = optional_param('eid', 0, PARAM_INT))
                ? $DB->get_record('local_urdfs_exam_epreuve', ['id' => $eid, 'sessionid' => $s->id], '*', MUST_EXIST) : null;
            $err = examen::enregistrer_epreuve($s, ['courseid' => required_param('courseid', PARAM_INT),
                'timestart' => $horodatage(optional_param('date', '', PARAM_RAW_TRIMMED), optional_param('heure', '', PARAM_RAW_TRIMMED)),
                'duree' => optional_param('duree', 0, PARAM_INT), 'salle' => optional_param('salle', '', PARAM_TEXT),
                'surveillants' => optional_param('surveillants', '', PARAM_TEXT),
                'consignes' => optional_param('consignes', '', PARAM_TEXT)], $old);
            if ($err) {
                redirect(new moodle_url($back, $old ? ['epreuve' => $old->id] : [], 'epreuve'), theme_urdfs_str($err), null, $ko);
            }
            redirect(new moodle_url($back, [], 'epreuves'), theme_urdfs_str('exam_epreuve_ok'), null, $ok);
        case 'supprimerepreuve':
            $e = $DB->get_record('local_urdfs_exam_epreuve', ['id' => required_param('eid', PARAM_INT), 'sessionid' => $s->id],
                '*', MUST_EXIST);
            examen::supprimer_epreuve($s, $e);
            redirect(new moodle_url($back, [], 'epreuves'), theme_urdfs_str('exam_epreuve_supprimee'), null, $ok);
        case 'publier':
            if (!$DB->record_exists('local_urdfs_exam_epreuve', ['sessionid' => $s->id])) {
                redirect($back, theme_urdfs_str('exam_err_vide'), null, $ko);
            }
            $n = examen::publier($s);
            redirect($back, theme_urdfs_str('exam_publiee', $n), null, $ok);
        case 'depublier':
            examen::depublier($s);
            redirect($back, theme_urdfs_str('exam_depubliee'), null, $ok);
        case 'verrouiller':
        case 'deverrouiller':
            examen::verrouiller($s, $action === 'verrouiller');
            redirect(new moodle_url($back, [], 'saisie'), theme_urdfs_str('exam_' . $action . '_ok'), null, $ok);
        case 'relancer':
            $n = examen::relancer($s);
            redirect(new moodle_url($back, [], 'saisie'), theme_urdfs_str('exam_relance_ok', $n), null, $ok);
        case 'supprimer':
            examen::supprimer_session($s);
            redirect(new moodle_url($home, [], 'sessions'), theme_urdfs_str('exam_session_supprimee'), null, $ok);
    }
    redirect($back);
}

// --- Affichage ---------------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$cours = fn(stdClass $c) => '<div class="urdfs-exam-cours"><strong>' . s($c->idnumber ?: $c->shortname) . '</strong> <span class="urdfs-stu-muted">'
    . format_string($c->fullname) . '</span></div>';
$jour = fn(int $t) => '<span class="text-nowrap">' . userdate($t, get_string('strftimedatefullshort')) . '</span>';
$quand = fn(int $t) => '<span class="text-nowrap">' . userdate($t, '%a %d %b %Y') . '</span> <span class="text-nowrap">'
    . userdate($t, '%H:%M') . '</span>';
$badge = fn(string $cls, string $key) => '<span class="urdfs-recl-st ' . $cls . '">' . theme_urdfs_str($key) . '</span>';
$etat = fn(stdClass $s) => ($s->publiee ? $badge('is-camp-ouverte', 'exam_st_publiee') : $badge('is-camp-terminee', 'exam_st_brouillon'))
    . ($s->verrou ? ' ' . $badge('is-fiche-validee', 'exam_st_verrou') : '');
$btn = fn(string $action, array $f, string $label, string $cls = 'btn btn-sm btn-outline-primary', string $confirm = '')
    => '<form method="post" action="' . $home->out() . '" class="d-inline"' . ($confirm ? ' onsubmit="return confirm(\''
    . addslashes_js($confirm) . '\')"' : '') . '>' . $sess . $hidden(['action' => $action] + $f) . '<button class="' . $cls . '">'
    . $label . '</button></form>';
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('exam_retour') . '</a></p>';
$jauge = fn(int $n, int $total) => '<span class="urdfs-abs-jauge"><span style="width:' . ($total ? round($n / $total * 100) : 0)
    . '%"></span></span>' . $n . ' / ' . $total;

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-exam">';

if ($sessionid) {
    // --- Une session ---------------------------------------------------------------
    $s = examen::session($sessionid);
    if (!examen::peut_voir($s)) {
        throw $nopermission();
    }
    $gere = examen::peut_gerer((int) $s->categoryid);
    $epreuves = examen::epreuves((int) $s->id);
    $conflits = examen::conflits((int) $s->id);
    $f = ['session' => $s->id];

    $actions = '';
    if ($gere) {
        $actions = ($s->publiee
                ? $btn('depublier', $f, theme_urdfs_str('exam_depublier'), 'btn btn-sm btn-outline-secondary',
                    theme_urdfs_str('exam_depublier_conf'))
                : $btn('publier', $f, theme_urdfs_str('exam_publier'), 'btn btn-sm btn-primary', theme_urdfs_str('exam_publier_conf')))
            . ' ' . $btn('supprimer', $f, get_string('delete'), 'btn btn-sm btn-link text-danger',
                theme_urdfs_str('exam_supprimer_conf'));
    }
    $out .= $back . '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">' . format_string($s->nom)
        . ' ' . $etat($s) . '</h3><div class="urdfs-exam-actions">' . $actions . '</div></div>'
        . '<p class="urdfs-stu-muted mb-0">' . reclamation::libelle_categorie((int) $s->categoryid) . ' · '
        . theme_urdfs_str('exam_type_' . $s->type) . ' · ' . $jour((int) $s->timestart) . ' – ' . $jour((int) $s->timeend)
        . ($s->saisielimite ? ' · ' . theme_urdfs_str('exam_limite_court') . ' ' . $jour((int) $s->saisielimite) : '')
        . '</p>' . ($conflits ? '<div class="alert alert-warning mt-3 mb-0">' . theme_urdfs_str('exam_conflits', count($conflits))
            . '</div>' : '') . '</section>';

    // Épreuves.
    $rows = [];
    foreach ($epreuves as $e) {
        $alertes = '';
        foreach ($conflits[$e->id] ?? [] as $c) {
            $alertes .= '<div class="urdfs-exam-conflit"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>'
                . theme_urdfs_str('exam_conflit_' . $c['type'], (object) ['cours' => s($c['avec']->idnumber ?: $c['avec']->shortname),
                    'n' => $c['n']]) . '</div>';
        }
        $rows[] = [$cours($e) . $alertes, $quand((int) $e->timestart), '<span class="text-nowrap">' . examen::duree((int) $e->duree) . '</span>', s($e->salle ?: '–'),
            s($e->surveillants ?: '–'), count(examen::convoques($e, $s)),
            '<div class="urdfs-exam-btns"><a class="btn btn-sm btn-outline-secondary" href="' . (new moodle_url($home, ['pdf' => 'emargement',
                'epreuve' => $e->id]))->out() . '" title="' . theme_urdfs_str('exam_emargement') . '"><i class="fa-solid fa-file-pdf"'
            . ' aria-hidden="true"></i></a>'
            . ($gere ? ' <a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url($home, ['session' => $s->id,
                'epreuve' => $e->id], 'epreuve'))->out() . '" title="' . s(get_string('edit')) . '"><i class="fa-solid fa-pen"'
                . ' aria-hidden="true"></i></a> '
                . $btn('supprimerepreuve', $f + ['eid' => $e->id], '<i class="fa-solid fa-trash" aria-hidden="true"></i>',
                    'btn btn-sm btn-link text-danger', theme_urdfs_str('exam_supprimer_epreuve_conf')) : '') . '</div>'];
    }
    $out .= '<section class="urdfs-edt-card" id="epreuves"><h3>' . theme_urdfs_str('exam_epreuves') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('exam_quand'), theme_urdfs_str('exam_duree'),
            theme_urdfs_str('exam_salle'), theme_urdfs_str('exam_surveillants'), theme_urdfs_str('exam_inscrits'), ''], $rows)
            : '<p class="urdfs-stu-muted">' . theme_urdfs_str('exam_aucune_epreuve') . '</p>');

    if ($gere) {
        $edit = $epreuveid ? ($epreuves[$epreuveid] ?? null) : null;
        $opts = '';
        foreach (evaluation::cours_de((int) $s->categoryid) as $c) {
            $opts .= '<option value="' . $c->id . '"' . ($edit && (int) $edit->courseid === (int) $c->id ? ' selected' : '') . '>'
                . s(($c->idnumber ? $c->idnumber . ' – ' : '') . format_string($c->fullname)) . '</option>';
        }
        $t = $edit ? (int) $edit->timestart : max((int) $s->timestart, usergetmidnight(time())) + 8 * HOURSECS;
        $out .= '<h4 class="urdfs-recl-h mt-4" id="epreuve">' . theme_urdfs_str($edit ? 'exam_modifier_epreuve' : 'exam_ajouter_epreuve')
            . '</h4>' . ($opts ? '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess
            . $hidden(['action' => 'epreuve', 'session' => $s->id] + ($edit ? ['eid' => $edit->id] : []))
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('abs_cours') . '<select name="courseid" class="form-select" required>'
            . $opts . '</select></label>'
            . '<label>' . theme_urdfs_str('exam_date') . '<input type="date" name="date" class="form-control" required value="'
            . userdate($t, '%Y-%m-%d', 99, false) . '"></label>'
            . '<label>' . theme_urdfs_str('exam_heure') . '<input type="time" name="heure" class="form-control" required value="'
            . userdate($t, '%H:%M', 99, false) . '"></label>'
            . '<label>' . theme_urdfs_str('exam_duree_min') . '<input type="number" name="duree" min="15" max="600" step="15"'
            . ' class="form-control" required value="' . ($edit ? (int) $edit->duree : 120) . '"></label>'
            . '<label>' . theme_urdfs_str('exam_salle') . '<input type="text" name="salle" maxlength="255" class="form-control" value="'
            . s($edit->salle ?? '') . '"></label>'
            . '<label class="urdfs-exam-span2">' . theme_urdfs_str('exam_surveillants') . '<input type="text" name="surveillants"'
            . ' maxlength="255" class="form-control" value="' . s($edit->surveillants ?? '') . '"></label>'
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('exam_consignes') . '<textarea name="consignes" rows="2"'
            . ' class="form-control" maxlength="2000" placeholder="' . s(theme_urdfs_str('exam_consignes_ph')) . '">'
            . s($edit->consignes ?? '') . '</textarea></label>'
            . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . ($edit ? get_string('savechanges')
                : theme_urdfs_str('exam_ajouter')) . '</button>' . ($edit ? '<a class="btn btn-outline-secondary" href="'
                . (new moodle_url($home, ['session' => $s->id], 'epreuves'))->out() . '">' . get_string('cancel') . '</a>' : '')
            . '</div></form>' : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('eval_aucun_cours') . '</p>');
    }
    $out .= '</section>';

    // Saisie des notes.
    $rows = [];
    $complets = 0;
    $ids = examen::cours_session($s);
    foreach ($ids as $cid) {
        $c = $DB->get_record('course', ['id' => $cid], 'id, fullname, shortname, idnumber');
        $st = examen::saisie($cid, $s);
        $complets += (int) ($st->total && $st->notees >= $st->total);
        $rows[] = [$cours($c), $jauge($st->notees, $st->total),
            $st->verrou ? $badge('is-fiche-validee', 'exam_st_verrou') : ($st->total && $st->notees >= $st->total
                ? $badge('is-camp-ouverte', 'exam_saisie_complete') : $badge('is-fiche-signee', 'exam_saisie_encours')),
            '<a class="btn btn-sm btn-outline-secondary" href="' . (new moodle_url('/grade/report/grader/index.php', ['id' => $cid]))->out()
            . '">' . theme_urdfs_str('exam_carnet') . '</a>'];
    }
    $outils = $gere ? ($s->verrou
            ? $btn('deverrouiller', $f, theme_urdfs_str('exam_deverrouiller'), 'btn btn-sm btn-outline-secondary',
                theme_urdfs_str('exam_deverrouiller_conf'))
            : $btn('relancer', $f, theme_urdfs_str('exam_relancer'), 'btn btn-sm btn-outline-primary') . ' '
                . $btn('verrouiller', $f, theme_urdfs_str('exam_verrouiller'), 'btn btn-sm btn-primary',
                    theme_urdfs_str('exam_verrouiller_conf'))) : '';
    $out .= '<section class="urdfs-edt-card" id="saisie"><div class="urdfs-recl-top"><h3 class="mb-0">' . theme_urdfs_str('exam_saisie')
        . '</h3><div class="urdfs-exam-actions">' . $outils . '</div></div><p class="urdfs-stu-muted">'
        . theme_urdfs_str('exam_saisie_desc', (object) ['n' => $complets, 'total' => count($ids)]) . '</p>'
        . ($rows ? $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('exam_notes_saisies'), theme_urdfs_str('fiche_statut'), ''], $rows)
            : '') . '</section>';

} else {
    // --- Accueil -----------------------------------------------------------------------
    // Étudiant(e) : mes épreuves, par session.
    $mes = examen::mes_epreuves((int) $USER->id);
    $enseigne = examen::epreuves_enseignant((int) $USER->id);
    $gestion = examen::gestionnaire() || examen::est_admin();
    if ($mes || (!$enseigne && !$gestion)) {
        $parsession = [];
        foreach ($mes as $e) {
            $parsession[$e->sessionid][] = $e;
        }
        $html = '';
        foreach ($parsession as $sid => $liste) {
            $first = reset($liste);
            $rows = [];
            foreach ($liste as $e) {
                $passee = (int) $e->timestart + (int) $e->duree * 60 < time();
                $rows[] = [$cours($e), $quand((int) $e->timestart), examen::duree((int) $e->duree), s($e->salle ?: '–'),
                    $e->place !== '' ? '<strong>' . s($e->place) . '</strong>' : '–',
                    $e->consignes ? '<small>' . nl2br(s($e->consignes)) . '</small>' : '',
                    $passee ? $badge('is-camp-terminee', 'exam_passee') : $badge('is-camp-avenir', 'exam_a_venir')];
            }
            $html .= '<div class="urdfs-exam-sess"><div class="urdfs-recl-top"><h4 class="urdfs-recl-h mb-0">'
                . format_string($first->sessionnom) . '</h4><a class="btn btn-sm btn-primary" href="'
                . (new moodle_url($home, ['pdf' => 'convocation', 'session' => $sid]))->out() . '"><i class="fa-solid fa-file-pdf me-1"'
                . ' aria-hidden="true"></i>' . theme_urdfs_str('exam_ma_convocation') . '</a></div>'
                . $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('exam_quand'), theme_urdfs_str('exam_duree'),
                    theme_urdfs_str('exam_salle'), theme_urdfs_str('exam_place'), theme_urdfs_str('exam_consignes'), ''], $rows) . '</div>';
        }
        foreach (\local_urdfs\jury::mes_rattrapages((int) $USER->id) as $cat => $liste) {
            $out .= '<section class="urdfs-edt-card urdfs-exam-ratt"><h3>' . theme_urdfs_str('exam_a_repasser') . '</h3>'
                . '<p class="urdfs-stu-muted">' . theme_urdfs_str('exam_a_repasser_desc', reclamation::libelle_categorie((int) $cat))
                . '</p><ul class="urdfs-exam-list">' . implode('', array_map(fn($c) => '<li>' . $cours($c) . '</li>', $liste))
                . '</ul></section>';
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('exam_mes_epreuves') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('exam_mes_epreuves_desc') . '</p>'
            . ($html ?: '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('exam_aucune_convocation') . '</p>') . '</section>';
    }

    // Enseignant(e) : épreuves de mes cours.
    if ($enseigne) {
        $rows = [];
        foreach ($enseigne as $e) {
            $es = examen::session((int) $e->sessionid);
            $st = examen::saisie((int) $e->courseid, $es);
            $rows[] = [$cours($e), format_string($e->sessionnom) . ($e->publiee ? '' : ' ' . $badge('is-camp-terminee', 'exam_st_brouillon')),
                $quand((int) $e->timestart), s($e->salle ?: '–'), count(examen::convoques($e, $es)),
                $jauge($st->notees, $st->total) . ($st->verrou ? ' ' . $badge('is-fiche-validee', 'exam_st_verrou') : '')
                . ($e->saisielimite && !$st->verrou ? '<small class="d-block urdfs-stu-muted">' . theme_urdfs_str('exam_limite_court')
                    . ' ' . $jour((int) $e->saisielimite) . '</small>' : ''),
                '<a class="btn btn-sm btn-outline-secondary" href="' . (new moodle_url($home, ['pdf' => 'emargement', 'epreuve' => $e->id]))->out()
                . '"><i class="fa-solid fa-file-pdf me-1" aria-hidden="true"></i>' . theme_urdfs_str('exam_emargement') . '</a> '
                . ($st->verrou ? '' : '<a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url('/grade/report/grader/index.php',
                    ['id' => $e->courseid]))->out() . '">' . theme_urdfs_str('exam_saisir') . '</a>')];
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('exam_mes_cours') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('exam_mes_cours_desc') . '</p>' . $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('exam_session'),
            theme_urdfs_str('exam_quand'), theme_urdfs_str('exam_salle'), theme_urdfs_str('exam_inscrits'),
            theme_urdfs_str('exam_notes_saisies'), ''], $rows) . '</section>';
    }

    // Gestion : sessions.
    if ($gestion) {
        $cats = examen::categories();
        $opts = implode('', array_map(fn($id, $l) => '<option value="' . $id . '">' . $l . '</option>', array_keys($cats), $cats));
        $voir = evaluation::est_admin() ? null : reclamation::perimetre_responsable();
        $rows = [];
        foreach ($DB->get_records('local_urdfs_exam_session', null, 'timestart DESC', '*', 0, 100) as $s) {
            if ($voir !== null && !in_array((int) $s->categoryid, $voir, true)) {
                continue;
            }
            $rows[] = ['<a href="' . (new moodle_url($home, ['session' => $s->id]))->out() . '"><strong>' . format_string($s->nom)
                . '</strong></a><small class="d-block urdfs-stu-muted">' . reclamation::libelle_categorie((int) $s->categoryid)
                . '</small>', theme_urdfs_str('exam_type_' . $s->type), $jour((int) $s->timestart) . ' – ' . $jour((int) $s->timeend),
                $DB->count_records('local_urdfs_exam_epreuve', ['sessionid' => $s->id]), $etat($s)];
        }
        $out .= '<section class="urdfs-edt-card" id="sessions"><h3>' . theme_urdfs_str('exam_sessions') . '</h3>'
            . '<p class="urdfs-stu-muted">' . theme_urdfs_str('exam_sessions_desc') . '</p>'
            . ($opts && examen::gestionnaire() ? '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">'
                . $sess . $hidden(['action' => 'creer'])
                . '<label class="urdfs-recl-full">' . theme_urdfs_str('recl_camp_pour') . '<select name="categoryid" class="form-select"'
                . ' required>' . $opts . '</select></label>'
                . '<label class="urdfs-recl-full">' . theme_urdfs_str('exam_nom') . '<input type="text" name="nom" maxlength="255"'
                . ' class="form-control" required placeholder="' . s(theme_urdfs_str('exam_nom_ph')) . '"></label>'
                . '<label>' . theme_urdfs_str('exam_type') . '<select name="type" class="form-select"><option value="normale">'
                . theme_urdfs_str('exam_type_normale') . '</option><option value="rattrapage">' . theme_urdfs_str('exam_type_rattrapage')
                . '</option></select></label>'
                . '<label>' . theme_urdfs_str('recl_camp_debut') . '<input type="date" name="debut" class="form-control" required value="'
                . date('Y-m-d', time() + 14 * DAYSECS) . '"></label>'
                . '<label>' . theme_urdfs_str('recl_camp_fin') . '<input type="date" name="fin" class="form-control" required value="'
                . date('Y-m-d', time() + 21 * DAYSECS) . '"></label>'
                . '<label>' . theme_urdfs_str('exam_limite') . '<input type="date" name="limite" class="form-control" value="'
                . date('Y-m-d', time() + 35 * DAYSECS) . '"></label>'
                . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('exam_creer')
                . '</button></div></form>' : '')
            . ($rows ? $table([theme_urdfs_str('exam_session'), theme_urdfs_str('exam_type'), theme_urdfs_str('eval_periode'),
                theme_urdfs_str('exam_epreuves'), theme_urdfs_str('fiche_statut')], $rows)
                : '<p class="urdfs-stu-muted mb-0 mt-3">' . theme_urdfs_str('exam_aucune_session') . '</p>') . '</section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

<?php
/**
 * URDFS - Réclamations.
 *
 * - Étudiant·e : suivi de ses réclamations (modifier, annuler tant qu'elles ne
 *   sont pas prises en charge), réclamation générale (service, locaux…) ; la
 *   réclamation de note part du relevé, pendant une période ouverte.
 * - Équipe (administration, responsable pédagogique, enseignant·e du cours,
 *   technopédagogue pour les générales) : prise en charge, réponse.
 * - Administration et responsable pédagogique : périodes de réclamation de notes.
 *
 *   /theme/urdfs/reclamations.php[?id=|?new=generale|?new=note&courseid=|?edit=]
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\reclamation;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$syscontext = context_system::instance();

$id = optional_param('id', 0, PARAM_INT);
$new = optional_param('new', '', PARAM_ALPHA);
$editid = optional_param('edit', 0, PARAM_INT);
$vue = optional_param('vue', 'actives', PARAM_ALPHA);
$equipe = reclamation::est_equipe();
$campagnes = is_siteadmin() || reclamation::perimetre_responsable();

$PAGE->set_url(new moodle_url('/theme/urdfs/reclamations.php', array_filter(['id' => $id, 'new' => $new, 'edit' => $editid,
    'courseid' => optional_param('courseid', 0, PARAM_INT), 'vue' => $vue !== 'actives' ? $vue : ''])));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('recl_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

$home = new moodle_url('/theme/urdfs/reclamations.php');
$voir = fn(int $rid) => new moodle_url('/theme/urdfs/reclamations.php', ['id' => $rid]);
$load = function (int $rid) use ($DB): stdClass {
    $r = $DB->get_record('local_urdfs_reclamation', ['id' => $rid], '*', MUST_EXIST);
    if (!reclamation::peut_voir($r)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:config', 'nopermissions', '');
    }
    return $r;
};
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;

// --- Actions ------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'enregistrer') {
        $existing = ($rid = optional_param('rid', 0, PARAM_INT)) ? $load($rid) : null;
        $res = reclamation::enregistrer([
            'type' => optional_param('type', 'note', PARAM_ALPHA),
            'courseid' => optional_param('courseid', 0, PARAM_INT),
            'motif' => optional_param('motif', '', PARAM_ALPHA),
            'objet' => optional_param('objet', '', PARAM_TEXT),
            'description' => optional_param('description', '', PARAM_TEXT),
        ], $existing);
        if (is_string($res)) {
            $back = $existing ? new moodle_url($home, ['edit' => $existing->id])
                : new moodle_url($home, array_filter(['new' => optional_param('type', 'note', PARAM_ALPHA),
                    'courseid' => optional_param('courseid', 0, PARAM_INT)]));
            redirect($back, theme_urdfs_str($res), null, $ko);
        }
        $r = $load($res);
        if ($existing) {
            foreach (optional_param_array('retirer', [], PARAM_INT) as $fileid) {
                reclamation::retirer_fichier($r, (int) $fileid);
            }
        }
        $pjerr = reclamation::joindre($res);
        redirect($voir($res), $pjerr ? theme_urdfs_str('recl_saved_pj', theme_urdfs_str($pjerr)) : theme_urdfs_str('recl_saved'),
            null, $pjerr ? \core\output\notification::NOTIFY_WARNING : $ok);
    }
    if ($action === 'annuler') {
        $r = $load(required_param('rid', PARAM_INT));
        $done = reclamation::annuler($r);
        redirect($voir((int) $r->id), theme_urdfs_str($done ? 'recl_annulee' : 'recl_err_verrou'), null, $done ? $ok : $ko);
    }
    if ($action === 'prendre') {
        $r = $load(required_param('rid', PARAM_INT));
        reclamation::prendre($r);
        redirect($voir((int) $r->id), theme_urdfs_str('recl_prise'), null, $ok);
    }
    if ($action === 'repondre') {
        $r = $load(required_param('rid', PARAM_INT));
        $raw = trim(str_replace(',', '.', optional_param('notecorrigee', '', PARAM_RAW_TRIMMED)));
        $err = reclamation::repondre($r, optional_param('decision', '', PARAM_ALPHA),
            optional_param('reponse', '', PARAM_TEXT), $raw === '' ? null : (float) $raw);
        redirect($voir((int) $r->id), theme_urdfs_str($err ?? 'recl_repondue'), null, $err ? $ko : $ok);
    }
    if ($action === 'ouvrir' && $campagnes) {
        $catid = required_param('categoryid', PARAM_INT);
        $debut = strtotime(optional_param('debut', '', PARAM_RAW_TRIMMED) . ' 00:00');
        $fin = strtotime(optional_param('fin', '', PARAM_RAW_TRIMMED) . ' 23:59:59');
        $err = null;
        if (!reclamation::peut_gerer_campagne($catid)) {
            $err = 'recl_err_perimetre';
        } else if (!$debut || !$fin || $fin <= $debut || $fin < time()) {
            $err = 'recl_err_dates';
        }
        if (!$err) {
            $DB->insert_record('local_urdfs_reclam_campagne', (object) ['categoryid' => $catid, 'timestart' => $debut,
                'timeend' => $fin, 'usercreated' => $USER->id, 'timecreated' => time()]);
        }
        redirect(new moodle_url($home, [], 'campagnes'), theme_urdfs_str($err ?? 'recl_camp_ouverte'), null, $err ? $ko : $ok);
    }
    if ($action === 'fermer' && $campagnes) {
        $c = $DB->get_record('local_urdfs_reclam_campagne', ['id' => required_param('cid', PARAM_INT)], '*', MUST_EXIST);
        if (reclamation::peut_gerer_campagne((int) $c->categoryid)) {
            $DB->set_field('local_urdfs_reclam_campagne', 'timeend', min((int) $c->timeend, time() - 1), ['id' => $c->id]);
        }
        redirect(new moodle_url($home, [], 'campagnes'), theme_urdfs_str('recl_camp_fermee'), null, $ok);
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
$badge = fn(string $statut) => '<span class="urdfs-recl-st is-' . $statut . '">' . theme_urdfs_str('recl_statut_' . $statut) . '</span>';
$typebadge = fn(string $type) => '<span class="urdfs-recl-type">' . theme_urdfs_str('recl_type_' . $type) . '</span>';
$motif = fn(stdClass $r) => theme_urdfs_str(($r->type === 'note' ? 'recl_motif_' : 'recl_service_') . $r->motif);
$sujet = fn(stdClass $r) => $r->type === 'note'
    ? s($r->idnumber ?? '') . ' – ' . format_string($r->fullname ?? '')
    : s($r->objet);
$date = fn(int $t) => userdate($t, get_string('strftimedatetimeshort'));
$note = fn($n) => $n === null ? '–' : str_replace('.', ',', rtrim(rtrim(sprintf('%.2f', $n), '0'), '.')) . ' / 20';
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('recl_retour') . '</a></p>';
$pjfield = '<label class="urdfs-recl-full">' . theme_urdfs_str('recl_pj') . '<input type="file" name="pj[]" multiple class="form-control"'
    . ' accept=".' . implode(',.', reclamation::PJ_EXT) . '"><small class="urdfs-stu-muted">'
    . theme_urdfs_str('recl_pj_aide', (object) ['n' => reclamation::PJ_MAX, 'mo' => reclamation::PJ_TAILLE / 1048576,
        'ext' => implode(', ', reclamation::PJ_EXT)]) . '</small></label>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl">';

if ($new !== '' || $editid) {
    // --- Formulaire : nouvelle réclamation ou modification -----------------------
    $r = $editid ? $load($editid) : null;
    if ($r && !reclamation::modifiable($r)) {
        redirect($voir((int) $r->id), theme_urdfs_str('recl_err_verrou'), null, $ko);
    }
    $type = $r->type ?? ($new === 'generale' ? 'generale' : 'note');
    $courseid = $r->courseid ?? optional_param('courseid', 0, PARAM_INT);
    $head = '';
    if ($type === 'note') {
        $course = $DB->get_record('course', ['id' => $courseid]);
        $campagne = $course ? reclamation::campagne_ouverte((int) $course->id) : null;
        if (!$course || (!$r && (!$campagne || !is_enrolled(context_course::instance($course->id), $USER, '', true)))) {
            redirect($home, theme_urdfs_str('recl_err_fermee'), null, $ko);
        }
        if (!$r && $campagne && ($ex = reclamation::existante((int) $USER->id, (int) $course->id, (int) $campagne->id))) {
            redirect($voir((int) $ex->id), theme_urdfs_str('recl_err_doublon'), null, $ko);
        }
        $current = $r ? $r->note : reclamation::note_du_cours((int) $USER->id, (int) $course->id);
        $head = '<div class="urdfs-recl-sujet"><span class="urdfs-recl-k">' . theme_urdfs_str('recl_matiere') . '</span><strong>'
            . s($course->idnumber) . ' – ' . format_string($course->fullname) . '</strong><span class="urdfs-recl-k">'
            . theme_urdfs_str('recl_note') . '</span><strong>' . $note($current) . '</strong>'
            . ($campagne ? '<span class="urdfs-stu-muted small">' . theme_urdfs_str('recl_jusquau', userdate($campagne->timeend,
                get_string('strftimedatefullshort'))) . '</span>' : '') . '</div>';
    }
    $opts = '';
    foreach ($type === 'note' ? reclamation::MOTIFS : reclamation::SERVICES as $m) {
        $opts .= '<option value="' . $m . '"' . (($r->motif ?? '') === $m ? ' selected' : '') . '>'
            . theme_urdfs_str(($type === 'note' ? 'recl_motif_' : 'recl_service_') . $m) . '</option>';
    }
    $files = '';
    if ($r) {
        foreach (reclamation::fichiers((int) $r->id) as $f) {
            $files .= '<label class="urdfs-recl-pjrm"><input type="checkbox" name="retirer[]" value="' . $f->get_id() . '"> '
                . theme_urdfs_str('recl_retirer') . ' <a href="' . reclamation::url_fichier($f)->out() . '">'
                . s($f->get_filename()) . '</a></label>';
        }
    }
    $out .= $back . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str($r ? 'recl_modifier_titre'
            : ($type === 'note' ? 'recl_new_note' : 'recl_new_generale')) . '</h3>'
        . '<p class="urdfs-stu-muted">' . theme_urdfs_str($type === 'note' ? 'recl_new_note_desc' : 'recl_new_generale_desc') . '</p>'
        . $head
        . '<form method="post" enctype="multipart/form-data" action="' . $home->out() . '" class="urdfs-recl-form">' . $sess
        . $hidden(['action' => 'enregistrer', 'type' => $type, 'courseid' => $courseid, 'rid' => $r->id ?? 0])
        . '<label>' . theme_urdfs_str($type === 'note' ? 'recl_motif' : 'recl_service')
        . '<select name="motif" class="form-select" required><option value="">' . theme_urdfs_str('recl_choisir') . '</option>'
        . $opts . '</select></label>'
        . ($type === 'generale' ? '<label>' . theme_urdfs_str('recl_objet') . '<input name="objet" class="form-control" maxlength="255"'
            . ' required value="' . s($r->objet ?? '') . '"></label>' : '')
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('recl_description')
        . '<textarea name="description" class="form-control" rows="6" minlength="10" required placeholder="'
        . s(theme_urdfs_str($type === 'note' ? 'recl_description_ph_note' : 'recl_description_ph')) . '">'
        . s($r->description ?? '') . '</textarea></label>'
        . ($files ? '<div class="urdfs-recl-full">' . $files . '</div>' : '') . $pjfield
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str($r ? 'recl_enregistrer'
            : 'recl_envoyer') . '</button><a class="btn btn-outline-secondary" href="' . ($r ? $voir((int) $r->id) : $home)->out()
        . '">' . get_string('cancel') . '</a></div>'
        . '<p class="urdfs-recl-full urdfs-stu-muted small mb-0"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>'
        . theme_urdfs_str('recl_regle') . '</p></form></section>';

} else if ($id) {
    // --- Fiche d'une réclamation ----------------------------------------------------
    $r = $DB->get_record_sql("SELECT r.*, c.idnumber, c.fullname FROM {local_urdfs_reclamation} r
                           LEFT JOIN {course} c ON c.id = r.courseid WHERE r.id = ?", [$id], MUST_EXIST);
    $r = (object) ((array) $load($id) + (array) $r);
    $mine = (int) $r->userid === (int) $USER->id;
    $traiter = reclamation::peut_traiter($r);
    $auteur = core_user::get_user($r->userid);
    $dl = function (string $k, string $v): string {
        return '<div><dt>' . theme_urdfs_str($k) . '</dt><dd>' . $v . '</dd></div>';
    };
    $pj = '';
    foreach (reclamation::fichiers((int) $r->id) as $f) {
        $pj .= '<a class="urdfs-recl-pj" href="' . reclamation::url_fichier($f)->out() . '"><i class="fa-solid fa-paperclip"'
            . ' aria-hidden="true"></i>' . s($f->get_filename()) . '</a>';
    }
    $info = '<dl class="urdfs-recl-dl">'
        . (!$mine ? $dl('recl_etudiant', s(fullname($auteur)) . ' <span class="urdfs-stu-muted">(' . s($auteur->username) . ')</span>') : '')
        . $dl('recl_type', $typebadge($r->type))
        . $dl($r->type === 'note' ? 'recl_matiere' : 'recl_objet', $sujet($r))
        . ($r->type === 'note' ? $dl('recl_note_depot', $note($r->note)) : '')
        . $dl($r->type === 'note' ? 'recl_motif' : 'recl_service', s($motif($r)))
        . $dl('recl_deposee', $date((int) $r->timecreated) . ($r->timemodified > $r->timecreated + 60
            ? ' <span class="urdfs-stu-muted">· ' . theme_urdfs_str('recl_modifiee', $date((int) $r->timemodified)) . '</span>' : ''))
        . $dl('recl_statut', $badge($r->statut))
        . '</dl>'
        . '<h4 class="urdfs-recl-h">' . theme_urdfs_str('recl_description') . '</h4><div class="urdfs-recl-text">'
        . nl2br(s($r->description)) . '</div>'
        . ($pj ? '<h4 class="urdfs-recl-h">' . theme_urdfs_str('recl_pj') . '</h4><div class="urdfs-recl-pjs">' . $pj . '</div>' : '');
    $actions = '';
    if ($mine && $r->statut === 'soumise') {
        $actions .= (reclamation::modifiable($r) ? '<a class="btn btn-outline-primary" href="'
                . (new moodle_url($home, ['edit' => $r->id]))->out() . '"><i class="fa-solid fa-pen me-1" aria-hidden="true"></i>'
                . theme_urdfs_str('recl_modifier') . '</a>' : '')
            . '<form method="post" action="' . $home->out() . '" onsubmit="return confirm(\''
            . s(addslashes_js(theme_urdfs_str('recl_annuler_confirm'))) . '\')">' . $sess
            . $hidden(['action' => 'annuler', 'rid' => $r->id]) . '<button class="btn btn-outline-danger"><i class="fa-solid fa-xmark me-1"'
            . ' aria-hidden="true"></i>' . theme_urdfs_str('recl_annuler') . '</button></form>';
    } else if ($mine && $r->statut === 'encours') {
        $actions .= '<p class="urdfs-stu-muted mb-0"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>'
            . theme_urdfs_str('recl_verrou') . '</p>';
    }
    $out .= $back . '<section class="urdfs-edt-card urdfs-recl-fiche"><div class="urdfs-recl-top"><h3>'
        . theme_urdfs_str('recl_fiche', $r->id) . '</h3>' . $badge($r->statut) . '</div>' . $info
        . ($actions ? '<div class="urdfs-recl-btns">' . $actions . '</div>' : '') . '</section>';

    // Réponse.
    if (!in_array($r->statut, ['soumise', 'encours', 'annulee'], true)) {
        $by = $r->handledby ? core_user::get_user($r->handledby) : null;
        $out .= '<section class="urdfs-edt-card urdfs-recl-reponse is-' . $r->statut . '"><h3>' . theme_urdfs_str('recl_reponse') . '</h3>'
            . '<div class="urdfs-recl-text">' . nl2br(s((string) $r->reponse)) . '</div>'
            . ($r->notecorrigee !== null ? '<p class="mb-1"><strong>' . theme_urdfs_str('recl_notecorrigee') . ' : '
                . $note($r->notecorrigee) . '</strong></p>' : '')
            . '<p class="urdfs-stu-muted small mb-0">' . ($by ? s(fullname($by)) . ' · ' : '') . $date((int) $r->timeclosed) . '</p></section>';
    }

    // Traitement.
    if ($traiter && in_array($r->statut, reclamation::ACTIFS, true)) {
        $decisions = $r->type === 'note' ? ['acceptee', 'rejetee'] : ['traitee', 'rejetee'];
        $opts = implode('', array_map(fn($d) => '<option value="' . $d . '">' . theme_urdfs_str('recl_decision_' . $d) . '</option>',
            $decisions));
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('recl_traiter') . '</h3>'
            . ($r->statut === 'soumise' ? '<form method="post" action="' . $home->out() . '" class="mb-3">' . $sess
                . $hidden(['action' => 'prendre', 'rid' => $r->id]) . '<p class="urdfs-stu-muted">' . theme_urdfs_str('recl_prendre_desc')
                . '</p><button class="btn btn-outline-primary"><i class="fa-solid fa-hand me-1" aria-hidden="true"></i>'
                . theme_urdfs_str('recl_prendre') . '</button></form>' : '')
            . '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form">' . $sess
            . $hidden(['action' => 'repondre', 'rid' => $r->id])
            . '<label>' . theme_urdfs_str('recl_decision') . '<select name="decision" class="form-select" required>'
            . '<option value="">' . theme_urdfs_str('recl_choisir') . '</option>' . $opts . '</select></label>'
            . ($r->type === 'note' ? '<label>' . theme_urdfs_str('recl_notecorrigee') . '<input name="notecorrigee" inputmode="decimal"'
                . ' class="form-control" placeholder="' . s(theme_urdfs_str('recl_notecorrigee_ph')) . '"></label>' : '')
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('recl_reponse') . '<textarea name="reponse" rows="5" required'
            . ' class="form-control"></textarea></label>'
            . ($r->type === 'note' ? '<p class="urdfs-recl-full urdfs-stu-muted small mb-0">' . theme_urdfs_str('recl_carnet',
                (new moodle_url('/grade/report/grader/index.php', ['id' => $r->courseid]))->out()) . '</p>' : '')
            . '<div class="urdfs-recl-full"><button class="btn btn-primary">' . theme_urdfs_str('recl_envoyer_reponse')
            . '</button></div></form></section>';
    }

} else {
    // --- Listes --------------------------------------------------------------------
    $miennes = reclamation::miennes((int) $USER->id);
    if ($miennes || !$equipe) {
        // Périodes ouvertes pour les cours de l'étudiant·e.
        $ouvertes = [];
        foreach (enrol_get_users_courses($USER->id, true, 'id') as $c) {
            if ($cp = reclamation::campagne_ouverte((int) $c->id)) {
                $ouvertes[$cp->id] = $cp;
            }
        }
        $rows = [];
        foreach ($miennes as $r) {
            $act = '<a class="btn btn-sm btn-outline-secondary" href="' . $voir((int) $r->id)->out() . '">' . theme_urdfs_str('recl_voir') . '</a>';
            if (reclamation::modifiable($r)) {
                $act .= ' <a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url($home, ['edit' => $r->id]))->out() . '">'
                    . theme_urdfs_str('recl_modifier') . '</a>';
            }
            if ($r->statut === 'soumise') {
                $act .= ' <form method="post" action="' . $home->out() . '" class="d-inline" onsubmit="return confirm(\''
                    . s(addslashes_js(theme_urdfs_str('recl_annuler_confirm'))) . '\')">' . $sess
                    . $hidden(['action' => 'annuler', 'rid' => $r->id]) . '<button class="btn btn-sm btn-outline-danger">'
                    . theme_urdfs_str('recl_annuler') . '</button></form>';
            } else if ($r->statut === 'encours') {
                $act .= ' <i class="fa-solid fa-lock urdfs-stu-muted" title="' . s(theme_urdfs_str('recl_verrou')) . '"></i>';
            }
            $rows[] = ['<span class="urdfs-stu-muted">' . $date((int) $r->timecreated) . '</span>', $typebadge($r->type),
                '<strong>' . $sujet($r) . '</strong><br><span class="urdfs-stu-muted small">' . s($motif($r)) . '</span>',
                $badge($r->statut), '<div class="urdfs-recl-acts">' . $act . '</div>'];
        }
        $out .= '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3>' . theme_urdfs_str('recl_mes') . '</h3>'
            . '<a class="btn btn-primary" href="' . (new moodle_url($home, ['new' => 'generale']))->out() . '"><i class="fa-solid fa-plus me-1"'
            . ' aria-hidden="true"></i>' . theme_urdfs_str('recl_new_generale') . '</a></div>'
            . '<p class="urdfs-stu-muted">' . theme_urdfs_str('recl_mes_desc', (new moodle_url('/local/urdfs/releve.php'))->out()) . '</p>'
            . implode('', array_map(fn($cp) => '<div class="urdfs-recl-open"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i>'
                . theme_urdfs_str('recl_periode_ouverte', (object) ['cat' => reclamation::libelle_categorie((int) $cp->categoryid), 'fin' => userdate($cp->timeend, get_string('strftimedatefullshort')),
                    'url' => (new moodle_url('/local/urdfs/releve.php'))->out()]) . '</div>', $ouvertes))
            . ($rows ? $table([theme_urdfs_str('recl_date'), theme_urdfs_str('recl_type'), theme_urdfs_str('recl_objet'),
                theme_urdfs_str('recl_statut'), ''], $rows)
                : '<p class="urdfs-cls-empty-inline">' . theme_urdfs_str('recl_aucune') . '</p>')
            . '</section>';
    }

    if ($equipe) {
        $statuts = $vue === 'closes' ? ['acceptee', 'rejetee', 'traitee', 'annulee'] : reclamation::ACTIFS;
        $type = optional_param('type', '', PARAM_ALPHA);
        $rows = [];
        foreach (reclamation::a_traiter($statuts, in_array($type, ['note', 'generale'], true) ? $type : '') as $r) {
            $rows[] = ['<span class="urdfs-stu-muted">' . $date((int) $r->timecreated) . '</span>',
                s(fullname($r)), $typebadge($r->type),
                '<strong>' . $sujet($r) . '</strong><br><span class="urdfs-stu-muted small">' . s($motif($r)) . '</span>',
                $badge($r->statut), '<a class="btn btn-sm btn-' . ($r->statut === 'soumise' ? 'primary' : 'outline-secondary')
                    . '" href="' . $voir((int) $r->id)->out() . '">' . theme_urdfs_str($r->statut === 'soumise' ? 'recl_traiter'
                    : 'recl_voir') . '</a>'];
        }
        $tab = fn(string $v, string $k) => '<a class="urdfs-recl-tab' . ($vue === $v ? ' is-on' : '') . '" href="'
            . (new moodle_url($home, array_filter(['vue' => $v, 'type' => $type])))->out() . '">' . theme_urdfs_str($k) . '</a>';
        $types = '';
        foreach (['' => 'recl_tous', 'note' => 'recl_type_note', 'generale' => 'recl_type_generale'] as $t => $k) {
            $types .= '<option value="' . $t . '"' . ($type === $t ? ' selected' : '') . '>' . theme_urdfs_str($k) . '</option>';
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('recl_atraiter') . '</h3>'
            . '<div class="urdfs-recl-filters"><nav>' . $tab('actives', 'recl_vue_actives') . $tab('closes', 'recl_vue_closes') . '</nav>'
            . '<form method="get" action="' . $home->out() . '">' . $hidden(['vue' => $vue])
            . '<select name="type" class="form-select form-select-sm" onchange="this.form.submit()">' . $types . '</select></form></div>'
            . ($rows ? $table([theme_urdfs_str('recl_date'), theme_urdfs_str('recl_etudiant'), theme_urdfs_str('recl_type'),
                theme_urdfs_str('recl_objet'), theme_urdfs_str('recl_statut'), ''], $rows)
                : '<p class="urdfs-cls-empty-inline">' . theme_urdfs_str($vue === 'closes' ? 'recl_aucune_close' : 'recl_aucune_atraiter') . '</p>')
            . '</section>';
    }

    if ($campagnes) {
        // Catégories : formation (profondeur 3), niveau (4), semestre (5), dans le périmètre.
        $cats = $DB->get_records_select('course_categories', 'depth BETWEEN 3 AND 5', null, 'sortorder', 'id, name, path, depth');
        $names = $DB->get_records_menu('course_categories', null, '', 'id, name');
        $scope = is_siteadmin() ? null : reclamation::perimetre_responsable();
        $label = function (stdClass $c) use ($names): string {
            $ids = array_slice(array_values(array_filter(explode('/', $c->path))), 2);
            return implode(' › ', array_map(fn($i) => format_string($names[$i] ?? ''), $ids));
        };
        $opts = '';
        foreach ($cats as $c) {
            if ($scope === null || in_array((int) $c->id, $scope, true)) {
                $opts .= '<option value="' . $c->id . '">' . $label($c) . '</option>';
            }
        }
        $rows = [];
        $now = time();
        foreach ($DB->get_records('local_urdfs_reclam_campagne', null, 'timeend DESC', '*', 0, 50) as $c) {
            if ($scope !== null && !in_array((int) $c->categoryid, $scope, true)) {
                continue;
            }
            $etat = $c->timestart > $now ? 'avenir' : ($c->timeend < $now ? 'terminee' : 'ouverte');
            $n = $DB->count_records_select('local_urdfs_reclamation', "campagneid = ? AND statut <> 'annulee'", [$c->id]);
            $rows[] = [isset($cats[$c->categoryid]) ? $label($cats[$c->categoryid]) : '–',
                '<span class="text-nowrap">' . userdate($c->timestart, get_string('strftimedatefullshort')) . '</span>',
                '<span class="text-nowrap">' . userdate($c->timeend, get_string('strftimedatefullshort')) . '</span>',
                '<span class="urdfs-recl-st is-camp-' . $etat . '">' . theme_urdfs_str('recl_camp_' . $etat) . '</span>', $n,
                $etat !== 'terminee' ? '<form method="post" action="' . $home->out() . '">' . $sess . $hidden(['action' => 'fermer', 'cid' => $c->id])
                    . '<button class="btn btn-sm btn-link text-danger">' . theme_urdfs_str('recl_camp_fermer') . '</button></form>' : ''];
        }
        $out .= '<section class="urdfs-edt-card" id="campagnes"><h3>' . theme_urdfs_str('recl_campagnes') . '</h3>'
            . '<p class="urdfs-stu-muted">' . theme_urdfs_str('recl_campagnes_desc') . '</p>'
            . '<form method="post" action="' . $home->out() . '" class="urdfs-edt-form">' . $sess . $hidden(['action' => 'ouvrir'])
            . '<label class="flex-grow-1">' . theme_urdfs_str('recl_camp_pour') . '<select name="categoryid" class="form-select" required>'
            . $opts . '</select></label>'
            . '<label>' . theme_urdfs_str('recl_camp_debut') . '<input type="date" name="debut" class="form-control" required value="'
            . date('Y-m-d') . '"></label>'
            . '<label>' . theme_urdfs_str('recl_camp_fin') . '<input type="date" name="fin" class="form-control" required value="'
            . date('Y-m-d', time() + 7 * DAYSECS) . '"></label>'
            . '<button class="btn btn-primary">' . theme_urdfs_str('recl_camp_ouvrir') . '</button></form>'
            . ($rows ? $table([theme_urdfs_str('recl_camp_pour'), theme_urdfs_str('recl_camp_debut'), theme_urdfs_str('recl_camp_fin'),
                theme_urdfs_str('recl_statut'), theme_urdfs_str('recl_camp_nb'), ''], $rows) : '')
            . '</section>';
    }
}

echo $out . '</div>';
echo $OUTPUT->footer();

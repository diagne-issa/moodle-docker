<?php
/**
 * URDFS - Stages et mémoires.
 *
 * - Étudiant(e) : déclaration (sujet, organisme, tuteur, dates), convention
 *   signée, rapport, suivi jusqu'à la soutenance.
 * - Encadrant(e) : étudiant(e)s encadré(e)s, rapport, avis.
 * - Responsable pédagogique (ses formations) et administration : validation et
 *   désignation de l'encadrant(e), soutenance (date, salle, jury), note.
 *
 *   /theme/urdfs/stages.php
 *   /theme/urdfs/stages.php?id=<id>
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\pj;
use local_urdfs\reclamation;
use local_urdfs\stage;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$id = optional_param('id', 0, PARAM_INT);
$filtre = optional_param('filtre', '', PARAM_ALPHAEXT);
$home = new moodle_url('/theme/urdfs/stages.php');
$PAGE->set_url(new moodle_url($home, array_filter(['id' => $id, 'filtre' => $filtre])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('stg_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$nopermission = fn() => new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
$date = function(string $d, string $h = '00:00'): int {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !preg_match('/^(\d{1,2}):(\d{2})$/', $h, $t)) {
        return 0;
    }
    return make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], (int) $t[1], (int) $t[2]);
};

// --- Actions ----------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    $st = ($sid = optional_param('sid', 0, PARAM_INT)) ? $DB->get_record('local_urdfs_stage', ['id' => $sid], '*', MUST_EXIST) : null;
    if ($st && !stage::peut_voir($st)) {
        throw $nopermission();
    }
    $back = $st ? new moodle_url($home, ['id' => $st->id]) : $home;
    $err = null;
    switch ($action) {
        case 'enregistrer':
            $res = stage::enregistrer(['categoryid' => optional_param('categoryid', 0, PARAM_INT),
                'type' => optional_param('type', 'stage', PARAM_ALPHA), 'sujet' => optional_param('sujet', '', PARAM_TEXT),
                'organisme' => optional_param('organisme', '', PARAM_TEXT), 'tuteur' => optional_param('tuteur', '', PARAM_TEXT),
                'datedebut' => $date(optional_param('debut', '', PARAM_RAW_TRIMMED)),
                'datefin' => $date(optional_param('fin', '', PARAM_RAW_TRIMMED))], $st);
            if (!is_int($res)) {
                redirect($back, theme_urdfs_str($res), null, $ko);
            }
            redirect(new moodle_url($home, ['id' => $res]), theme_urdfs_str('stg_enregistre'), null, $ok);
        case 'fichier':
            $quoi = optional_param('quoi', '', PARAM_ALPHA);
            if ((int) $st->userid !== (int) $USER->id || !in_array($quoi, ['convention', 'rapport'], true)
                    || !in_array($st->statut, ['valide', 'rapport_depose', 'soutenance'], true)) {
                redirect($back, theme_urdfs_str('stg_err_verrou'), null, $ko);
            }
            $err = pj::joindre('stage', (int) $st->id, 'fichier', '/' . $quoi . '/');
            if (!$err && empty(pj::fichiers('stage', (int) $st->id, '/' . $quoi . '/'))) {
                $err = 'stg_err_fichier';
            }
            if (!$err && $quoi === 'rapport') {
                stage::rapport_depose($st);
            }
            redirect($back, theme_urdfs_str($err ?? 'stg_fichier_ok'), null, $err ? $ko : $ok);
        case 'decider':
            $err = stage::decider($st, optional_param('decision', '', PARAM_ALPHA), optional_param('encadrantid', 0, PARAM_INT),
                optional_param('motif', '', PARAM_TEXT));
            break;
        case 'avis':
            stage::avis($st, optional_param('avis', '', PARAM_TEXT));
            break;
        case 'planifier':
            $err = stage::planifier($st, $date(optional_param('jour', '', PARAM_RAW_TRIMMED), optional_param('heure', '', PARAM_RAW_TRIMMED)),
                optional_param('salle', '', PARAM_TEXT), optional_param('jury', '', PARAM_TEXT));
            break;
        case 'noter':
            $n = trim(str_replace(',', '.', optional_param('note', '', PARAM_RAW_TRIMMED)));
            $err = stage::noter($st, is_numeric($n) ? (float) $n : null);
            break;
    }
    redirect($back, theme_urdfs_str($err ?? 'stg_maj'), null, $err ? $ko : $ok);
}

// --- Affichage --------------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$jour = fn(int $t) => $t ? '<span class="text-nowrap">' . userdate($t, get_string('strftimedatefullshort')) . '</span>' : '–';
$cls = ['propose' => 'is-fiche-signee', 'a_corriger' => 'is-dec-ajourne', 'valide' => 'is-fiche-validee',
    'rapport_depose' => 'is-fiche-validee', 'soutenance' => 'is-camp-avenir', 'soutenu' => 'is-camp-ouverte'];
$badge = fn(string $st) => '<span class="urdfs-recl-st ' . $cls[$st] . '">' . theme_urdfs_str('stg_st_' . $st) . '</span>';
$nom = fn(stdClass $s) => '<strong>' . s(core_text::strtoupper($s->lastname)) . '</strong> ' . s($s->firstname);
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('stg_retour') . '</a></p>';
$ligne = fn(string $k, string $v) => '<span class="urdfs-recl-k">' . theme_urdfs_str($k) . '</span><span>' . $v . '</span>';
$form = function(?stdClass $st) use ($home, $sess, $hidden, $USER): string {
    $formations = stage::formations_de((int) $USER->id);
    if (!$formations) {
        return '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('stg_aucune_formation') . '</p>';
    }
    $opts = implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($st && (int) $st->categoryid === $k ? ' selected' : '')
        . '>' . $l . '</option>', array_keys($formations), $formations));
    $types = implode('', array_map(fn($t) => '<option value="' . $t . '"' . ($st && $st->type === $t ? ' selected' : '') . '>'
        . theme_urdfs_str('stg_type_' . $t) . '</option>', stage::TYPES));
    $d = fn($t) => $t ? userdate((int) $t, '%Y-%m-%d', 99, false) : '';
    return '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess
        . $hidden(['action' => 'enregistrer'] + ($st ? ['sid' => $st->id] : []))
        . '<label class="urdfs-exam-span2">' . theme_urdfs_str('stg_formation') . '<select name="categoryid" class="form-select">' . $opts
        . '</select></label><label>' . theme_urdfs_str('stg_type') . '<select name="type" class="form-select">' . $types . '</select></label>'
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('stg_sujet') . '<input type="text" name="sujet" maxlength="255" required'
        . ' class="form-control" value="' . s($st->sujet ?? '') . '"></label>'
        . '<label class="urdfs-exam-span2">' . theme_urdfs_str('stg_organisme') . '<input type="text" name="organisme" maxlength="255"'
        . ' class="form-control" value="' . s($st->organisme ?? '') . '"></label>'
        . '<label>' . theme_urdfs_str('stg_tuteur') . '<input type="text" name="tuteur" maxlength="255" class="form-control" value="'
        . s($st->tuteur ?? '') . '"></label>'
        . '<label>' . theme_urdfs_str('recl_camp_debut') . '<input type="date" name="debut" class="form-control" value="'
        . $d($st->datedebut ?? 0) . '"></label>'
        . '<label>' . theme_urdfs_str('recl_camp_fin') . '<input type="date" name="fin" class="form-control" value="'
        . $d($st->datefin ?? 0) . '"></label>'
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str($st ? 'stg_reproposer'
            : 'stg_declarer') . '</button></div></form>';
};

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-stg">';

if ($id) {
    // --- Un stage ------------------------------------------------------------------
    $st = $DB->get_record_sql("SELECT s.*, u.firstname, u.lastname, u.idnumber, u.firstnamephonetic, u.lastnamephonetic,
                                      u.middlename, u.alternatename
                                 FROM {local_urdfs_stage} s JOIN {user} u ON u.id = s.userid WHERE s.id = ?", [$id], MUST_EXIST);
    if (!stage::peut_voir($st)) {
        throw $nopermission();
    }
    $moi = (int) $st->userid === (int) $USER->id;
    $gere = stage::peut_gerer($st);
    $encadre = (int) $st->encadrantid === (int) $USER->id;
    $enc = $st->encadrantid ? $DB->get_record('user', ['id' => $st->encadrantid]) : null;
    $out .= $back . '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">' . theme_urdfs_str('stg_type_' . $st->type)
        . ' · ' . s($st->sujet) . '</h3>' . $badge($st->statut) . '</div>'
        . '<div class="urdfs-recl-sujet">' . $ligne('jury_etudiant', $nom($st)) . $ligne('stg_formation',
            reclamation::libelle_categorie((int) $st->categoryid)) . $ligne('stg_organisme', s($st->organisme ?: '–'))
        . $ligne('stg_tuteur', s($st->tuteur ?: '–')) . $ligne('stg_periode', $jour((int) $st->datedebut) . ' – ' . $jour((int) $st->datefin))
        . $ligne('stg_encadrant', $enc ? s(fullname($enc)) : '–')
        . ($st->timesoutenance ? $ligne('stg_soutenance', userdate((int) $st->timesoutenance, get_string('strftimedaydatetime', 'langconfig'))
            . ' · ' . s($st->salle ?: '–')) : '')
        . ($st->jury ? $ligne('stg_jury', nl2br(s($st->jury))) : '')
        . ($st->note !== null ? $ligne('stg_note', '<strong>' . str_replace('.', ',', sprintf('%.2f', (float) $st->note)) . ' / 20</strong>') : '')
        . '</div>'
        . ($st->statut === 'a_corriger' && $st->motif ? '<div class="alert alert-warning mt-3 mb-0">' . theme_urdfs_str('stg_motif')
            . ' : ' . s($st->motif) . '</div>' : '')
        . ($st->avis ? '<div class="urdfs-rel-jury mt-3 mb-0"><strong>' . theme_urdfs_str('stg_avis') . '</strong><br>'
            . nl2br(s($st->avis)) . '</div>' : '') . '</section>';

    // Documents : convention et rapport.
    $docs = '';
    foreach (['convention', 'rapport'] as $quoi) {
        $liens = pj::liens('stage', (int) $st->id, '/' . $quoi . '/');
        $depot = $moi && in_array($st->statut, ['valide', 'rapport_depose', 'soutenance'], true)
            ? '<form method="post" enctype="multipart/form-data" action="' . $home->out() . '" class="urdfs-dem-form">' . $sess
                . $hidden(['action' => 'fichier', 'sid' => $st->id, 'quoi' => $quoi])
                . '<input type="file" name="fichier" class="form-control form-control-sm" required>'
                . '<button class="btn btn-sm btn-outline-primary">' . theme_urdfs_str($liens ? 'stg_remplacer' : 'stg_deposer') . '</button></form>'
            : '';
        $docs .= '<div class="urdfs-stg-doc"><h4 class="urdfs-recl-h">' . theme_urdfs_str('stg_doc_' . $quoi) . '</h4>'
            . ($liens ?: '<p class="urdfs-stu-muted small mb-2">' . theme_urdfs_str('stg_pas_de_fichier') . '</p>') . $depot . '</div>';
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_documents') . '</h3>'
        . ($moi && in_array($st->statut, ['propose', 'a_corriger'], true) ? '<p class="urdfs-stu-muted">'
            . theme_urdfs_str('stg_documents_apres') . '</p>' : '') . '<div class="urdfs-stg-docs">' . $docs . '</div></section>';

    // Étudiant(e) : modifier tant que ce n'est pas validé.
    if ($moi && stage::modifiable($st)) {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_modifier') . '</h3>' . $form($st) . '</section>';
    }
    // Encadrant(e) : avis.
    if ($encadre || $gere) {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_avis') . '</h3><form method="post" action="' . $home->out()
            . '" class="urdfs-recl-form">' . $sess . $hidden(['action' => 'avis', 'sid' => $st->id])
            . '<label class="urdfs-recl-full"><textarea name="avis" rows="3" class="form-control" maxlength="2000">' . s((string) $st->avis)
            . '</textarea></label><div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-outline-primary">'
            . get_string('savechanges') . '</button></div></form></section>';
    }
    // Responsable : décision, soutenance, note.
    if ($gere) {
        $encs = stage::encadrants((int) $st->categoryid);
        $opts = implode('', array_map(fn($u) => '<option value="' . $u->id . '"' . ((int) $st->encadrantid === (int) $u->id ? ' selected' : '')
            . '>' . s(fullname($u)) . '</option>', $encs));
        $gestion = '';
        if (in_array($st->statut, ['propose', 'a_corriger', 'valide'], true)) {
            $gestion .= '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess
                . $hidden(['action' => 'decider', 'sid' => $st->id, 'decision' => 'valider'])
                . '<label class="urdfs-exam-span2">' . theme_urdfs_str('stg_encadrant') . '<select name="encadrantid" class="form-select" required>'
                . '<option value="">–</option>' . $opts . '</select></label><div class="urdfs-recl-btns align-self-end"><button class="btn btn-primary">'
                . theme_urdfs_str($st->statut === 'valide' ? 'stg_changer_encadrant' : 'stg_valider') . '</button></div></form>';
            if ($st->statut !== 'valide') {
                $gestion .= '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form mt-3">' . $sess
                    . $hidden(['action' => 'decider', 'sid' => $st->id, 'decision' => 'corriger'])
                    . '<label class="urdfs-exam-span2">' . theme_urdfs_str('stg_motif') . '<input type="text" name="motif" maxlength="500"'
                    . ' class="form-control" required></label><div class="urdfs-recl-btns align-self-end"><button class="btn btn-outline-danger">'
                    . theme_urdfs_str('stg_a_corriger') . '</button></div></form>';
            }
        }
        if (in_array($st->statut, ['valide', 'rapport_depose', 'soutenance'], true)) {
            $t = (int) $st->timesoutenance ?: usergetmidnight(time() + 14 * DAYSECS) + 9 * HOURSECS;
            $gestion .= '<h4 class="urdfs-recl-h mt-4">' . theme_urdfs_str('stg_soutenance') . '</h4>'
                . '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess
                . $hidden(['action' => 'planifier', 'sid' => $st->id])
                . '<label>' . theme_urdfs_str('exam_date') . '<input type="date" name="jour" class="form-control" required value="'
                . userdate($t, '%Y-%m-%d', 99, false) . '"></label>'
                . '<label>' . theme_urdfs_str('exam_heure') . '<input type="time" name="heure" class="form-control" required value="'
                . userdate($t, '%H:%M', 99, false) . '"></label>'
                . '<label>' . theme_urdfs_str('exam_salle') . '<input type="text" name="salle" maxlength="255" class="form-control" value="'
                . s((string) $st->salle) . '"></label>'
                . '<label class="urdfs-recl-full">' . theme_urdfs_str('stg_jury') . '<textarea name="jury" rows="2" class="form-control"'
                . ' placeholder="' . s(theme_urdfs_str('jury_membres_ph')) . '">' . s((string) $st->jury) . '</textarea></label>'
                . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-outline-primary">' . theme_urdfs_str('stg_planifier')
                . '</button></div></form>';
        }
        if ($st->statut === 'soutenance') {
            $gestion .= '<h4 class="urdfs-recl-h mt-4">' . theme_urdfs_str('stg_note') . '</h4>'
                . '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess
                . $hidden(['action' => 'noter', 'sid' => $st->id])
                . '<label>' . theme_urdfs_str('stg_note_sur20') . '<input type="text" name="note" inputmode="decimal" class="form-control"'
                . ' required></label><div class="urdfs-recl-btns align-self-end"><button class="btn btn-primary">' . theme_urdfs_str('stg_noter')
                . '</button></div></form>';
        }
        if ($gestion) {
            $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_gestion') . '</h3>' . $gestion . '</section>';
        }
    }

} else {
    // --- Listes ----------------------------------------------------------------------
    $mes = stage::liste('mes');
    $encadres = stage::liste('encadre');
    $gestion = stage::gestionnaire() || \local_urdfs\evaluation::est_admin();
    $lien = fn(stdClass $s) => (new moodle_url($home, ['id' => $s->id]))->out();
    if ($mes || stage::formations_de((int) $USER->id)) {
        $rows = array_map(fn($s) => ['<a href="' . $lien($s) . '"><strong>' . theme_urdfs_str('stg_type_' . $s->type) . '</strong> · '
            . s($s->sujet) . '</a>', s($s->organisme ?: '–'), $jour((int) $s->datedebut) . ' – ' . $jour((int) $s->datefin),
            $badge($s->statut)], array_values($mes));
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_mes') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('stg_mes_desc') . '</p>'
            . ($rows ? $table([theme_urdfs_str('stg_sujet'), theme_urdfs_str('stg_organisme'), theme_urdfs_str('stg_periode'),
                theme_urdfs_str('fiche_statut')], $rows) : '')
            . '<h4 class="urdfs-recl-h mt-3">' . theme_urdfs_str('stg_declarer') . '</h4>' . $form(null) . '</section>';
    }
    if ($encadres) {
        $rows = array_map(fn($s) => ['<a href="' . $lien($s) . '">' . $nom($s) . '</a>', theme_urdfs_str('stg_type_' . $s->type) . ' · '
            . s($s->sujet), $s->timesoutenance ? $jour((int) $s->timesoutenance) : '–', $badge($s->statut)], array_values($encadres));
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_encadres') . '</h3>'
            . $table([theme_urdfs_str('jury_etudiant'), theme_urdfs_str('stg_sujet'), theme_urdfs_str('stg_soutenance'),
                theme_urdfs_str('fiche_statut')], $rows) . '</section>';
    }
    if ($gestion) {
        $tous = stage::liste('gestion');
        $nav = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">';
        foreach (array_merge([''], stage::STATUTS) as $k) {
            $n = $k === '' ? count($tous) : count(array_filter($tous, fn($s) => $s->statut === $k));
            if ($k !== '' && !$n) {
                continue;
            }
            $nav .= '<a class="' . ($filtre === $k ? 'is-on' : '') . '" href="' . (new moodle_url($home, array_filter(['filtre' => $k])))->out()
                . '">' . ($k === '' ? theme_urdfs_str('jury_tous') : theme_urdfs_str('stg_st_' . $k)) . ' <span class="urdfs-tab-n">'
                . $n . '</span></a>';
        }
        $nav .= '</nav>';
        $rows = [];
        foreach ($tous as $s) {
            if ($filtre !== '' && $s->statut !== $filtre) {
                continue;
            }
            $rows[] = ['<a href="' . $lien($s) . '">' . $nom($s) . '</a>', theme_urdfs_str('stg_type_' . $s->type) . ' · ' . s($s->sujet)
                . '<small class="d-block urdfs-stu-muted">' . reclamation::libelle_categorie((int) $s->categoryid) . '</small>',
                s($s->organisme ?: '–'), $badge($s->statut)];
        }
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('stg_formations') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('stg_formations_desc') . '</p>' . $nav
            . ($rows ? $table([theme_urdfs_str('jury_etudiant'), theme_urdfs_str('stg_sujet'), theme_urdfs_str('stg_organisme'),
                theme_urdfs_str('fiche_statut')], $rows) : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('stg_aucun') . '</p>')
            . '</section>';
    }
    if (!$mes && !$encadres && !$gestion && !stage::formations_de((int) $USER->id)) {
        $out .= '<section class="urdfs-edt-card"><p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('stg_aucun') . '</p></section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

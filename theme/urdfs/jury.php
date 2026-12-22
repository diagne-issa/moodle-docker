<?php
/**
 * URDFS - Jurys et délibérations.
 *
 * Responsable pédagogique (ses formations) et administration : jury d'un
 * semestre, décisions proposées d'après les notes, ajustements du jury (points
 * de jury, décision, observation), clôture (notes verrouillées), procès-verbal
 * (PDF) et publication des résultats aux étudiant(e)s.
 *
 *   /theme/urdfs/jury.php
 *   /theme/urdfs/jury.php?jury=<id>
 *   /theme/urdfs/jury.php?jury=<id>&pdf=1     procès-verbal
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\evaluation;
use local_urdfs\jury;
use local_urdfs\reclamation;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$juryid = optional_param('jury', 0, PARAM_INT);
$filtre = optional_param('filtre', '', PARAM_ALPHA);

$home = new moodle_url('/theme/urdfs/jury.php');
$PAGE->set_url(new moodle_url($home, array_filter(['jury' => $juryid, 'filtre' => $filtre])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('jury_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$nopermission = fn() => new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
if (!evaluation::gestionnaire() && !evaluation::est_admin()) {
    throw $nopermission();
}
$date = function(string $v): int {
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $d) ? make_timestamp((int) $d[1], (int) $d[2], (int) $d[3], 9) : 0;
};

// --- Procès-verbal ---------------------------------------------------------------
if ($juryid && optional_param('pdf', 0, PARAM_BOOL)) {
    $j = jury::get($juryid);
    if (!jury::peut_voir($j) || $j->statut === 'preparation') {
        throw $nopermission();
    }
    $decisions = jury::decisions((int) $j->id);
    (new \local_urdfs\examen_pdf())->pv($j, $decisions, jury::stats($decisions),
        clean_filename('pv-deliberation-' . reclamation::libelle_texte((int) $j->categoryid) . '-' . $j->session . '.pdf'));
    exit;
}

// --- Actions ----------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'creer') {
        $catid = required_param('categoryid', PARAM_INT);
        $session = optional_param('session', 'normale', PARAM_ALPHA) === 'rattrapage' ? 'rattrapage' : 'normale';
        $t = $date(optional_param('date', '', PARAM_RAW_TRIMMED));
        if (!jury::peut_gerer($catid) || !isset(jury::semestres()[$catid])) {
            redirect($home, theme_urdfs_str('recl_err_perimetre'), null, $ko);
        }
        if (!$t) {
            redirect($home, theme_urdfs_str('recl_err_dates'), null, $ko);
        }
        $j = (object) ['categoryid' => $catid, 'session' => $session, 'timejury' => $t,
            'president' => trim(optional_param('president', '', PARAM_TEXT)) ?: null,
            'membres' => trim(optional_param('membres', '', PARAM_TEXT)) ?: null, 'statut' => 'preparation',
            'usercreated' => $USER->id, 'timecreated' => time(), 'timemodified' => time(), 'timepublie' => 0];
        $j->id = $DB->insert_record('local_urdfs_jury', $j);
        $n = jury::calculer($j);
        redirect(new moodle_url($home, ['jury' => $j->id]), theme_urdfs_str('jury_cree', $n), null, $ok);
    }

    $j = jury::get(required_param('jury', PARAM_INT));
    if (!jury::peut_gerer((int) $j->categoryid)) {
        throw $nopermission();
    }
    $back = new moodle_url($home, ['jury' => $j->id]);
    switch ($action) {
        case 'infos':
            if ($j->statut === 'preparation') {
                $t = $date(optional_param('date', '', PARAM_RAW_TRIMMED));
                $DB->update_record('local_urdfs_jury', (object) ['id' => $j->id, 'timejury' => $t ?: $j->timejury,
                    'president' => trim(optional_param('president', '', PARAM_TEXT)) ?: null,
                    'membres' => trim(optional_param('membres', '', PARAM_TEXT)) ?: null,
                    'observations' => trim(optional_param('observations', '', PARAM_TEXT)) ?: null, 'timemodified' => time()]);
            }
            redirect($back, theme_urdfs_str('jury_infos_ok'), null, $ok);
        case 'calculer':
            if ($j->statut === 'preparation') {
                $n = jury::calculer($j);
                redirect($back, theme_urdfs_str('jury_calcule', $n), null, $ok);
            }
            redirect($back);
        case 'enregistrer':
            $decs = optional_param_array('dec', [], PARAM_ALPHA);
            $pts = optional_param_array('pts', [], PARAM_RAW_TRIMMED);
            $obs = optional_param_array('obs', [], PARAM_TEXT);
            $n = 0;
            $err = null;
            foreach ($DB->get_records('local_urdfs_jury_decision', ['juryid' => $j->id]) as $d) {
                if (!isset($decs[$d->id])) {
                    continue;
                }
                $p = (float) str_replace(',', '.', (string) ($pts[$d->id] ?? '0'));
                $o = trim((string) ($obs[$d->id] ?? ''));
                if ($decs[$d->id] === $d->decision && abs($p - (float) $d->points) < 0.001 && $o === (string) $d->observation) {
                    continue;
                }
                $err = jury::modifier($j, $d, $decs[$d->id], $p, $o) ?? $err;
                $n++;
            }
            redirect(new moodle_url($back, [], 'decisions'), $err ? theme_urdfs_str($err) : theme_urdfs_str('jury_enregistre', $n), null,
                $err ? $ko : $ok);
        case 'reinit':
            $d = $DB->get_record('local_urdfs_jury_decision', ['id' => required_param('did', PARAM_INT), 'juryid' => $j->id], '*',
                MUST_EXIST);
            jury::reinitialiser($j, $d);
            redirect(new moodle_url($back, [], 'decisions'));
        case 'clore':
            $err = jury::clore($j);
            redirect($back, theme_urdfs_str($err ?? 'jury_clos'), null, $err ? $ko : $ok);
        case 'rouvrir':
            jury::rouvrir($j);
            redirect($back, theme_urdfs_str('jury_rouvert'), null, $ok);
        case 'publier':
            $n = jury::publier($j);
            redirect($back, theme_urdfs_str('jury_publie', $n), null, $ok);
        case 'depublier':
            jury::depublier($j);
            redirect($back, theme_urdfs_str('jury_depublie'), null, $ok);
        case 'supprimer':
            if ($j->statut !== 'publie') {
                $DB->delete_records('local_urdfs_jury_decision', ['juryid' => $j->id]);
                $DB->delete_records('local_urdfs_jury', ['id' => $j->id]);
            }
            redirect($home, theme_urdfs_str('jury_supprime'), null, $ok);
    }
    redirect($back);
}

// --- Affichage ----------------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows, string $cls = '') => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table '
    . $cls . '"><thead><tr>' . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$jour = fn(int $t) => '<span class="text-nowrap">' . userdate($t, get_string('strftimedatefullshort')) . '</span>';
$statut = fn(stdClass $j) => '<span class="urdfs-recl-st ' . ['preparation' => 'is-fiche-signee', 'delibere' => 'is-fiche-validee',
    'publie' => 'is-fiche-payee'][$j->statut] . '">' . theme_urdfs_str('jury_st_' . $j->statut) . '</span>';
$decbadge = fn(string $d) => '<span class="urdfs-recl-st is-dec-' . $d . '">' . theme_urdfs_str('jury_dec_' . $d) . '</span>';
$btn = fn(string $action, array $f, string $label, string $cls = 'btn btn-sm btn-outline-primary', string $confirm = '')
    => '<form method="post" action="' . $home->out() . '" class="d-inline"' . ($confirm ? ' onsubmit="return confirm(\''
    . addslashes_js($confirm) . '\')"' : '') . '>' . $sess . $hidden(['action' => $action] + $f) . '<button class="' . $cls . '">'
    . $label . '</button></form>';
$fmt = fn($n) => $n === null ? '–' : str_replace('.', ',', sprintf('%.2f', (float) $n));
$num = fn($n) => rtrim(rtrim(str_replace('.', ',', sprintf('%.1f', (float) $n)), '0'), ',');
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('jury_retour') . '</a></p>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-jury">';

if ($juryid) {
    $j = jury::get($juryid);
    if (!jury::peut_voir($j)) {
        throw $nopermission();
    }
    $gere = jury::peut_gerer((int) $j->categoryid);
    $prep = $j->statut === 'preparation' && $gere;
    $decisions = jury::decisions((int) $j->id);
    $stats = jury::stats($decisions);
    $f = ['jury' => $j->id];
    $pv = '<a class="btn btn-sm btn-outline-secondary" href="' . (new moodle_url($home, ['jury' => $j->id, 'pdf' => 1]))->out()
        . '"><i class="fa-solid fa-file-pdf me-1" aria-hidden="true"></i>' . theme_urdfs_str('jury_pv') . '</a>';
    $actions = '';
    if ($gere) {
        $actions = match ($j->statut) {
            'preparation' => $btn('calculer', $f, theme_urdfs_str('jury_recalculer'), 'btn btn-sm btn-outline-secondary') . ' '
                . $btn('clore', $f, theme_urdfs_str('jury_clore'), 'btn btn-sm btn-primary', theme_urdfs_str('jury_clore_conf')) . ' '
                . $btn('supprimer', $f, get_string('delete'), 'btn btn-sm btn-link text-danger', theme_urdfs_str('jury_supprimer_conf')),
            'delibere' => $pv . ' ' . $btn('rouvrir', $f, theme_urdfs_str('jury_rouvrir'), 'btn btn-sm btn-outline-secondary') . ' '
                . $btn('publier', $f, theme_urdfs_str('jury_publier'), 'btn btn-sm btn-primary', theme_urdfs_str('jury_publier_conf')),
            'publie' => $pv . ' ' . $btn('depublier', $f, theme_urdfs_str('jury_depublier'), 'btn btn-sm btn-outline-secondary',
                theme_urdfs_str('jury_depublier_conf')),
        };
    } else if ($j->statut !== 'preparation') {
        $actions = $pv;
    }
    $out .= $back . '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">'
        . reclamation::libelle_categorie((int) $j->categoryid) . ' ' . $statut($j) . '</h3><div class="urdfs-exam-actions">'
        . $actions . '</div></div><p class="urdfs-stu-muted">' . theme_urdfs_str('exam_type_' . $j->session) . ' · '
        . theme_urdfs_str('jury_date') . ' ' . $jour((int) $j->timejury)
        . ($j->president ? ' · ' . theme_urdfs_str('jury_president') . ' : ' . s($j->president) : '') . '</p>'
        . '<p class="urdfs-stu-muted small mb-3">' . theme_urdfs_str('jury_' . $j->statut . '_desc') . '</p>'
        . '<div class="urdfs-abs-kpis is-4"><div class="urdfs-abs-kpi"><strong>' . $stats->n . '</strong><span>'
        . theme_urdfs_str('jury_effectif') . '</span></div><div class="urdfs-abs-kpi is-e"><strong>' . $stats->reussite
        . '<small> %</small></strong><span>' . theme_urdfs_str('jury_reussite') . '</span></div><div class="urdfs-abs-kpi"><strong>'
        . $fmt($stats->moyenne) . '<small> / 20</small></strong><span>' . theme_urdfs_str('jury_moy_promo') . '</span></div>'
        . '<div class="urdfs-abs-kpi' . ($stats->par['incomplet'] ? ' is-a' : '') . '"><strong>' . $stats->par['incomplet']
        . '</strong><span>' . theme_urdfs_str('jury_incomplets') . '</span></div></div></section>';

    // Décisions.
    $onglets = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">';
    foreach (array_merge([''], jury::DECISIONS) as $k) {
        $n = $k === '' ? $stats->n : $stats->par[$k];
        if ($k !== '' && !$n) {
            continue;
        }
        $onglets .= '<a href="' . (new moodle_url($home, array_filter(['jury' => $j->id, 'filtre' => $k]), 'decisions'))->out() . '"'
            . ($filtre === $k ? ' class="is-on" aria-current="page"' : '') . '>' . ($k === '' ? theme_urdfs_str('jury_tous')
            : theme_urdfs_str('jury_dec_' . $k)) . ' <span class="urdfs-tab-n">' . $n . '</span></a>';
    }
    $onglets .= '</nav>';
    $choix = fn(stdClass $d) => '<select name="dec[' . $d->id . ']" class="form-select form-select-sm">'
        . implode('', array_map(fn($k) => '<option value="' . $k . '"' . ($k === $d->decision ? ' selected' : '') . '>'
            . theme_urdfs_str('jury_dec_' . $k) . '</option>', jury::DECISIONS)) . '</select>';
    $rows = [];
    foreach ($decisions as $d) {
        if ($filtre !== '' && $d->decision !== $filtre) {
            continue;
        }
        $acquis = in_array($d->decision, jury::VALIDANTES, true) ? $d->credits : $d->acquis;
        $nom = '<a class="urdfs-jury-nom" href="' . (new moodle_url('/local/urdfs/releve.php', ['userid' => $d->userid]))->out()
            . '"><strong>' . s(core_text::strtoupper($d->lastname)) . '</strong> ' . s($d->firstname) . '</a>'
            . ($d->idnumber ? '<small class="d-block urdfs-stu-muted">' . s($d->idnumber) . '</small>' : '');
        $modif = $d->manuelle ? ' <span class="urdfs-jury-modif" title="' . s(theme_urdfs_str('jury_modifiee')) . '">'
            . theme_urdfs_str('jury_modifiee_court') . '</span>' . ($prep ? ' ' . $btn('reinit', $f + ['did' => $d->id],
                theme_urdfs_str('jury_reinit'), 'btn btn-sm btn-link p-0 align-baseline') : '') : '';
        $rows[] = [$d->rang ?? '–', $nom, $fmt($d->moyenne),
            $prep ? '<input type="number" name="pts[' . $d->id . ']" form="urdfs-jury-form" min="0" max="2" step="0.25"'
                . ' class="form-control form-control-sm urdfs-jury-pts" value="' . ((float) $d->points ? (float) $d->points : 0) . '">'
                : ((float) $d->points ? '+' . $fmt($d->points) : '–'),
            '<strong>' . $fmt($d->finale) . '</strong>', $num($acquis) . ' / ' . $num($d->credits), (int) $d->uesko,
            ($prep ? str_replace('<select ', '<select form="urdfs-jury-form" ', $choix($d)) : $decbadge($d->decision)) . $modif,
            $d->mention ? theme_urdfs_str('jury_mention_' . $d->mention) : '–',
            $prep ? '<input type="text" name="obs[' . $d->id . ']" form="urdfs-jury-form" maxlength="255"'
                . ' class="form-control form-control-sm" value="' . s((string) $d->observation) . '">' : s((string) $d->observation)];
    }
    $out .= '<section class="urdfs-edt-card" id="decisions"><div class="urdfs-recl-top"><h3 class="mb-0">' . theme_urdfs_str('jury_decisions')
        . '</h3>' . ($prep && $rows ? '<button class="btn btn-sm btn-primary" form="urdfs-jury-form">' . theme_urdfs_str('jury_enregistrer')
            . '</button>' : '') . '</div>' . $onglets
        . ($prep ? '<form id="urdfs-jury-form" method="post" action="' . $home->out() . '">' . $sess
            . $hidden(['action' => 'enregistrer', 'jury' => $j->id]) . '</form>' : '')
        . ($rows ? $table([theme_urdfs_str('jury_rang'), theme_urdfs_str('jury_etudiant'), theme_urdfs_str('jury_moyenne'),
            theme_urdfs_str('jury_points'), theme_urdfs_str('jury_finale'), theme_urdfs_str('jury_ects'), theme_urdfs_str('jury_uesko'),
            theme_urdfs_str('jury_decision'), theme_urdfs_str('jury_mention'), theme_urdfs_str('jury_observation')], $rows, 'urdfs-jury-table')
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('jury_aucun_etudiant') . '</p>')
        . '<p class="urdfs-stu-muted small mt-3 mb-0">' . theme_urdfs_str(jury::compensation() ? 'jury_regle_comp' : 'jury_regle_sans')
        . '</p></section>';

    // Composition et observations.
    if ($prep) {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('jury_composition') . '</h3>'
            . '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess
            . $hidden(['action' => 'infos', 'jury' => $j->id])
            . '<label>' . theme_urdfs_str('jury_date') . '<input type="date" name="date" class="form-control" required value="'
            . userdate((int) $j->timejury, '%Y-%m-%d', 99, false) . '"></label>'
            . '<label class="urdfs-exam-span2">' . theme_urdfs_str('jury_president') . '<input type="text" name="president" maxlength="255"'
            . ' class="form-control" value="' . s((string) $j->president) . '"></label>'
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('jury_membres') . '<textarea name="membres" rows="2" class="form-control"'
            . ' placeholder="' . s(theme_urdfs_str('jury_membres_ph')) . '">' . s((string) $j->membres) . '</textarea></label>'
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('jury_observations') . '<textarea name="observations" rows="2"'
            . ' class="form-control">' . s((string) $j->observations) . '</textarea></label>'
            . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-outline-primary">' . get_string('savechanges')
            . '</button></div></form></section>';
    } else if ($j->membres || $j->observations) {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('jury_composition') . '</h3>'
            . ($j->membres ? '<p><span class="urdfs-recl-k">' . theme_urdfs_str('jury_membres') . '</span><br>' . nl2br(s($j->membres)) . '</p>' : '')
            . ($j->observations ? '<p class="mb-0"><span class="urdfs-recl-k">' . theme_urdfs_str('jury_observations') . '</span><br>'
                . nl2br(s($j->observations)) . '</p>' : '') . '</section>';
    }

} else {
    // --- Accueil : jurys ----------------------------------------------------------------
    $semestres = jury::semestres();
    $voir = evaluation::est_admin() ? null : reclamation::perimetre_responsable();
    $rows = [];
    foreach ($DB->get_records('local_urdfs_jury', null, 'timejury DESC', '*', 0, 100) as $j) {
        if ($voir !== null && !in_array((int) $j->categoryid, $voir, true)) {
            continue;
        }
        $st = jury::stats(jury::decisions((int) $j->id));
        $rows[] = ['<a href="' . (new moodle_url($home, ['jury' => $j->id]))->out() . '"><strong>'
            . reclamation::libelle_categorie((int) $j->categoryid) . '</strong></a>', theme_urdfs_str('exam_type_' . $j->session),
            $jour((int) $j->timejury), $st->n, $st->n ? $st->reussite . ' %' : '–', $statut($j)];
    }
    $opts = implode('', array_map(fn($id, $l) => '<option value="' . $id . '">' . $l . '</option>', array_keys($semestres),
        $semestres));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('jury_jurys') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('jury_intro') . '</p>'
        . ($opts && evaluation::gestionnaire() ? '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">'
            . $sess . $hidden(['action' => 'creer'])
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('jury_semestre') . '<select name="categoryid" class="form-select" required>'
            . $opts . '</select></label>'
            . '<label>' . theme_urdfs_str('exam_type') . '<select name="session" class="form-select"><option value="normale">'
            . theme_urdfs_str('exam_type_normale') . '</option><option value="rattrapage">' . theme_urdfs_str('exam_type_rattrapage')
            . '</option></select></label>'
            . '<label>' . theme_urdfs_str('jury_date') . '<input type="date" name="date" class="form-control" required value="'
            . date('Y-m-d') . '"></label>'
            . '<label>' . theme_urdfs_str('jury_president') . '<input type="text" name="president" maxlength="255" class="form-control">'
            . '</label>'
            . '<label class="urdfs-recl-full">' . theme_urdfs_str('jury_membres') . '<textarea name="membres" rows="2" class="form-control"'
            . ' placeholder="' . s(theme_urdfs_str('jury_membres_ph')) . '"></textarea></label>'
            . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('jury_creer')
            . '</button></div></form>' : '')
        . ($rows ? $table([theme_urdfs_str('jury_semestre'), theme_urdfs_str('exam_type'), theme_urdfs_str('jury_date'),
            theme_urdfs_str('jury_effectif'), theme_urdfs_str('jury_reussite'), theme_urdfs_str('fiche_statut')], $rows)
            : '<p class="urdfs-stu-muted mb-0 mt-3">' . theme_urdfs_str('jury_aucun') . '</p>') . '</section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

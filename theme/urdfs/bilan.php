<?php
/**
 * URDFS - Bilan de fin de semestre (responsable pédagogique, administration).
 *
 *   /theme/urdfs/bilan.php?categoryid=<semestre>
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\bilan;
use local_urdfs\evaluation;
use local_urdfs\jury;
use local_urdfs\reclamation;

require_login(null, false);
if (!evaluation::gestionnaire() && !evaluation::est_admin()) {
    throw new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
}
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$home = new moodle_url('/theme/urdfs/bilan.php');
$PAGE->set_url(new moodle_url($home, array_filter(['categoryid' => $categoryid])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('bil_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

// Semestres visibles : tous (administration) ou ceux du périmètre (responsable).
$scope = evaluation::est_admin() ? null : reclamation::perimetre_responsable();
$semestres = [];
foreach ($DB->get_records('course_categories', ['depth' => 5], 'sortorder', 'id') as $c) {
    if ($scope === null || in_array((int) $c->id, $scope, true)) {
        $semestres[(int) $c->id] = reclamation::libelle_categorie((int) $c->id);
    }
}
if ($categoryid && !isset($semestres[$categoryid])) {
    throw new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
}

$fmt = fn($n, int $d = 1) => $n === null ? '–' : str_replace('.', ',', rtrim(rtrim(sprintf('%.' . $d . 'f', (float) $n), '0'), '.'));
$kpi = fn(string $v, string $k, string $cls = '') => '<div class="urdfs-abs-kpi ' . $cls . '"><strong>' . $v . '</strong><span>'
    . theme_urdfs_str($k) . '</span></div>';
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';

echo $OUTPUT->header();
$opts = implode('', array_map(fn($id, $l) => '<option value="' . $id . '"' . ($id === $categoryid ? ' selected' : '') . '>' . $l
    . '</option>', array_keys($semestres), $semestres));
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-bilan">'
    . '<section class="urdfs-edt-card urdfs-bil-choix"><form method="get" action="' . $home->out() . '" class="urdfs-dem-form">'
    . '<label class="flex-grow-1 mb-0"><span class="visually-hidden">' . theme_urdfs_str('jury_semestre') . '</span>'
    . '<select name="categoryid" class="form-select" onchange="this.form.submit()"><option value="">' . theme_urdfs_str('bil_choisir')
    . '</option>' . $opts . '</select></label>'
    . ($categoryid ? '<button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="fa-solid fa-print me-1"'
        . ' aria-hidden="true"></i>' . theme_urdfs_str('bil_imprimer') . '</button>' : '') . '</form></section>';

if ($categoryid) {
    $b = bilan::semestre($categoryid);
    $out .= '<h3 class="urdfs-bil-titre">' . $semestres[$categoryid] . '</h3>';

    // Résultats.
    if ($b->jury) {
        $st = $b->stats;
        $parts = [];
        foreach ($st->par as $k => $n) {
            if ($n) {
                $parts[] = '<span class="urdfs-recl-st is-dec-' . $k . '">' . theme_urdfs_str('jury_dec_' . $k) . ' · ' . $n . '</span>';
            }
        }
        $ments = [];
        foreach (['tresbien', 'bien', 'assezbien', 'passable'] as $m) {
            if (!empty($b->mentions[$m])) {
                $ments[] = theme_urdfs_str('jury_mention_' . $m) . ' : ' . $b->mentions[$m];
            }
        }
        $out .= '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">' . theme_urdfs_str('bil_resultats') . '</h3>'
            . '<a href="' . (new moodle_url('/theme/urdfs/jury.php', ['jury' => $b->jury->id]))->out() . '" class="small">'
            . theme_urdfs_str('jury_st_' . $b->jury->statut) . ' · ' . userdate((int) $b->jury->timejury, get_string('strftimedatefullshort'))
            . '</a></div><div class="urdfs-abs-kpis is-4">' . $kpi((string) $st->n, 'jury_effectif')
            . $kpi($st->reussite . '<small> %</small>', 'jury_reussite', 'is-e') . $kpi($fmt($st->moyenne, 2) . '<small> / 20</small>', 'jury_moy_promo')
            . $kpi($fmt($st->max, 2) . ' / ' . $fmt($st->min, 2), 'bil_max_min') . '</div>'
            . '<div class="urdfs-bil-tags">' . implode(' ', $parts) . '</div>'
            . ($ments ? '<p class="urdfs-stu-muted small mt-2 mb-0">' . theme_urdfs_str('jury_mention') . ' · ' . implode(' · ', $ments) . '</p>' : '')
            . '</section>';
    } else {
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('bil_resultats') . '</h3><p class="urdfs-stu-muted mb-0">'
            . theme_urdfs_str('bil_pas_de_jury') . '</p></section>';
    }

    // Heures et assiduité.
    $h = $b->heures;
    $pct = $h->prevu > 0 ? round($h->fait / $h->prevu * 100) : null;
    $a = $b->assiduite;
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('bil_heures_assiduite') . '</h3><div class="urdfs-abs-kpis is-4">'
        . $kpi($fmt($h->fait) . '<small> / ' . $fmt($h->prevu) . ' h</small>', 'bil_heures_faites', $pct !== null && $pct < 80 ? 'is-a' : 'is-e')
        . $kpi($pct === null ? '–' : $pct . '<small> %</small>', 'bil_realisation')
        . $kpi($a->taux === null ? '–' : $a->taux . '<small> %</small>', 'bil_presence')
        . $kpi((string) $a->nonfaits, 'bil_appels_non_faits', $a->nonfaits ? 'is-a' : '') . '</div>'
        . '<p class="urdfs-stu-muted small mb-0">' . theme_urdfs_str('bil_assiduite_detail', (object) ['p' => $a->P, 'a' => $a->A, 'r' => $a->R,
            'e' => $a->E, 's' => $a->seances]) . '</p></section>';

    // Par cours.
    $rows = [];
    foreach ($b->cours as $c) {
        $r = $c->prevu ? round($c->fait / $c->prevu * 100) : null;
        $rows[] = ['<div class="urdfs-exam-cours"><strong>' . s($c->idnumber ?: $c->shortname) . '</strong> <span class="urdfs-stu-muted">'
            . format_string($c->fullname) . '</span></div><small class="urdfs-stu-muted">' . s($c->intervenants ?: '–') . '</small>',
            $fmt($c->prevu), $fmt($c->attribue), $fmt($c->planifie), $fmt($c->fait),
            $r === null ? '–' : '<span class="urdfs-abs-jauge"><span style="width:' . min(100, $r) . '%"></span></span>' . $r . ' %',
            $c->eval !== null ? '<strong>' . $fmt($c->eval) . '</strong> / 4 <small class="urdfs-stu-muted">(' . $c->evaln . ')</small>'
                : ($c->evaln ? '<small class="urdfs-stu-muted">' . theme_urdfs_str('eval_trop_peu_court') . '</small>' : '–')];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('bil_par_cours') . '</h3><p class="urdfs-stu-muted small">'
        . theme_urdfs_str('bil_par_cours_desc') . '</p>'
        . ($rows ? $table([theme_urdfs_str('abs_cours'), theme_urdfs_str('bil_prevu'), theme_urdfs_str('bil_attribue'),
            theme_urdfs_str('bil_planifie'), theme_urdfs_str('bil_fait'), theme_urdfs_str('bil_realisation'),
            theme_urdfs_str('bil_eval')], $rows) : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('eval_aucun_cours') . '</p>')
        . '</section>';

    // Examens.
    $rows = array_map(fn($s) => ['<a href="' . (new moodle_url('/theme/urdfs/examens.php', ['session' => $s->id]))->out() . '">'
        . format_string($s->nom) . '</a>', theme_urdfs_str('exam_type_' . $s->type), $s->nbepreuves, $s->sujets . ' / ' . $s->nbepreuves,
        $s->publiee ? '✓' : '–', $s->verrou ? '✓' : '–'], $b->examens);
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('bil_examens') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('exam_session'), theme_urdfs_str('exam_type'), theme_urdfs_str('exam_epreuves'),
            theme_urdfs_str('bil_sujets'), theme_urdfs_str('exam_st_publiee'), theme_urdfs_str('exam_st_verrou')], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('exam_aucune_session') . '</p>') . '</section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

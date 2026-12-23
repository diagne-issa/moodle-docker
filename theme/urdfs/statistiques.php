<?php
/**
 * URDFS - Statistiques pour le ministère : effectifs, réussite et abandons par
 * formation et par niveau ; export CSV.
 *
 *   /theme/urdfs/statistiques.php
 *   /theme/urdfs/statistiques.php?format=csv
 *
 * Effectifs : étudiant(e)s inscrit(e)s à au moins un cours du niveau. Réussite :
 * décisions du jury le plus récent (délibéré ou publié) de chaque semestre du
 * niveau. Abandons : décision « défaillant(e) », ou aucune connexion depuis
 * 60 jours. Répartition femmes / hommes si un champ de profil « sexe » ou
 * « genre » existe.
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\evaluation;
use local_urdfs\examen;
use local_urdfs\jury;
use local_urdfs\reclamation;

require_login(null, false);
if (!evaluation::est_admin() && !evaluation::gestionnaire()) {
    throw new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
}
$home = new moodle_url('/theme/urdfs/statistiques.php');
$PAGE->set_url($home);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('sta_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

$scope = evaluation::est_admin() ? null : reclamation::perimetre_responsable();
$champ = $DB->get_record_select('user_info_field', "shortname IN ('sexe', 'genre', 'gender')", null, 'id, shortname', IGNORE_MULTIPLE);
$inactif = time() - 60 * DAYSECS;

// Une ligne par niveau (profondeur 4) qui a des étudiant(e)s.
$lignes = [];
foreach ($DB->get_records('course_categories', ['depth' => 4], 'sortorder', 'id, path') as $niv) {
    if ($scope !== null && !in_array((int) $niv->id, $scope, true)) {
        continue;
    }
    $etudiants = [];
    foreach (array_keys(evaluation::cours_de((int) $niv->id)) as $cid) {
        foreach (examen::etudiants((int) $cid) as $u) {
            $etudiants[$u->id] = (int) $u->id;
        }
    }
    if (!$etudiants) {
        continue;
    }
    $l = (object) ['niveau' => reclamation::libelle_texte((int) $niv->id), 'inscrits' => count($etudiants), 'f' => null, 'h' => null,
        'deliberes' => 0, 'admis' => 0, 'rattrapage' => 0, 'ajournes' => 0, 'defaillants' => 0, 'inactifs' => 0];
    [$in, $params] = $DB->get_in_or_equal(array_values($etudiants), SQL_PARAMS_NAMED);
    $l->inactifs = $DB->count_records_select('user', "id $in AND lastaccess < :t", $params + ['t' => $inactif]);
    if ($champ) {
        $vals = $DB->get_fieldset_select('user_info_data', 'data', "fieldid = :f AND userid $in", $params + ['f' => $champ->id]);
        $l->f = count(array_filter($vals, fn($v) => in_array(core_text::strtolower(trim($v)), ['f', 'femme', 'féminin', 'female'], true)));
        $l->h = count(array_filter($vals, fn($v) => in_array(core_text::strtolower(trim($v)), ['m', 'h', 'homme', 'masculin', 'male'], true)));
    }
    // Décisions : jury le plus récent (délibéré ou publié) de chaque semestre du niveau.
    foreach ($DB->get_records_select('course_categories', 'depth = 5 AND ' . $DB->sql_like('path', ':p'), ['p' => $niv->path . '/%'], '',
            'id') as $sem) {
        $j = $DB->get_records_select('local_urdfs_jury', "categoryid = ? AND statut IN ('delibere', 'publie')", [$sem->id],
            'timejury DESC, id DESC', '*', 0, 1);
        if (!$j) {
            continue;
        }
        foreach ($DB->get_records('local_urdfs_jury_decision', ['juryid' => reset($j)->id], '', 'id, decision') as $d) {
            $l->deliberes++;
            if (in_array($d->decision, jury::VALIDANTES, true)) {
                $l->admis++;
            } else if ($d->decision === 'rattrapage') {
                $l->rattrapage++;
            } else if ($d->decision === 'ajourne') {
                $l->ajournes++;
            } else if ($d->decision === 'defaillant') {
                $l->defaillants++;
            }
        }
    }
    $l->reussite = $l->deliberes ? round($l->admis / $l->deliberes * 100) : null;
    $l->abandon = $l->inscrits ? round(($l->defaillants + $l->inactifs) / $l->inscrits * 100) : null;
    $lignes[] = $l;
}

$entetes = [theme_urdfs_str('sta_niveau'), theme_urdfs_str('sta_inscrits')];
if ($champ) {
    $entetes[] = theme_urdfs_str('sta_femmes');
    $entetes[] = theme_urdfs_str('sta_hommes');
}
$entetes = array_merge($entetes, [theme_urdfs_str('sta_deliberes'), theme_urdfs_str('sta_admis'), theme_urdfs_str('jury_dec_rattrapage'),
    theme_urdfs_str('jury_dec_ajourne'), theme_urdfs_str('jury_dec_defaillant'), theme_urdfs_str('jury_reussite'),
    theme_urdfs_str('sta_inactifs'), theme_urdfs_str('sta_abandon')]);
$valeurs = function(stdClass $l, bool $csv) use ($champ): array {
    $pct = fn($v) => $v === null ? ($csv ? '' : '–') : $v . ($csv ? '' : ' %');
    $r = [$l->niveau, $l->inscrits];
    if ($champ) {
        $r[] = $l->f;
        $r[] = $l->h;
    }
    return array_merge($r, [$l->deliberes, $l->admis, $l->rattrapage, $l->ajournes, $l->defaillants, $pct($l->reussite), $l->inactifs,
        $pct($l->abandon)]);
};

if (optional_param('format', '', PARAM_ALPHA) === 'csv') {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer('semicolon');
    $csv->set_filename('statistiques-' . \local_urdfs\documents::annee());
    $csv->add_data(array_map('strip_tags', $entetes));
    foreach ($lignes as $l) {
        $csv->add_data(\local_urdfs\conservation::csv_ligne($valeurs($l, true)));
    }
    $csv->download_file();
    exit;
}

echo $OUTPUT->header();
$tot = (object) ['inscrits' => array_sum(array_column($lignes, 'inscrits')), 'deliberes' => array_sum(array_column($lignes, 'deliberes')),
    'admis' => array_sum(array_column($lignes, 'admis')), 'inactifs' => array_sum(array_column($lignes, 'inactifs')),
    'defaillants' => array_sum(array_column($lignes, 'defaillants'))];
$kpi = fn(string $v, string $k, string $cls = '') => '<div class="urdfs-abs-kpi ' . $cls . '"><strong>' . $v . '</strong><span>'
    . theme_urdfs_str($k) . '</span></div>';
$rows = implode('', array_map(fn($l) => '<tr>' . implode('', array_map(fn($v) => '<td>' . s((string) $v) . '</td>', $valeurs($l, false)))
    . '</tr>', $lignes));
echo '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-sta"><section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">'
    . theme_urdfs_str('sta_annee', \local_urdfs\documents::annee()) . '</h3><a class="btn btn-outline-primary btn-sm" href="'
    . (new moodle_url($home, ['format' => 'csv']))->out() . '"><i class="fa-solid fa-file-csv me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('sta_csv') . '</a></div><div class="urdfs-abs-kpis is-4 mt-3">' . $kpi((string) $tot->inscrits, 'sta_inscrits')
    . $kpi($tot->deliberes ? round($tot->admis / $tot->deliberes * 100) . '<small> %</small>' : '–', 'jury_reussite', 'is-e')
    . $kpi((string) $tot->defaillants, 'jury_dec_defaillant') . $kpi((string) $tot->inactifs, 'sta_inactifs', $tot->inactifs ? 'is-a' : '')
    . '</div><p class="urdfs-stu-muted small">' . theme_urdfs_str('sta_methode') . ($champ ? '' : ' ' . theme_urdfs_str('sta_sans_sexe')) . '</p>'
    . ($rows ? '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
        . implode('', array_map(fn($h) => '<th>' . $h . '</th>', $entetes)) . '</tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('sta_aucun') . '</p>') . '</section></div>';
echo $OUTPUT->footer();

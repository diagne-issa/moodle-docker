<?php
/**
 * URDFS - Inscription pédagogique et contrat pédagogique.
 *
 * - Étudiant(e) : UE et EC de chaque semestre ouvert, inscriptions manquantes,
 *   UE non acquises des semestres précédents, signature du contrat.
 * - Responsable pédagogique (ses formations) et administration : contrats signés
 *   à valider (inscription aux EC manquants) ou à renvoyer.
 *
 *   /theme/urdfs/contrat.php
 *   /theme/urdfs/contrat.php?vue=equipe|traites
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\contrat;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$vue = optional_param('vue', '', PARAM_ALPHA);
$home = new moodle_url('/theme/urdfs/contrat.php');
$PAGE->set_url(new moodle_url($home, array_filter(['vue' => $vue])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('ctr_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'signer') {
        $err = contrat::signer(required_param('categoryid', PARAM_INT));
        redirect($home, theme_urdfs_str($err ?? 'ctr_signe_ok'), null, $err ? $ko : $ok);
    }
    $c = $DB->get_record('local_urdfs_contrat', ['id' => required_param('cid', PARAM_INT)], '*', MUST_EXIST);
    $err = contrat::decider($c, $action === 'valider', optional_param('motif', '', PARAM_TEXT));
    redirect(new moodle_url($home, ['vue' => 'equipe']), theme_urdfs_str($err ?? 'ctr_traite'), null, $err ? $ko : $ok);
}

$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$cls = ['signe' => 'is-fiche-signee', 'valide' => 'is-camp-ouverte', 'a_corriger' => 'is-dec-ajourne'];
$badge = fn(string $st) => '<span class="urdfs-recl-st ' . $cls[$st] . '">' . theme_urdfs_str('ctr_st_' . $st) . '</span>';
$jour = fn(int $t) => $t ? userdate($t, get_string('strftimedatefullshort')) : '–';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-ctr">';
$equipe = contrat::gestionnaire() || \local_urdfs\evaluation::est_admin();

if ($equipe && $vue !== '') {
    // --- Équipe -------------------------------------------------------------------
    $traites = $vue === 'traites';
    $liste = contrat::liste($traites ? ['valide', 'a_corriger'] : ['signe']);
    $nav = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top"><a class="' . (!$traites ? 'is-on' : '') . '" href="'
        . (new moodle_url($home, ['vue' => 'equipe']))->out() . '">' . theme_urdfs_str('ctr_tab_valider') . ' <span class="urdfs-tab-n">'
        . count(contrat::liste(['signe'])) . '</span></a><a class="' . ($traites ? 'is-on' : '') . '" href="'
        . (new moodle_url($home, ['vue' => 'traites']))->out() . '">' . theme_urdfs_str('ctr_tab_traites') . '</a></nav>';
    $rows = '';
    foreach ($liste as $c) {
        $n = count(json_decode((string) $c->cours, true) ?: []);
        $manq = 0;
        foreach (json_decode((string) $c->cours, true) ?: [] as $cid) {
            if ($DB->record_exists('course', ['id' => $cid]) && !is_enrolled(context_course::instance((int) $cid), (int) $c->userid)) {
                $manq++;
            }
        }
        $rows .= '<tr><td><a href="' . (new moodle_url('/local/urdfs/releve.php', ['userid' => $c->userid]))->out() . '"><strong>'
            . s(core_text::strtoupper($c->lastname)) . '</strong> ' . s($c->firstname) . '</a></td><td>'
            . \local_urdfs\reclamation::libelle_categorie((int) $c->categoryid) . '</td><td>' . theme_urdfs_str('ctr_ec_n', $n)
            . ($manq ? '<small class="d-block text-warning">' . theme_urdfs_str('ctr_manquants', $manq) . '</small>' : '') . '</td><td>'
            . $badge($c->statut) . '<small class="d-block urdfs-stu-muted">' . $jour((int) $c->timesigne) . '</small>'
            . ($c->motif ? '<small class="d-block">' . s($c->motif) . '</small>' : '') . '</td><td>'
            . ($c->statut === 'signe' ? '<form method="post" action="' . $home->out() . '" class="urdfs-dem-form">' . $sess
                . $hidden(['cid' => $c->id]) . '<input type="text" name="motif" class="form-control form-control-sm" maxlength="500"'
                . ' placeholder="' . s(theme_urdfs_str('ctr_motif_ph')) . '"><button class="btn btn-sm btn-primary" name="action" value="valider">'
                . theme_urdfs_str('ctr_valider') . '</button><button class="btn btn-sm btn-outline-danger" name="action" value="renvoyer">'
                . theme_urdfs_str('ctr_renvoyer') . '</button></form>' : '') . '</td></tr>';
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('ctr_equipe') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('ctr_equipe_desc') . '</p>' . $nav
        . ($rows ? '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr><th>' . theme_urdfs_str('jury_etudiant')
            . '</th><th>' . theme_urdfs_str('jury_semestre') . '</th><th>' . theme_urdfs_str('ctr_contenu') . '</th><th>'
            . theme_urdfs_str('fiche_statut') . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('ctr_aucun') . '</p>') . '</section>';
} else {
    // --- Étudiant(e) ------------------------------------------------------------------
    $sems = contrat::semestres((int) $USER->id);
    $dette = contrat::dette((int) $USER->id);
    if ($equipe) {
        $out .= '<p class="urdfs-cls-intro"><a href="' . (new moodle_url($home, ['vue' => 'equipe']))->out() . '">'
            . theme_urdfs_str('ctr_aller_equipe') . '</a></p>';
    }
    if ($dette) {
        $out .= '<section class="urdfs-edt-card urdfs-exam-ratt"><h3>' . theme_urdfs_str('ctr_dette') . '</h3><p class="urdfs-stu-muted">'
            . theme_urdfs_str('ctr_dette_desc') . '</p><ul class="urdfs-exam-list">'
            . implode('', array_map(fn($l) => '<li>' . s($l) . '</li>', $dette)) . '</ul></section>';
    }
    foreach ($sems as $cat => $s) {
        $c = $s['contrat'];
        $ues = '';
        foreach ($s['ues'] as $ue) {
            $ecs = implode('', array_map(fn($ec) => '<li>' . s($ec['code']) . ' · ' . s($ec['nom']) . ($ec['inscrit'] ? ''
                : ' <span class="urdfs-recl-st is-fiche-signee">' . theme_urdfs_str('ctr_a_inscrire') . '</span>') . '</li>', $ue['ecs']));
            $ues .= '<div class="urdfs-ctr-ue"><div class="urdfs-recl-top mb-1"><strong>' . s($ue['code']) . ' · ' . s($ue['nom'])
                . '</strong><span class="urdfs-stu-muted small">' . s((string) $ue['credits']) . ' ECTS</span></div><ul class="urdfs-exam-list">'
                . $ecs . '</ul></div>';
        }
        $etat = $c ? $badge($c->statut) . ' <small class="urdfs-stu-muted">' . theme_urdfs_str('ctr_signe_le') . ' ' . $jour((int) $c->timesigne)
            . '</small>' : '<span class="urdfs-recl-st is-camp-terminee">' . theme_urdfs_str('ctr_st_aucun') . '</span>';
        $signer = (!$c || $c->statut === 'a_corriger') ? '<form method="post" action="' . $home->out() . '" class="mt-3">' . $sess
            . $hidden(['action' => 'signer', 'categoryid' => $cat]) . '<label class="d-flex gap-2 align-items-start mb-2"><input type="checkbox"'
            . ' required class="form-check-input mt-1"><span>' . theme_urdfs_str('ctr_engagement') . '</span></label><button class="btn btn-primary">'
            . theme_urdfs_str('ctr_signer') . '</button></form>' : '';
        $out .= '<section class="urdfs-edt-card"><div class="urdfs-recl-top"><h3 class="mb-0">' . $s['libelle'] . '</h3>' . $etat . '</div>'
            . '<p class="urdfs-stu-muted small">' . theme_urdfs_str('ctr_credits', s((string) $s['credits']))
            . ($s['manquants'] ? ' · ' . theme_urdfs_str('ctr_manquants', count($s['manquants'])) : '') . '</p>'
            . ($c && $c->statut === 'a_corriger' && $c->motif ? '<div class="alert alert-warning">' . s($c->motif) . '</div>' : '')
            . '<div class="urdfs-ctr-ues">' . $ues . '</div>' . $signer . '</section>';
    }
    if (!$sems) {
        $out .= '<section class="urdfs-edt-card"><p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('ctr_aucun_semestre') . '</p></section>';
    }
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

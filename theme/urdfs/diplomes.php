<?php
/**
 * URDFS - Diplômes : délivrance, registre, PDF avec QR code.
 *
 * - Scolarité (administration) : étudiant(e)s d'une formation et semestres
 *   validés, délivrance, registre, révocation.
 * - Étudiant(e) : ses diplômes, téléchargement.
 *
 *   /theme/urdfs/diplomes.php?formation=<id>
 *   /theme/urdfs/diplomes.php?pdf=<id>
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\diplome;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$formation = optional_param('formation', 0, PARAM_INT);
$home = new moodle_url('/theme/urdfs/diplomes.php');
$PAGE->set_url(new moodle_url($home, array_filter(['formation' => $formation])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('dip_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$equipe = diplome::gestionnaire();

if ($pdf = optional_param('pdf', 0, PARAM_INT)) {
    $d = $DB->get_record('local_urdfs_diplome', ['id' => $pdf], '*', MUST_EXIST);
    if (!$equipe && ((int) $d->userid !== (int) $USER->id || $d->revoque)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:viewreports', 'nopermissions', '');
    }
    diplome::pdf($d);
    exit;
}

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey() && $equipe) {
    $back = new moodle_url($home, ['formation' => $formation]);
    if ($action === 'delivrer') {
        $d = optional_param('date', '', PARAM_RAW_TRIMMED);
        $t = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) ? make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 12) : 0;
        $res = diplome::delivrer(required_param('userid', PARAM_INT), $formation, optional_param('intitule', '', PARAM_TEXT),
            optional_param('mention', '', PARAM_TEXT), $t);
        redirect($back, theme_urdfs_str(is_int($res) ? 'dip_delivre' : $res), null, is_int($res) ? $ok : $ko);
    }
    if ($action === 'revoquer') {
        $dip = $DB->get_record('local_urdfs_diplome', ['id' => required_param('did', PARAM_INT)], '*', MUST_EXIST);
        $err = diplome::revoquer($dip, optional_param('motif', '', PARAM_TEXT));
        redirect($back, theme_urdfs_str($err ?? 'dip_revoque'), null, $err ? $ko : $ok);
    }
    redirect($back);
}

$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$jour = fn(int $t) => userdate($t, get_string('strftimedatefullshort'));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$pdflink = fn(stdClass $d) => '<a class="btn btn-sm btn-outline-secondary" href="' . (new moodle_url($home, ['pdf' => $d->id]))->out()
    . '"><i class="fa-solid fa-file-pdf me-1" aria-hidden="true"></i>PDF</a>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-dip">';

// Étudiant(e) : mes diplômes.
$miens = $DB->get_records('local_urdfs_diplome', ['userid' => $USER->id, 'revoque' => 0], 'timedelivre DESC');
if ($miens || !$equipe) {
    $rows = array_map(fn($d) => ['<strong>' . s($d->intitule) . '</strong>' . ($d->mention ? '<small class="d-block urdfs-stu-muted">'
        . s($d->mention) . '</small>' : ''), $jour((int) $d->timedelivre), s($d->numero), $pdflink($d)], array_values($miens));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dip_mes') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('dip_intitule'), theme_urdfs_str('dip_date'), theme_urdfs_str('dip_numero'), ''], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dip_aucun') . '</p>') . '</section>';
}

if ($equipe) {
    $forms = diplome::formations();
    $opts = implode('', array_map(fn($id, $l) => '<option value="' . $id . '"' . ($id === $formation ? ' selected' : '') . '>' . $l
        . '</option>', array_keys($forms), $forms));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dip_delivrance') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('dip_delivrance_desc') . '</p><form method="get" action="' . $home->out() . '" class="urdfs-dem-form mb-3">'
        . '<select name="formation" class="form-select" onchange="this.form.submit()"><option value="">' . theme_urdfs_str('dip_choisir')
        . '</option>' . $opts . '</select></form>';
    if ($formation && isset($forms[$formation])) {
        $rows = [];
        foreach (diplome::etudiants($formation) as $u) {
            $complet = $u->total && $u->valides >= $u->total;
            $rows[] = ['<strong>' . s(core_text::strtoupper($u->lastname)) . '</strong> ' . s($u->firstname)
                . ($u->idnumber ? '<small class="d-block urdfs-stu-muted">' . s($u->idnumber) . '</small>' : ''),
                '<span class="urdfs-recl-st ' . ($complet ? 'is-camp-ouverte' : 'is-camp-terminee') . '">' . $u->valides . ' / ' . $u->total
                . '</span>',
                $u->diplome ? s($u->diplome->numero) . ' ' . $pdflink($u->diplome)
                    : '<form method="post" action="' . $home->out() . '" class="urdfs-dem-form">' . $sess
                        . $hidden(['action' => 'delivrer', 'formation' => $formation, 'userid' => $u->id])
                        . '<input type="text" name="intitule" class="form-control form-control-sm" required maxlength="255" value="'
                        . s($forms[$formation]) . '"><input type="text" name="mention" class="form-control form-control-sm" maxlength="50"'
                        . ' placeholder="' . s(theme_urdfs_str('jury_mention')) . '" style="max-width:9rem"><input type="date" name="date"'
                        . ' class="form-control form-control-sm" required value="' . date('Y-m-d') . '" style="max-width:10rem">'
                        . '<button class="btn btn-sm ' . ($complet ? 'btn-primary' : 'btn-outline-secondary') . '">'
                        . theme_urdfs_str('dip_delivrer') . '</button></form>'];
        }
        $out .= $rows ? $table([theme_urdfs_str('jury_etudiant'), theme_urdfs_str('dip_semestres'), theme_urdfs_str('dip_diplome')], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('jury_aucun_etudiant') . '</p>';
    }
    $out .= '</section>';

    // Registre.
    $rows = [];
    foreach ($DB->get_records_sql("SELECT d.*, u.firstname, u.lastname FROM {local_urdfs_diplome} d JOIN {user} u ON u.id = d.userid
                                    ORDER BY d.timedelivre DESC", [], 0, 300) as $d) {
        $rows[] = [s($d->numero), '<strong>' . s(core_text::strtoupper($d->lastname)) . '</strong> ' . s($d->firstname),
            s($d->intitule) . ($d->mention ? ' · ' . s($d->mention) : ''), $jour((int) $d->timedelivre),
            $d->revoque ? '<span class="urdfs-recl-st is-dec-ajourne">' . theme_urdfs_str('dip_st_revoque') . '</span><small class="d-block">'
                . s((string) $d->motif) . '</small>' : '<span class="urdfs-recl-st is-camp-ouverte">' . theme_urdfs_str('dip_st_valide') . '</span>',
            $pdflink($d) . ' <a class="btn btn-sm btn-link" href="' . diplome::url_verification($d)->out() . '">' . theme_urdfs_str('dip_verifier')
            . '</a>' . ($d->revoque ? '' : '<form method="post" action="' . $home->out() . '" class="urdfs-dem-form mt-1">' . $sess
                . $hidden(['action' => 'revoquer', 'did' => $d->id, 'formation' => $formation])
                . '<input type="text" name="motif" class="form-control form-control-sm" required maxlength="255" placeholder="'
                . s(theme_urdfs_str('dip_motif_ph')) . '"><button class="btn btn-sm btn-outline-danger" onclick="return confirm(\''
                . addslashes_js(theme_urdfs_str('dip_revoquer_conf')) . '\')">' . theme_urdfs_str('dip_revoquer') . '</button></form>')];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dip_registre') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('dip_numero'), theme_urdfs_str('jury_etudiant'), theme_urdfs_str('dip_intitule'),
            theme_urdfs_str('dip_date'), theme_urdfs_str('fiche_statut'), ''], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dip_aucun') . '</p>') . '</section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

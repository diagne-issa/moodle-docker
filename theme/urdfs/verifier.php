<?php
/**
 * URDFS - Vérification publique d'un diplôme (lien du QR code), sans compte.
 *
 *   /theme/urdfs/verifier.php?code=<code>
 *
 * Seules les informations imprimées sur le diplôme sont affichées.
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

$code = strtoupper(optional_param('code', '', PARAM_ALPHANUM));
$PAGE->set_url(new moodle_url('/theme/urdfs/verifier.php', $code !== '' ? ['code' => $code] : []));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('login');
$PAGE->set_title(theme_urdfs_str('dip_verif_title') . ' | ' . format_string($SITE->shortname));

$d = $code !== '' ? $DB->get_record('local_urdfs_diplome', ['code' => $code]) : null;
$u = $d ? $DB->get_record('user', ['id' => $d->userid], 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename') : null;

echo $OUTPUT->header();
$out = '<div class="urdfs-verif"><h2>' . theme_urdfs_str('dip_verif_title') . '</h2>';
if (!$d || !$u) {
    $out .= '<div class="alert alert-danger">' . theme_urdfs_str($code === '' ? 'dip_verif_saisir' : 'dip_verif_inconnu') . '</div>';
} else if ($d->revoque) {
    $out .= '<div class="alert alert-danger"><strong>' . theme_urdfs_str('dip_verif_revoque') . '</strong></div>';
} else {
    $out .= '<div class="alert alert-success"><strong>' . theme_urdfs_str('dip_verif_ok') . '</strong></div>'
        . '<dl class="urdfs-verif-dl"><dt>' . theme_urdfs_str('jury_etudiant') . '</dt><dd>' . s(core_text::strtoupper($u->lastname)) . ' '
        . s($u->firstname) . '</dd><dt>' . theme_urdfs_str('dip_intitule') . '</dt><dd>' . s($d->intitule) . '</dd>'
        . ($d->mention ? '<dt>' . theme_urdfs_str('jury_mention') . '</dt><dd>' . s($d->mention) . '</dd>' : '')
        . '<dt>' . theme_urdfs_str('dip_date') . '</dt><dd>' . userdate((int) $d->timedelivre, get_string('strftimedate', 'langconfig'))
        . '</dd><dt>' . theme_urdfs_str('dip_numero') . '</dt><dd>' . s($d->numero) . '</dd></dl>';
}
$out .= '<form method="get" class="d-flex gap-2 mt-3"><input type="text" name="code" class="form-control" maxlength="32" value="'
    . s($code) . '" placeholder="' . s(theme_urdfs_str('dip_verif_code')) . '"><button class="btn btn-primary">'
    . theme_urdfs_str('dip_verifier') . '</button></form></div>';
echo $out;
echo $OUTPUT->footer();

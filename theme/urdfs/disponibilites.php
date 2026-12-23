<?php
/**
 * URDFS - Disponibilités des intervenant(e)s pour l'emploi du temps.
 *
 * - Intervenant(e) : grille hebdomadaire (lundi-samedi, matin, après-midi, soir)
 *   et indisponibilités ponctuelles.
 * - Responsable pédagogique (ses formations) et administration : disponibilités
 *   des intervenant(e)s affecté(e)s à leurs cours.
 *
 *   /theme/urdfs/disponibilites.php
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\dispo;
use local_urdfs\reclamation;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$home = new moodle_url('/theme/urdfs/disponibilites.php');
$PAGE->set_url($home);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('dispo_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

if (optional_param('action', '', PARAM_ALPHA) === 'enregistrer' && confirm_sesskey()) {
    $grille = [];
    foreach (dispo::JOURS as $j) {
        $grille[$j] = optional_param_array('j' . $j, [], PARAM_ALPHA);
    }
    dispo::enregistrer((int) $USER->id, $grille, optional_param('commentaire', '', PARAM_TEXT));
    redirect($home, theme_urdfs_str('dispo_ok'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$enseigne = theme_urdfs_is_teacher() || $DB->record_exists('local_urdfs_affectation', ['userid' => $USER->id]);
$gestion = is_siteadmin() || (bool) reclamation::perimetre_responsable()
    || has_capability('moodle/site:viewreports', context_system::instance());
$jour = fn(int $j) => theme_urdfs_str('dispo_j' . $j);

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-dispo">';

if ($enseigne) {
    $d = dispo::get((int) $USER->id);
    $head = '<tr><th></th>' . implode('', array_map(fn($p) => '<th>' . theme_urdfs_str('dispo_p_' . $p) . '</th>',
        array_keys(dispo::PERIODES))) . '</tr>';
    $lignes = '';
    foreach (dispo::JOURS as $j) {
        $lignes .= '<tr><th>' . $jour($j) . '</th>';
        foreach (array_keys(dispo::PERIODES) as $p) {
            $on = $d && in_array($p, $d->grille[$j] ?? [], true);
            $lignes .= '<td><label class="urdfs-dispo-case"><input type="checkbox" name="j' . $j . '[]" value="' . $p . '"'
                . ($on ? ' checked' : '') . '><span><b class="is-on">' . theme_urdfs_str('dispo_libre') . '</b><b class="is-off">'
                . theme_urdfs_str('dispo_pas_libre') . '</b></span></label></td>';
        }
        $lignes .= '</tr>';
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dispo_mes') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('dispo_mes_desc') . ($d ? ' ' . theme_urdfs_str('dispo_maj', userdate((int) $d->timemodified,
            get_string('strftimedatefullshort', 'langconfig'))) : '') . '</p>'
        . '<form method="post" action="' . $home->out() . '"><input type="hidden" name="sesskey" value="' . sesskey() . '">'
        . '<input type="hidden" name="action" value="enregistrer"><div class="urdfs-dispo-wrap"><table class="urdfs-dispo-grille">'
        . '<thead>' . $head . '</thead><tbody>' . $lignes . '</tbody></table></div>'
        . '<div class="urdfs-recl-form mt-3"><label class="urdfs-recl-full">' . theme_urdfs_str('dispo_commentaire')
        . '<textarea name="commentaire" rows="2" class="form-control" maxlength="1000" placeholder="' . s(theme_urdfs_str('dispo_commentaire_ph'))
        . '">' . s((string) ($d->commentaire ?? '')) . '</textarea></label><div class="urdfs-recl-full urdfs-recl-btns">'
        . '<button class="btn btn-primary">' . get_string('savechanges') . '</button></div></div></form></section>';
}

if ($gestion) {
    $cats = (is_siteadmin() || has_capability('moodle/site:viewreports', context_system::instance()))
        ? null : reclamation::perimetre_responsable();
    $rows = '';
    foreach (dispo::intervenants($cats) as $u) {
        $cells = '';
        foreach (dispo::JOURS as $j) {
            $libres = $u->dispo->grille[$j] ?? [];
            $cells .= '<td>' . ($u->dispo ? implode('', array_map(fn($p) => '<span class="urdfs-dispo-p' . (in_array($p, $libres, true)
                ? ' is-on' : '') . '" title="' . s(theme_urdfs_str('dispo_p_' . $p)) . '">' . theme_urdfs_str('dispo_c_' . $p) . '</span>',
                array_keys(dispo::PERIODES))) : '') . '</td>';
        }
        $rows .= '<tr><td><strong>' . s(core_text::strtoupper($u->lastname)) . '</strong> ' . s($u->firstname) . '</td>'
            . ($u->dispo ? $cells : '<td colspan="6" class="urdfs-stu-muted">' . theme_urdfs_str('dispo_non_renseigne') . '</td>')
            . '<td><small>' . s((string) ($u->dispo->commentaire ?? '')) . '</small></td></tr>';
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dispo_equipe') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('dispo_equipe_desc') . '</p>'
        . ($rows ? '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table urdfs-dispo-table"><thead><tr><th>'
            . theme_urdfs_str('rep_intervenant') . '</th>' . implode('', array_map(fn($j) => '<th>' . $jour($j) . '</th>', dispo::JOURS))
            . '<th>' . theme_urdfs_str('dispo_commentaire') . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dispo_aucun') . '</p>') . '</section>';
}
if (!$enseigne && !$gestion) {
    $out .= '<section class="urdfs-edt-card"><p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dispo_reserve') . '</p></section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

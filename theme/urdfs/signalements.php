<?php
/**
 * URDFS - Problèmes de la classe remontés par le responsable de classe.
 *
 * - Responsable de classe : nouveau signalement, suivi.
 * - Responsable pédagogique (problèmes pédagogiques de ses formations) et
 *   administration : prise en charge, résolution avec une réponse.
 *
 *   /theme/urdfs/signalements.php
 *   /theme/urdfs/signalements.php?vue=encours|resolu
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\signalement;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$vue = optional_param('vue', '', PARAM_ALPHA);
$home = new moodle_url('/theme/urdfs/signalements.php');
$PAGE->set_url(new moodle_url($home, array_filter(['vue' => $vue])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('sig_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'creer') {
        $res = signalement::creer(required_param('courseid', PARAM_INT), optional_param('categorie', '', PARAM_ALPHA),
            optional_param('titre', '', PARAM_TEXT), optional_param('description', '', PARAM_TEXT));
        redirect($home, theme_urdfs_str(is_int($res) ? 'sig_envoye' : $res), null, is_int($res) ? $ok : $ko);
    }
    $s = $DB->get_record('local_urdfs_signalement', ['id' => required_param('sid', PARAM_INT)], '*', MUST_EXIST);
    $err = signalement::changer($s, optional_param('statut', '', PARAM_ALPHA), optional_param('reponse', '', PARAM_TEXT));
    redirect(new moodle_url($home, array_filter(['vue' => $vue])), theme_urdfs_str($err ?? 'sig_maj'), null, $err ? $ko : $ok);
}

$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$cls = ['ouvert' => 'is-fiche-signee', 'encours' => 'is-fiche-validee', 'resolu' => 'is-camp-ouverte'];
$badge = fn(string $st) => '<span class="urdfs-recl-st ' . $cls[$st] . '">' . theme_urdfs_str('sig_b_' . $st) . '</span>';
$jour = fn(int $t) => userdate($t, get_string('strftimedatefullshort'));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$objet = fn(stdClass $s) => '<strong>' . s($s->titre) . '</strong><small class="d-block urdfs-stu-muted">'
    . theme_urdfs_str('sig_cat_' . $s->categorie) . ' · ' . s($s->idnumber ?: $s->shortname) . ' · ' . $jour((int) $s->timecreated)
    . '</small><div class="small mt-1">' . nl2br(s($s->description)) . '</div>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-sig">';

// Responsable de classe.
$classes = signalement::classes((int) $USER->id);
if ($classes) {
    $copts = implode('', array_map(fn($c) => '<option value="' . $c->id . '">' . s(($c->idnumber ?: $c->shortname) . ' – '
        . format_string($c->fullname)) . '</option>', $classes));
    $cats = implode('', array_map(fn($k) => '<option value="' . $k . '">' . theme_urdfs_str('sig_cat_' . $k) . '</option>',
        signalement::CATEGORIES));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sig_nouveau') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('sig_nouveau_desc') . '</p><form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">'
        . $sess . '<input type="hidden" name="action" value="creer"><label class="urdfs-exam-span2">' . theme_urdfs_str('sig_classe')
        . '<select name="courseid" class="form-select">' . $copts . '</select></label><label>' . theme_urdfs_str('sig_categorie')
        . '<select name="categorie" class="form-select">' . $cats . '</select></label><label class="urdfs-recl-full">' . theme_urdfs_str('sig_titre')
        . '<input type="text" name="titre" maxlength="255" required class="form-control"></label><label class="urdfs-recl-full">'
        . theme_urdfs_str('sig_description') . '<textarea name="description" rows="3" required maxlength="3000" class="form-control"></textarea>'
        . '</label><div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('sig_envoyer')
        . '</button></div></form></section>';
    $mes = signalement::liste(['s.userid = :u'], ['u' => $USER->id]);
    $rows = array_map(fn($s) => [$objet($s), $badge($s->statut) . ($s->reponse ? '<small class="d-block">' . s($s->reponse) . '</small>' : '')],
        array_values($mes));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sig_mes') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('sig_probleme'), theme_urdfs_str('fiche_statut')], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('sig_aucun') . '</p>') . '</section>';
}

// Équipe.
if (signalement::equipe()) {
    $st = in_array($vue, ['encours', 'resolu'], true) ? $vue : 'ouvert';
    $liste = array_filter(signalement::liste(['s.statut = :st'], ['st' => $st]), fn($s) => signalement::peut_traiter($s));
    $nav = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">';
    foreach (['ouvert' => '', 'encours' => 'encours', 'resolu' => 'resolu'] as $k => $v) {
        $nav .= '<a class="' . ($st === $k ? 'is-on' : '') . '" href="' . (new moodle_url($home, array_filter(['vue' => $v])))->out() . '">'
            . theme_urdfs_str('sig_st_' . $k) . '</a>';
    }
    $nav .= '</nav>';
    $rows = [];
    foreach ($liste as $s) {
        $form = $s->statut === 'resolu' ? ($s->reponse ? '<small>' . s($s->reponse) . '</small>' : '')
            : '<form method="post" action="' . $home->out() . '" class="urdfs-dem-form">' . $sess
                . '<input type="hidden" name="action" value="changer"><input type="hidden" name="sid" value="'
                . $s->id . '"><input type="hidden" name="vue" value="' . s($vue) . '"><input type="text" name="reponse" maxlength="1000"'
                . ' class="form-control form-control-sm" placeholder="' . s(theme_urdfs_str('sig_reponse_ph')) . '">'
                . ($s->statut === 'ouvert' ? '<button class="btn btn-sm btn-outline-primary" name="statut" value="encours">'
                    . theme_urdfs_str('sig_prendre') . '</button>' : '')
                . '<button class="btn btn-sm btn-primary" name="statut" value="resolu">' . theme_urdfs_str('sig_resoudre') . '</button></form>';
        $rows[] = ['<strong>' . s(core_text::strtoupper($s->lastname)) . '</strong> ' . s($s->firstname), $objet($s), $badge($s->statut), $form];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('sig_equipe') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('sig_equipe_desc') . '</p>' . $nav
        . ($rows ? $table([theme_urdfs_str('sig_delegue'), theme_urdfs_str('sig_probleme'), theme_urdfs_str('fiche_statut'), ''], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('sig_aucun') . '</p>') . '</section>';
}
if (!$classes && !signalement::equipe()) {
    $out .= '<section class="urdfs-edt-card"><p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('sig_reserve') . '</p></section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

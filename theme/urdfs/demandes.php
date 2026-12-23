<?php
/**
 * URDFS - Demandes de documents (attestation de réussite, relevé certifié,
 * certificat de scolarité, diplôme…), avec suivi.
 *
 * - Étudiant(e) : nouvelle demande, suivi, téléchargement du document prêt.
 * - Scolarité (administration) : demandes à traiter, prise en charge, document
 *   joint, remise, refus motivé.
 *
 *   /theme/urdfs/demandes.php
 *   /theme/urdfs/demandes.php?vue=prete|traitee   (scolarité)
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\demande;
use local_urdfs\pj;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$vue = optional_param('vue', '', PARAM_ALPHA);
$home = new moodle_url('/theme/urdfs/demandes.php');
$PAGE->set_url(new moodle_url($home, array_filter(['vue' => $vue])));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('dem_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;
$equipe = demande::peut_traiter();

// --- Actions ----------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'creer') {
        $res = demande::creer(optional_param('type', '', PARAM_ALPHA), optional_param('exemplaires', 1, PARAM_INT),
            optional_param('commentaire', '', PARAM_TEXT));
        redirect($home, theme_urdfs_str(is_int($res) ? 'dem_envoyee' : $res), null, is_int($res) ? $ok : $ko);
    }
    $d = $DB->get_record('local_urdfs_demande', ['id' => required_param('did', PARAM_INT)], '*', MUST_EXIST);
    if ($action === 'annuler') {
        demande::annuler($d);
        redirect($home, theme_urdfs_str('dem_annulee'), null, $ok);
    }
    if ($action === 'changer' && $equipe) {
        $statut = optional_param('statut', '', PARAM_ALPHA);
        $err = demande::changer($d, $statut, optional_param('reponse', '', PARAM_TEXT));
        if (!$err && $statut === 'prete') {
            $err = pj::joindre('demande', (int) $d->id, 'fichier');
        }
        redirect(new moodle_url($home, array_filter(['vue' => $vue])), theme_urdfs_str($err ?? 'dem_maj'), null, $err ? $ko : $ok);
    }
    redirect($home);
}

// --- Affichage --------------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table urdfs-recl-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';
$jour = fn(int $t) => '<span class="text-nowrap">' . userdate($t, get_string('strftimedatefullshort')) . '</span>';
$cls = ['soumise' => 'is-fiche-signee', 'encours' => 'is-fiche-validee', 'prete' => 'is-camp-ouverte', 'remise' => 'is-camp-terminee',
    'rejetee' => 'is-dec-ajourne', 'annulee' => 'is-camp-terminee'];
$badge = fn(string $st) => '<span class="urdfs-recl-st ' . $cls[$st] . '">' . theme_urdfs_str('dem_st_' . $st) . '</span>';
$doc = fn(stdClass $d) => '<strong>' . theme_urdfs_str('dem_type_' . $d->type) . '</strong>'
    . ((int) $d->exemplaires > 1 ? ' <span class="urdfs-stu-muted">× ' . (int) $d->exemplaires . '</span>' : '')
    . ($d->commentaire ? '<small class="d-block urdfs-stu-muted">' . s($d->commentaire) . '</small>' : '');
$suite = fn(stdClass $d) => ($d->reponse ? '<div class="small">' . nl2br(s($d->reponse)) . '</div>' : '')
    . (($l = pj::liens('demande', (int) $d->id)) ? '<div class="small mt-1">' . $l . '</div>' : '');

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-dem">';

if ($equipe) {
    // --- Scolarité ----------------------------------------------------------------
    $onglets = ['' => ['dem_tab_traiter', demande::ACTIFS], 'prete' => ['dem_tab_pretes', ['prete']],
        'traitee' => ['dem_tab_traitees', ['remise', 'rejetee', 'annulee']]];
    $vue = isset($onglets[$vue]) ? $vue : '';
    $nav = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">';
    foreach ($onglets as $k => [$label, $sts]) {
        $n = count(demande::liste($sts));
        $nav .= '<a class="' . ($k === $vue ? 'is-on' : '') . '" href="' . (new moodle_url($home, array_filter(['vue' => $k])))->out()
            . '">' . theme_urdfs_str($label) . ' <span class="urdfs-tab-n">' . $n . '</span></a>';
    }
    $nav .= '</nav>';
    $suivants = ['soumise' => ['encours', 'prete', 'rejetee'], 'encours' => ['prete', 'rejetee'], 'prete' => ['remise']];
    $rows = [];
    foreach (demande::liste($onglets[$vue][1]) as $d) {
        $form = '';
        if (isset($suivants[$d->statut])) {
            $opts = implode('', array_map(fn($st) => '<option value="' . $st . '">' . theme_urdfs_str('dem_vers_' . $st) . '</option>',
                $suivants[$d->statut]));
            $form = '<form method="post" enctype="multipart/form-data" action="' . $home->out() . '" class="urdfs-dem-form">' . $sess
                . $hidden(['action' => 'changer', 'did' => $d->id, 'vue' => $vue])
                . '<select name="statut" class="form-select form-select-sm">' . $opts . '</select>'
                . '<input type="text" name="reponse" class="form-control form-control-sm" maxlength="500" placeholder="'
                . s(theme_urdfs_str('dem_reponse_ph')) . '">'
                . ($d->statut !== 'prete' ? '<input type="file" name="fichier" class="form-control form-control-sm" title="'
                    . s(theme_urdfs_str('dem_fichier')) . '">' : '')
                . '<button class="btn btn-sm btn-primary">' . theme_urdfs_str('dem_valider') . '</button></form>';
        }
        $rows[] = ['<a href="' . (new moodle_url('/local/urdfs/releve.php', ['userid' => $d->userid]))->out() . '"><strong>'
            . s(core_text::strtoupper($d->lastname)) . '</strong> ' . s($d->firstname) . '</a>'
            . ($d->idnumber ? '<small class="d-block urdfs-stu-muted">' . s($d->idnumber) . '</small>' : ''),
            $doc($d), $jour((int) $d->timecreated), $badge($d->statut) . $suite($d), $form];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dem_equipe') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('dem_equipe_desc') . '</p>' . $nav
        . ($rows ? $table([theme_urdfs_str('jury_etudiant'), theme_urdfs_str('dem_document'), theme_urdfs_str('dem_date'),
            theme_urdfs_str('fiche_statut'), ''], $rows) : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dem_aucune_equipe') . '</p>')
        . '</section>';
} else {
    // --- Étudiant(e) ----------------------------------------------------------------
    $opts = implode('', array_map(fn($t) => '<option value="' . $t . '">' . theme_urdfs_str('dem_type_' . $t) . '</option>',
        demande::TYPES));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dem_nouvelle') . '</h3><p class="urdfs-stu-muted">'
        . theme_urdfs_str('dem_nouvelle_desc') . '</p>'
        . '<form method="post" action="' . $home->out() . '" class="urdfs-recl-form urdfs-exam-form">' . $sess . $hidden(['action' => 'creer'])
        . '<label class="urdfs-exam-span2">' . theme_urdfs_str('dem_document') . '<select name="type" class="form-select" required>'
        . $opts . '</select></label>'
        . '<label>' . theme_urdfs_str('dem_exemplaires') . '<input type="number" name="exemplaires" min="1" max="5" value="1"'
        . ' class="form-control"></label>'
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('dem_commentaire') . '<textarea name="commentaire" rows="2"'
        . ' class="form-control" maxlength="1000" placeholder="' . s(theme_urdfs_str('dem_commentaire_ph')) . '"></textarea></label>'
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str('dem_envoyer')
        . '</button></div></form></section>';
    $rows = [];
    foreach (demande::miennes((int) $USER->id) as $d) {
        $rows[] = [$doc($d), $jour((int) $d->timecreated), $badge($d->statut) . $suite($d),
            $d->statut === 'soumise' ? '<form method="post" action="' . $home->out() . '">' . $sess
                . $hidden(['action' => 'annuler', 'did' => $d->id]) . '<button class="btn btn-sm btn-link text-danger">'
                . get_string('cancel') . '</button></form>' : ''];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('dem_mes') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('dem_document'), theme_urdfs_str('dem_date'), theme_urdfs_str('fiche_statut'), ''], $rows)
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('dem_aucune') . '</p>') . '</section>';
}
$out .= '</div>';
echo $out;
echo $OUTPUT->footer();

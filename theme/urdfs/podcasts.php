<?php
/**
 * URDFS - Podcasts.
 *
 * - Tout le monde : écoute en ligne (reprise là où l'on s'était arrêté, vitesse de
 *   lecture) ou téléchargement pour l'écoute hors connexion, des épisodes de la
 *   plateforme, de ses formations et de ses cours.
 * - Administration, technopédagogues, responsables pédagogiques (leurs formations),
 *   enseignant·e·s (leurs cours) : publication, brouillons, nombre d'écoutes.
 *
 *   /theme/urdfs/podcasts.php[?id=|?theme=|?q=|?new=1|?edit=]
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\podcast;
use local_urdfs\reclamation;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guest');
}
$syscontext = context_system::instance();

$id = optional_param('id', 0, PARAM_INT);
$new = optional_param('new', 0, PARAM_BOOL);
$editid = optional_param('edit', 0, PARAM_INT);
$theme = optional_param('theme', '', PARAM_ALPHA);
$q = optional_param('q', '', PARAM_TEXT);
$page = optional_param('page', 0, PARAM_INT);
$theme = in_array($theme, podcast::THEMES, true) ? $theme : '';
$publier = podcast::peut_publier();

$home = new moodle_url('/theme/urdfs/podcasts.php');
$PAGE->set_url(new moodle_url($home, array_filter(['id' => $id, 'new' => $new, 'edit' => $editid, 'theme' => $theme, 'q' => $q,
    'page' => $page])));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('pod_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

$load = function (int $pid): stdClass {
    global $DB;
    $p = $DB->get_record('local_urdfs_podcast', ['id' => $pid], '*', MUST_EXIST);
    if (!podcast::peut_ecouter($p)) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:config', 'nopermissions', '');
    }
    return $p;
};
$ok = \core\output\notification::NOTIFY_SUCCESS;
$ko = \core\output\notification::NOTIFY_ERROR;

// --- Actions ------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'ecoute') {
    // Appel du lecteur au premier lancement d'un épisode.
    require_sesskey();
    podcast::marquer_ecoute($load(required_param('pid', PARAM_INT)), (int) $USER->id);
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    die();
}
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'enregistrer') {
        $existing = ($pid = optional_param('pid', 0, PARAM_INT)) ? $load($pid) : null;
        $res = podcast::enregistrer([
            'titre' => optional_param('titre', '', PARAM_TEXT),
            'description' => optional_param('description', '', PARAM_TEXT),
            'theme' => optional_param('theme', '', PARAM_ALPHA),
            'portee' => optional_param('portee', '', PARAM_RAW_TRIMMED),
            'duree' => optional_param('duree', 0, PARAM_INT),
            'publie' => optional_param('publie', 0, PARAM_BOOL),
            'notifier' => optional_param('notifier', 0, PARAM_BOOL),
        ], $existing);
        if (is_string($res)) {
            redirect($existing ? new moodle_url($home, ['edit' => $existing->id]) : new moodle_url($home, ['new' => 1]),
                theme_urdfs_str($res), null, $ko);
        }
        redirect(new moodle_url($home, ['id' => $res]), theme_urdfs_str('pod_saved'), null, $ok);
    }
    if ($action === 'supprimer') {
        $p = $load(required_param('pid', PARAM_INT));
        $done = podcast::supprimer($p);
        redirect($home, theme_urdfs_str($done ? 'pod_supprime' : 'pod_err_droit'), null, $done ? $ok : $ko);
    }
    redirect($home);
}

// --- Affichage -----------------------------------------------------------------
$sess = '<input type="hidden" name="sesskey" value="' . sesskey() . '">';
$hidden = fn(array $f) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($f), $f));
$icons = ['cours' => 'chalkboard-user', 'revision' => 'book-open-reader', 'orientation' => 'compass',
    'campus' => 'people-group', 'interview' => 'microphone', 'info' => 'bullhorn'];
$back = '<p class="urdfs-cls-intro mb-3"><a href="' . $home->out() . '"><i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>'
    . theme_urdfs_str('pod_retour') . '</a></p>';

// Formulaire : droits vérifiés avant d'afficher la page (redirection propre).
$p = $editid ? $load($editid) : null;
if (($new || $editid) && (($p && !podcast::peut_gerer($p)) || (!$p && !$publier))) {
    redirect($home, theme_urdfs_str('pod_err_droit'), null, $ko);
}

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt urdfs-recl urdfs-pod">';

if ($new || $editid) {
    // --- Formulaire : nouvel épisode ou modification -----------------------------
    // Portées possibles : plateforme, formations / niveaux / semestres, cours.
    $current = $p ? ($p->courseid ? 'course:' . $p->courseid : ($p->categoryid ? 'cat:' . $p->categoryid : 'site')) : '';
    $option = fn(string $v, string $label) => '<option value="' . $v . '"' . ($current === $v ? ' selected' : '') . '>'
        . $label . '</option>';
    $groups = [];
    if (podcast::equipe()) {
        $groups['pod_portee_g_site'] = [$option('site', theme_urdfs_str('pod_portee_site'))];
    }
    $scope = podcast::equipe() ? null : reclamation::perimetre_responsable();
    $cats = $DB->get_records_select('course_categories', 'depth BETWEEN 3 AND 5', null, 'sortorder', 'id, path');
    foreach ($cats as $c) {
        if ($scope === null || in_array((int) $c->id, $scope, true)) {
            $groups['pod_portee_g_cat'][] = $option('cat:' . $c->id, reclamation::libelle_categorie((int) $c->id));
        }
    }
    if ($scope === null) {
        $courses = $DB->get_records_select('course', 'id <> ?', [SITEID], 'idnumber, fullname', 'id, idnumber, fullname');
    } else {
        $courses = podcast::cours_enseignes();
        if ($scope) {
            [$in, $params] = $DB->get_in_or_equal($scope);
            $courses += $DB->get_records_select('course', "category $in", $params, 'idnumber', 'id, idnumber, fullname');
        }
        uasort($courses, fn($a, $b) => strcmp((string) $a->idnumber, (string) $b->idnumber));
    }
    foreach ($courses as $c) {
        $groups['pod_portee_g_cours'][] = $option('course:' . $c->id, trim(s($c->idnumber) . ' – ' . format_string($c->fullname), ' –'));
    }
    $portees = '';
    $found = $current === '';
    foreach ($groups as $k => $opts) {
        $portees .= '<optgroup label="' . s(theme_urdfs_str($k)) . '">' . implode('', $opts) . '</optgroup>';
        $found = $found || strpos(implode('', $opts), 'value="' . $current . '" selected') !== false;
    }
    if (!$found) {
        // Portée actuelle hors de celles où l'on publie (ex. ancien cours) : on la garde.
        $portees = '<option value="' . $current . '" selected>' . podcast::libelle_portee($p) . '</option>' . $portees;
    }
    $themes = '';
    foreach (podcast::THEMES as $t) {
        $themes .= '<option value="' . $t . '"' . (($p->theme ?? '') === $t ? ' selected' : '') . '>'
            . theme_urdfs_str('pod_theme_' . $t) . '</option>';
    }
    $file = $p ? podcast::fichier((int) $p->id) : null;
    $maxmo = (int) floor(min(podcast::TAILLE, get_max_upload_file_size()) / 1048576);
    $out .= $back . '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str($p ? 'pod_modifier_titre' : 'pod_nouveau') . '</h3>'
        . '<p class="urdfs-stu-muted">' . theme_urdfs_str('pod_form_desc') . '</p>'
        . '<form method="post" enctype="multipart/form-data" action="' . $home->out() . '" class="urdfs-recl-form">' . $sess
        . $hidden(['action' => 'enregistrer', 'pid' => $p->id ?? 0, 'duree' => $p->duree ?? 0])
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('pod_titre') . '<input name="titre" class="form-control" maxlength="255"'
        . ' required value="' . s($p->titre ?? '') . '" placeholder="' . s(theme_urdfs_str('pod_titre_ph')) . '"></label>'
        . '<label>' . theme_urdfs_str('pod_theme') . '<select name="theme" class="form-select">' . $themes . '</select></label>'
        . '<label>' . theme_urdfs_str('pod_portee') . '<select name="portee" class="form-select" required>'
        . ($current === '' ? '<option value="">' . theme_urdfs_str('recl_choisir') . '</option>' : '') . $portees . '</select></label>'
        . '<label class="urdfs-recl-full">' . theme_urdfs_str('pod_description') . '<textarea name="description" class="form-control"'
        . ' rows="4" placeholder="' . s(theme_urdfs_str('pod_description_ph')) . '">' . s($p->description ?? '') . '</textarea></label>'
        . ($file ? '<div class="urdfs-recl-full urdfs-pod-current"><span class="urdfs-recl-k">' . theme_urdfs_str('pod_fichier_actuel')
            . '</span><audio controls preload="none" src="' . podcast::url_fichier($file)->out() . '"></audio><span class="urdfs-stu-muted small">'
            . s($file->get_filename()) . ' · ' . display_size($file->get_filesize()) . '</span></div>' : '')
        . '<label class="urdfs-recl-full">' . theme_urdfs_str($file ? 'pod_remplacer' : 'pod_audio')
        . '<input type="file" name="audio" class="form-control" accept="audio/*,.' . implode(',.', podcast::EXT) . '"'
        . ($file ? '' : ' required') . ' data-max="' . ($maxmo * 1048576) . '">'
        . '<small class="urdfs-stu-muted">' . theme_urdfs_str('pod_audio_aide', (object) ['mo' => $maxmo,
            'ext' => implode(', ', podcast::EXT)]) . '</small>'
        . '<small class="urdfs-pod-fileinfo" hidden></small></label>'
        . '<div class="urdfs-recl-full urdfs-pod-checks">'
        . '<label><input type="checkbox" name="publie" value="1"' . (!$p || $p->publie ? ' checked' : '') . '> '
        . theme_urdfs_str('pod_publier') . '</label>'
        . (!$p || !$p->publie ? '<label><input type="checkbox" name="notifier" value="1" checked> ' . theme_urdfs_str('pod_notifier')
            . '</label>' : '')
        . '<small class="urdfs-stu-muted">' . theme_urdfs_str('pod_publier_aide') . '</small></div>'
        . '<div class="urdfs-recl-full urdfs-recl-btns"><button class="btn btn-primary">' . theme_urdfs_str($p ? 'pod_enregistrer'
            : 'pod_envoyer') . '</button><a class="btn btn-outline-secondary" href="'
        . ($p ? new moodle_url($home, ['id' => $p->id]) : $home)->out() . '">' . get_string('cancel') . '</a></div>'
        . '</form></section>';

} else {
    // --- Liste des épisodes ------------------------------------------------------
    [$episodes, $total] = podcast::liste(['theme' => $theme, 'q' => $q, 'id' => $id], $page);
    $ids = array_map('intval', array_keys($episodes));
    $ecoutes = podcast::ecoutes($ids);
    $ecoutes_moi = podcast::deja_ecoutes((int) $USER->id, $ids);

    if ($id) {
        $out .= $back;
    } else {
        $tab = fn(string $t, string $label) => '<a class="urdfs-recl-tab' . ($theme === $t ? ' is-on' : '') . '" href="'
            . (new moodle_url($home, array_filter(['theme' => $t, 'q' => $q])))->out() . '">' . $label . '</a>';
        $tabs = $tab('', theme_urdfs_str('pod_tous'));
        foreach (podcast::THEMES as $t) {
            $tabs .= $tab($t, theme_urdfs_str('pod_theme_' . $t));
        }
        $out .= '<section class="urdfs-edt-card urdfs-pod-head"><div class="urdfs-recl-top"><p class="urdfs-stu-muted mb-0">'
            . theme_urdfs_str('pod_intro') . '</p>'
            . ($publier ? '<a class="btn btn-primary" href="' . (new moodle_url($home, ['new' => 1]))->out() . '"><i class="fa-solid'
                . ' fa-plus me-1" aria-hidden="true"></i>' . theme_urdfs_str('pod_nouveau') . '</a>' : '') . '</div>'
            . '<div class="urdfs-recl-filters"><nav class="urdfs-pod-tabs">' . $tabs . '</nav>'
            . '<form method="get" action="' . $home->out() . '" class="urdfs-pod-search" role="search">' . $hidden(array_filter(['theme' => $theme]))
            . '<input type="search" name="q" value="' . s($q) . '" class="form-control form-control-sm" placeholder="'
            . s(theme_urdfs_str('pod_rechercher')) . '" aria-label="' . s(theme_urdfs_str('pod_rechercher')) . '"></form></div></section>';
    }

    if (!$episodes) {
        $out .= '<section class="urdfs-edt-card"><p class="urdfs-cls-empty-inline">'
            . theme_urdfs_str($id ? 'pod_introuvable' : ($theme || $q ? 'pod_aucun_filtre' : ($publier ? 'pod_aucun_equipe' : 'pod_aucun')))
            . '</p></section>';
    }
    $out .= '<div class="urdfs-pod-list">';
    foreach ($episodes as $p) {
        $file = podcast::fichier((int) $p->id);
        $gerer = podcast::peut_gerer($p);
        $quand = $p->timepublished ?: $p->timecreated;
        $meta = [podcast::libelle_portee($p), userdate($quand, get_string('strftimedatefullshort'))];
        if ($d = podcast::duree_lisible((int) $p->duree)) {
            $meta[] = $d;
        }
        if ($gerer) {
            $meta[] = s(fullname(core_user::get_user($p->userid)));
        }
        $badges = (!$p->publie ? '<span class="urdfs-recl-st is-encours">' . theme_urdfs_str('pod_brouillon') . '</span>' : '')
            . (in_array((int) $p->id, $ecoutes_moi, true) ? '<span class="urdfs-pod-heard"><i class="fa-solid fa-check"'
                . ' aria-hidden="true"></i>' . theme_urdfs_str('pod_ecoute') . '</span>' : '');
        $speeds = '';
        foreach (['0.75', '1', '1.25', '1.5', '2'] as $v) {
            $speeds .= '<option value="' . $v . '"' . ($v === '1' ? ' selected' : '') . '>' . str_replace('.', ',', $v) . '×</option>';
        }
        $player = $file
            ? '<audio controls preload="none" data-id="' . $p->id . '" src="' . podcast::url_fichier($file)->out() . '"></audio>'
                . '<div class="urdfs-pod-tools"><label class="urdfs-pod-speed">' . theme_urdfs_str('pod_vitesse')
                . '<select class="form-select form-select-sm">' . $speeds . '</select></label>'
                . '<a class="btn btn-sm btn-outline-secondary" href="' . podcast::url_fichier($file, true)->out() . '" download>'
                . '<i class="fa-solid fa-download me-1" aria-hidden="true"></i>' . theme_urdfs_str('pod_telecharger')
                . ' <span class="urdfs-stu-muted">(' . display_size($file->get_filesize()) . ')</span></a>'
            : '<p class="urdfs-stu-muted mb-0">' . theme_urdfs_str('pod_sans_fichier') . '</p><div class="urdfs-pod-tools">';
        if ($gerer) {
            $player .= '<span class="urdfs-pod-count"><i class="fa-solid fa-headphones" aria-hidden="true"></i>'
                . theme_urdfs_str('pod_nb_ecoutes', (int) ($ecoutes[$p->id] ?? 0)) . '</span>'
                . '<a class="btn btn-sm btn-outline-primary" href="' . (new moodle_url($home, ['edit' => $p->id]))->out() . '">'
                . '<i class="fa-solid fa-pen me-1" aria-hidden="true"></i>' . theme_urdfs_str('pod_modifier') . '</a>'
                . '<form method="post" action="' . $home->out() . '" onsubmit="return confirm(\''
                . s(addslashes_js(theme_urdfs_str('pod_supprimer_confirm'))) . '\')">' . $sess
                . $hidden(['action' => 'supprimer', 'pid' => $p->id]) . '<button class="btn btn-sm btn-outline-danger">'
                . '<i class="fa-solid fa-trash me-1" aria-hidden="true"></i>' . theme_urdfs_str('pod_supprimer') . '</button></form>';
        }
        $player .= '</div>';
        $desc = trim((string) $p->description);
        $out .= '<article class="urdfs-edt-card urdfs-pod-ep' . ($id ? ' is-seul' : '') . '" id="ep-' . $p->id . '">'
            . '<div class="urdfs-pod-cover is-' . s($p->theme) . '" aria-hidden="true"><i class="fa-solid fa-'
            . ($icons[$p->theme] ?? 'podcast') . '"></i></div>'
            . '<div class="urdfs-pod-body"><div class="urdfs-pod-line"><span class="urdfs-recl-type">'
            . theme_urdfs_str('pod_theme_' . $p->theme) . '</span>' . $badges . '</div>'
            . '<h3><a href="' . (new moodle_url($home, ['id' => $p->id]))->out() . '">' . format_string($p->titre) . '</a></h3>'
            . '<p class="urdfs-pod-meta">' . implode(' · ', $meta) . '</p>'
            . ($desc !== '' ? '<div class="urdfs-pod-desc">' . nl2br(s($desc)) . '</div>' : '')
            . '<div class="urdfs-pod-player">' . $player . '</div></div></article>';
    }
    $out .= '</div>';
    if ($total > podcast::PAR_PAGE) {
        $out .= $OUTPUT->paging_bar($total, $page, podcast::PAR_PAGE, new moodle_url($home, array_filter(['theme' => $theme, 'q' => $q])));
    }
}

// Lecteur : un seul épisode à la fois, reprise là où l'on s'était arrêté, vitesse,
// écoute comptée au premier lancement ; formulaire : durée lue dans le fichier choisi.
$PAGE->requires->js_init_code('(function() {
    var root = document.querySelector(".urdfs-pod");
    if (!root) { return; }
    var url = ' . json_encode($home->out(false)) . ', sk = ' . json_encode(sesskey()) . ';
    var key = function(id) { return "urdfs-pod-pos-" + id; };
    root.querySelectorAll("audio[data-id]").forEach(function(a) {
        var id = a.dataset.id, sent = false, last = 0;
        var card = a.closest(".urdfs-pod-ep"), speed = card && card.querySelector(".urdfs-pod-speed select");
        a.addEventListener("play", function() {
            root.querySelectorAll("audio").forEach(function(o) { if (o !== a) { o.pause(); } });
            if (speed) { a.playbackRate = parseFloat(speed.value); }
            if (!sent) {
                sent = true;
                var body = new URLSearchParams({action: "ecoute", pid: id, sesskey: sk});
                fetch(url, {method: "POST", body: body, credentials: "same-origin"}).catch(function() {});
            }
        });
        a.addEventListener("loadedmetadata", function() {
            var pos = parseFloat(localStorage.getItem(key(id)) || 0);
            if (pos > 5 && pos < a.duration - 5) { a.currentTime = pos; }
        });
        a.addEventListener("timeupdate", function() {
            if (Math.abs(a.currentTime - last) > 5) { last = a.currentTime; try { localStorage.setItem(key(id), a.currentTime); } catch (e) {} }
        });
        a.addEventListener("ended", function() { try { localStorage.removeItem(key(id)); } catch (e) {} });
        if (speed) { speed.addEventListener("change", function() { a.playbackRate = parseFloat(speed.value); }); }
    });
    var input = root.querySelector("input[name=audio]");
    if (input) {
        var info = root.querySelector(".urdfs-pod-fileinfo"), duree = root.querySelector("input[name=duree]");
        input.addEventListener("change", function() {
            var f = input.files[0];
            input.setCustomValidity("");
            if (!f) { info.hidden = true; return; }
            if (f.size > parseInt(input.dataset.max, 10)) {
                input.setCustomValidity(' . json_encode(theme_urdfs_str('pod_err_taille')) . ');
                input.reportValidity();
                return;
            }
            var u = URL.createObjectURL(f), au = new Audio();
            au.preload = "metadata";
            au.onloadedmetadata = function() {
                var s = Math.round(au.duration) || 0;
                duree.value = s;
                info.textContent = f.name + " · " + Math.max(1, Math.round(s / 60)) + " min · " + (f.size / 1048576).toFixed(1) + " Mo";
                info.hidden = false;
                URL.revokeObjectURL(u);
            };
            au.onerror = function() { info.textContent = f.name; info.hidden = false; };
            au.src = u;
        });
    }
})();');

echo $out . '</div>';
echo $OUTPUT->footer();

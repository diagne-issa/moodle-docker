<?php
/**
 * URDFS - EMPLOI DU TEMPS (LMS-057).
 *
 * Planification (administration, technopédagogue, responsable pédagogique pour
 * ses formations) : pour un cours, son volume horaire (champs « Maquette »), ses
 * intervenant(e)s avec les heures attribuées, et ses créneaux. Le total, l'attribué,
 * le planifié et le restant sont affichés ; on ne peut ni attribuer plus que le
 * volume du cours, ni planifier plus que les heures d'un(e) intervenant(e). Chaque
 * créneau crée la séance du plugin Présence du cours.
 *
 * Enseignant(e) et tuteur(rice) : leur emploi du temps (créneaux à venir) et
 * leurs heures par cours (attribuées, planifiées, restantes).
 *
 *   /theme/urdfs/emploi.php[?courseid=<id>]
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\emploi;

require_login(null, false);

$syscontext = context_system::instance();

// Depuis le calendrier (?event=id) : retrouver le créneau de cet événement et
// ouvrir sa modification (planification) ou la semaine qui le contient.
if ($eventid = optional_param('event', 0, PARAM_INT)) {
    $cr = $DB->get_record_sql("SELECT cr.* FROM {local_urdfs_creneau} cr
                                 JOIN {attendance_sessions} s ON s.id = cr.sessionid
                                WHERE s.caleventid = ?", [$eventid], IGNORE_MULTIPLE);
    if (!$cr) {
        redirect(new moodle_url('/calendar/view.php', ['view' => 'month']));
    }
    $semaine = userdate($cr->timestart, '%Y-%m-%d', 99, false);
    $canplan = is_siteadmin() || theme_urdfs_is_technopedagogue() || (theme_urdfs_is_responsable()
        && in_array((int) $DB->get_field('course', 'category', ['id' => $cr->courseid]), theme_urdfs_get_responsable_category_ids()));
    if ($canplan) {
        redirect(new moodle_url('/theme/urdfs/emploi.php', ['courseid' => $cr->courseid, 'semaine' => $semaine,
            'edit' => $cr->id], 'urdfs-edt-edit'));
    }
    if (theme_urdfs_get_teacher_courses() || is_enrolled(context_course::instance($cr->courseid), $USER, '', true)) {
        redirect(new moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $cr->timestart]));
    }
    redirect(new moodle_url('/course/view.php', ['id' => $cr->courseid]));
}
$h = fn(float $x) => emploi::h($x);

// Périmètre de planification : null = toute la plateforme ; [] = aucune.
$scope = [];
if (is_siteadmin() || theme_urdfs_is_technopedagogue()) {
    $scope = null;
} else if (theme_urdfs_is_responsable()) {
    $scope = theme_urdfs_get_responsable_category_ids();
}
$planner = $scope === null || !empty($scope);
// Enseignant(e) et étudiant(e) : leur emploi du temps est le calendrier (vue mois).
if (!$planner) {
    $sem = optional_param('semaine', '', PARAM_RAW_TRIMMED);
    redirect(new moodle_url('/calendar/view.php', ['view' => 'month']
        + ($sem ? ['time' => theme_urdfs_edt_lundi($sem)] : [])));
}
$isteacher = (bool) theme_urdfs_get_teacher_courses();
// Étudiant(e) : l'emploi du temps de ses cours (salle, enseignant(e), en ligne).
$studentcourses = [];
if (!$planner && !$isteacher) {
    $studentcourses = array_map('intval', array_keys(enrol_get_users_courses($USER->id, true, 'id')));
}
$isstudent = !$planner && !$isteacher;
if ($isstudent && !$studentcourses) {
    throw new required_capability_exception($syscontext, 'moodle/course:update', 'nopermissions', '');
}

$courseid = $planner ? optional_param('courseid', 0, PARAM_INT) : 0;
$classe = $planner ? optional_param('classe', '', PARAM_TEXT) : '';
$monday = theme_urdfs_edt_lundi(optional_param('semaine', '', PARAM_RAW_TRIMMED));
$urlparams = array_filter(['courseid' => $courseid, 'classe' => $classe,
    'semaine' => optional_param('semaine', '', PARAM_RAW_TRIMMED) ? date('Y-m-d', $monday) : '']);
$PAGE->set_url(new moodle_url('/theme/urdfs/emploi.php', $urlparams));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str($planner ? 'edt_title' : 'edt_mytitle');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

/** Le cours est-il dans le périmètre de planification ? */
$inscope = function (int $id) use ($DB, $scope): bool {
    if (!$id || !($cat = $DB->get_field('course', 'category', ['id' => $id]))) {
        return false;
    }
    return $scope === null || in_array((int) $cat, $scope);
};

// --- Actions (planification) ------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
if ($planner && $action !== '' && confirm_sesskey()) {
    if (!$inscope($courseid)) {
        throw new moodle_exception('invalidcourseid');
    }
    $error = null;
    $num = fn(string $name) => (float) str_replace(',', '.', optional_param($name, '0', PARAM_RAW_TRIMMED));
    switch ($action) {
        case 'affecter':
            $error = emploi::affecter($courseid, required_param('userid', PARAM_INT), $num('heures'));
            break;
        case 'retirer':
            $error = emploi::retirer($courseid, required_param('userid', PARAM_INT));
            break;
        case 'planifier':
            $lieu = ['mode' => optional_param('mode', 'presentiel', PARAM_ALPHA), 'salleid' => optional_param('salleid', 0, PARAM_INT),
                'visio' => optional_param('visio', '', PARAM_ALPHA), 'url' => optional_param('url', '', PARAM_RAW_TRIMMED)];
            $date = optional_param('date', '', PARAM_RAW_TRIMMED);
            $heure = optional_param('heure', '', PARAM_RAW_TRIMMED);
            $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{1,2}:\d{2}$/', $heure)
                ? make_timestamp(...array_map('intval', array_merge(explode('-', $date), explode(':', $heure)))) : 0;
            $error = emploi::planifier($courseid, required_param('userid', PARAM_INT), $start,
                (int) round($num('duree') * 60), optional_param('type', 'CM', PARAM_ALPHA), optional_param('semaines', 1, PARAM_INT),
                $lieu);
            break;
        case 'modifier':
            $lieu = ['mode' => optional_param('mode', 'presentiel', PARAM_ALPHA), 'salleid' => optional_param('salleid', 0, PARAM_INT),
                'visio' => optional_param('visio', '', PARAM_ALPHA), 'url' => optional_param('url', '', PARAM_RAW_TRIMMED)];
            $date = optional_param('date', '', PARAM_RAW_TRIMMED);
            $heure = optional_param('heure', '', PARAM_RAW_TRIMMED);
            $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{1,2}:\d{2}$/', $heure)
                ? make_timestamp(...array_map('intval', array_merge(explode('-', $date), explode(':', $heure)))) : 0;
            $creneau = $DB->get_record('local_urdfs_creneau', ['id' => required_param('creneauid', PARAM_INT),
                'courseid' => $courseid], '*', MUST_EXIST);
            $error = emploi::modifier((int) $creneau->id, required_param('userid', PARAM_INT), $start,
                (int) round($num('duree') * 60), optional_param('type', 'CM', PARAM_ALPHA), $lieu);
            if ($error !== null) {
                // On reste sur le formulaire, avec le message.
                redirect(new moodle_url($PAGE->url, ['edit' => $creneau->id], 'urdfs-edt-edit'), $error, null,
                    \core\output\notification::NOTIFY_ERROR);
            }
            break;
        case 'supprimer':
            $creneau = $DB->get_record('local_urdfs_creneau', ['id' => required_param('creneauid', PARAM_INT),
                'courseid' => $courseid], '*', MUST_EXIST);
            $error = emploi::supprimer((int) $creneau->id);
            break;
    }
    // Créneau enregistré hors des disponibilités déclarées par l'intervenant(e) : on le signale.
    if ($error === null && in_array($action, ['planifier', 'modifier'], true)
            && \local_urdfs\dispo::disponible(required_param('userid', PARAM_INT), $start, (int) round($num('duree') * 60)) === false) {
        redirect($PAGE->url, theme_urdfs_str('edt_saved') . ' ' . theme_urdfs_str('dispo_alerte'), null,
            \core\output\notification::NOTIFY_WARNING);
    }
    redirect($PAGE->url, $error ?? theme_urdfs_str('edt_saved'), null,
        $error ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-edt">';

/** Tableau HTML simple. */
$table = function (array $head, array $rows): string {
    return '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table"><thead><tr>'
        . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
        . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
        . '</tbody></table></div>';
};
$stat = fn(string $label, string $value, string $mod = '') =>
    '<div class="urdfs-edt-stat ' . $mod . '"><span>' . $label . '</span><strong>' . $value . '</strong></div>';
$hidden = fn(array $fields) => implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . $k . '" value="' . s($v) . '">',
    array_keys($fields), $fields));
$sess = ['sesskey' => sesskey(), 'courseid' => $courseid];

// Abonnement Google Agenda (carte commune avec le calendrier des étudiant·es).
$out .= theme_urdfs_gcal_card();
if (is_siteadmin() || theme_urdfs_is_technopedagogue()) {
    $out .= '<p class="urdfs-edt-adminlink"><a class="btn btn-sm btn-outline-secondary" href="'
        . (new moodle_url('/theme/urdfs/salles.php'))->out() . '"><i class="fa-solid fa-door-open me-1" aria-hidden="true"></i>'
        . theme_urdfs_str('salles_title') . '</a></p>';
}

if ($planner) {
    // --- Choix du cours : groupés par formation · niveau, filtrables ----------
    $where = "id <> :site AND idnumber <> ''";
    $params = ['site' => SITEID];
    if ($scope !== null) {
        [$insql, $inparams] = $DB->get_in_or_equal($scope ?: [0], SQL_PARAMS_NAMED);
        $where .= " AND category $insql";
        $params += $inparams;
    }
    $courses = $DB->get_records_select('course', $where, $params, 'idnumber', 'id, idnumber, fullname, category');
    $groups = [];
    $classof = [];
    foreach ($courses as $c) {
        [$programme, $niveau] = theme_urdfs_edt_parcours((int) $c->category);
        $label = trim($programme . ' · ' . $niveau, ' ·');
        $groups[$label][] = $c;
        $classof[(int) $c->id] = $label;
    }
    ksort($groups, SORT_NATURAL);
    if ($classe === '' && isset($classof[$courseid])) {
        $classe = $classof[$courseid];
    }
    if (!isset($groups[$classe])) {
        $classe = '';
    }
    $classopts = '<option value="">' . s(theme_urdfs_str('edt_chooseclass')) . '</option>';
    foreach (array_keys($groups) as $label) {
        $classopts .= '<option value="' . s($label) . '"' . ($label === $classe ? ' selected' : '') . '>' . s($label) . '</option>';
    }
    // Liste des cours : seulement ceux de la classe choisie, sinon tous (groupés par classe).
    $shown = $classe !== '' ? [$classe => $groups[$classe]] : $groups;
    $items = '';
    $current = '';
    foreach ($shown as $label => $list) {
        if ($classe === '') {
            $items .= '<li class="urdfs-combo-group" role="presentation">' . s($label) . '</li>';
        }
        foreach ($list as $c) {
            $text = $c->idnumber . ' — ' . format_string($c->fullname);
            if ((int) $c->id === $courseid) {
                $current = $text;
            }
            $items .= '<li class="urdfs-combo-opt' . ((int) $c->id === $courseid ? ' is-selected' : '') . '" role="option"'
                . ' data-id="' . $c->id . '" data-g="' . s($label) . '"><strong>' . s($c->idnumber) . '</strong> '
                . s(format_string($c->fullname)) . '</li>';
        }
    }
    $items .= '<li class="urdfs-combo-none" role="presentation" hidden>' . s(theme_urdfs_str('edt_nomatch')) . '</li>';
    $out .= '<form method="get" class="urdfs-cls-bar urdfs-edt-pick"><div class="urdfs-cls-filters">'
        . '<label class="urdfs-cls-select urdfs-edt-class"><span class="visually-hidden">' . theme_urdfs_str('edt_classe') . '</span>'
        . '<select name="classe" onchange="this.form.courseid.value=\'\';this.form.submit()">' . $classopts . '</select></label>'
        . '<div class="urdfs-combo" id="urdfs-edt-combo">'
        . '<label class="urdfs-cls-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>'
        . '<span class="visually-hidden">' . theme_urdfs_str('edt_course') . '</span>'
        . '<input type="search" id="urdfs-edt-q" role="combobox" aria-expanded="false" aria-controls="urdfs-edt-list"'
        . ' placeholder="' . s(theme_urdfs_str('edt_searchpick')) . '" value="' . s($current) . '" autocomplete="off"></label>'
        . '<ul class="urdfs-combo-list" id="urdfs-edt-list" role="listbox" hidden>' . $items . '</ul>'
        . '<input type="hidden" name="courseid" value="' . ($courseid ?: '') . '">'
        . '</div>'
        . '</div>' . ($urlparams['semaine'] ?? '' ? '<input type="hidden" name="semaine" value="' . s($urlparams['semaine']) . '">' : '')
        . '</form>';

    // Semaine de la classe : tous ses cours, une couleur par cours.
    if ($classe !== '') {
        $ids = array_map(fn($c) => (int) $c->id, $groups[$classe]);
        $out .= theme_urdfs_edt_grille($ids, null, $monday, $PAGE->url,
            theme_urdfs_str('edt_classtt', $classe), true, $courseid);
    }

    if ($courseid && $inscope($courseid)) {
        $course = get_course($courseid);
        $vol = emploi::volumes($courseid);
        $affs = emploi::affectations($courseid);
        $attribue = array_sum(array_column($affs, 'heures'));
        $planifie = array_sum(array_column($affs, 'planifie'));
        $total = $vol['vht'];

        // En-tête du cours et volumes.
        $chips = '';
        foreach (['cm' => 'CM', 'td' => 'TD', 'tp' => 'TP', 'tpe' => 'TPE'] as $k => $label) {
            if ($vol[$k]) {
                $chips .= '<span class="urdfs-cls-tag">' . $label . ' ' . $h($vol[$k]) . '</span>';
            }
        }
        $out .= '<section class="urdfs-edt-card" id="urdfs-edt-plan"><div class="urdfs-edt-head"><div>'
            . '<span class="urdfs-cls-code">' . s($course->idnumber) . '</span>'
            . '<h2><a href="' . (new moodle_url('/course/view.php', ['id' => $courseid]))->out() . '">'
            . format_string($course->fullname) . '</a></h2>'
            . '<div class="urdfs-edt-chips">' . ($chips ?: '<span class="urdfs-stu-muted">' . theme_urdfs_str('edt_novolume')
                . '</span>') . '</div></div></div>'
            . '<div class="urdfs-edt-stats">'
            . $stat(theme_urdfs_str('edt_total'), $total !== null ? $h($total) : '—')
            . $stat(theme_urdfs_str('edt_attribue'), $h($attribue))
            . $stat(theme_urdfs_str('edt_resteattribuer'), $total !== null ? $h(max(0, $total - $attribue)) : '—',
                $total !== null && $total - $attribue > 0 ? 'is-warn' : '')
            . $stat(theme_urdfs_str('edt_planifie'), $h($planifie))
            . $stat(theme_urdfs_str('edt_resteplanifier'), $h(max(0, $attribue - $planifie)),
                $attribue - $planifie > 0 ? 'is-warn' : 'is-ok')
            . '</div>'
            // Volume revu à la baisse (ex. TPE retiré du total) : heures déjà attribuées en trop.
            . ($total !== null && $attribue > $total + 0.001 ? '<div class="alert alert-warning mt-3 mb-0">'
                . '<i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>'
                . theme_urdfs_str('edt_depassement', (object) ['attribue' => $h($attribue), 'total' => $h($total),
                    'trop' => $h($attribue - $total)]) . '</div>' : '')
            . '</section>';

        // Intervenant(e)s : heures attribuées, planifiées, restantes.
        $rows = [];
        foreach ($affs as $a) {
            $rows[] = [s($a->nom),
                '<form method="post" class="urdfs-edt-inline">' . $hidden($sess + ['action' => 'affecter', 'userid' => $a->userid])
                    . '<input type="number" name="heures" min="0.5" step="0.5" value="' . $a->heures . '" class="form-control">'
                    . '<button class="btn btn-sm btn-outline-primary">' . theme_urdfs_str('edt_save') . '</button></form>',
                $h($a->planifie), '<strong>' . $h(max(0, $a->heures - $a->planifie)) . '</strong>',
                '<form method="post" onsubmit="return confirm(this.dataset.c)" data-c="' . s(theme_urdfs_str('edt_confirmretirer'))
                    . '">' . $hidden($sess + ['action' => 'retirer', 'userid' => $a->userid])
                    . '<button class="btn btn-sm btn-link text-danger">' . theme_urdfs_str('edt_retirer') . '</button></form>'];
        }
        $candidats = theme_urdfs_edt_candidats($courseid);
        foreach (array_keys($affs) as $uid) {
            unset($candidats[$uid]);
        }
        $reste = $total !== null ? max(0, $total - $attribue) : 0;
        $add = '<form method="post" class="urdfs-edt-form">' . $hidden($sess + ['action' => 'affecter'])
            . '<label>' . theme_urdfs_str('hours_teacher') . '<select name="userid" class="form-select" required>'
            . implode('', array_map(fn($id, $n) => '<option value="' . $id . '">' . s($n) . '</option>',
                array_keys($candidats), $candidats)) . '</select></label>'
            . '<label>' . theme_urdfs_str('edt_heures') . '<input type="number" name="heures" min="0.5" step="0.5" required'
            . ' class="form-control" value="' . ($reste ?: '') . '"' . ($total !== null ? ' max="' . $reste . '"' : '') . '></label>'
            . '<button class="btn btn-primary">' . theme_urdfs_str('edt_affecter') . '</button></form>';
        $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('edt_intervenants') . '</h3>'
            . ($rows ? $table([theme_urdfs_str('hours_teacher'), theme_urdfs_str('edt_attribue'), theme_urdfs_str('edt_planifie'),
                theme_urdfs_str('edt_restant'), ''], $rows) : '<p class="urdfs-stu-muted">' . theme_urdfs_str('edt_noaff') . '</p>')
            . ($candidats ? $add : '') . '</section>';

        // Créneaux.
        if ($affs) {
            $types = implode('', array_map(fn($t) => '<option>' . $t . '</option>', emploi::TYPES));
            $intervenants = '';
            foreach ($affs as $a) {
                $intervenants .= '<option value="' . $a->userid . '">' . s($a->nom . ' (' . theme_urdfs_str('edt_restant')
                    . ' : ' . $h(max(0, $a->heures - $a->planifie)) . ')') . '</option>';
            }
            // Lieu : modalité, salle, lien de visio (salle BigBlueButton du cours ou lien externe).
            $lieufields = function (?stdClass $cr = null): string {
                $mode = $cr->mode ?? 'presentiel';
                $lien = (string) ($cr->lien ?? '');
                $visio = in_array($lien, ['', 'bbb'], true) ? 'bbb' : ($lien === 'meet' ? 'meet' : 'url');
                $gmeet = \local_urdfs\google_agenda::actif();
                $modes = '';
                foreach (emploi::MODES as $m) {
                    $modes .= '<option value="' . $m . '"' . ($m === $mode ? ' selected' : '') . '>'
                        . theme_urdfs_str('edt_mode_' . $m) . '</option>';
                }
                $salles = '<option value="">' . theme_urdfs_str('edt_choosesalle') . '</option>';
                foreach (emploi::salles() as $sa) {
                    $salles .= '<option value="' . $sa->id . '"' . ((int) ($cr->salleid ?? 0) === (int) $sa->id ? ' selected' : '')
                        . '>' . s($sa->nom) . '</option>';
                }
                return '<div class="urdfs-edt-lieu" data-urdfs-lieu>'
                    . '<label>' . theme_urdfs_str('edt_mode') . '<select name="mode" class="form-select">' . $modes . '</select></label>'
                    . '<label data-lieu-salle>' . theme_urdfs_str('edt_salle') . '<select name="salleid" class="form-select">'
                        . $salles . '</select></label>'
                    . '<label data-lieu-visio>' . theme_urdfs_str('edt_visio') . '<select name="visio" class="form-select">'
                        . '<option value="bbb"' . ($visio === 'bbb' ? ' selected' : '') . '>' . theme_urdfs_str('edt_visio_bbb') . '</option>'
                        . ($gmeet || $visio === 'meet' ? '<option value="meet"' . ($visio === 'meet' ? ' selected' : '') . '>'
                            . theme_urdfs_str('edt_visio_meet') . '</option>' : '')
                        . '<option value="url"' . ($visio === 'url' ? ' selected' : '') . '>' . theme_urdfs_str('edt_visio_url') . '</option>'
                        . '</select></label>'
                    . '<label data-lieu-url>' . theme_urdfs_str('edt_url') . '<input type="url" name="url" class="form-control"'
                        . ' placeholder="https://meet.google.com/…" value="' . s($visio === 'url' ? $lien : '') . '"></label>'
                    . '</div>';
            };
            $plan = '<form method="post" class="urdfs-edt-form">' . $hidden($sess + ['action' => 'planifier'])
                . '<label>' . theme_urdfs_str('hours_teacher') . '<select name="userid" class="form-select">' . $intervenants
                . '</select></label>'
                . '<label>' . theme_urdfs_str('hours_date') . '<input type="date" name="date" required class="form-control"></label>'
                . '<label>' . theme_urdfs_str('edt_heure') . '<input type="time" name="heure" required class="form-control" value="08:00"></label>'
                . '<label>' . theme_urdfs_str('edt_duree') . '<input type="number" name="duree" min="0.5" step="0.5" value="2" required class="form-control"></label>'
                . '<label>' . theme_urdfs_str('edt_type') . '<select name="type" class="form-select">' . $types . '</select></label>'
                . '<label>' . theme_urdfs_str('edt_semaines') . '<input type="number" name="semaines" min="1" max="30" value="1" class="form-control"></label>'
                . $lieufields()
                . '<button class="btn btn-primary">' . theme_urdfs_str('edt_planifier') . '</button></form>';
            // Modifier un créneau (?edit=id) : carte pré-remplie au-dessus de la liste.
            $edit = optional_param('edit', 0, PARAM_INT);
            $editing = $edit ? $DB->get_record('local_urdfs_creneau', ['id' => $edit, 'courseid' => $courseid]) : null;
            $editform = '';
            if ($editing) {
                $who = '';
                foreach ($affs as $a) {
                    $who .= '<option value="' . $a->userid . '"' . ((int) $a->userid === (int) $editing->userid ? ' selected' : '')
                        . '>' . s($a->nom) . '</option>';
                }
                $typeopts = implode('', array_map(fn($t) => '<option' . ($t === $editing->type ? ' selected' : '') . '>' . $t
                    . '</option>', emploi::TYPES));
                $editform = '<div class="urdfs-edt-edit" id="urdfs-edt-edit"><h4><i class="fa-solid fa-pen" aria-hidden="true"></i>'
                    . theme_urdfs_str('edt_editslot', userdate($editing->timestart, get_string('strftimedaydatetime')))
                    . '</h4><form method="post" class="urdfs-edt-form">'
                    . $hidden($sess + ['action' => 'modifier', 'creneauid' => $editing->id])
                    . '<label>' . theme_urdfs_str('hours_teacher') . '<select name="userid" class="form-select">' . $who . '</select></label>'
                    . '<label>' . theme_urdfs_str('hours_date') . '<input type="date" name="date" required class="form-control" value="'
                        . userdate($editing->timestart, '%Y-%m-%d', 99, false) . '"></label>'
                    . '<label>' . theme_urdfs_str('edt_heure') . '<input type="time" name="heure" required class="form-control" value="'
                        . userdate($editing->timestart, '%H:%M') . '"></label>'
                    . '<label>' . theme_urdfs_str('edt_duree') . '<input type="number" name="duree" min="0.5" step="0.5" required'
                        . ' class="form-control" value="' . ($editing->duree / 60) . '"></label>'
                    . '<label>' . theme_urdfs_str('edt_type') . '<select name="type" class="form-select">' . $typeopts . '</select></label>'
                    . $lieufields($editing)
                    . '<button class="btn btn-primary">' . theme_urdfs_str('edt_save') . '</button>'
                    . '<a class="btn btn-outline-secondary" href="' . $PAGE->url->out() . '#urdfs-edt-plan">' . get_string('cancel')
                    . '</a></form></div>';
            }
            $rows = [];
            foreach (emploi::creneaux($courseid) as $cr) {
                $rows[] = [userdate($cr->timestart, get_string('strftimedaydate')),
                    userdate($cr->timestart, '%H:%M') . ' – ' . userdate($cr->timestart + $cr->duree * MINSECS, '%H:%M'),
                    $h($cr->duree / 60), s($cr->type), s($affs[$cr->userid]->nom ?? fullname(core_user::get_user($cr->userid))),
                    '<span class="urdfs-edt-lieutxt is-' . s($cr->mode) . '">' . s(emploi::lieu_texte($cr)) . '</span>',
                    '<div class="urdfs-edt-actions"><a class="btn btn-sm btn-link" href="'
                        . (new moodle_url($PAGE->url, ['edit' => $cr->id], 'urdfs-edt-edit'))->out() . '">'
                        . theme_urdfs_str('edt_modifier') . '</a>'
                        . '<form method="post" onsubmit="return confirm(this.dataset.c)" data-c="'
                        . s(theme_urdfs_str('edt_confirmsupprimer')) . '">'
                        . $hidden($sess + ['action' => 'supprimer', 'creneauid' => $cr->id])
                        . '<button class="btn btn-sm btn-link text-danger">' . get_string('delete') . '</button></form></div>'];
            }
            $diff = emploi::diffusion($courseid);
            $diffnote = '<p class="urdfs-edt-diff">' . \theme_urdfs\output\lucide::svg($diff ? 'mail-check' : 'mail', 'urdfs-edt-diff-ico') . ' '
                . ($diff ? theme_urdfs_str('edt_diff_on', s($diff)) : theme_urdfs_str('edt_diff_off')) . '</p>';
            $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('edt_creneaux') . '</h3>' . $diffnote . $editform . $plan
                . ($rows ? $table([theme_urdfs_str('hours_date'), theme_urdfs_str('edt_horaire'), theme_urdfs_str('edt_duree'),
                    theme_urdfs_str('edt_type'), theme_urdfs_str('hours_teacher'), theme_urdfs_str('edt_lieu'), ''], $rows)
                    : '<p class="urdfs-stu-muted">' . theme_urdfs_str('edt_nocreneau') . '</p>')
                . '</section>';
        }
    } else if ($classe === '') {
        $out .= '<div class="urdfs-cls-empty"><i class="fa-solid fa-calendar-week" aria-hidden="true"></i><p>'
            . theme_urdfs_str('edt_intro') . '</p></div>';
    }

    // Lieu d'un créneau : salle obligatoire sauf en ligne ; lien de visio en ligne et hybride.
    $PAGE->requires->js_init_code(<<<'JS'
document.querySelectorAll('[data-urdfs-lieu]').forEach(function (box) {
    var mode = box.querySelector('[name=mode]'), visio = box.querySelector('[name=visio]');
    var salle = box.querySelector('[data-lieu-salle]'), v = box.querySelector('[data-lieu-visio]'), u = box.querySelector('[data-lieu-url]');
    function sync() {
        salle.querySelector('select').required = mode.value !== 'enligne';
        v.hidden = mode.value === 'presentiel';
        u.hidden = v.hidden || visio.value !== 'url';
        u.querySelector('input').required = !u.hidden;
    }
    mode.addEventListener('change', sync);
    visio.addEventListener('change', sync);
    sync();
});
JS);

    // Choix du cours : on tape pour filtrer la liste, on clique (ou Entrée) pour ouvrir le cours.
    $PAGE->requires->js_init_code(<<<'JS'
(function () {
    var box = document.getElementById('urdfs-edt-combo');
    if (!box) { return; }
    var q = box.querySelector('input[type=search]'), list = box.querySelector('ul'), id = box.querySelector('input[name=courseid]');
    var opts = Array.prototype.slice.call(list.querySelectorAll('.urdfs-combo-opt'));
    var groups = list.querySelectorAll('.urdfs-combo-group'), none = list.querySelector('.urdfs-combo-none');
    var start = q.value, active = -1;
    var norm = function (t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    function visible() { return opts.filter(function (o) { return !o.hidden; }); }
    function mark(i) {
        var v = visible();
        opts.forEach(function (o) { o.classList.remove('is-active'); });
        active = Math.max(-1, Math.min(i, v.length - 1));
        if (active >= 0) { v[active].classList.add('is-active'); v[active].scrollIntoView({block: 'nearest'}); }
    }
    function filter() {
        var t = q.value === start ? '' : norm(q.value.trim());
        opts.forEach(function (o) { o.hidden = t !== '' && norm(o.textContent + ' ' + o.dataset.g).indexOf(t) === -1; });
        groups.forEach(function (g) {
            var n = g.nextElementSibling, any = false;
            while (n && n.classList.contains('urdfs-combo-opt')) { if (!n.hidden) { any = true; } n = n.nextElementSibling; }
            g.hidden = !any;
        });
        none.hidden = visible().length > 0;
        mark(-1);
    }
    function open() { list.hidden = false; q.setAttribute('aria-expanded', 'true'); filter(); }
    function close() { list.hidden = true; q.setAttribute('aria-expanded', 'false'); }
    function choose(o) { id.value = o.dataset.id; q.value = o.textContent; close(); q.form.submit(); }
    q.addEventListener('focus', function () { if (q.value === start) { q.select(); } open(); });
    q.addEventListener('input', open);
    q.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) { open(); } mark(active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); mark(active - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); var v = visible(); if (v.length) { choose(v[Math.max(active, 0)]); } }
        else if (e.key === 'Escape') { close(); q.value = start; }
    });
    list.addEventListener('mousedown', function (e) {
        var o = e.target.closest('.urdfs-combo-opt');
        if (o) { e.preventDefault(); choose(o); }
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) { close(); if (!q.value) { q.value = start; } } });
})();
JS
    );
}

if ($isteacher) {
    // --- Mon emploi du temps : heures par cours et créneaux à venir ------------
    $rows = [];
    foreach ($DB->get_records_sql("SELECT a.courseid, a.heures, c.idnumber, c.fullname
                                     FROM {local_urdfs_affectation} a JOIN {course} c ON c.id = a.courseid
                                    WHERE a.userid = ? ORDER BY c.idnumber", [$USER->id]) as $a) {
        $planned = emploi::planifie_par_intervenant((int) $a->courseid)[$USER->id] ?? 0;
        $rows[] = [s($a->idnumber), format_string($a->fullname), $h((float) $a->heures), $h($planned),
            '<strong>' . $h(max(0, $a->heures - $planned)) . '</strong>'];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('edt_mesheures') . '</h3>'
        . ($rows ? $table(['', theme_urdfs_str('edt_course'), theme_urdfs_str('edt_attribue'), theme_urdfs_str('edt_planifie'),
            theme_urdfs_str('edt_restant')], $rows) : '<p class="urdfs-stu-muted">' . theme_urdfs_str('edt_noaff') . '</p>')
        . '</section>';
    $mine = $DB->get_fieldset_sql("SELECT a.courseid FROM {local_urdfs_affectation} a JOIN {course} c ON c.id = a.courseid
                                    WHERE a.userid = ? ORDER BY c.idnumber", [$USER->id]);
    $grid = theme_urdfs_edt_grille(array_map('intval', $mine), (int) $USER->id, $monday, $PAGE->url,
        theme_urdfs_str('edt_mytt'), false);
    // Seul(e) enseignant(e) : sa semaine en tête de page. Aussi planificateur(rice) : après la planification.
    $out = $planner ? $out . $grid : str_replace('<div class="urdfs-cls urdfs-stu urdfs-edt">',
        '<div class="urdfs-cls urdfs-stu urdfs-edt">' . $grid, $out);
}

if ($isstudent) {
    // Sa semaine en tête de page, la carte Google Agenda ensuite.
    $out = str_replace('<div class="urdfs-cls urdfs-stu urdfs-edt">', '<div class="urdfs-cls urdfs-stu urdfs-edt">'
        . theme_urdfs_edt_grille($studentcourses, null, $monday, $PAGE->url, theme_urdfs_str('edt_mytt'), false), $out);
}

echo $out . '</div>';
echo $OUTPUT->footer();

/**
 * Formation et niveau d'une catégorie de cours (espace / domaine / formation /
 * niveau / semestre / UE).
 *
 * @return array [formation, niveau]
 */
function theme_urdfs_edt_parcours(int $categoryid): array {
    static $cache = [];
    if (!isset($cache[$categoryid])) {
        $cat = core_course_category::get($categoryid, IGNORE_MISSING, true);
        $ids = $cat ? array_values(array_filter(explode('/', $cat->path))) : [];
        $name = function (int $i) use ($ids): string {
            $c = isset($ids[$i]) ? core_course_category::get($ids[$i], IGNORE_MISSING, true) : null;
            return $c ? format_string($c->name, true, ['escape' => false]) : '';
        };
        $cache[$categoryid] = [$name(2), $name(3)];
    }
    return $cache[$categoryid];
}

/**
 * Intervenant(e)s qu'on peut affecter : enseignant(e)s et tuteur(rice)s de la
 * plateforme (rôle dans un cours ou sur une formation).
 *
 * @return array id => nom complet
 */
function theme_urdfs_edt_candidats(int $courseid): array {
    global $DB;
    $ids = $DB->get_fieldset_sql("SELECT DISTINCT ra.userid FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                                   WHERE r.shortname IN ('editingteacher', 'teacher', 'tuteur', 'enseignantformation')");
    if (!$ids) {
        return [];
    }
    [$insql, $params] = $DB->get_in_or_equal($ids);
    $out = [];
    foreach ($DB->get_records_select('user', "id $insql AND deleted = 0 AND suspended = 0", $params, 'lastname, firstname') as $u) {
        $out[(int) $u->id] = fullname($u);
    }
    return $out;
}

/**
 * Lundi (00:00, fuseau de l'utilisateur) de la semaine d'une date AAAA-MM-JJ,
 * ou de la semaine en cours.
 */
function theme_urdfs_edt_lundi(string $date): int {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        $d = usergetdate(make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 12));
    } else {
        $d = usergetdate(time());
    }
    $offset = ((int) $d['wday'] + 6) % 7; // 0 = lundi.
    return make_timestamp((int) $d['year'], (int) $d['mon'], (int) $d['mday'] - $offset);
}

/**
 * Grille de la semaine : une colonne par jour, une ligne par heure, chaque
 * créneau placé à son heure et coloré selon son cours (même couleur d'une
 * semaine à l'autre : rang du cours dans $courseids). Sur téléphone, la même
 * semaine en liste par jour.
 *
 * @param int[] $courseids cours affichés, dans l'ordre des couleurs
 * @param int|null $userid seulement les créneaux de cet(te) intervenant(e)
 * @param int $monday début de la semaine
 * @param moodle_url $base adresse de la page (navigation entre semaines)
 * @param string $title titre de la carte
 * @param bool $planner lien d'un créneau vers sa planification (sinon vers le cours)
 * @param int $current cours mis en avant
 */
function theme_urdfs_edt_grille(array $courseids, ?int $userid, int $monday, moodle_url $base, string $title,
        bool $planner, int $current = 0): string {
    global $DB;
    $next = make_timestamp(...array_map('intval', explode('-', date('Y-n-j', $monday + 7 * DAYSECS + 12 * HOURSECS))));
    $where = 'cr.timestart >= :a AND cr.timestart < :b';
    $params = ['a' => $monday, 'b' => $next];
    if ($userid) {
        $where .= ' AND cr.userid = :u';
        $params['u'] = $userid;
    } else if ($courseids) {
        [$in, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $where .= " AND cr.courseid $in";
        $params += $inparams;
    } else {
        $where .= ' AND 1 = 0';
    }
    $rows = $DB->get_records_sql("SELECT cr.id, cr.courseid, cr.userid, cr.timestart, cr.duree, cr.type, cr.mode, cr.salleid, cr.lien,
                                         c.idnumber, c.fullname, u.firstname, u.lastname
                                    FROM {local_urdfs_creneau} cr
                                    JOIN {course} c ON c.id = cr.courseid
                                    JOIN {user} u ON u.id = cr.userid
                                   WHERE $where ORDER BY cr.timestart, c.idnumber", $params);

    // Couleur : teinte calculée à partir de l'id du cours (classe urdfs-cc,
    // variable --cid), la même dans l'emploi du temps et dans le calendrier.
    // Jours, plage horaire.
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $days[$i] = [];
    }
    $first = 8;
    $last = 18;
    $legend = [];
    foreach ($rows as $r) {
        $d = usergetdate($r->timestart);
        $i = ((int) $d['wday'] + 6) % 7;
        $startmin = (int) $d['hours'] * 60 + (int) $d['minutes'];
        $r->day = $i;
        $r->startmin = $startmin;
        $r->endmin = $startmin + (int) $r->duree;
        $r->color = (int) $r->courseid;
        $days[$i][] = $r;
        $first = min($first, intdiv($startmin, 60));
        $last = max($last, (int) ceil($r->endmin / 60));
        $legend[$r->courseid] ??= ['code' => $r->idnumber, 'name' => format_string($r->fullname), 'color' => $r->color, 'min' => 0];
        $legend[$r->courseid]['min'] += (int) $r->duree;
    }
    $shown = empty($days[6]) ? 6 : 7; // Dimanche seulement s'il est utilisé.

    // Créneaux qui se chevauchent dans un jour : côte à côte.
    foreach ($days as &$list) {
        $lanesend = [];
        $cluster = [];
        $clusterend = -1;
        $flush = function () use (&$cluster, &$lanesend) {
            $n = max(1, count($lanesend));
            foreach ($cluster as $ev) {
                $ev->lanes = $n;
            }
            $cluster = [];
            $lanesend = [];
        };
        foreach ($list as $ev) {
            if ($ev->startmin >= $clusterend) {
                $flush();
            }
            $lane = 0;
            while (isset($lanesend[$lane]) && $lanesend[$lane] > $ev->startmin) {
                $lane++;
            }
            $lanesend[$lane] = $ev->endmin;
            $ev->lane = $lane;
            $cluster[] = $ev;
            $clusterend = max($clusterend, $ev->endmin);
        }
        $flush();
    }
    unset($list);

    $hm = fn(int $min) => sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
    $link = function ($r) use ($planner, $base, $monday): string {
        if (!$planner) {
            return (new moodle_url('/course/view.php', ['id' => $r->courseid]))->out(false);
        }
        $u = new moodle_url($base, ['courseid' => $r->courseid, 'semaine' => date('Y-m-d', $monday + 12 * HOURSECS),
            'edit' => $r->id]);
        return $u->out(false) . '#urdfs-edt-edit';
    };
    $weekurl = fn(int $ts) => (new moodle_url($base, ['semaine' => date('Y-m-d', $ts + 12 * HOURSECS)]))->out(false);
    $today = usergetmidnight(time());

    // En-tête : titre, semaine, navigation.
    $saturday = $monday + ($shown - 1) * DAYSECS + 12 * HOURSECS;
    $range = userdate($monday + 12 * HOURSECS, '%d %B') . ' – ' . userdate($saturday, '%d %B %Y');
    $html = '<section class="urdfs-edt-card urdfs-tt"><div class="urdfs-tt-top"><div>'
        . '<h3>' . s($title) . '</h3><p class="urdfs-tt-range">' . s($range) . '</p></div>'
        . '<nav class="urdfs-tt-nav" aria-label="' . s(theme_urdfs_str('edt_weeknav')) . '">'
        . '<a class="btn btn-outline-secondary btn-sm" href="' . $weekurl($monday - 7 * DAYSECS) . '" title="'
            . s(theme_urdfs_str('edt_prev')) . '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>'
            . '<span class="visually-hidden">' . theme_urdfs_str('edt_prev') . '</span></a>'
        . '<a class="btn btn-outline-secondary btn-sm" href="' . $weekurl(theme_urdfs_edt_lundi('')) . '">'
            . theme_urdfs_str('edt_thisweek') . '</a>'
        . '<a class="btn btn-outline-secondary btn-sm" href="' . $weekurl($next) . '" title="'
            . s(theme_urdfs_str('edt_next')) . '"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>'
            . '<span class="visually-hidden">' . theme_urdfs_str('edt_next') . '</span></a>'
        . '</nav></div>';

    // Légende : un cours, sa couleur, ses heures de la semaine.
    if ($legend) {
        uasort($legend, fn($x, $y) => strnatcmp($x['code'], $y['code']));
        $html .= '<ul class="urdfs-tt-legend">';
        foreach ($legend as $cid => $l) {
            $html .= '<li class="urdfs-cc' . ((int) $cid === $current ? ' is-current' : '') . '" style="--cid:' . $l['color']
                . '" title="'
                . s($l['code'] . ' — ' . $l['name']) . '"><span class="urdfs-tt-dot"></span><strong>' . s($l['code'])
                . '</strong><span class="urdfs-tt-lname">' . s($l['name']) . '</span><em>'
                . emploi::h($l['min'] / 60) . '</em></li>';
        }
        $html .= '</ul>';
    }

    // Grille (écran large).
    $hours = $last - $first;
    $html .= '<div class="urdfs-tt-grid" style="--tt-days:' . $shown . ';--tt-hours:' . $hours . '">'
        . '<div class="urdfs-tt-corner"></div>';
    for ($i = 0; $i < $shown; $i++) {
        $ts = $monday + $i * DAYSECS + 12 * HOURSECS;
        $istoday = usergetmidnight($ts) === $today;
        $html .= '<div class="urdfs-tt-dayhead' . ($istoday ? ' is-today' : '') . '"><span>'
            . s(core_text::strtoupper(userdate($ts, '%a'))) . '</span><strong>' . userdate($ts, '%d') . '</strong></div>';
    }
    $html .= '<div class="urdfs-tt-hours">';
    for ($hh = $first; $hh < $last; $hh++) {
        $html .= '<span>' . sprintf('%02d:00', $hh) . '</span>';
    }
    $html .= '</div>';
    for ($i = 0; $i < $shown; $i++) {
        $istoday = usergetmidnight($monday + $i * DAYSECS + 12 * HOURSECS) === $today;
        $html .= '<div class="urdfs-tt-col' . ($istoday ? ' is-today' : '') . '">';
        foreach ($days[$i] as $r) {
            $top = ($r->startmin - $first * 60) / 60;
            $height = $r->duree / 60;
            $who = fullname($r);
            $time = $hm($r->startmin) . ' – ' . $hm($r->endmin);
            $html .= '<a class="urdfs-tt-ev urdfs-cc' . ($height < 1.25 ? ' is-short' : ($height < 2 ? ' is-mid' : ''))
                . ((int) $r->courseid === $current ? ' is-current' : '') . '" href="' . $link($r) . '"'
                . ' style="--cid:' . $r->color . ';top:calc(var(--tt-h) * ' . $top . ');height:calc(var(--tt-h) * ' . $height . ' - 3px);'
                . 'left:calc(' . (100 / $r->lanes * $r->lane) . '% + 3px);width:calc(' . (100 / $r->lanes) . '% - 6px)"'
                . ' title="' . s($time . ' · ' . $r->idnumber . ' — ' . format_string($r->fullname) . ' · ' . $r->type
                    . ' · ' . $who) . '">'
                . '<span class="urdfs-tt-time">' . $time . '<em>' . s($r->type) . '</em></span>'
                . '<strong>' . s($r->idnumber) . '</strong>'
                . '<span class="urdfs-tt-name">' . s(format_string($r->fullname)) . '</span>'
                . (isset($r->mode) && emploi::lieu_texte($r) !== '' ? '<span class="urdfs-tt-place"><i class="fa-solid fa-' . ($r->mode === 'enligne' ? 'video'
                    : 'location-dot') . ' me-1" aria-hidden="true"></i>' . s(emploi::lieu_texte($r)) . '</span>' : '')
                . ($userid ? '' : '<span class="urdfs-tt-who"><i class="fa-regular fa-user" aria-hidden="true"></i>'
                    . s($who) . '</span>')
                . '</a>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';

    // Liste par jour (téléphone).
    $html .= '<div class="urdfs-tt-agenda">';
    for ($i = 0; $i < $shown; $i++) {
        if (!$days[$i]) {
            continue;
        }
        $ts = $monday + $i * DAYSECS + 12 * HOURSECS;
        $html .= '<h4>' . s(userdate($ts, get_string('strftimedaydate'))) . '</h4><ul>';
        foreach ($days[$i] as $r) {
            $html .= '<li><a class="urdfs-cc" style="--cid:' . $r->color . '" href="' . $link($r) . '"><span class="urdfs-tt-time">'
                . $hm($r->startmin) . ' – ' . $hm($r->endmin) . '<em>' . s($r->type) . '</em></span><strong>'
                . s($r->idnumber) . ' — ' . s(format_string($r->fullname)) . '</strong>'
                . (isset($r->mode) && emploi::lieu_texte($r) !== '' ? '<span class="urdfs-tt-place">' . s(emploi::lieu_texte($r)) . '</span>' : '')
                . ($userid ? '' : '<span class="urdfs-tt-who">' . s(fullname($r)) . '</span>') . '</a></li>';
        }
        $html .= '</ul>';
    }
    $html .= '</div>';

    if (!$rows) {
        $html .= '<p class="urdfs-tt-empty"><i class="fa-regular fa-calendar" aria-hidden="true"></i>'
            . theme_urdfs_str('edt_weekempty') . '</p>';
    }
    return $html . '</section>';
}

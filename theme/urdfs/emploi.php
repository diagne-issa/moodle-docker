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
$h = fn(float $x) => emploi::h($x);

// Périmètre de planification : null = toute la plateforme ; [] = aucune.
$scope = [];
if (is_siteadmin() || theme_urdfs_is_technopedagogue()) {
    $scope = null;
} else if (theme_urdfs_is_responsable()) {
    $scope = theme_urdfs_get_responsable_category_ids();
}
$planner = $scope === null || !empty($scope);
$isteacher = (bool) theme_urdfs_get_teacher_courses();
if (!$planner && !$isteacher) {
    throw new required_capability_exception($syscontext, 'moodle/course:update', 'nopermissions', '');
}

$courseid = $planner ? optional_param('courseid', 0, PARAM_INT) : 0;
$PAGE->set_url(new moodle_url('/theme/urdfs/emploi.php', $courseid ? ['courseid' => $courseid] : []));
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
            $date = optional_param('date', '', PARAM_RAW_TRIMMED);
            $heure = optional_param('heure', '', PARAM_RAW_TRIMMED);
            $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{1,2}:\d{2}$/', $heure)
                ? make_timestamp(...array_map('intval', array_merge(explode('-', $date), explode(':', $heure)))) : 0;
            $error = emploi::planifier($courseid, required_param('userid', PARAM_INT), $start,
                (int) round($num('duree') * 60), optional_param('type', 'CM', PARAM_ALPHA), optional_param('semaines', 1, PARAM_INT));
            break;
        case 'supprimer':
            $creneau = $DB->get_record('local_urdfs_creneau', ['id' => required_param('creneauid', PARAM_INT),
                'courseid' => $courseid], '*', MUST_EXIST);
            $error = emploi::supprimer((int) $creneau->id);
            break;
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
    foreach ($courses as $c) {
        [$programme, $niveau] = theme_urdfs_edt_parcours((int) $c->category);
        $groups[trim($programme . ' · ' . $niveau, ' ·')][] = $c;
    }
    ksort($groups, SORT_NATURAL);
    $options = '<option value="">' . s(theme_urdfs_str('edt_choosecourse')) . '</option>';
    foreach ($groups as $label => $list) {
        $options .= '<optgroup label="' . s($label) . '">';
        foreach ($list as $c) {
            $options .= '<option value="' . $c->id . '"' . ((int) $c->id === $courseid ? ' selected' : '') . '>'
                . s($c->idnumber . ' — ' . format_string($c->fullname)) . '</option>';
        }
        $options .= '</optgroup>';
    }
    $out .= '<form method="get" class="urdfs-cls-bar urdfs-edt-pick"><div class="urdfs-cls-filters">'
        . '<label class="urdfs-cls-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>'
        . '<span class="visually-hidden">' . theme_urdfs_str('searchcourse') . '</span>'
        . '<input type="search" id="urdfs-edt-q" placeholder="' . s(theme_urdfs_str('searchcourse_ph')) . '" autocomplete="off"></label>'
        . '<label class="urdfs-cls-select urdfs-edt-course"><span class="visually-hidden">' . theme_urdfs_str('edt_course') . '</span>'
        . '<select name="courseid" id="urdfs-edt-c" onchange="this.form.submit()">' . $options . '</select></label>'
        . '</div></form>';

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
        $out .= '<section class="urdfs-edt-card"><div class="urdfs-edt-head"><div>'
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
            . '</div></section>';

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
            $plan = '<form method="post" class="urdfs-edt-form">' . $hidden($sess + ['action' => 'planifier'])
                . '<label>' . theme_urdfs_str('hours_teacher') . '<select name="userid" class="form-select">' . $intervenants
                . '</select></label>'
                . '<label>' . theme_urdfs_str('hours_date') . '<input type="date" name="date" required class="form-control"></label>'
                . '<label>' . theme_urdfs_str('edt_heure') . '<input type="time" name="heure" required class="form-control" value="08:00"></label>'
                . '<label>' . theme_urdfs_str('edt_duree') . '<input type="number" name="duree" min="0.5" step="0.5" value="2" required class="form-control"></label>'
                . '<label>' . theme_urdfs_str('edt_type') . '<select name="type" class="form-select">' . $types . '</select></label>'
                . '<label>' . theme_urdfs_str('edt_semaines') . '<input type="number" name="semaines" min="1" max="30" value="1" class="form-control"></label>'
                . '<button class="btn btn-primary">' . theme_urdfs_str('edt_planifier') . '</button></form>';
            $rows = [];
            foreach (emploi::creneaux($courseid) as $cr) {
                $rows[] = [userdate($cr->timestart, get_string('strftimedaydate')),
                    userdate($cr->timestart, '%H:%M') . ' – ' . userdate($cr->timestart + $cr->duree * MINSECS, '%H:%M'),
                    $h($cr->duree / 60), s($cr->type), s($affs[$cr->userid]->nom ?? fullname(core_user::get_user($cr->userid))),
                    '<form method="post" onsubmit="return confirm(this.dataset.c)" data-c="'
                        . s(theme_urdfs_str('edt_confirmsupprimer')) . '">'
                        . $hidden($sess + ['action' => 'supprimer', 'creneauid' => $cr->id])
                        . '<button class="btn btn-sm btn-link text-danger">' . get_string('delete') . '</button></form>'];
            }
            $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('edt_creneaux') . '</h3>' . $plan
                . ($rows ? $table([theme_urdfs_str('hours_date'), theme_urdfs_str('edt_horaire'), theme_urdfs_str('edt_duree'),
                    theme_urdfs_str('edt_type'), theme_urdfs_str('hours_teacher'), ''], $rows)
                    : '<p class="urdfs-stu-muted">' . theme_urdfs_str('edt_nocreneau') . '</p>')
                . '</section>';
        }
    } else {
        $out .= '<div class="urdfs-cls-empty"><i class="fa-solid fa-calendar-week" aria-hidden="true"></i><p>'
            . theme_urdfs_str('edt_intro') . '</p></div>';
    }

    // Filtre du choix de cours : masque les options qui ne correspondent pas.
    $PAGE->requires->js_init_code(<<<'JS'
(function () {
    var q = document.getElementById('urdfs-edt-q'), c = document.getElementById('urdfs-edt-c');
    if (!q || !c) { return; }
    var norm = function (t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    q.addEventListener('input', function () {
        var t = norm(q.value.trim());
        c.querySelectorAll('optgroup').forEach(function (g) {
            var any = false;
            g.querySelectorAll('option').forEach(function (o) {
                var ok = t === '' || norm(o.textContent + ' ' + g.label).indexOf(t) !== -1;
                o.hidden = !ok;
                if (ok) { any = true; }
            });
            g.hidden = !any;
        });
    });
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
    $rows = [];
    foreach ($DB->get_records_sql("SELECT cr.*, c.idnumber, c.fullname FROM {local_urdfs_creneau} cr
                                     JOIN {course} c ON c.id = cr.courseid
                                    WHERE cr.userid = ? AND cr.timestart + cr.duree * 60 >= ?
                                 ORDER BY cr.timestart", [$USER->id, time()], 0, 60) as $cr) {
        $rows[] = [userdate($cr->timestart, get_string('strftimedaydate')),
            userdate($cr->timestart, '%H:%M') . ' – ' . userdate($cr->timestart + $cr->duree * MINSECS, '%H:%M'),
            s($cr->type), '<a href="' . (new moodle_url('/course/view.php', ['id' => $cr->courseid]))->out() . '">'
                . s($cr->idnumber . ' — ' . format_string($cr->fullname)) . '</a>'];
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('edt_avenir') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('hours_date'), theme_urdfs_str('edt_horaire'), theme_urdfs_str('edt_type'),
            theme_urdfs_str('edt_course')], $rows) : '<p class="urdfs-stu-muted">' . theme_urdfs_str('edt_nocreneau') . '</p>')
        . '</section>';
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

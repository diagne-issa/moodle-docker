<?php
/**
 * URDFS - CALENDRIER, VUE SEMAINE.
 *
 * Le calendrier de Moodle n'a que les vues Mois, Jour et À venir. Cette page
 * ajoute la semaine en grille horaire (lundi à samedi, dimanche s'il est
 * utilisé) avec les mêmes événements que le calendrier : séances de cours
 * (créneaux de l'emploi du temps), réunions, événements personnels… Les
 * échéances sans durée (devoirs, quiz) sont regroupées en tête de chaque jour.
 *
 *   /theme/urdfs/semaine.php[?y=2026&m=12&d=16][&course=<id>]
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');
require_once($CFG->dirroot . '/calendar/lib.php');

use local_urdfs\emploi;

require_login(null, false);

$courseid = optional_param('course', SITEID, PARAM_INT);
$y = optional_param('y', 0, PARAM_INT);
$m = optional_param('m', 0, PARAM_INT);
$d = optional_param('d', 0, PARAM_INT);
$time = ($y && $m && $d && checkdate($m, $d, $y)) ? make_timestamp($y, $m, $d, 12) : time();

if ($courseid != SITEID) {
    $course = get_course($courseid);
    require_login($course, false);
    $context = context_course::instance($courseid);
} else {
    $context = context_system::instance();
}

// Lundi 00:00 et lundi suivant (fuseau de l'utilisateur).
$wd = (int) usergetdate($time)['wday'];
$monday = usergetmidnight($time - (($wd + 6) % 7) * DAYSECS);
$next = usergetmidnight($monday + 7 * DAYSECS + 12 * HOURSECS);
$dateparams = fn(int $ts) => ['y' => userdate($ts, '%Y'), 'm' => (int) userdate($ts, '%m'), 'd' => (int) userdate($ts, '%d')]
    + ($courseid != SITEID ? ['course' => $courseid] : []);

$url = new moodle_url('/theme/urdfs/semaine.php', $dateparams($monday + 12 * HOURSECS));
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('path-calendar');
$heading = theme_urdfs_is_planner() ? get_string('calendar', 'calendar') : theme_urdfs_str('edt_mytitle');
$PAGE->set_title($heading);
$PAGE->set_heading($heading);
$PAGE->navbar->add(get_string('calendar', 'calendar'), new moodle_url('/calendar/view.php', ['view' => 'month']));
$PAGE->navbar->add(theme_urdfs_str('cal_week'));

// --- Événements de la semaine : les mêmes que ceux du calendrier ------------
$calendar = calendar_information::create($time, $courseid, null);
$events = calendar_get_legacy_events($monday, $next - 1, $calendar->users, $calendar->groups, $calendar->courses,
    true, true, $calendar->categories);

// Séances de l'emploi du temps : type, lieu et intervenant(e) depuis le créneau.
$creneaux = [];
if ($events && $DB->get_manager()->table_exists('local_urdfs_creneau')) {
    [$in, $inparams] = $DB->get_in_or_equal(array_keys($events), SQL_PARAMS_NAMED);
    $creneaux = $DB->get_records_sql("SELECT s.caleventid, cr.id, cr.courseid, cr.userid, cr.type, cr.mode, cr.salleid, cr.lien,
                                             u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                                             u.alternatename
                                        FROM {local_urdfs_creneau} cr
                                        JOIN {attendance_sessions} s ON s.id = cr.sessionid
                                        JOIN {user} u ON u.id = cr.userid
                                       WHERE s.caleventid $in", $inparams);
}

$codes = [];
$names = [];
$code = function (int $cid) use (&$codes, &$names, $DB): string {
    if (!$cid || $cid == SITEID) {
        return '';
    }
    if (!isset($codes[$cid])) {
        $c = $DB->get_record('course', ['id' => $cid], 'id, idnumber, shortname, fullname');
        $codes[$cid] = $c ? ($c->idnumber ?: $c->shortname) : '';
        $names[$cid] = $c ? format_string($c->fullname) : '';
    }
    return $codes[$cid];
};

$days = array_fill(0, 7, []);
$dues = array_fill(0, 7, []);
$first = 8;
$last = 18;
foreach ($events as $e) {
    $dt = usergetdate($e->timestart);
    $i = ((int) $dt['wday'] + 6) % 7;
    $e->startmin = (int) $dt['hours'] * 60 + (int) $dt['minutes'];
    $e->code = $code((int) $e->courseid);
    $e->cr = $creneaux[$e->id] ?? null;
    if ((int) $e->timeduration <= 0) {
        $dues[$i][] = $e;
        continue;
    }
    $e->endmin = min(24 * 60, $e->startmin + intdiv((int) $e->timeduration, 60));
    $days[$i][] = $e;
    $first = min($first, intdiv($e->startmin, 60));
    $last = max($last, (int) ceil($e->endmin / 60));
}
$shown = (empty($days[6]) && empty($dues[6])) ? 6 : 7;

// Événements qui se chevauchent dans un jour : côte à côte.
foreach ($days as &$list) {
    usort($list, fn($a, $b) => $a->startmin <=> $b->startmin);
    $lanesend = [];
    $cluster = [];
    $clusterend = -1;
    $flush = function () use (&$cluster, &$lanesend) {
        foreach ($cluster as $ev) {
            $ev->lanes = max(1, count($lanesend));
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
// Séance de l'emploi du temps : son intervenant(e) et les tuteur(rice)s ouvrent « Ma séance » (appel, cahier).
$evurl = fn($e) => ($e->cr && (is_siteadmin() || \local_urdfs\seance::concerne($e->cr, (int) $USER->id)))
    ? (new moodle_url('/theme/urdfs/seance.php', ['id' => $e->cr->id]))->out(false)
    : (new moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $e->timestart]
        + ($courseid != SITEID ? ['course' => $courseid] : [])))->out(false);
$colour = fn($e) => ($e->courseid && $e->courseid != SITEID)
    ? ' urdfs-cc" style="--cid:' . (int) $e->courseid . ';' : ' urdfs-cc is-site" style="';
$title = function ($e): string {
    if ($e->cr) {
        return trim($e->code . ' · ' . $e->cr->type, ' ·');
    }
    return format_string($e->name);
};
$today = usergetmidnight(time());

// --- Barre : vues, navigation, semaine affichée -------------------------------
$weekurl = fn(int $ts) => (new moodle_url('/theme/urdfs/semaine.php', $dateparams($ts)))->out(false);
$saturday = $monday + ($shown - 1) * DAYSECS + 12 * HOURSECS;
$range = userdate($monday + 12 * HOURSECS, '%d %B') . ' – ' . userdate($saturday, '%d %B %Y');

$out = '<div class="urdfs-cal-gcal">' . theme_urdfs_gcal_card() . '</div>';
$out .= '<section class="urdfs-week urdfs-tt"><div class="urdfs-week-bar">'
    . theme_urdfs_cal_views('week', $monday + 12 * HOURSECS, $courseid)
    . '<nav class="urdfs-week-nav" aria-label="' . s(theme_urdfs_str('edt_weeknav')) . '">'
    . '<a class="btn btn-outline-secondary btn-sm" href="' . $weekurl($monday - 7 * DAYSECS + 12 * HOURSECS) . '" title="'
        . s(theme_urdfs_str('edt_prev')) . '"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i>'
        . '<span class="visually-hidden">' . theme_urdfs_str('edt_prev') . '</span></a>'
    . '<a class="btn btn-outline-secondary btn-sm" href="' . $weekurl(time()) . '">' . get_string('today', 'calendar') . '</a>'
    . '<a class="btn btn-outline-secondary btn-sm" href="' . $weekurl($next + 12 * HOURSECS) . '" title="'
        . s(theme_urdfs_str('edt_next')) . '"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>'
        . '<span class="visually-hidden">' . theme_urdfs_str('edt_next') . '</span></a>'
    . '</nav><h2 class="urdfs-week-range">' . s($range) . '</h2></div>';

// --- Grille (écran large) ------------------------------------------------------
$hasdue = (bool) array_filter(array_slice($dues, 0, $shown));
$out .= '<div class="urdfs-tt-grid' . ($hasdue ? ' has-allday' : '') . '" style="--tt-days:' . $shown
    . ';--tt-hours:' . ($last - $first) . '"><div class="urdfs-tt-corner"></div>';
for ($i = 0; $i < $shown; $i++) {
    $ts = $monday + $i * DAYSECS + 12 * HOURSECS;
    $daylink = (new moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $ts]
        + ($courseid != SITEID ? ['course' => $courseid] : [])))->out(false);
    $out .= '<a class="urdfs-tt-dayhead' . (usergetmidnight($ts) === $today ? ' is-today' : '') . '" href="' . $daylink . '"><span>'
        . s(core_text::strtoupper(userdate($ts, '%a'))) . '</span><strong>' . userdate($ts, '%d') . '</strong></a>';
}
if ($hasdue) {
    $out .= '<div class="urdfs-tt-alllabel">' . theme_urdfs_str('cal_dues') . '</div>';
    for ($i = 0; $i < $shown; $i++) {
        $out .= '<div class="urdfs-tt-allday">';
        foreach ($dues[$i] as $e) {
            $out .= '<a class="urdfs-tt-due' . $colour($e) . '" href="' . $evurl($e) . '" title="'
                . s($hm($e->startmin) . ' · ' . format_string($e->name)) . '"><em>' . $hm($e->startmin) . '</em>'
                . s(format_string($e->name)) . '</a>';
        }
        $out .= '</div>';
    }
}
$out .= '<div class="urdfs-tt-hours">';
for ($hh = $first; $hh < $last; $hh++) {
    $out .= '<span>' . sprintf('%02d:00', $hh) . '</span>';
}
$out .= '</div>';
for ($i = 0; $i < $shown; $i++) {
    $istoday = usergetmidnight($monday + $i * DAYSECS + 12 * HOURSECS) === $today;
    $out .= '<div class="urdfs-tt-col' . ($istoday ? ' is-today' : '') . '">';
    foreach ($days[$i] as $e) {
        $top = ($e->startmin - $first * 60) / 60;
        $height = ($e->endmin - $e->startmin) / 60;
        $time = $hm($e->startmin) . ' – ' . $hm($e->endmin);
        $place = $e->cr ? emploi::lieu_texte($e->cr) : (string) ($e->location ?? '');
        $sub = $e->cr ? ($names[(int) $e->courseid] ?? '') : $e->code;
        $out .= '<a class="urdfs-tt-ev' . ($height < 1.25 ? ' is-short' : ($height < 2 ? ' is-mid' : '')) . $colour($e)
            . 'top:calc(var(--tt-h) * ' . $top . ');height:calc(var(--tt-h) * ' . $height . ' - 3px);'
            . 'left:calc(' . (100 / $e->lanes * $e->lane) . '% + 3px);width:calc(' . (100 / $e->lanes) . '% - 6px)"'
            . ' href="' . $evurl($e) . '" title="' . s($time . ' · ' . format_string($e->name)) . '">'
            . '<span class="urdfs-tt-time">' . $time . '</span>'
            . '<strong>' . s($title($e)) . '</strong>'
            . ($sub !== '' ? '<span class="urdfs-tt-name">' . s($sub) . '</span>' : '')
            . ($place !== '' ? '<span class="urdfs-tt-place"><i class="fa-solid fa-' . ($e->cr && $e->cr->mode === 'enligne'
                ? 'video' : 'location-dot') . ' me-1" aria-hidden="true"></i>' . s($place) . '</span>' : '')
            . ($e->cr ? '<span class="urdfs-tt-who"><i class="fa-regular fa-user" aria-hidden="true"></i>'
                . s(fullname($e->cr)) . '</span>' : '')
            . '</a>';
    }
    $out .= '</div>';
}
$out .= '</div>';

// --- Liste par jour (téléphone) -----------------------------------------------
$out .= '<div class="urdfs-tt-agenda">';
for ($i = 0; $i < $shown; $i++) {
    $list = array_merge($dues[$i], $days[$i]);
    if (!$list) {
        continue;
    }
    usort($list, fn($a, $b) => $a->startmin <=> $b->startmin);
    $out .= '<h4>' . s(userdate($monday + $i * DAYSECS + 12 * HOURSECS, get_string('strftimedaydate'))) . '</h4><ul>';
    foreach ($list as $e) {
        $out .= '<li><a class="' . trim($colour($e), ' "') . '" href="' . $evurl($e) . '"><span class="urdfs-tt-time">'
            . $hm($e->startmin) . (isset($e->endmin) ? ' – ' . $hm($e->endmin) : '') . '</span><strong>'
            . s($title($e)) . '</strong>' . ($e->code && !$e->cr ? '<span class="urdfs-tt-place">' . s($e->code) . '</span>' : '')
            . '</a></li>';
    }
    $out .= '</ul>';
}
$out .= '</div>';
if (!array_filter($days) && !array_filter($dues)) {
    $out .= '<p class="urdfs-tt-empty"><i class="fa-regular fa-calendar" aria-hidden="true"></i>'
        . theme_urdfs_str('cal_weekempty') . '</p>';
}
$out .= '</section>';

echo $OUTPUT->header();
echo $out;
echo $OUTPUT->footer();

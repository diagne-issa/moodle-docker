<?php
/**
 * URDFS - ÉTUDIANTS : liste des étudiant(e)s, filtrable par classe.
 *
 * Par défaut, tous les étudiants du périmètre de l'utilisateur ; une liste
 * déroulante « Classe » (promotions, cohortes PROMO-*) et une recherche par
 * nom ou e-mail les filtrent sur place.
 *
 * Périmètre :
 *  - administration et technopédagogue : tous les étudiants de la plateforme ;
 *  - responsable pédagogique : les étudiants inscrits dans les cours de ses
 *    formations (catégories confiées et sous-catégories) ;
 *  - enseignant(e) et tuteur(rice) : les étudiants inscrits dans SES cours. La
 *    liste des classes ne propose que les classes de ces étudiants.
 *
 *   /theme/urdfs/etudiants.php[?classe=<id de cohorte>]
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

require_login(null, false);

$syscontext = context_system::instance(); 
$studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);

// Cours du périmètre : null = toute la plateforme.
if (is_siteadmin() || theme_urdfs_is_technopedagogue() || has_capability('moodle/user:viewdetails', $syscontext)) {
    $courseids = null;
} else if (theme_urdfs_is_responsable()) {
    $courseids = [];
    if ($catids = theme_urdfs_get_responsable_category_ids()) {
        [$catsql, $catparams] = $DB->get_in_or_equal($catids);
        $courseids = array_map('intval', $DB->get_fieldset_select('course', 'id', "category $catsql", $catparams));
    }
} else {
    $courseids = array_map(fn($c) => (int) $c->id, theme_urdfs_get_teacher_courses());
    if (!$courseids) {
        throw new required_capability_exception($syscontext, 'moodle/user:viewdetails', 'nopermissions', '');
    }
}

// Étudiants : rôle étudiant dans un cours du périmètre (et, pour toute la
// plateforme, les membres d'une promotion même pas encore inscrits à un cours).
$params = ['roleid' => $studentrole, 'level' => CONTEXT_COURSE];
$coursefilter = '';
if ($courseids !== null) {
    if (!$courseids) {
        $courseids = [0];
    }
    [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
    $coursefilter = "AND ctx.instanceid $insql";
    $params += $inparams;
}
$sql = "SELECT u.id
          FROM {user} u
          JOIN {role_assignments} ra ON ra.userid = u.id AND ra.roleid = :roleid
          JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level $coursefilter
         WHERE u.deleted = 0";
if ($courseids === null) {
    $sql .= " UNION
        SELECT cm.userid
          FROM {cohort_members} cm
          JOIN {cohort} co ON co.id = cm.cohortid
          JOIN {user} u2 ON u2.id = cm.userid AND u2.deleted = 0
         WHERE " . $DB->sql_like('co.idnumber', ':promo');
    $params['promo'] = 'PROMO-%';
}
$ids = $DB->get_fieldset_sql($sql, $params);

$students = [];
$classes = [];       // id de cohorte => nom.
$byclass = [];       // id de cohorte => nombre d'étudiants.
$noclass = 0;
if ($ids) {
    [$uin, $uparams] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED, 'u');
    $users = $DB->get_records_select('user', "id $uin", $uparams, 'lastname, firstname',
        'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, email, lastaccess, suspended');
    $uparams['promo'] = 'PROMO-%';
    $memberships = $DB->get_records_sql(
        "SELECT cm.id, cm.userid, co.id AS cohortid, co.name
           FROM {cohort_members} cm
           JOIN {cohort} co ON co.id = cm.cohortid
          WHERE cm.userid $uin AND " . $DB->sql_like('co.idnumber', ':promo'), $uparams);
    $userclasses = [];
    foreach ($memberships as $m) {
        $userclasses[$m->userid][(int) $m->cohortid] = format_string($m->name);
    }
    foreach ($users as $u) {
        $mine = $userclasses[$u->id] ?? [];
        foreach ($mine as $cid => $name) {
            $classes[$cid] = $name;
            $byclass[$cid] = ($byclass[$cid] ?? 0) + 1;
        }
        if (!$mine) {
            $noclass++;
        }
        $students[] = ['user' => $u, 'classes' => $mine];
    }
}
core_collator::asort($classes);

$selected = optional_param('classe', '', PARAM_ALPHANUMEXT);

$PAGE->set_url(new moodle_url('/theme/urdfs/etudiants.php'));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(theme_urdfs_str('stu_title') . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading(theme_urdfs_str('stu_title'));
$PAGE->add_body_class('urdfs-cls-page');

echo $OUTPUT->header();

$h = '<div class="urdfs-cls urdfs-stu">';
if (!$students) {
    $h .= '<div class="urdfs-cls-empty"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i><p>'
        . theme_urdfs_str('stu_none') . '</p></div></div>';
    echo $h;
    echo $OUTPUT->footer();
    exit;
}

// Barre de filtre : recherche, classe, compteur.
$options = '<option value="">' . s(theme_urdfs_str('stu_allclasses', count($students))) . '</option>';
foreach ($classes as $cid => $name) {
    $options .= '<option value="' . $cid . '"' . ((string) $cid === $selected ? ' selected' : '') . '>'
        . s($name) . ' (' . $byclass[$cid] . ')</option>';
}
if ($noclass) {
    $options .= '<option value="none"' . ($selected === 'none' ? ' selected' : '') . '>'
        . s(theme_urdfs_str('stu_noclass')) . ' (' . $noclass . ')</option>';
}
$h .= '<div class="urdfs-cls-bar"><div class="urdfs-cls-filters">'
    . '<label class="urdfs-cls-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>'
    . '<span class="visually-hidden">' . theme_urdfs_str('stu_search') . '</span>'
    . '<input type="search" id="urdfs-stu-q" placeholder="' . s(theme_urdfs_str('stu_search_ph')) . '" autocomplete="off"></label>'
    . '<label class="urdfs-cls-select"><span class="visually-hidden">' . theme_urdfs_str('stu_class') . '</span>'
    . '<select id="urdfs-stu-c">' . $options . '</select></label>'
    . '</div><p class="urdfs-cls-count" id="urdfs-stu-count" aria-live="polite" data-tpl="'
    . s(theme_urdfs_str('nstudents_many', '{n}')) . '" data-tpl1="' . s(theme_urdfs_str('nstudents_one', '{n}')) . '"></p></div>';

// Tableau.
$never = theme_urdfs_str('stu_never');
$rows = '';
foreach ($students as $s) {
    $u = $s['user'];
    $name = fullname($u);
    $initials = core_text::strtoupper(core_text::substr($u->firstname, 0, 1) . core_text::substr($u->lastname, 0, 1));
    $classhtml = $s['classes']
        ? implode('', array_map(fn($n) => '<span class="urdfs-cls-tag">' . s($n) . '</span>', $s['classes']))
        : '<span class="urdfs-stu-muted">' . theme_urdfs_str('stu_noclass') . '</span>';
    $keys = $s['classes'] ? implode(' ', array_keys($s['classes'])) : 'none';
    $rows .= '<tr data-c=" ' . $keys . ' " data-q="' . s(core_text::strtolower($name . ' ' . $u->email)) . '">'
        . '<td><a class="urdfs-stu-name" href="' . (new moodle_url('/user/profile.php', ['id' => $u->id]))->out() . '">'
        . '<span class="urdfs-stu-avatar" aria-hidden="true">' . s($initials) . '</span>' . s($name) . '</a>'
        . ($u->suspended ? ' <span class="urdfs-cls-tag is-create">' . theme_urdfs_str('stu_suspended') . '</span>' : '')
        . '</td>'
        . '<td class="urdfs-stu-mail">' . s($u->email) . '</td>'
        . '<td>' . $classhtml . '</td>'
        . '<td class="urdfs-stu-muted">' . ($u->lastaccess ? userdate($u->lastaccess, get_string('strftimedatetimeshort'))
            : $never) . '</td></tr>';
}
$h .= '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table"><thead><tr>'
    . '<th>' . theme_urdfs_str('stu_col_name') . '</th><th>' . theme_urdfs_str('stu_col_email') . '</th>'
    . '<th>' . theme_urdfs_str('stu_class') . '</th><th>' . theme_urdfs_str('stu_col_lastaccess') . '</th>'
    . '</tr></thead><tbody>' . $rows . '</tbody></table></div>'
    . '<p class="urdfs-cls-none" id="urdfs-stu-none" hidden>' . theme_urdfs_str('stu_nomatch') . '</p></div>';
echo $h;

// Filtre sur place : classe (data-c) et texte (nom, e-mail, sans accents).
$PAGE->requires->js_init_code(<<<'JS'
(function () {
    var q = document.getElementById('urdfs-stu-q'), c = document.getElementById('urdfs-stu-c');
    var count = document.getElementById('urdfs-stu-count'), none = document.getElementById('urdfs-stu-none');
    if (!q || !c) { return; }
    var rows = document.querySelectorAll('.urdfs-stu-table tbody tr');
    var norm = function (t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    function apply() {
        var text = norm(q.value.trim()), cls = c.value, shown = 0;
        rows.forEach(function (tr) {
            var ok = (cls === '' || tr.dataset.c.indexOf(' ' + cls + ' ') !== -1)
                && (text === '' || norm(tr.dataset.q).indexOf(text) !== -1);
            tr.hidden = !ok;
            if (ok) { shown++; }
        });
        count.textContent = (shown > 1 ? count.dataset.tpl : count.dataset.tpl1).replace('{n}', shown);
        none.hidden = shown !== 0;
        var url = new URL(window.location.href);
        if (cls) { url.searchParams.set('classe', cls); } else { url.searchParams.delete('classe'); }
        window.history.replaceState(null, '', url);
    }
    q.addEventListener('input', apply);
    c.addEventListener('change', apply);
    apply();
})();
JS
);

echo $OUTPUT->footer();

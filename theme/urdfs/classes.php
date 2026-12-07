<?php
/**
 * URDFS - MES CLASSES : choisir le cours sur lequel ouvrir un outil
 * (étudiants, carnet de notes, devoirs, présences...).
 *
 * Remplace les sous-menus « un lien par cours » de la barre latérale, illisibles
 * dès qu'un enseignant a plus de quelques cours (17 en L1 S1 LDIA). Les cours
 * sont rangés comme dans la maquette (formation › niveau · semestre › UE),
 * avec leur intitulé complet et le nombre d'étudiants, et se filtrent par
 * texte ou par semestre. Les onglets passent d'un outil à l'autre.
 *
 * Les liens viennent de theme_urdfs_outil_links() (lib.php) : la page ne
 * montre que les cours où l'utilisateur enseigne (theme_urdfs_get_teacher_courses).
 * Un seul cours : redirection directe.
 *
 *   /theme/urdfs/classes.php?outil=etudiants
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

require_login(null, false);

$outils = theme_urdfs_outils();
$key = optional_param('outil', 'etudiants', PARAM_ALPHA);
if (!isset($outils[$key])) {
    $key = 'etudiants';
}
$outil = $outils[$key];
if ($key === 'etudiants') {
    redirect(new moodle_url('/theme/urdfs/etudiants.php'));
}

$courses = theme_urdfs_get_teacher_courses();
$links = theme_urdfs_outil_links($courses, $key);
if (count($links) === 1) {
    redirect(new moodle_url(reset($links)['url']));
}

$PAGE->set_url(new moodle_url('/theme/urdfs/classes.php', ['outil' => $key]));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title($outil['label'] . ' · ' . theme_urdfs_str('myclasses') . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($outil['label']);
$PAGE->add_body_class('urdfs-cls-page');

// Cours : intitulé, code, place dans la maquette.
$records = $links ? $DB->get_records_list('course', 'id', array_keys($links), '', 'id, fullname, shortname, idnumber') : [];

// Étudiants inscrits (rôle étudiant dans le cours), en une requête.
$students = [];
if ($records) {
    $studentrole = (int)$DB->get_field('role', 'id', ['shortname' => 'student']);
    [$insql, $params] = $DB->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED);
    $params['roleid'] = $studentrole;
    $params['level'] = CONTEXT_COURSE;
    $students = $DB->get_records_sql_menu(
        "SELECT ctx.instanceid, COUNT(DISTINCT ra.userid)
           FROM {role_assignments} ra
           JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
          WHERE ra.roleid = :roleid AND ctx.instanceid $insql
       GROUP BY ctx.instanceid",
        $params
    );
}

// Place de chaque code d'EC dans la maquette : groupe (formation, niveau,
// semestre) puis UE. Les cours hors maquette vont dans « Autres cours ».
$place = [];
if (class_exists('\local_urdfs\releve')) {
    try {
        foreach (\local_urdfs\releve::maquettes()['programmes'] ?? [] as $p) {
            foreach ($p['levels'] as $lv) {
                foreach ($lv['semestres'] as $sem) {
                    $semlabel = preg_match('/^S(\d+)$/', $sem['name'], $m) ? theme_urdfs_str('semester', $m[1]) : $sem['name'];
                    $group = $p['name'] . ' · ' . $lv['name'] . ' · ' . $semlabel;
                    foreach ($sem['ues'] as $ue) {
                        foreach ($ue['ecs'] as $ec) {
                            foreach (array_merge([$ec['code']], $ec['codes'] ?? []) as $code) {
                                $place[$code] ??= [$group, $ue['code'] . ' · ' . $ue['name']];
                            }
                        }
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $place = [];
    }
}

$autreslabel = theme_urdfs_str('othercourses');
$groups = [];
foreach (array_keys($links) as $id) {
    if (empty($records[$id])) {
        continue;
    }
    $c = $records[$id];
    $code = trim((string)($c->idnumber ?: $c->shortname));
    [$group, $ue] = $place[$code] ?? [$autreslabel, ''];
    $groups[$group][$ue][] = $c;
}
// Ordre de la maquette pour les UE et les cours (par code) ; « Autres cours » en dernier.
foreach ($groups as &$ues) {
    ksort($ues, SORT_NATURAL);
    foreach ($ues as &$list) {
        usort($list, fn($a, $b) => strnatcmp($a->idnumber ?: $a->shortname, $b->idnumber ?: $b->shortname));
    }
    unset($list);
}
unset($ues);
if (isset($groups[$autreslabel])) {
    $autres = $groups[$autreslabel];
    unset($groups[$autreslabel]);
    $groups[$autreslabel] = $autres;
}

/**
 * Pluriel simple : « 1 devoir », « 3 devoirs » (clés <base>_one / <base>_many de lang/).
 */
$plural = fn(int $n, string $base) => theme_urdfs_str($base . ($n > 1 ? '_many' : '_one'), $n);
$unit = ['presences' => 'unit_presences', 'devoirs' => 'unit_devoirs', 'quiz' => 'unit_quiz',
    'questionnaires' => 'unit_questionnaires', 'rendezvous' => 'unit_rendezvous', 'checklists' => 'unit_checklists',
    'attestations' => 'unit_attestations'];

echo $OUTPUT->header();

$h = '<div class="urdfs-cls">';

// Onglets : les autres outils disponibles pour ces cours.
$tabs = '';
foreach ($outils as $k => $o) {
    if (!theme_urdfs_outil_links($courses, $k)) {
        continue;
    }
    $cur = $k === $key;
    // L'onglet Étudiants mène à la liste filtrable par classe (etudiants.php).
    $taburl = $k === 'etudiants' ? new moodle_url('/theme/urdfs/etudiants.php')
        : new moodle_url('/theme/urdfs/classes.php', ['outil' => $k]);
    $tabs .= '<a class="urdfs-cls-tab' . ($cur ? ' is-current' : '') . '" href="'
        . $taburl->out() . '"'
        . ($cur ? ' aria-current="page"' : '') . '><i class="fa-solid fa-' . s($o['icon']) . '" aria-hidden="true"></i>'
        . s($o['label']) . '</a>';
}
if ($tabs !== '') {
    $h .= '<nav class="urdfs-cls-tabs" aria-label="' . s(theme_urdfs_str('tools')) . '">' . $tabs . '</nav>';
}

if (!$groups) {
    $h .= '<div class="urdfs-cls-empty"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i>'
        . '<p>' . theme_urdfs_str('noclasses') . '</p></div></div>';
    echo $h;
    echo $OUTPUT->footer();
    exit;
}

// Barre de filtre.
$total = count($links);
$h .= '<div class="urdfs-cls-bar">'
    . '<p class="urdfs-cls-intro">' . s(theme_urdfs_str('classes_intro', $outil['desc'])) . '</p>'
    . '<div class="urdfs-cls-filters">'
    . '<label class="urdfs-cls-search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>'
    . '<span class="visually-hidden">' . theme_urdfs_str('searchcourse') . '</span>'
    . '<input type="search" id="urdfs-cls-q" placeholder="' . s(theme_urdfs_str('searchcourse_ph')) . '" autocomplete="off"></label>';
if (count($groups) > 1) {
    $h .= '<label class="urdfs-cls-select"><span class="visually-hidden">' . theme_urdfs_str('level_semestre') . '</span>'
        . '<select id="urdfs-cls-g"><option value="">' . theme_urdfs_str('allsemesters') . '</option>';
    $i = 0;
    foreach (array_keys($groups) as $g) {
        $h .= '<option value="' . $i++ . '">' . s($g) . '</option>';
    }
    $h .= '</select></label>';
}
$h .= '</div><p class="urdfs-cls-count" id="urdfs-cls-count" aria-live="polite" data-tpl="'
    . s(theme_urdfs_str('ncourses', '{n}')) . '">' . theme_urdfs_str('ncourses', $total) . '</p></div>';

// Groupes, UE, cartes.
$gi = 0;
foreach ($groups as $group => $ues) {
    $h .= '<section class="urdfs-cls-group" data-g="' . $gi++ . '"><h2 class="urdfs-cls-gtitle">' . s($group) . '</h2>';
    foreach ($ues as $ue => $list) {
        $h .= '<div class="urdfs-cls-ue">' . ($ue !== '' ? '<h3 class="urdfs-cls-uetitle">' . s($ue) . '</h3>' : '')
            . '<div class="urdfs-cls-grid">';
        foreach ($list as $c) {
            $l = $links[$c->id];
            $code = $c->idnumber ?: $c->shortname;
            $name = format_string($c->fullname);
            $n = (int)($students[$c->id] ?? 0);
            $meta = '<span><i class="fa-solid fa-user-group" aria-hidden="true"></i>'
                . $plural($n, 'nstudents') . '</span>';
            if ($l['create']) {
                $meta .= '<span class="urdfs-cls-tag is-create"><i class="fa-solid fa-plus" aria-hidden="true"></i>'
                    . theme_urdfs_str('tocreate') . '</span>';
            } else if ($l['count'] !== null && isset($unit[$key])) {
                $meta .= '<span class="urdfs-cls-tag">' . $plural($l['count'], $unit[$key]) . '</span>';
            }
            $h .= '<a class="urdfs-cls-card" href="' . (new moodle_url($l['url']))->out() . '" data-q="'
                . s(core_text::strtolower($code . ' ' . $name . ' ' . $ue)) . '">'
                . '<span class="urdfs-cls-code">' . s($code) . '</span>'
                . '<span class="urdfs-cls-name">' . s($name) . '</span>'
                . '<span class="urdfs-cls-meta">' . $meta . '</span>'
                . '<i class="fa-solid fa-arrow-right urdfs-cls-go" aria-hidden="true"></i></a>';
        }
        $h .= '</div></div>';
    }
    $h .= '</section>';
}
$h .= '<p class="urdfs-cls-none" id="urdfs-cls-none" hidden>' . theme_urdfs_str('nomatch') . '</p>';
$h .= '</div>';
echo $h;

// Filtre : texte (code, intitulé, UE) et semestre ; masque les UE et groupes vides.
$PAGE->requires->js_init_code(<<<'JS'
(function () {
    var q = document.getElementById('urdfs-cls-q'), g = document.getElementById('urdfs-cls-g');
    var count = document.getElementById('urdfs-cls-count'), none = document.getElementById('urdfs-cls-none');
    if (!q) { return; }
    var norm = function (t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
    function apply() {
        var text = norm(q.value.trim()), grp = g ? g.value : '', shown = 0;
        document.querySelectorAll('.urdfs-cls-group').forEach(function (sec) {
            var inGroup = grp === '' || sec.dataset.g === grp, secShown = 0;
            sec.querySelectorAll('.urdfs-cls-ue').forEach(function (ue) {
                var ueShown = 0;
                ue.querySelectorAll('.urdfs-cls-card').forEach(function (card) {
                    var ok = inGroup && (text === '' || norm(card.dataset.q).indexOf(text) !== -1);
                    card.hidden = !ok;
                    if (ok) { ueShown++; }
                });
                ue.hidden = ueShown === 0;
                secShown += ueShown;
            });
            sec.hidden = secShown === 0;
            shown += secShown;
        });
        count.textContent = count.dataset.tpl.replace('{n}', shown);
        none.hidden = shown !== 0;
    }
    q.addEventListener('input', apply);
    if (g) { g.addEventListener('change', apply); }
})();
JS
);

echo $OUTPUT->footer();

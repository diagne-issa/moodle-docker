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

// Les autres outils sont dans le menu latéral : la page n'affiche que l'outil choisi.

if (!$groups) {
    $h .= '<div class="urdfs-cls-empty"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i>'
        . '<p>' . theme_urdfs_str('noclasses') . '</p></div></div>';
    echo $h;
    echo $OUTPUT->footer();
    exit;
}

// Pas de barre de filtre : la page liste simplement les cours, par semestre.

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
            $img = \core_course\external\course_summary_exporter::get_course_image($c)
                ?: \core_course\external\course_summary_exporter::get_course_pattern($c);
            $h .= '<a class="urdfs-cls-card" href="' . (new moodle_url($l['url']))->out() . '" data-q="'
                . s(core_text::strtolower($code . ' ' . $name . ' ' . $ue)) . '">'
                . '<span class="urdfs-cls-img" style="background-image:url(\'' . s($img) . '\')" aria-hidden="true"></span>'
                . '<span class="urdfs-cls-code">' . s($code) . '</span>'
                . '<span class="urdfs-cls-name">' . s($name) . '</span>'
                . '<span class="urdfs-cls-meta">' . $meta . '</span>'
                . '<i class="fa-solid fa-arrow-right urdfs-cls-go" aria-hidden="true"></i></a>';
        }
        $h .= '</div></div>';
    }
    $h .= '</section>';
}
$h .= '</div>';
echo $h;


echo $OUTPUT->footer();

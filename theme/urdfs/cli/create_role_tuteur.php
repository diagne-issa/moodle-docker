<?php
/**
 * URDFS - definit le role TUTEUR dans le code (reproductible, idempotent).
 * Par defaut : SIMULATION. Ajouter --apply pour executer.
 * Role deja cree a la main : --shortname=votre_nom_court
 * Attributaires : --assigners=manager,technopedagogue (defaut). L'enseignant
 * n'en fait pas partie : setup_roles.php lui retire moodle/role:assign.
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    ['apply' => false, 'shortname' => 'tuteur', 'assigners' => 'manager,technopedagogue', 'help' => false],
    ['a' => 'apply']
);
$apply = !empty($options['apply']);
$shortname = (string)$options['shortname'];

\core\session\manager::set_user(get_admin());
$sys = context_system::instance();

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$allow = [
    'moodle/course:viewparticipants', 'moodle/user:viewdetails',
    'mod/assign:view', 'mod/assign:viewgrades', 'mod/assign:grade',
    'mod/quiz:view', 'mod/quiz:viewreports', 'mod/quiz:grade',
    'mod/forum:viewdiscussion', 'mod/forum:startdiscussion', 'mod/forum:replypost',
    'mod/forum:viewqandawithoutposting',
    'moodle/grade:viewall', 'moodle/grade:viewhidden',
    'gradereport/grader:view', 'gradereport/user:view',
    'gradereport/overview:view', 'gradereport/singleview:view',
    'report/log:view', 'report/loglive:view', 'report/outline:view',
    'report/participation:view', 'report/progress:view', 'report/completion:view',
];

$deny = [
    'moodle/course:update', 'moodle/course:manageactivities',
    'moodle/course:activityvisibility', 'moodle/course:sectionvisibility',
    'moodle/course:movesections', 'moodle/course:setcurrentsection',
    'moodle/course:managefiles', 'moodle/course:enrolconfig',
    'moodle/course:changefullname', 'moodle/course:changeshortname',
    'moodle/course:delete',
    'moodle/grade:edit', 'moodle/grade:manage', 'moodle/grade:managegradingforms',
    'moodle/question:add', 'moodle/question:editall', 'moodle/question:editmine',
    'moodle/backup:backupcourse', 'moodle/restore:restorecourse',
    'moodle/role:assign', 'moodle/role:override',
];

$role = $DB->get_record('role', ['shortname' => $shortname]);
$roleid = null;
if ($role) {
    $roleid = (int)$role->id;
    echo "Role « {$shortname} » : existe (id {$roleid}), mise a jour des droits.\n";
} else {
    echo "Role « {$shortname} » : absent -> creation (base : enseignant non editeur).\n";
    if ($apply) {
        $roleid = (int)create_role(
            'Tuteur', $shortname,
            'Enseignant non éditeur : accompagnement des étudiants, animation pédagogique, '
            . 'correction et notation des devoirs, suivi des apprenants et accès aux rapports. '
            . 'Ne peut ni modifier ni ajouter d’activités.',
            'teacher'
        );
        set_role_contextlevels($roleid, [CONTEXT_COURSE, CONTEXT_MODULE]);
        reset_role_capabilities($roleid);
    }
}

echo "\n-- Droits accordes --\n";
foreach ($allow as $cap) {
    if (!$DB->record_exists('capabilities', ['name' => $cap])) {
        echo "  ? {$cap} (inconnu sur cette version, ignore)\n";
        continue;
    }
    echo "  + {$cap}\n";
    if ($apply && $roleid) {
        assign_capability($cap, CAP_ALLOW, $roleid, $sys->id, true);
    }
}

echo "\n-- Droits retires (aucune modification du cours) --\n";
$addinstance = $DB->get_fieldset_select('capabilities', 'name', $DB->sql_like('name', ':n'), ['n' => '%:addinstance']);
foreach (array_merge($deny, $addinstance) as $cap) {
    echo "  - {$cap}\n";
    if ($apply && $roleid) {
        unassign_capability($cap, $roleid, $sys->id);
    }
}

echo "\n-- Peuvent attribuer le role Tuteur --\n";
$keep = [];
foreach (array_filter(array_map('trim', explode(',', (string)$options['assigners']))) as $sn) {
    $from = $DB->get_field('role', 'id', ['shortname' => $sn]);
    if (!$from) {
        echo "  ? role « {$sn} » introuvable, ignore\n";
        continue;
    }
    $keep[] = (int)$from;
    echo "  + {$sn}\n";
    // Index unique (roleid, allowassign) : ne pas reinserer au second passage.
    if ($apply && $roleid
            && !$DB->record_exists('role_allow_assign', ['roleid' => $from, 'allowassign' => $roleid])) {
        if (function_exists('core_role_set_assign_allowed')) {
            core_role_set_assign_allowed((int)$from, $roleid);
        } else if (function_exists('allow_assign')) {
            allow_assign((int)$from, $roleid);
        }
    }
}

// Retire les attributaires hors liste (ex. editingteacher, ancien defaut).
if ($roleid) {
    $stale = $DB->get_records('role_allow_assign', ['allowassign' => $roleid]);
    foreach ($stale as $row) {
        if (in_array((int)$row->roleid, $keep, true)) {
            continue;
        }
        $sn = $DB->get_field('role', 'shortname', ['id' => $row->roleid]);
        echo "  - {$sn}\n";
        if ($apply) {
            $DB->delete_records('role_allow_assign', ['id' => $row->id]);
        }
    }
}

echo $apply ? "\nTermine. Videz le cache : php admin/cli/purge_caches.php\n"
            : "\nSimulation terminee. Relancez avec --apply.\n";
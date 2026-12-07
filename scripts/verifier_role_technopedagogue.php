<?php
/**
 * URDFS - Etat des droits du role Technopedagogue.
 *
 * Affiche ce que le role autorise, ce qu'il interdit explicitement, et
 * qui le porte. Sert a repondre precisement a « il a perdu des acces »
 * sans avoir a deviner lesquels.
 *
 * Par defaut le script ne fait que LIRE.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/verifier_role_technopedagogue.php | \
 *     docker compose exec -T -u www-data moodle php
 *
 * Pour reappliquer le jeu de droits prevu (equivaut a relancer
 * setup_roles.php, sans toucher aux interdictions volontaires) :
 *   cat scripts/verifier_role_technopedagogue.php | \
 *     docker compose exec -T -e APPLIQUER=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->libdir . '/accesslib.php');

\core\session\manager::set_user(get_admin());

$appliquer  = getenv('APPLIQUER') === '1';
$syscontext = context_system::instance();

$role = $DB->get_record('role', ['shortname' => 'technopedagogue']);
if (!$role) {
    echo "Role « technopedagogue » introuvable. Lancer setup_roles.php.\n";
    exit(1);
}
echo "Role : $role->name (id=$role->id)\n";
echo $appliquer ? "MODE REPARATION\n\n" : "MODE LECTURE SEULE\n\n";

// =====================================================================
// 1. Qui porte le role, et ou
// =====================================================================
echo "== Qui porte le role\n";
$porteurs = $DB->get_records_sql(
    "SELECT ra.id, u.username, u.firstname, u.lastname, ctx.contextlevel, ctx.instanceid
       FROM {role_assignments} ra
       JOIN {user} u ON u.id = ra.userid
       JOIN {context} ctx ON ctx.id = ra.contextid
      WHERE ra.roleid = ?
   ORDER BY u.lastname", [$role->id]);

if (!$porteurs) {
    echo "   ! PERSONNE. C'est la cause la plus frequente d'une perte d'acces :\n";
    echo "     l'attribution a disparu avec la categorie sur laquelle elle portait.\n";
    echo "     Administration > Utilisateurs > Permissions > Attribuer les roles systeme\n";
}
foreach ($porteurs as $p) {
    $ou = ($p->contextlevel == CONTEXT_SYSTEM) ? 'systeme'
        : (($p->contextlevel == CONTEXT_COURSECAT)
            ? 'categorie ' . $p->instanceid . ' ('
              . ($DB->get_field('course_categories', 'name', ['id' => $p->instanceid]) ?: 'SUPPRIMEE')
              . ')'
            : 'cours ' . $p->instanceid);
    echo "   - $p->firstname $p->lastname ($p->username) sur $ou\n";
    if ($p->contextlevel != CONTEXT_SYSTEM) {
        echo "     ! attribue hors du systeme : son perimetre est limite a ce contexte.\n";
    }
}
echo "\n";

// =====================================================================
// 2. Ce qui est explicitement INTERDIT
// =====================================================================
echo "== Interdictions explicites au niveau systeme\n";
$bloquees = $DB->get_records_sql(
    "SELECT id, capability, permission FROM {role_capabilities}
      WHERE roleid = ? AND contextid = ? AND permission <> ?
   ORDER BY capability", [$role->id, $syscontext->id, CAP_ALLOW]);

foreach ($bloquees as $c) {
    $etat = ((int) $c->permission === CAP_PROHIBIT) ? 'INTERDIT' : 'Empeche';
    echo "   - $c->capability : $etat\n";
}
if (!$bloquees) {
    echo "   - aucune.\n";
}
echo "\n   Ces interdictions sont VOULUES : elles empechent l'escalade de\n";
echo "   privileges. Ne les retirer qu'en connaissance de cause.\n\n";

// =====================================================================
// 3. Le jeu de droits attendu, capability par capability
//    Meme liste que setup_roles.php : c'est la reference.
// =====================================================================
$attendues = [
    'Cours et catégories' => [
        'moodle/course:create', 'moodle/course:update', 'moodle/course:delete',
        'moodle/course:visibility', 'moodle/course:manageactivities',
        'moodle/course:viewhiddencourses', 'moodle/category:manage',
        'moodle/category:viewhiddencategories', 'moodle/category:viewcourselist',
    ],
    'Utilisateurs' => [
        'moodle/user:create', 'moodle/user:update', 'moodle/site:uploadusers',
        'moodle/user:viewdetails', 'moodle/user:viewalldetails',
        'moodle/user:viewhiddendetails', 'moodle/course:viewhiddenuserfields',
        'moodle/role:assign',
    ],
    'Inscriptions et cohortes' => [
        'moodle/course:enrolreview', 'moodle/course:enrolconfig',
        'moodle/role:review',
        'enrol/manual:enrol', 'enrol/manual:manage', 'enrol/manual:unenrol',
        'enrol/manual:config', 'enrol/cohort:config',
        'moodle/cohort:view', 'moodle/cohort:manage', 'moodle/cohort:assign',
    ],
    'Notes' => [
        'moodle/grade:viewall', 'moodle/grade:edit', 'moodle/grade:viewhidden',
        'gradereport/grader:view', 'gradereport/overview:view',
        'gradereport/user:view', 'gradereport/summary:view',
    ],
    'Supervision pédagogique' => [
        'moodle/course:view', 'moodle/course:viewparticipants',
        'moodle/course:viewhiddenactivities', 'moodle/course:viewhiddensections',
        'moodle/course:ignoreavailabilityrestrictions',
        'moodle/site:accessallgroups', 'moodle/site:viewreports',
        'report/log:view', 'report/loglive:view', 'report/outline:view',
        'report/participation:view', 'report/progress:view',
        'moodle/analytics:listinsights',
    ],
    'Sauvegarde et restauration' => [
        'moodle/backup:backupcourse', 'moodle/backup:backuptargetimport',
        'moodle/restore:restorecourse', 'moodle/restore:restoretargetimport',
        'moodle/restore:viewautomatedfilearea',
    ],
    'Badges' => [
        'moodle/badges:viewbadges', 'moodle/badges:viewotherbadges',
        'moodle/badges:viewawarded', 'moodle/badges:manageownbadges',
        'moodle/badges:earnbadge', 'moodle/badges:createbadge',
        'moodle/badges:deletebadge', 'moodle/badges:configuredetails',
        'moodle/badges:configurecriteria', 'moodle/badges:configuremessages',
        'moodle/badges:awardbadge', 'moodle/badges:revokebadge',
    ],
];

// Toutes les activites et ressources installees : sans
// « mod/<nom>:addinstance », le module n'apparait pas dans
// « Ajouter une activite ou ressource ».
$mods = [];
foreach ($DB->get_records('modules', null, 'name ASC', 'id, name') as $mod) {
    $mods[] = 'mod/' . $mod->name . ':addinstance';
}
$attendues['Ajout d\'activités et de ressources'] = $mods;

echo "== Droits attendus\n";
$manquantes = [];

foreach ($attendues as $groupe => $caps) {
    echo "\n   $groupe\n";
    foreach ($caps as $cap) {
        if (!get_capability_info($cap)) {
            echo "     ? $cap : capability inconnue de cette version de Moodle.\n";
            continue;
        }
        $rec = $DB->get_record('role_capabilities', [
            'roleid' => $role->id, 'contextid' => $syscontext->id, 'capability' => $cap,
        ]);
        $perm = $rec ? (int) $rec->permission : null;

        if ($perm === CAP_ALLOW) {
            echo "     ok  $cap\n";
        } else if ($perm === CAP_PREVENT || $perm === CAP_PROHIBIT) {
            echo "     KO  $cap : bloquee\n";
            $manquantes[] = $cap;
        } else {
            echo "     -   $cap : heritee, non definie explicitement\n";
            $manquantes[] = $cap;
        }
    }
}

echo "\n";

// =====================================================================
// 4. Reparation
// =====================================================================
if ($manquantes && $appliquer) {
    foreach ($manquantes as $cap) {
        assign_capability($cap, CAP_ALLOW, $role->id, $syscontext->id, true);
        echo "+ $cap : autorisee.\n";
    }
    $syscontext->mark_dirty();
    purge_all_caches();
    echo "\n" . count($manquantes) . " droit(s) retablis. Se deconnecter puis se reconnecter.\n";
} else if ($manquantes) {
    echo count($manquantes) . " droit(s) a retablir. Relancer avec -e APPLIQUER=1\n";
} else {
    echo "Tous les droits attendus sont en place.\n";
    echo "Si un acces est encore refuse, c'est soit une interdiction voulue\n";
    echo "(section 2), soit une attribution de role hors du systeme (section 1).\n";
}

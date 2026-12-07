<?php
/**
 * URDFS - DROITS PAR PROFIL, selon la matrice validée (novembre 2026).
 *
 *   Fonctionnalité            Étudiant Enseignant Tuteur Technopéda Responsable
 *   Créer / modifier un cours     -       oui*      -       oui        oui
 *   (* créer : sur demande validée par un technopédagogue)
 *   Ressources, activités,
 *   devoirs, quiz                 -        oui       -       oui        oui
 *   Corriger, noter               -        oui      oui       -          -
 *   Inscrire un étudiant          -        oui       -       oui        oui
 *   Gérer les cohortes            -        oui       -       oui        oui
 *   Exporter des données          -        oui       -       oui        oui
 *   Créer une réunion Zoom /
 *   Google Meet                   -         -        -       oui         -
 *   (réunions créées par l'administration, avec le compte de visioconférence
 *   de l'université ; l'enseignant ouvre et anime les réunions de ses cours)
 *   (consulter cours, notes et indicateurs : déjà conformes)
 *
 * Comment :
 *  - Enseignant : son rôle de cours peut inscrire (inscription manuelle). Au
 *    niveau de sa formation, le rôle « Enseignant (formation) »
 *    (enseignantformation), attribué sur la catégorie de la formation
 *    (--enseignant=<identifiant> --categorie=<id>), lui permet de gérer les
 *    classes et de DEMANDER un cours (Demandes de cours de Moodle) : il décrit
 *    le cours voulu, un technopédagogue valide, le cours est créé et le
 *    demandeur en devient l'enseignant. Il ne crée pas de cours directement.
 *  - Les classes (cohortes) d'une formation sont rangées dans sa catégorie, pour
 *    que l'enseignant et le responsable de la formation puissent les gérer
 *    (--cohorte=<idnumber> déplace une cohorte de la plateforme vers la catégorie).
 *  - Responsable pédagogique : crée et modifie les cours, inscrit, gère les
 *    classes de ses formations ; ne corrige ni ne note.
 *  - Tuteur : corrige ET attribue des notes ; n'exporte pas.
 *  - Technopédagogue : ne corrige ni ne note (interdiction, qui l'emporte même
 *    s'il est aussi gestionnaire du site).
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent.
 *
 *   docker compose exec -u www-data moodle php \
 *     /var/www/html/public/theme/urdfs/cli/setup_droits_matrice.php \
 *     --enseignant=maman_diagne --categorie=156 --cohorte=L1-DATA-2026 --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(
    ['apply' => false, 'enseignant' => '', 'categorie' => 0, 'cohorte' => ''],
    ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$system = context_system::instance();

// Toutes les capacités « ajouter une activité ou une ressource ».
$addinstance = $DB->get_fieldset_select('capabilities', 'name', $DB->sql_like('name', ':p'), ['p' => 'mod/%:addinstance']);
// Visioconférence : créée par l'administration (gestionnaire, technopédagogue,
// administrateur du site), pas par l'enseignant ni le responsable pédagogique.
$visio = array_values(array_filter(['mod/zoom:addinstance', 'mod/googlemeet:addinstance'], 'get_capability_info'));
$addinstance = array_values(array_diff($addinstance, $visio));
$exports = array_merge(['moodle/grade:export'],
    $DB->get_fieldset_select('capabilities', 'name', $DB->sql_like('name', ':p'), ['p' => 'gradeexport/%:view']));

// Rôle => [capacité => permission].
$matrix = [
    'editingteacher' => [
        'enrol/manual:enrol' => CAP_ALLOW,
        'moodle/course:enrolreview' => CAP_ALLOW,
    ] + array_fill_keys($visio, CAP_PREVENT),
    'responsablepedagogique' => array_merge([
        'moodle/course:create' => CAP_ALLOW,
        'moodle/course:update' => CAP_ALLOW,
        'moodle/course:manageactivities' => CAP_ALLOW,
        'moodle/course:activityvisibility' => CAP_ALLOW,
        'moodle/course:sectionvisibility' => CAP_ALLOW,
        'moodle/course:movesections' => CAP_ALLOW,
        'moodle/course:setcurrentsection' => CAP_ALLOW,
        'moodle/course:enrolreview' => CAP_ALLOW,
        'enrol/manual:enrol' => CAP_ALLOW,
        'moodle/cohort:view' => CAP_ALLOW,
        'moodle/cohort:manage' => CAP_ALLOW,
        'moodle/cohort:assign' => CAP_ALLOW,
        'mod/assign:grade' => CAP_PREVENT,
        'moodle/grade:edit' => CAP_PREVENT,
        // Cahier de texte (activité Base de données) : consultation seule.
        // La saisie reste à l'enseignant et au tuteur du cours.
        'mod/data:view' => CAP_ALLOW,
        'mod/data:viewentry' => CAP_ALLOW,
    ], array_fill_keys($addinstance, CAP_ALLOW), array_fill_keys($visio, CAP_PREVENT),
        array_fill_keys($exports, CAP_ALLOW)),
    'tuteur' => array_merge([
        'mod/assign:grade' => CAP_ALLOW,
        'moodle/grade:edit' => CAP_ALLOW,
    ], array_fill_keys($exports, CAP_PREVENT), ['mod/attendance:export' => CAP_PREVENT]),
    'technopedagogue' => [
        'mod/assign:grade' => CAP_PROHIBIT,
        'moodle/grade:edit' => CAP_PROHIBIT,
    ],
];

foreach ($matrix as $shortname => $caps) {
    $role = $DB->get_record('role', ['shortname' => $shortname], '*', MUST_EXIST);
    $changes = 0;
    foreach ($caps as $cap => $permission) {
        if (!get_capability_info($cap)) {
            continue;
        }
        $current = $DB->get_field('role_capabilities', 'permission',
            ['roleid' => $role->id, 'contextid' => $system->id, 'capability' => $cap]);
        if ((int) $current === $permission) {
            continue;
        }
        $changes++;
        if ($apply) {
            assign_capability($cap, $permission, $role->id, $system->id, true);
        }
    }
    echo "Rôle $shortname : $changes capacité(s) à mettre à jour.\n";
}

// Rôle « Enseignant (formation) », attribué sur la catégorie d'une formation.
$formationrole = $DB->get_record('role', ['shortname' => 'enseignantformation']);
echo "Rôle enseignantformation : " . ($formationrole ? "existe" : "à créer") . ".\n";
if ($apply && !$formationrole) {
    $roleid = create_role('Enseignant(e) (formation)', 'enseignantformation',
        'Enseignant, au niveau de sa formation : demande la création de cours et gère les classes (cohortes) '
        . 'de la formation. '
        . 'Attribué sur la catégorie de la formation, en plus du rôle Enseignant dans ses cours.');
    set_role_contextlevels($roleid, [CONTEXT_COURSECAT]);
    foreach (['moodle/course:request', 'moodle/cohort:view', 'moodle/cohort:manage', 'moodle/cohort:assign',
            'moodle/category:viewcourselist'] as $cap) {
        assign_capability($cap, CAP_ALLOW, $roleid, $system->id, true);
    }
    $formationrole = $DB->get_record('role', ['id' => $roleid], '*', MUST_EXIST);
}

// Rôle « Responsable de classe » : l'étudiant(e) délégué(e) d'une classe. Il
// garde son rôle étudiant et reçoit en plus le droit d'écrire dans le cahier de
// texte (theme_urdfs_can_fill_cahier). Attribué dans un cours, ou sur la
// catégorie d'un niveau pour tous ses cours, par l'enseignant(e), le
// responsable pédagogique, le technopédagogue ou le gestionnaire.
$classrole = $DB->get_record('role', ['shortname' => 'responsableclasse']);
echo "Rôle responsableclasse : " . ($classrole ? "existe" : "à créer") . ".\n";
if ($apply && !$classrole) {
    $roleid = create_role('Responsable de classe', 'responsableclasse',
        'Étudiant(e) délégué(e) de sa classe : en plus de son rôle étudiant, il ou elle remplit le cahier de texte '
        . 'des cours de sa classe. Attribué dans un cours ou sur la catégorie du niveau.', 'student');
    set_role_contextlevels($roleid, [CONTEXT_COURSE, CONTEXT_COURSECAT]);
    $classrole = $DB->get_record('role', ['id' => $roleid], '*', MUST_EXIST);
}
if ($apply && $classrole) {
    foreach (['mod/data:viewentry', 'mod/data:writeentry'] as $cap) {
        assign_capability($cap, CAP_ALLOW, $classrole->id, $system->id, true);
    }
    foreach (['editingteacher', 'responsablepedagogique', 'technopedagogue', 'manager'] as $assigner) {
        $from = $DB->get_field('role', 'id', ['shortname' => $assigner]);
        if ($from && !$DB->record_exists('role_allow_assign', ['roleid' => $from, 'allowassign' => $classrole->id])) {
            core_role_set_assign_allowed($from, $classrole->id);
        }
    }
    echo "Responsable de classe : écriture dans le cahier, attribuable par l'enseignant(e), le responsable, "
        . "le technopédagogue et le gestionnaire.\n";
}

// Création de cours sur demande : l'enseignant demande (moodle/course:request),
// le technopédagogue valide (moodle/site:approvecourse) et reçoit la demande.
if ($formationrole) {
    $cancreate = $DB->record_exists('role_capabilities',
        ['roleid' => $formationrole->id, 'contextid' => $system->id, 'capability' => 'moodle/course:create']);
    echo "Enseignant (formation) : création directe " . ($cancreate ? "à retirer" : "déjà retirée")
        . ", demande de cours autorisée.\n";
    if ($apply) {
        unassign_capability('moodle/course:create', $formationrole->id, $system->id);
        assign_capability('moodle/course:request', CAP_ALLOW, $formationrole->id, $system->id, true);
    }
}
echo "Demandes de cours : activées, choix de la catégorie, notification des technopédagogues.\n";
if ($apply) {
    $techno = $DB->get_record('role', ['shortname' => 'technopedagogue'], '*', MUST_EXIST);
    assign_capability('moodle/site:approvecourse', CAP_ALLOW, $techno->id, $system->id, true);
    set_config('enablecourserequests', 1);
    set_config('lockrequestcategory', 0);
    // Toutes les personnes qui peuvent valider (technopédagogues) sont prévenues.
    set_config('courserequestnotify', '$@ALL@$');
}

if ($options['enseignant'] && $options['categorie']) {
    $user = $DB->get_record('user', ['username' => $options['enseignant'], 'deleted' => 0], '*', MUST_EXIST);
    $catcontext = context_coursecat::instance((int) $options['categorie']);
    echo "Enseignant {$user->username} : rôle Enseignant (formation) sur la catégorie {$options['categorie']}.\n";
    if ($apply) {
        role_assign($formationrole->id, $user->id, $catcontext->id);
    }
}

if ($options['cohorte'] && $options['categorie']) {
    $cohort = $DB->get_record('cohort', ['idnumber' => $options['cohorte']], '*', MUST_EXIST);
    $catcontext = context_coursecat::instance((int) $options['categorie']);
    echo "Cohorte {$cohort->idnumber} : rangée dans la catégorie {$options['categorie']}"
        . ($cohort->contextid == $catcontext->id ? " (déjà fait)" : "") . ".\n";
    if ($apply && $cohort->contextid != $catcontext->id) {
        $DB->set_field('cohort', 'contextid', $catcontext->id, ['id' => $cohort->id]);
    }
}

if ($apply) {
    echo "Droits appliqués.\n";
}

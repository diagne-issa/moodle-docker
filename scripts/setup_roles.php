<?php
/**
 * URDFS - Configuration des roles (moindre privilege).
 *
 * Cree/met a jour le role "Technopedagogue" et durcit le role Enseignant.
 * Idempotent : peut etre relance sans effet de bord.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/setup_roles.php | docker compose exec -T -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->libdir . '/accesslib.php');

$syscontext = context_system::instance();

// -------------------------------------------------------------------
// 1) ROLE TECHNOPEDAGOGUE
// -------------------------------------------------------------------
$shortname = 'technopedagogue';
$role = $DB->get_record('role', ['shortname' => $shortname]);

if (!$role) {
    // Base sur l'archetype "manager" (jeu de capabilities pedagogiques
    // sensees), qu'on restreint ensuite. NB: n'herite PAS de site:config.
    $roleid = create_role(
        'Technopédagogue',
        $shortname,
        'Gestion pédagogique de la plateforme : cours, catégories, enseignants, '
        . 'étudiants, contenus et suivi. Aucun accès aux réglages techniques.',
        'manager'
    );
    echo "Role Technopedagogue cree (id=$roleid)\n";
} else {
    $roleid = $role->id;
    echo "Role Technopedagogue deja present (id=$roleid) - mise a jour\n";
}

// Contextes ou le role peut etre attribue.
set_role_contextlevels($roleid, [CONTEXT_SYSTEM, CONTEXT_COURSECAT, CONTEXT_COURSE]);

// -------------------------------------------------------------------
// 1 bis) RESTAURATION DU SOCLE « GESTIONNAIRE »
//
// Le role a ete cree a partir de l'archetype « manager », mais un
// archetype n'est applique qu'a la CREATION. Tout ce qui n'a pas ete
// reecrit explicitement ensuite a fini par manquer, capability par
// capability : les badges, les rapports de notes, l'ajout d'activites,
// puis « mod/quiz:view » et « mod/assign:view », qui rendaient les
// tests et les devoirs invisibles au technopedagogue alors que les
// etudiants les voyaient.
//
// On repart donc du socle complet de l'archetype, puis on RE-FERME
// les capabilities sensibles juste apres. L'ordre compte : le socle
// d'abord, les interdictions ensuite, les ajouts specifiques en
// dernier. Aucune interdiction volontaire n'est perdue.
//
// Effet de bord voulu : un plugin installe plus tard sera couvert au
// prochain lancement, sans modification de ce fichier.
$socle = 0;
foreach (get_default_capabilities('manager') as $cap => $perm) {
    if ((int) $perm !== CAP_ALLOW || !get_capability_info($cap)) {
        continue;
    }
    assign_capability($cap, CAP_ALLOW, $roleid, $syscontext->id, true);
    $socle++;
}
echo "Socle « gestionnaire » restaure : $socle capabilities.\n";

// --- Capabilities EXPLICITEMENT INTERDITES (technique/sensible) -----
$prevent = [
    'moodle/site:config',            // reglages du site (plugins, serveur, secu...)
    'moodle/site:configview',        // voir les pages de reglages
    'moodle/role:manage',            // definir/modifier les roles
    'moodle/role:override',          // surcharger des permissions
    'moodle/role:safeoverride',
    'moodle/site:maintenanceaccess', // mode maintenance
    'moodle/webservice:managealltokens',
];
foreach ($prevent as $cap) {
    if (get_capability_info($cap)) {
        assign_capability($cap, CAP_PREVENT, $roleid, $syscontext->id, true);
    }
}
echo "Capabilities sensibles interdites (Prevent).\n";

// --- Capabilities EXPLICITEMENT AUTORISEES (pedagogie) --------------
$allow = [
    'moodle/course:create',
    'moodle/course:update',
    'moodle/course:delete',
    'moodle/course:visibility',
    'moodle/course:manageactivities',
    'moodle/course:viewhiddencourses',
    'moodle/category:manage',
    'moodle/category:viewhiddencategories',
    'moodle/user:create',
    'moodle/user:update',
    // Import de listes d'etudiants par fichier CSV (rentree scolaire).
    'moodle/site:uploadusers',
    'moodle/user:viewdetails',
    'moodle/user:viewalldetails',
    // Contrepartie du masquage « hiddenuserfields » : le personnel
    // continue de voir les derniers acces, les etudiants non.
    'moodle/user:viewhiddendetails',
    'moodle/course:viewhiddenuserfields',
    'moodle/role:assign',
    'moodle/category:viewcourselist',

    // --- METHODES D'INSCRIPTION ----------------------------------------
    // Moodle separe VOIR et MODIFIER, et il faut les deux :
    //   - « enrolreview » ouvre la page « Methodes d'inscription » ;
    //   - « enrolconfig » autorise a y ajouter ou regler une methode.
    // Sans « enrol/cohort:config », on ne peut pas y ajouter la
    // synchronisation de cohorte, qui est pourtant le geste central de
    // notre architecture : brancher une classe sur un cours.
    'moodle/course:enrolreview',
    'moodle/course:enrolconfig',
    // Consulter les roles et permissions d'une personne dans un cours,
    // sans pouvoir les modifier : c'est l'ecran « Verifier les
    // permissions », le premier reflexe de diagnostic.
    'moodle/role:review',
    'enrol/manual:enrol',
    'enrol/manual:manage',
    'enrol/manual:unenrol',
    'enrol/manual:config',
    'enrol/cohort:config',
    'enrol/self:config',
    'enrol/guest:config',

    // --- CREATION EN MASSE ---------------------------------------------
    // Import de cours par fichier, pendant de l'import d'utilisateurs.
    'tool/uploadcourse:use',

    // --- COMMUNICATION -------------------------------------------------
    'moodle/course:bulkmessaging',
    'moodle/site:sendmessage',
    'moodle/grade:viewall',
    'moodle/grade:edit',
    // Sans ces quatre-la, moodle/grade:viewall ne suffit pas : chaque
    // rapport de notes porte sa propre capability, et le lien n'apparait
    // meme pas dans le profil de l'etudiant.
    'gradereport/grader:view',
    'gradereport/overview:view',
    'gradereport/user:view',
    'gradereport/summary:view',
    // Reutilisation de cours (sauvegarde / restauration / import).
    'moodle/backup:backupcourse',
    'moodle/backup:backupsection',
    'moodle/backup:backuptargetimport',
    'moodle/backup:downloadfile',
    'moodle/backup:userinfo',
    'moodle/restore:restorecourse',
    'moodle/restore:restoresection',
    'moodle/restore:restoreactivity',
    'moodle/restore:restoretargetimport',
    'moodle/restore:userinfo',
    'moodle/restore:uploadfile',
    'moodle/restore:viewautomatedfilearea',
    // --- SUPERVISION PEDAGOGIQUE (voir sans etre inscrit) --------------
    'moodle/course:view',                 // entrer dans n'importe quel cours
    'moodle/course:viewparticipants',
    'moodle/course:viewhiddenactivities',
    'moodle/course:viewhiddensections',
    'moodle/site:accessallgroups',
    // Sans celle-ci, une activite portant une restriction d'acces
    // ( date, note, appartenance a un groupe ou a une cohorte ) est
    // INVISIBLE pour qui ne remplit pas la condition. Un etudiant de la
    // classe la voit, le technopedagogue qui n'est inscrit nulle part
    // ne la voit pas : effet deroutant et difficile a diagnostiquer.
    'moodle/course:ignoreavailabilityrestrictions',
    'moodle/course:viewsuspendedusers',
    'moodle/site:viewreports',            // rapports pedagogiques
    'moodle/grade:viewhidden',
    'report/log:view',
    'report/log:viewlive',
    'report/loglive:view',
    'report/outline:view',
    'report/participation:view',
    'report/progress:view',
    'moodle/analytics:listinsights',
    // Cohortes (classes / promotions).
    'moodle/cohort:view',
    'moodle/cohort:manage',
    'moodle/cohort:assign',
    // Badges de site : le technopedagogue les cree et les decerne
    // (assiduite annuelle, parcours complet d'une formation).
    'moodle/badges:viewbadges',
    'moodle/badges:viewotherbadges',
    'moodle/badges:viewawarded',
    'moodle/badges:manageownbadges',
    'moodle/badges:earnbadge',
    'moodle/badges:createbadge',
    'moodle/badges:deletebadge',
    'moodle/badges:configuredetails',
    'moodle/badges:configurecriteria',
    'moodle/badges:configuremessages',
    'moodle/badges:awardbadge',
    'moodle/badges:revokebadge',
];
foreach ($allow as $cap) {
    if (get_capability_info($cap)) {
        assign_capability($cap, CAP_ALLOW, $roleid, $syscontext->id, true);
    }
}
echo "Capabilities pedagogiques autorisees (Allow).\n";

// --- AJOUT D'ACTIVITES ET DE RESSOURCES ----------------------------
// Chaque module porte sa propre capability « mod/<nom>:addinstance ».
// Sans elle, le module n'apparait pas dans « Ajouter une activite ou
// ressource », meme avec moodle/course:manageactivities.
//
// On boucle sur les modules REELLEMENT installes plutot que de les
// lister en dur : un plugin ajoute plus tard sera couvert au prochain
// lancement du script, sans modification de code.
$nbmod = 0;
foreach ($DB->get_records('modules', null, 'name ASC', 'id, name') as $mod) {
    $cap = 'mod/' . $mod->name . ':addinstance';
    if (get_capability_info($cap)) {
        assign_capability($cap, CAP_ALLOW, $roleid, $syscontext->id, true);
        $nbmod++;
    }
}
echo "Ajout d'activites autorise pour $nbmod module(s).\n";

// --- EDITION D'UN COURS ET BANQUE DE QUESTIONS ----------------------
// Complements sans lesquels la creation de contenu reste bancale :
// on peut creer un cours mais pas en renommer les sections, ou creer
// un test mais pas y ajouter de questions.
$contenu = [
    'moodle/course:activityvisibility',
    'moodle/course:sectionvisibility',
    'moodle/course:movesections',
    'moodle/course:setcurrentsection',
    'moodle/course:changecategory',
    'moodle/course:changefullname',
    'moodle/course:changeshortname',
    'moodle/course:changeidnumber',
    'moodle/course:changesummary',
    'moodle/course:reset',
    'moodle/course:togglecompletion',
    'moodle/course:viewscales',
    'moodle/course:managescales',
    'moodle/course:managegroups',
    'moodle/course:tag',
    'moodle/filter:manage',
    // Banque de questions : indispensable pour les tests.
    'moodle/question:add',
    'moodle/question:editall',
    'moodle/question:viewall',
    'moodle/question:useall',
    'moodle/question:moveall',
    'moodle/question:tagall',
    'moodle/question:managecategory',
    'moodle/question:config',
];
foreach ($contenu as $cap) {
    if (get_capability_info($cap)) {
        assign_capability($cap, CAP_ALLOW, $roleid, $syscontext->id, true);
    }
}
echo "Edition de cours et banque de questions autorisees.\n";

// Pas d'acces aux ecrans d'administration / scolarite URDFS (diplomes, sujets
// d'examen, demandes, fiches) : le role herite de l'archetype manager.
if (get_capability_info('local/urdfs:administration')) {
    unassign_capability('local/urdfs:administration', $roleid, $syscontext->id);
    echo "Administration URDFS retiree au technopedagogue.\n";
}

// --- Matrice d'attribution : QUE enseignant / non-editeur / tuteur / etudiant
// (empeche le technopedagogue d'attribuer Manager ou Admin => pas d'escalade)
// tuteur : cree par theme/urdfs/cli/create_role_tuteur.php, ignore s'il n'existe pas.
$targets = ['editingteacher', 'teacher', 'tuteur', 'student'];
// On repart d'une matrice propre pour ce role.
$DB->delete_records('role_allow_assign', ['roleid' => $roleid]);
foreach ($targets as $tsn) {
    if ($t = $DB->get_record('role', ['shortname' => $tsn])) {
        core_role_set_assign_allowed($roleid, $t->id);
    }
}
echo "Attributions autorisees limitees a : " . implode(', ', $targets) . "\n";

// -------------------------------------------------------------------
// 2) DURCISSEMENT DU ROLE ENSEIGNANT (editingteacher)
//    Il ne peut deja pas creer de cours ; on l'interdit explicitement.
// -------------------------------------------------------------------
if ($et = $DB->get_record('role', ['shortname' => 'editingteacher'])) {
    $etprevent = [
        // --- Structure du catalogue ---------------------------------
        'moodle/course:create',
        'moodle/category:manage',
        'moodle/course:delete',

        // --- Roles et permissions -----------------------------------
        // Un enseignant ne distribue pas de roles, meme dans son propre
        // cours : il pourrait s'adjoindre un co-enseignant, ou pire,
        // modifier les permissions de son cours a sa convenance.
        'moodle/role:assign',
        'moodle/role:override',
        'moodle/role:safeoverride',

        // --- Composition de la classe -------------------------------
        // Les etudiants viennent de leur cohorte. Un enseignant ne les
        // inscrit pas, ne les suspend pas, ne les desinscrit pas, et ne
        // touche pas aux methodes d'inscription du cours. Toute
        // modification de la classe passe par le technopedagogue, ce qui
        // garantit qu'elle reste alignee sur la scolarite.
        'enrol/manual:enrol',
        'enrol/manual:manage',
        'enrol/manual:unenrol',
        'enrol/manual:config',
        'enrol/cohort:config',
        'enrol/self:config',
        'moodle/course:enrolconfig',
        'moodle/cohort:assign',
        'moodle/cohort:manage',

        // --- Operations irreversibles -------------------------------
        // « Reinitialiser le cours » efface remises, notes et messages
        // de tous les etudiants, en une confirmation.
        'moodle/course:reset',
    ];
    foreach ($etprevent as $cap) {
        if (get_capability_info($cap)) {
            assign_capability($cap, CAP_PREVENT, $et->id, $syscontext->id, true);
        }
    }

    // Le personnel voit les derniers acces, les etudiants non.
    foreach (['moodle/course:viewhiddenuserfields', 'moodle/user:viewhiddendetails'] as $cap) {
        if (get_capability_info($cap)) {
            assign_capability($cap, CAP_ALLOW, $et->id, $syscontext->id, true);
        }
    }

    // Le role Enseignant devient attribuable AU NIVEAU D'UNE CATEGORIE,
    // en plus du cours et de l'activite. Cela permet de confier une UE
    // ou une formation entiere a un enseignant en une seule operation,
    // au lieu de l'inscrire cours par cours.
    //
    // Nuance importante : attribuer le role sur une categorie donne les
    // DROITS dans tous ses cours, mais n'inscrit pas la personne. Elle
    // n'apparaitra donc pas dans la liste des participants de chaque
    // cours. Pour un enseignant titulaire d'un cours precis, preferer
    // l'inscription depuis Participants.
    set_role_contextlevels($et->id, [CONTEXT_COURSECAT, CONTEXT_COURSE, CONTEXT_MODULE]);

    echo "Role Enseignant durci, attribuable aussi au niveau categorie.\n";
}

// -------------------------------------------------------------------
// Finalisation
// -------------------------------------------------------------------
$syscontext->mark_dirty();
purge_all_caches();
echo "\nOK. Configuration des roles appliquee.\n";
echo "Pense a attribuer le role Technopedagogue a un utilisateur :\n";
echo "  Admin > Utilisateurs > Permissions > Attribuer des roles systeme > Technopédagogue\n";

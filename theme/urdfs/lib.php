<?php
/**
 * Theme URDFS - library functions.
 *
 * Contient :
 *  - le pipeline SCSS (delegue aux fonctions officielles de Boost, resistant
 *    aux mises a jour de Moodle) ;
 *  - les arbres de navigation de la sidebar sur-mesure (admin / enseignant /
 *    etudiant), consommes par classes/output/core_renderer.php::urdfs_sidebar().
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Chaîne de langue du thème (lang/fr, lang/en) : raccourci de get_string().
 *
 * @param string $key identifiant de la chaîne
 * @param mixed $a valeur à insérer ({$a}), facultative
 * @return string
 */
function theme_urdfs_str(string $key, $a = null): string {
    return get_string($key, 'theme_urdfs', $a);
}

// =====================================================================
// PIPELINE SCSS
// =====================================================================

/**
 * SCSS principal : on reutilise le preset de Boost.
 *
 * @param theme_config $theme
 * @return string
 */
function theme_urdfs_get_main_scss_content($theme) {
    global $CFG;
    require_once($CFG->dirroot . '/theme/boost/lib.php');
    return theme_boost_get_main_scss_content($theme);
}

/**
 * Pre-SCSS : base Boost + surcharges de variables URDFS.
 *
 * @param theme_config $theme
 * @return string
 */
function theme_urdfs_get_pre_scss($theme) {
    global $CFG;
    require_once($CFG->dirroot . '/theme/boost/lib.php');

    $scss = theme_boost_get_pre_scss($theme);

    $variables = $CFG->dirroot . '/theme/urdfs/scss/_variables.scss';
    if (is_readable($variables)) {
        $scss .= "\n" . file_get_contents($variables);
    }

    return $scss;
}

/**
 * Extra SCSS : base Boost + composants URDFS.
 *
 * @param theme_config $theme
 * @return string
 */
function theme_urdfs_get_extra_scss($theme) {
    global $CFG;
    require_once($CFG->dirroot . '/theme/boost/lib.php');

    $content = theme_boost_get_extra_scss($theme);

    $custom = $CFG->dirroot . '/theme/urdfs/scss/_custom.scss';
    if (is_readable($custom)) {
        $content .= "\n" . file_get_contents($custom);
    }

    if (!empty($theme->settings->rawscss)) {
        $content .= "\n" . $theme->settings->rawscss;
    }

    return $content;
}

/**
 * Hook de post-traitement CSS (reserve).
 *
 * @param string $css
 * @param theme_config $theme
 * @return string
 */
function theme_urdfs_process_css($css, $theme) {
    return $css;
}

// =====================================================================
// NAVIGATION DE LA SIDEBAR (par role)
// =====================================================================

/**
 * L'utilisateur courant est-il un enseignant (et pas un admin) ?
 *
 * @return bool
 */
function theme_urdfs_is_teacher(): bool {
    global $COURSE;
    static $cache = null;

    if (!isloggedin() || isguestuser() || is_siteadmin()) {
        return false;
    }

    // 1) Dans un cours : on regarde le contexte du cours courant.
    if ($COURSE && $COURSE->id != SITEID) {
        $context = context_course::instance($COURSE->id);
        foreach (['moodle/course:update', 'moodle/course:manageactivities', 'mod/assign:grade'] as $cap) {
            if (has_capability($cap, $context)) {
                return true;
            }
        }
    }

    // 2) HORS d'un cours (tableau de bord, calendrier, messages...) :
    //    l'utilisateur est enseignant s'il enseigne dans AU MOINS un cours.
    //    Sans cela, il recevait le menu etudiant en dehors des cours.
    if ($cache === null) {
        $cache = !empty(theme_urdfs_get_teacher_courses());
    }
    return $cache;
}

/**
 * L'utilisateur courant est-il un technopédagogue (admin pédagogique) ?
 *
 * Détection propre : non-admin qui possède moodle/course:create au niveau
 * système (capability caractéristique du rôle Technopédagogue / Manager).
 *
 * @return bool
 */
function theme_urdfs_is_technopedagogue(): bool {
    if (!isloggedin() || isguestuser() || is_siteadmin()) {
        return false;
    }
    return has_capability('moodle/course:create', context_system::instance());
}

/**
 * L'utilisateur courant est-il responsable pédagogique ?
 *
 * On ne peut PAS le détecter par une capability : le rôle n'est jamais
 * attribué au niveau système (c'est précisément ce qui le cloisonne),
 * donc has_capability() au niveau système répond toujours non. On
 * interroge donc directement les attributions de rôle, quel que soit
 * le contexte (catégorie ou cours).
 *
 * @return bool
 */
function theme_urdfs_is_responsable(): bool {
    global $DB, $USER;
    static $cache = null;

    if (!isloggedin() || isguestuser() || is_siteadmin()) {
        return false;
    }
    if ($cache !== null) {
        return $cache;
    }

    try {
        $cache = $DB->record_exists_sql(
            "SELECT 1
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = ? AND r.shortname = ?",
            [$USER->id, 'responsablepedagogique']
        );
    } catch (Throwable $e) {
        $cache = false;
    }
    return $cache;
}


/**
 * L'utilisateur courant est-il TUTEUR (enseignant non éditeur) ?
 * Détecté par son attribution de rôle (nom court « tuteur »), car il a
 * mod/assign:grade et serait sinon pris pour un enseignant. S'il est aussi
 * éditeur dans un cours, l'espace enseignant prime.
 */
function theme_urdfs_is_tuteur(): bool {
    global $DB, $USER;
    static $cache = null;

    if (!isloggedin() || isguestuser() || is_siteadmin()) {
        return false;
    }
    if ($cache !== null) {
        return $cache;
    }
    try {
        $istutor = $DB->record_exists_sql(
            "SELECT 1
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = ? AND r.shortname = ?",
            [$USER->id, 'tuteur']
        );
        if ($istutor) {
            foreach (enrol_get_users_courses($USER->id, true, 'id') as $c) {
                if ($c->id != SITEID
                        && has_capability('moodle/course:manageactivities', context_course::instance($c->id))) {
                    $istutor = false;
                    break;
                }
            }
        }
        $cache = $istutor;
    } catch (Throwable $e) {
        $cache = false;
    }
    return $cache;
}

/**
 * Arbre de navigation TUTEUR : étudiants, devoirs, carnet de notes, rapports.
 */
function theme_urdfs_nav_tree_tuteur(): array {
    $courses = theme_urdfs_get_teacher_courses();
    $o = fn(string $key): array => theme_urdfs_outil_item($courses, $key);

    $tree = [
        ['group' => theme_urdfs_str('nav_pilotage'), 'items' => [
            ['label' => theme_urdfs_str('nav_dashboard'), 'icon' => 'gauge-high', 'url' => '/my/'],
            ['label' => theme_urdfs_str('nav_mycourses'), 'icon' => 'book', 'url' => '/my/courses.php'],
        ]],
    ];

    $accompagnement = array_merge([['label' => theme_urdfs_str('nav_suivi'), 'icon' => 'user-group', 'url' => '/theme/urdfs/suivi.php']],
        $o('etudiants'), $o('devoirs'), $o('notes'), $o('rapports'));
    if ($accompagnement) {
        $tree[] = ['group' => theme_urdfs_str('nav_support'), 'items' => $accompagnement];
    }
    $seances = array_merge($o('cahier'), $o('presences'), $o('rendezvous'));
    if ($seances) {
        $tree[] = ['group' => theme_urdfs_str('nav_sessions'), 'items' => $seances];
    }

    $tree[] = ['group' => theme_urdfs_str('nav_organisation'), 'items' => [
        ['label' => theme_urdfs_str('nav_mytimetable'), 'icon' => 'calendar-week', 'url' => '/calendar/view.php?view=month'],
        ['label' => theme_urdfs_str('nav_messages'), 'icon' => 'comments', 'url' => '/message/index.php'],
        ['label' => theme_urdfs_str('nav_podcasts'), 'icon' => 'podcast', 'url' => '/theme/urdfs/podcasts.php'],
    ]];

    return $tree;
}

/**
 * Catégories (formations) dont l'utilisateur courant est responsable.
 *
 * Un même responsable peut en porter plusieurs : les attributions
 * s'additionnent.
 *
 * @return array liste d'objets {id, name}, indexée numériquement
 */
function theme_urdfs_get_responsable_categories(): array {
    global $DB, $USER;
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }
    if (!isloggedin() || isguestuser()) {
        return $cache = [];
    }

    try {
        $rows = $DB->get_records_sql(
            "SELECT DISTINCT cc.id, cc.name, cc.path
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
               JOIN {context} ctx ON ctx.id = ra.contextid
               JOIN {course_categories} cc ON cc.id = ctx.instanceid
              WHERE ra.userid = ? AND r.shortname = ? AND ctx.contextlevel = ?
           ORDER BY cc.name ASC",
            [$USER->id, 'responsablepedagogique', CONTEXT_COURSECAT]
        );
        $cache = array_values($rows);
    } catch (Throwable $e) {
        $cache = [];
    }
    return $cache;
}

/**
 * Identifiants de TOUTES les catégories du périmètre : celles confiées
 * au responsable, plus leurs sous-catégories (un domaine contient des
 * formations, qui contiennent des niveaux).
 *
 * @return array liste d'identifiants
 */
function theme_urdfs_get_responsable_category_ids(): array {
    global $DB;

    $ids = [];
    foreach (theme_urdfs_get_responsable_categories() as $cat) {
        $ids[$cat->id] = $cat->id;
        try {
            $like = $DB->sql_like('path', ':p');
            $children = $DB->get_records_select('course_categories', $like,
                ['p' => '%/' . $cat->id . '/%'], '', 'id');
            foreach ($children as $child) {
                $ids[$child->id] = $child->id;
            }
        } catch (Throwable $e) {
            continue;
        }
    }
    return array_values($ids);
}

/**
 * Arbre de navigation RESPONSABLE PÉDAGOGIQUE.
 *
 * Il suit des formations, il n'administre rien : pas de création de
 * cours, pas de gestion de comptes. Les rapports globaux sont volontai-
 * rement absents (il n'a pas la capability au niveau système, le lien
 * renverrait « Accès refusé ») ; ils restent accessibles cours par cours.
 *
 * @return array
 */
function theme_urdfs_nav_tree_responsable(): array {
    $cats = theme_urdfs_get_responsable_categories();

    $children = [];
    foreach ($cats as $cat) {
        $children[] = [
            'label' => format_string($cat->name),
            'url'   => '/course/index.php?categoryid=' . $cat->id,
        ];
    }

    $formations = [
        'label' => theme_urdfs_str('nav_myprogrammes'),
        'icon'  => 'folder-tree',
        'url'   => !empty($cats)
            ? '/course/index.php?categoryid=' . $cats[0]->id
            : '/course/index.php',
    ];
    // On n'ajoute un sous-menu que s'il y a plusieurs formations :
    // dérouler une liste d'un seul élément n'apporte rien.
    if (count($children) > 1) {
        $formations['children'] = $children;
    }

    return [
        ['group' => theme_urdfs_str('nav_pilotage'), 'items' => [
            ['label' => theme_urdfs_str('nav_dashboard'), 'icon' => 'gauge-high', 'url' => '/my/'],
        ]],

        ['group' => theme_urdfs_str('nav_academic'), 'items' => [
            $formations,
            ['label' => theme_urdfs_str('nav_allcourses'), 'icon' => 'book', 'url' => '/course/index.php'],
            ...theme_urdfs_cahier_consult_item(theme_urdfs_get_responsable_category_ids()),
            ['label' => theme_urdfs_str('nav_students'), 'icon' => 'users', 'url' => '/theme/urdfs/etudiants.php'],
            ['label' => theme_urdfs_str('nav_planning'), 'icon' => 'calendar-week', 'url' => '/theme/urdfs/emploi.php'],
            ['label' => theme_urdfs_str('nav_reports_equipe'), 'icon' => 'calendar-x', 'url' => '/theme/urdfs/reports.php',
             'note' => ($n = theme_urdfs_safe(fn() => count(\local_urdfs\report::a_traiter()), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_dispos'), 'icon' => 'calendar-clock', 'url' => '/theme/urdfs/disponibilites.php'],
            ['label' => theme_urdfs_str('nav_transcripts'), 'icon' => 'file-lines', 'url' => '/local/urdfs/releve.php'],
            ['label' => theme_urdfs_str('nav_exams'), 'icon' => 'calendar-check', 'url' => '/theme/urdfs/examens.php'],
            ['label' => theme_urdfs_str('nav_jury'), 'icon' => 'gavel', 'url' => '/theme/urdfs/jury.php'],
            ['label' => theme_urdfs_str('nav_stages'), 'icon' => 'briefcase', 'url' => '/theme/urdfs/stages.php'],
            ['label' => theme_urdfs_str('nav_contrats'), 'icon' => 'file-pen', 'url' => '/theme/urdfs/contrat.php?vue=equipe'],
            ['label' => theme_urdfs_str('nav_suivi_equipe'), 'icon' => 'user-group', 'url' => '/theme/urdfs/suivi.php'],
            ['label' => theme_urdfs_str('nav_signalements'), 'icon' => 'flag', 'url' => '/theme/urdfs/signalements.php',
             'note' => ($n = theme_urdfs_safe(fn() => \local_urdfs\signalement::nb_a_traiter(), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_bilan'), 'icon' => 'chart-column', 'url' => '/theme/urdfs/bilan.php'],
            ['label' => theme_urdfs_str('nav_stats'), 'icon' => 'chart-pie', 'url' => '/theme/urdfs/statistiques.php'],
            ['label' => theme_urdfs_str('nav_hoursheets'), 'icon' => 'file-signature', 'url' => '/theme/urdfs/heures.php'],
            ['label' => theme_urdfs_str('nav_documents_admin'), 'icon' => 'folder-open', 'url' => '/theme/urdfs/documents.php'],
            ['label' => theme_urdfs_str('nav_reclamations'), 'icon' => 'flag', 'url' => '/theme/urdfs/reclamations.php'],
            ['label' => theme_urdfs_str('nav_justifs'), 'icon' => 'file-lines', 'url' => '/theme/urdfs/absences.php'],
            ['label' => theme_urdfs_str('nav_evaluations'), 'icon' => 'star', 'url' => '/theme/urdfs/evaluations.php'],
        ]],

        ['group' => theme_urdfs_str('nav_organisation'), 'items' => [
            ['label' => theme_urdfs_str('nav_calendar'), 'icon' => 'calendar-days', 'url' => '/calendar/view.php?view=month'],
            ['label' => theme_urdfs_str('nav_messages'), 'icon' => 'comments', 'url' => '/message/index.php'],
            ['label' => theme_urdfs_str('nav_podcasts'), 'icon' => 'podcast', 'url' => '/theme/urdfs/podcasts.php'],
        ]],
    ];
}

/**
 * Arbre de navigation TECHNOPÉDAGOGUE (gestion pédagogique, sans technique).
 *
 * @return array
 */
function theme_urdfs_nav_tree_technopedagogue(): array {
    return [
        ['group' => theme_urdfs_str('nav_pilotage'), 'items' => [
            ['label' => theme_urdfs_str('nav_dashboard'), 'icon' => 'gauge-high', 'url' => '/my/'],
        ]],

        ['group' => theme_urdfs_str('nav_teaching'), 'items' => [
            ['label' => theme_urdfs_str('nav_courses'), 'icon' => 'book',
             'url' => '/course/management.php?view=courses', 'children' => [
                ['label' => theme_urdfs_str('nav_createcourse'), 'url' => '/course/edit.php'],
                ['label' => theme_urdfs_str('nav_courserequests'), 'url' => '/course/pending.php'],
                ['label' => theme_urdfs_str('nav_publiccourses'), 'url' => '/course/index.php'],
            ]],
            ['label' => theme_urdfs_str('nav_categories'), 'icon' => 'folder-tree',
             'url' => '/course/management.php?view=categories', 'children' => [
                ['label' => theme_urdfs_str('nav_managecategories'), 'url' => '/course/management.php?view=categories'],
                ['label' => theme_urdfs_str('nav_createcategory'), 'url' => '/course/editcategory.php?parent=0'],
            ]],
            // Badges de site : décernés hors d'un cours (assiduité, parcours
            // complet). Les badges de cours se gèrent depuis le cours.
            ['label' => theme_urdfs_str('nav_qualite'), 'icon' => 'list-check', 'url' => '/theme/urdfs/qualite.php'],
            ['label' => theme_urdfs_str('nav_badges'), 'icon' => 'award',
             'url' => '/badges/index.php?type=1', 'children' => [
                ['label' => theme_urdfs_str('nav_sitebadges'), 'url' => '/badges/index.php?type=1'],
                ['label' => theme_urdfs_str('nav_addbadge'), 'url' => '/badges/edit.php?action=new&type=1'],
            ]],
            theme_urdfs_attestations_item(),
        ]],

        ['group' => theme_urdfs_str('nav_users'), 'items' => [
            ['label' => theme_urdfs_str('nav_users'), 'icon' => 'users', 'url' => '/admin/user.php', 'children' => [
                ['label' => theme_urdfs_str('nav_allusers'), 'url' => '/admin/user.php'],
                ['label' => theme_urdfs_str('nav_studentsbyclass'), 'url' => '/theme/urdfs/etudiants.php'],
                ['label' => theme_urdfs_str('nav_adduser'), 'url' => '/user/editadvanced.php?id=-1'],
            ]],
            ['label' => theme_urdfs_str('nav_classescohorts'), 'icon' => 'user-group', 'url' => '/cohort/index.php', 'children' => [
                ['label' => theme_urdfs_str('nav_allcohorts'), 'url' => '/cohort/index.php'],
                ['label' => theme_urdfs_str('nav_createcohort'), 'url' => '/cohort/edit.php?contextid=1'],
                ['label' => theme_urdfs_str('nav_importcsv'), 'url' => '/admin/tool/uploaduser/index.php'],
            ]],
        ]],

        ['group' => theme_urdfs_str('nav_monitoring'), 'items' => [
            // Moodle n'a pas de carnet de notes global : il vit dans chaque
            // cours. Deux chemins existent, et aucun n'est une page unique.
            //
            //  - par etudiant : /grade/report/overview/index.php EXIGE un
            //    userid. Sans lui il affiche les notes de la personne
            //    connectee, donc rien pour un compte de pilotage inscrit
            //    nulle part. On passe donc par la liste des utilisateurs,
            //    puis le profil de l'etudiant, section Rapports.
            //  - par cours : rapport de l'evaluateur, depuis le cours.
            ['label' => theme_urdfs_str('nav_gradesbystudent'), 'icon' => 'chart-line',
             'url' => '/admin/user.php'],
            ['label' => theme_urdfs_str('nav_gradesbycourse'), 'icon' => 'table-list',
             'url' => '/course/management.php?view=courses'],
            ...theme_urdfs_cahier_consult_item(),
            ['label' => theme_urdfs_str('nav_planning'), 'icon' => 'calendar-week', 'url' => '/theme/urdfs/emploi.php'],
            ['label' => theme_urdfs_str('nav_reports_equipe'), 'icon' => 'calendar-x', 'url' => '/theme/urdfs/reports.php',
             'note' => ($n = theme_urdfs_safe(fn() => count(\local_urdfs\report::a_traiter()), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_dispos'), 'icon' => 'calendar-clock', 'url' => '/theme/urdfs/disponibilites.php'],
            ['label' => theme_urdfs_str('nav_transcripts'), 'icon' => 'file-lines', 'url' => '/local/urdfs/releve.php'],
            ['label' => theme_urdfs_str('nav_exams'), 'icon' => 'calendar-check', 'url' => '/theme/urdfs/examens.php'],
            ['label' => theme_urdfs_str('nav_jury'), 'icon' => 'gavel', 'url' => '/theme/urdfs/jury.php'],
            ['label' => theme_urdfs_str('nav_stages'), 'icon' => 'briefcase', 'url' => '/theme/urdfs/stages.php'],
            ['label' => theme_urdfs_str('nav_contrats'), 'icon' => 'file-pen', 'url' => '/theme/urdfs/contrat.php?vue=equipe'],
            ['label' => theme_urdfs_str('nav_suivi_equipe'), 'icon' => 'user-group', 'url' => '/theme/urdfs/suivi.php'],
            ['label' => theme_urdfs_str('nav_signalements'), 'icon' => 'flag', 'url' => '/theme/urdfs/signalements.php',
             'note' => ($n = theme_urdfs_safe(fn() => \local_urdfs\signalement::nb_a_traiter(), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_diplomes'), 'icon' => 'certificate', 'url' => '/theme/urdfs/diplomes.php'],
            ['label' => theme_urdfs_str('nav_bilan'), 'icon' => 'chart-column', 'url' => '/theme/urdfs/bilan.php'],
            ['label' => theme_urdfs_str('nav_stats'), 'icon' => 'chart-pie', 'url' => '/theme/urdfs/statistiques.php'],
            ['label' => theme_urdfs_str('nav_demandes_equipe'), 'icon' => 'file-check', 'url' => '/theme/urdfs/demandes.php',
             'note' => ($n = theme_urdfs_safe(fn() => \local_urdfs\demande::nb_a_traiter(), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_hoursheets'), 'icon' => 'file-signature', 'url' => '/theme/urdfs/heures.php'],
            ['label' => theme_urdfs_str('nav_documents_admin'), 'icon' => 'folder-open', 'url' => '/theme/urdfs/documents.php'],
            ['label' => theme_urdfs_str('nav_reclamations'), 'icon' => 'flag', 'url' => '/theme/urdfs/reclamations.php'],
            ['label' => theme_urdfs_str('nav_evaluations'), 'icon' => 'star', 'url' => '/theme/urdfs/evaluations.php'],
            ['label' => theme_urdfs_str('nav_reports'), 'icon' => 'chart-column',
             'url' => '/report/log/index.php', 'children' => [
                ['label' => theme_urdfs_str('nav_logs'), 'url' => '/report/log/index.php'],
                ['label' => theme_urdfs_str('nav_onlineusers'), 'url' => '/report/loglive/index.php'],
            ]],
        ]],

        ['group' => theme_urdfs_str('nav_organisation'), 'items' => [
            ['label' => theme_urdfs_str('nav_calendar'), 'icon' => 'calendar-days', 'url' => '/calendar/view.php?view=month'],
            ['label' => theme_urdfs_str('nav_messages'), 'icon' => 'comments', 'url' => '/message/index.php'],
            ['label' => theme_urdfs_str('nav_podcasts'), 'icon' => 'podcast', 'url' => '/theme/urdfs/podcasts.php'],
        ]],
    ];
}

/**
 * Arbre de navigation ADMINISTRATEUR.
 *
 * Format : [ ['group' => 'Titre', 'items' => [ item, ... ]], ... ]
 * item : ['label','icon','url','external'?,'children'? => [ ['label','url','external'?], ... ] ]
 * (icon = nom Font Awesome sans le prefixe "fa-")
 *
 * @return array
 */
function theme_urdfs_nav_tree(): array {
    return [
        ['group' => theme_urdfs_str('nav_pilotage'), 'items' => [
            ['label' => theme_urdfs_str('nav_dashboard'), 'icon' => 'gauge-high', 'url' => '/my/'],
        ]],
        ['group' => theme_urdfs_str('nav_management'), 'items' => [
            ['label' => theme_urdfs_str('nav_users'), 'icon' => 'users', 'url' => '/admin/user.php', 'children' => [
                ['label' => theme_urdfs_str('nav_allusers'), 'url' => '/admin/user.php'],
                ['label' => theme_urdfs_str('nav_studentsbyclass'), 'url' => '/theme/urdfs/etudiants.php'],
                ['label' => theme_urdfs_str('nav_adduser'), 'url' => '/user/editadvanced.php?id=-1'],
                ['label' => theme_urdfs_str('nav_cohorts'), 'url' => '/cohort/index.php'],
            ]],
            ['label' => theme_urdfs_str('nav_courses'), 'icon' => 'book', 'url' => '/course/management.php', 'children' => [
                ['label' => theme_urdfs_str('nav_managecoursescats'), 'url' => '/course/management.php'],
                ['label' => theme_urdfs_str('nav_createcourse'), 'url' => '/course/edit.php'],
                ['label' => theme_urdfs_str('nav_courserequests'), 'url' => '/course/pending.php'],
                ['label' => theme_urdfs_str('nav_createcategory'), 'url' => '/course/editcategory.php?parent=0'],
            ]],
            ['label' => theme_urdfs_str('nav_qualite'), 'icon' => 'list-check', 'url' => '/theme/urdfs/qualite.php'],
            theme_urdfs_attestations_item(),
        ]],
        ['group' => theme_urdfs_str('nav_monitoring'), 'items' => [
            ...theme_urdfs_cahier_consult_item(),
            ['label' => theme_urdfs_str('nav_planning'), 'icon' => 'calendar-week', 'url' => '/theme/urdfs/emploi.php'],
            ['label' => theme_urdfs_str('nav_reports_equipe'), 'icon' => 'calendar-x', 'url' => '/theme/urdfs/reports.php',
             'note' => ($n = theme_urdfs_safe(fn() => count(\local_urdfs\report::a_traiter()), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_dispos'), 'icon' => 'calendar-clock', 'url' => '/theme/urdfs/disponibilites.php'],
            ['label' => theme_urdfs_str('nav_transcripts'), 'icon' => 'file-lines', 'url' => '/local/urdfs/releve.php'],
            ['label' => theme_urdfs_str('nav_exams'), 'icon' => 'calendar-check', 'url' => '/theme/urdfs/examens.php'],
            ['label' => theme_urdfs_str('nav_jury'), 'icon' => 'gavel', 'url' => '/theme/urdfs/jury.php'],
            ['label' => theme_urdfs_str('nav_stages'), 'icon' => 'briefcase', 'url' => '/theme/urdfs/stages.php'],
            ['label' => theme_urdfs_str('nav_contrats'), 'icon' => 'file-pen', 'url' => '/theme/urdfs/contrat.php?vue=equipe'],
            ['label' => theme_urdfs_str('nav_suivi_equipe'), 'icon' => 'user-group', 'url' => '/theme/urdfs/suivi.php'],
            ['label' => theme_urdfs_str('nav_signalements'), 'icon' => 'flag', 'url' => '/theme/urdfs/signalements.php',
             'note' => ($n = theme_urdfs_safe(fn() => \local_urdfs\signalement::nb_a_traiter(), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_diplomes'), 'icon' => 'certificate', 'url' => '/theme/urdfs/diplomes.php'],
            ['label' => theme_urdfs_str('nav_bilan'), 'icon' => 'chart-column', 'url' => '/theme/urdfs/bilan.php'],
            ['label' => theme_urdfs_str('nav_stats'), 'icon' => 'chart-pie', 'url' => '/theme/urdfs/statistiques.php'],
            ['label' => theme_urdfs_str('nav_demandes_equipe'), 'icon' => 'file-check', 'url' => '/theme/urdfs/demandes.php',
             'note' => ($n = theme_urdfs_safe(fn() => \local_urdfs\demande::nb_a_traiter(), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_hoursheets'), 'icon' => 'file-signature', 'url' => '/theme/urdfs/heures.php'],
            ['label' => theme_urdfs_str('nav_documents_admin'), 'icon' => 'folder-open', 'url' => '/theme/urdfs/documents.php'],
            ['label' => theme_urdfs_str('nav_reclamations'), 'icon' => 'flag', 'url' => '/theme/urdfs/reclamations.php'],
            ['label' => theme_urdfs_str('nav_justifs'), 'icon' => 'file-lines', 'url' => '/theme/urdfs/absences.php'],
            ['label' => theme_urdfs_str('nav_evaluations'), 'icon' => 'star', 'url' => '/theme/urdfs/evaluations.php'],
            ['label' => theme_urdfs_str('nav_podcasts'), 'icon' => 'podcast', 'url' => '/theme/urdfs/podcasts.php'],
            ['label' => theme_urdfs_str('nav_reports'), 'icon' => 'chart-column',
             'url' => '/report/log/index.php', 'children' => [
                ['label' => theme_urdfs_str('nav_logs'), 'url' => '/report/log/index.php'],
                ['label' => theme_urdfs_str('nav_onlineusers'), 'url' => '/report/loglive/index.php'],
            ]],
            ['label' => theme_urdfs_str('nav_calendar'), 'icon' => 'calendar-days', 'url' => '/calendar/view.php?view=month'],
        ]],
        ['group' => theme_urdfs_str('nav_system'), 'items' => [
            ['label' => theme_urdfs_str('nav_archivage'), 'icon' => 'folder-tree', 'url' => '/theme/urdfs/archivage.php'],
            ['label' => theme_urdfs_str('nav_administration'), 'icon' => 'gear', 'url' => '/admin/search.php', 'children' => [
                ['label' => theme_urdfs_str('nav_sitesettings'), 'url' => '/admin/search.php'],
                ['label' => theme_urdfs_str('nav_plugins'), 'url' => '/admin/plugins.php'],
                ['label' => theme_urdfs_str('nav_appearance'), 'url' => '/admin/category.php?category=appearance'],
                ['label' => theme_urdfs_str('nav_server'), 'url' => '/admin/category.php?category=server'],
                ['label' => theme_urdfs_str('nav_security'), 'url' => '/admin/category.php?category=security'],
            ]],
        ]],
    ];
}

/**
 * Arbre de navigation ENSEIGNANT (et technopédagogue).
 *
 * @return array
 */
function theme_urdfs_nav_tree_teacher(): array {
    global $CFG, $USER;

    // Les cours ou l'utilisateur enseigne. Un outil par cours (étudiants,
    // devoirs...) mène à la page « Mes classes » qui les présente en catalogue
    // filtrable, au lieu d'un sous-menu d'un lien par cours.
    $courses = theme_urdfs_get_teacher_courses();
    $o = fn(string $key): array => theme_urdfs_outil_item($courses, $key);

    // Menu rangé selon le travail de l'enseignant(e) : le quotidien en haut
    // (Ma séance mise en avant quand une séance attend l'appel ou le cahier),
    // puis les séances, l'évaluation, les étudiant(e)s et les ressources.
    $afaire = null;
    try {
        $afaire = \local_urdfs\seance::a_completer((int) $USER->id);
    } catch (Throwable $e) {
        // Pas de mise en avant si la vérification échoue.
    }
    $quotidien = [
        ['label' => theme_urdfs_str('nav_dashboard'), 'icon' => 'gauge-high', 'url' => '/my/'],
        ['label' => theme_urdfs_str('nav_myseance'), 'icon' => 'clipboard-user', 'url' => '/theme/urdfs/seance.php',
            'note' => $afaire ? theme_urdfs_str('nav_myseance_todo') : ''],
        ['label' => theme_urdfs_str('nav_mytimetable'), 'icon' => 'calendar-week', 'url' => '/calendar/view.php?view=month'],
        ['label' => theme_urdfs_str('nav_mycourses'), 'icon' => 'book', 'url' => '/my/courses.php'],
    ];
    // Création de cours sur demande : l'enseignant décrit le cours voulu, un
    // technopédagogue valide (Demandes de cours de Moodle).
    try {
        if (!empty($CFG->enablecourserequests)
                && core_course_category::make_categories_list('moodle/course:request')) {
            $quotidien[] = ['label' => theme_urdfs_str('nav_requestcourse'), 'icon' => 'circle-plus', 'url' => '/course/request.php'];
        }
    } catch (Throwable $e) {
        // Pas de lien si la vérification échoue.
    }
    $quotidien[] = ['label' => theme_urdfs_str('nav_messages'), 'icon' => 'comments', 'url' => '/message/index.php'];
    $tree = [['group' => theme_urdfs_str('nav_myspace'), 'items' => $quotidien]];

    // Sous-menu repliable : les entrées rares ou de consultation sont rangées sous
    // un parent (qui ouvre la première) ; une seule entrée reste en accès direct.
    $sous = function(string $label, string $icon, array $items): array {
        if (count($items) < 2) {
            return $items;
        }
        $children = array_map(fn($i) => ['label' => $i['label'], 'url' => $i['url']], $items);
        return [['label' => $label, 'icon' => $icon, 'url' => $children[0]['url'], 'children' => $children]];
    };

    // Mes séances : « Ma séance » remplit le cahier et l'appel ; ici on les relit.
    $tree[] = ['group' => theme_urdfs_str('nav_myseances'), 'items' => array_merge(
        $sous(theme_urdfs_str('nav_seancehistory'), 'book-open', array_merge($o('cahier'), $o('presences'))),
        [['label' => theme_urdfs_str('nav_hoursheet'), 'icon' => 'file-signature', 'url' => '/theme/urdfs/heures.php'],
         ['label' => theme_urdfs_str('nav_mesreports'), 'icon' => 'calendar-x', 'url' => '/theme/urdfs/reports.php'],
         ['label' => theme_urdfs_str('nav_mydispo'), 'icon' => 'calendar-clock', 'url' => '/theme/urdfs/disponibilites.php']])];

    // Évaluation : ce que l'enseignant(e) donne à faire, et les notes.
    if ($evaluation = array_merge($sous(theme_urdfs_str('nav_assignquiz'), 'file-pen', array_merge($o('devoirs'), $o('quiz'))),
            $o('notes'), [['label' => theme_urdfs_str('nav_exams'), 'icon' => 'calendar-check', 'url' => '/theme/urdfs/examens.php']])) {
        $tree[] = ['group' => theme_urdfs_str('nav_evaluation'), 'items' => $evaluation];
    }

    // Mes étudiant(e)s : la liste, leurs réclamations, les outils d'accompagnement, la reconnaissance.
    if ($etudiants = array_merge($o('etudiants'),
            [['label' => theme_urdfs_str('nav_reclamations'), 'icon' => 'flag', 'url' => '/theme/urdfs/reclamations.php'],
             // Justificatifs d'absence : le nombre en attente est signalé.
             ['label' => theme_urdfs_str('nav_justifs'), 'icon' => 'file-lines', 'url' => '/theme/urdfs/absences.php',
              'note' => ($n = count(theme_urdfs_safe(fn() => \local_urdfs\justificatif::a_traiter(['soumis'], 20), []))) ? (string) $n : ''],
             ['label' => theme_urdfs_str('nav_evalretours'), 'icon' => 'star', 'url' => '/theme/urdfs/evaluations.php'],
             ['label' => theme_urdfs_str('nav_stages'), 'icon' => 'briefcase', 'url' => '/theme/urdfs/stages.php']],
            $sous(theme_urdfs_str('nav_tools'), 'list-check', array_merge($o('rendezvous'), $o('questionnaires'), $o('checklists'))),
            $sous(theme_urdfs_str('nav_recognition'), 'award', array_merge($o('badges'), $o('attestations'))))) {
        $tree[] = ['group' => theme_urdfs_str('nav_mystudents'), 'items' => $etudiants];
    }

    // Ressources : documents administratifs, podcasts.
    $tree[] = ['group' => theme_urdfs_str('nav_resources'), 'items' => [
        ['label' => theme_urdfs_str('nav_documents'), 'icon' => 'folder-open', 'url' => '/theme/urdfs/documents.php'],
        ['label' => theme_urdfs_str('nav_podcasts'), 'icon' => 'podcast', 'url' => '/theme/urdfs/podcasts.php'],
    ]];

    return $tree;
}

/**
 * Cours dans lesquels l'utilisateur courant a un role d'enseignant.
 *
 * @return array liste d'objets cours (indexee numeriquement)
 */
function theme_urdfs_get_teacher_courses(): array {
    global $USER;

    $result = [];
    try {
        foreach (enrol_get_users_courses($USER->id, true, 'id, fullname, shortname') as $c) {
            if ($c->id == SITEID) {
                continue;
            }
            $ctx = context_course::instance($c->id);
            if (has_capability('moodle/course:manageactivities', $ctx)
                    || has_capability('mod/assign:grade', $ctx)) {
                $result[] = $c;
            }
        }
    } catch (Throwable $e) {
        return [];
    }
    return array_values($result);
}

/**
 * Outils « par cours » de l'enseignant et du tuteur, présentés par la page
 * Mes classes (classes.php?outil=<clé>).
 *
 * url : page du cours (%d = id du cours) ; mod : type d'activité. Avec mod, un
 * cours qui a déjà l'activité mène à sa page d'index, un cours qui n'en a pas
 * mène au formulaire de création (pour qui peut en ajouter) ; sinon il est
 * ignoré. « cahier » : cahiers de texte (voir theme_urdfs_cahiers_de_texte).
 *
 * @return array clé => ['label', 'icon', 'url'?, 'mod'?, 'desc']
 */
function theme_urdfs_outils(): array {
    return [
        'etudiants' => ['label' => theme_urdfs_str('nav_students'), 'icon' => 'users', 'url' => '/user/index.php?id=%d',
            'desc' => theme_urdfs_str('outil_etudiants')],
        'notes' => ['label' => theme_urdfs_str('nav_gradebook'), 'icon' => 'chart-line', 'url' => '/grade/report/grader/index.php?id=%d',
            'desc' => theme_urdfs_str('outil_notes')],
        'presences' => ['label' => theme_urdfs_str('nav_attendance'), 'icon' => 'clipboard-user', 'mod' => 'attendance',
            'desc' => theme_urdfs_str('outil_presences')],
        'devoirs' => ['label' => theme_urdfs_str('nav_assignments'), 'icon' => 'file-pen', 'mod' => 'assign', 'desc' => theme_urdfs_str('outil_devoirs')],
        'quiz' => ['label' => theme_urdfs_str('nav_quizzes'), 'icon' => 'clipboard-question', 'mod' => 'quiz', 'desc' => theme_urdfs_str('outil_quiz')],
        'questionnaires' => ['label' => theme_urdfs_str('nav_questionnaires'), 'icon' => 'square-poll-vertical', 'mod' => 'questionnaire',
            'desc' => theme_urdfs_str('outil_questionnaires')],
        'rendezvous' => ['label' => theme_urdfs_str('nav_appointments'), 'icon' => 'calendar-check', 'mod' => 'scheduler',
            'desc' => theme_urdfs_str('outil_rendezvous')],
        'checklists' => ['label' => theme_urdfs_str('nav_checklists'), 'icon' => 'list-check', 'mod' => 'checklist',
            'desc' => theme_urdfs_str('outil_checklists')],
        'cahier' => ['label' => theme_urdfs_str('nav_classlog'), 'icon' => 'book-open', 'desc' => theme_urdfs_str('outil_cahier')],
        'attestations' => ['label' => theme_urdfs_str('nav_certificates'), 'icon' => 'certificate', 'mod' => 'customcert',
            'desc' => theme_urdfs_str('outil_attestations')],
        'badges' => ['label' => theme_urdfs_str('nav_badges'), 'icon' => 'award', 'url' => '/badges/index.php?type=2&id=%d',
            'desc' => theme_urdfs_str('outil_badges')],
        'rapports' => ['label' => theme_urdfs_str('nav_reports'), 'icon' => 'chart-pie', 'url' => '/report/view.php?courseid=%d',
            'desc' => theme_urdfs_str('outil_rapports')],
    ];
}

/**
 * Lien de chaque cours pour un outil, dans l'ordre des cours.
 *
 * @param array $courses objets cours {id, ...}
 * @param string $key clé de theme_urdfs_outils()
 * @return array id du cours => ['url', 'create' => bool, 'count' => ?int]
 */
function theme_urdfs_outil_links(array $courses, string $key): array {
    global $DB;
    static $cache = [];

    $outil = theme_urdfs_outils()[$key] ?? null;
    if (!$outil || empty($courses)) {
        return [];
    }
    $ids = array_map(fn($c) => (int)$c->id, $courses);
    $cachekey = $key . ':' . implode(',', $ids);
    if (isset($cache[$cachekey])) {
        return $cache[$cachekey];
    }

    $links = [];
    if ($key === 'cahier') {
        foreach (theme_urdfs_cahiers_de_texte($courses) as $c) {
            $links[$c['courseid']] ??= ['url' => $c['url'], 'create' => false, 'count' => null];
        }
    } else if (empty($outil['mod'])) {
        foreach ($ids as $id) {
            $links[$id] = ['url' => sprintf($outil['url'], $id), 'create' => false, 'count' => null];
        }
    } else if ($DB->record_exists('modules', ['name' => $outil['mod'], 'visible' => 1])) {
        try {
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $params['modname'] = $outil['mod'];
            $counts = $DB->get_records_sql_menu(
                "SELECT cm.course, COUNT(cm.id)
                   FROM {course_modules} cm
                   JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  WHERE cm.course $insql AND cm.deletioninprogress = 0
               GROUP BY cm.course",
                $params
            );
        } catch (Throwable $e) {
            return $cache[$cachekey] = [];
        }
        foreach ($ids as $id) {
            if (!empty($counts[$id])) {
                $links[$id] = ['url' => '/mod/' . $outil['mod'] . '/index.php?id=' . $id, 'create' => false,
                    'count' => (int)$counts[$id]];
            } else if (has_capability('moodle/course:manageactivities', context_course::instance($id))) {
                $links[$id] = ['url' => '/course/modedit.php?add=' . $outil['mod'] . '&course=' . $id
                    . '&section=0&return=0', 'create' => true, 'count' => 0];
            }
        }
    }
    return $cache[$cachekey] = $links;
}

/**
 * Entrée de menu d'un outil : lien direct s'il ne concerne qu'un cours,
 * sinon la page Mes classes de cet outil (plus de sous-menu d'un lien par
 * cours, illisible au-delà de quelques cours).
 *
 * @param array $courses objets cours
 * @param string $key clé de theme_urdfs_outils()
 * @return array liste de 0 ou 1 entrée
 */
function theme_urdfs_outil_item(array $courses, string $key): array {
    $links = theme_urdfs_outil_links($courses, $key);
    if (!$links) {
        return [];
    }
    $outil = theme_urdfs_outils()[$key];
    if ($key === 'etudiants') {
        // Tous les étudiants de ses cours, filtrables par classe (etudiants.php).
        $url = '/theme/urdfs/etudiants.php';
    } else {
        $url = count($links) === 1 ? reset($links)['url'] : '/theme/urdfs/classes.php?outil=' . $key;
    }
    return [['label' => $outil['label'], 'icon' => $outil['icon'], 'url' => $url]];
}

/**
 * Cahiers de texte des cours donnés : activités Base de données créées depuis
 * le modèle « Cahier de texte URDFS » (reconnues à leur champ Seance).
 *
 * @param array $courses objets cours {id, shortname, fullname}
 * @return array sous-menu : ['label' => cours, 'url' => cahier], dans l'ordre des cours
 */
function theme_urdfs_cahiers_de_texte(array $courses): array {
    global $DB;

    if (empty($courses)) {
        return [];
    }
    $labels = [];
    foreach ($courses as $c) {
        $labels[$c->id] = format_string($c->shortname ?: $c->fullname);
    }
    try {
        [$insql, $params] = $DB->get_in_or_equal(array_keys($labels), SQL_PARAMS_NAMED);
        $cahiers = $DB->get_records_sql(
            "SELECT DISTINCT d.id, d.course
               FROM {data} d
               JOIN {data_fields} f ON f.dataid = d.id AND f.name = 'Seance'
              WHERE d.course $insql
           ORDER BY d.id",
            $params
        );
    } catch (Throwable $e) {
        return [];
    }
    $items = [];
    foreach ($labels as $courseid => $label) {
        foreach ($cahiers as $cahier) {
            if ($cahier->course == $courseid) {
                $items[] = ['label' => $label, 'url' => '/mod/data/view.php?d=' . $cahier->id,
                    'courseid' => (int)$courseid];
            }
        }
    }
    return $items;
}

/**
 * Entrée « Cahier de texte » : un lien par cours qui en a un.
 *
 * @param array $courses objets cours
 * @return array liste de 0 ou 1 entrée
 */
function theme_urdfs_cahier_item(array $courses): array {
    $cahiers = theme_urdfs_cahiers_de_texte($courses);
    if (empty($cahiers)) {
        return [];
    }
    $item = ['label' => theme_urdfs_str('nav_classlog'), 'icon' => 'book-open', 'url' => $cahiers[0]['url']];
    if (count($cahiers) > 1) {
        $item['children'] = $cahiers;
    }
    return [$item];
}

/**
 * Entrées d'administration des attestations (Certificat personnalisé).
 *
 * @return array
 */
function theme_urdfs_attestations_item(): array {
    return ['label' => theme_urdfs_str('nav_certificates'), 'icon' => 'certificate',
        'url' => '/mod/customcert/manage_templates.php', 'children' => [
            ['label' => theme_urdfs_str('nav_certtemplates'), 'url' => '/mod/customcert/manage_templates.php'],
            ['label' => theme_urdfs_str('nav_verifycert'), 'url' => '/mod/customcert/verify_certificate.php'],
        ]];
}

/**
 * Arbre de navigation ÉTUDIANT.
 *
 * @return array
 */
function theme_urdfs_nav_tree_student(): array {
    global $USER;

    try {
        $courses = array_values(array_filter(enrol_get_users_courses($USER->id, true, 'id, fullname, shortname'),
            fn($c) => $c->id != SITEID));
    } catch (Throwable $e) {
        $courses = [];
    }

    return [
        ['group' => theme_urdfs_str('nav_learning'), 'items' => [
            ['label' => theme_urdfs_str('nav_dashboard'), 'icon' => 'gauge-high', 'url' => '/my/'],
            ['label' => theme_urdfs_str('nav_mycourses'), 'icon' => 'book', 'url' => '/my/courses.php'],
            // Contenu des séances et travail à faire, cours par cours.
            ...theme_urdfs_cahier_item($courses),
            ['label' => theme_urdfs_str('nav_mytimetable'), 'icon' => 'calendar-week', 'url' => '/calendar/view.php?view=month'],
            ['label' => theme_urdfs_str('nav_mygrades'), 'icon' => 'chart-line', 'url' => '/grade/report/overview/index.php'],
            ['label' => theme_urdfs_str('nav_myabsences'), 'icon' => 'clipboard-user', 'url' => '/theme/urdfs/absences.php'],
            // Examens : épreuves des 14 prochains jours signalées.
            ['label' => theme_urdfs_str('nav_myexams'), 'icon' => 'calendar-check', 'url' => '/theme/urdfs/examens.php',
             'note' => ($n = theme_urdfs_safe(fn() => count(array_filter(\local_urdfs\examen::mes_epreuves((int) $USER->id),
                fn($e) => $e->timestart > time() && $e->timestart < time() + 14 * DAYSECS)), 0)) ? (string) $n : ''],
            // Évaluation des enseignements : le nombre de cours à évaluer est signalé.
            ['label' => theme_urdfs_str('nav_evaluer'), 'icon' => 'star', 'url' => '/theme/urdfs/evaluations.php',
             'note' => ($n = theme_urdfs_safe(fn() => \local_urdfs\evaluation::nb_a_faire((int) $USER->id), 0)) ? (string) $n : ''],
            ['label' => theme_urdfs_str('nav_transcript'), 'icon' => 'file-lines', 'url' => '/local/urdfs/releve.php'],
            ['label' => theme_urdfs_str('nav_documents'), 'icon' => 'folder-open', 'url' => '/theme/urdfs/documents.php'],
            ['label' => theme_urdfs_str('nav_demandes'), 'icon' => 'file-check', 'url' => '/theme/urdfs/demandes.php'],
            ['label' => theme_urdfs_str('nav_mystage'), 'icon' => 'briefcase', 'url' => '/theme/urdfs/stages.php'],
            ['label' => theme_urdfs_str('nav_contrat'), 'icon' => 'file-pen', 'url' => '/theme/urdfs/contrat.php'],
            ['label' => theme_urdfs_str('nav_mesdiplomes'), 'icon' => 'certificate', 'url' => '/theme/urdfs/diplomes.php'],
            ['label' => theme_urdfs_str('nav_mybadges'), 'icon' => 'award', 'url' => '/badges/mybadges.php'],
        ]],
        ['group' => theme_urdfs_str('nav_communication'), 'items' => [
            ['label' => theme_urdfs_str('nav_messages'), 'icon' => 'comments', 'url' => '/message/index.php'],
            ['label' => theme_urdfs_str('nav_reclamations'), 'icon' => 'flag', 'url' => '/theme/urdfs/reclamations.php'],
            ...(theme_urdfs_safe(fn() => (bool) \local_urdfs\signalement::classes((int) $USER->id), false)
                ? [['label' => theme_urdfs_str('nav_signaler'), 'icon' => 'flag', 'url' => '/theme/urdfs/signalements.php']] : []),
            ...(theme_urdfs_safe(fn() => $GLOBALS['DB']->record_exists('local_urdfs_suivi', ['userid' => $USER->id, 'partage' => 1]), false)
                ? [['label' => theme_urdfs_str('nav_monsuivi'), 'icon' => 'user-group', 'url' => '/theme/urdfs/suivi.php']] : []),
            ['label' => theme_urdfs_str('nav_podcasts'), 'icon' => 'podcast', 'url' => '/theme/urdfs/podcasts.php'],
        ]],
    ];
}

/**
 * Le module Base de données $dataid est-il un cahier de texte URDFS ?
 * (reconnu à son champ « Seance », comme dans theme_urdfs_cahiers_de_texte).
 *
 * @param int $dataid
 * @return bool
 */
function theme_urdfs_is_cahier(int $dataid): bool {
    global $DB;
    try {
        return $DB->record_exists('data_fields', ['dataid' => $dataid, 'name' => 'Seance']);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * L'utilisateur courant peut-il saisir des séances dans le cahier de texte
 * du cours ? L'enseignant, le tuteur et le responsable de classe (étudiant(e)
 * délégué(e), rôle responsableclasse, dans le cours ou sur sa catégorie)
 * remplissent le cahier ; les autres étudiants le consultent.
 * L'administration, le responsable pédagogique et le technopédagogue le
 * consultent (lecture seule), même si Moodle leur en donnerait le droit.
 *
 * @param int $courseid
 * @return bool
 */
function theme_urdfs_can_fill_cahier(int $courseid): bool {
    global $USER;
    if (!isloggedin() || isguestuser()) {
        return false;
    }
    $roles = get_user_roles(context_course::instance($courseid), $USER->id, true);
    foreach ($roles as $role) {
        if (in_array($role->shortname, ['editingteacher', 'teacher', 'tuteur', 'responsableclasse'], true)) {
            return true;
        }
    }
    return false;
}

/**
 * Entrée « Cahier de texte » en consultation (administration, technopédagogue,
 * responsable pédagogique) : un lien par cours qui a un cahier.
 *
 * @param array|null $catids catégories à couvrir (null = toute la plateforme)
 * @return array 0 ou 1 entrée de menu
 */
function theme_urdfs_cahier_consult_item(?array $catids = null): array {
    global $DB;
    if ($catids !== null && !$catids) {
        return [];
    }
    try {
        $where = 'id <> :site';
        $params = ['site' => SITEID];
        if ($catids !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_values($catids), SQL_PARAMS_NAMED);
            $where .= " AND category $insql";
            $params += $inparams;
        }
        $courses = array_values($DB->get_records_select('course', $where, $params, 'fullname', 'id, fullname, shortname'));
    } catch (Throwable $e) {
        return [];
    }
    return theme_urdfs_cahier_item($courses);
}


/**
 * Carte « Ajouter à Google Agenda » : lien iCal personnel de Moodle (événements
 * des cours de l'utilisateur·rice, un an avant et après), ouvert dans Google
 * Agenda, avec les étapes et un bouton de copie. Vide si l'export est désactivé.
 */
function theme_urdfs_gcal_card(): string {
    global $CFG, $USER, $PAGE;
    if (empty($CFG->enablecalendarexport) || !isloggedin() || isguestuser()) {
        return '';
    }
    require_once($CFG->dirroot . '/calendar/lib.php');
    $ical = (new moodle_url('/calendar/export_execute.php', ['userid' => $USER->id,
        'authtoken' => calendar_get_export_token($USER), 'preset_what' => 'courses',
        'preset_time' => 'recentupcoming']))->out(false);
    $webcal = preg_replace('#^https?://#', 'webcal://', $ical);
    $google = 'https://calendar.google.com/calendar/r?cid=' . rawurlencode($webcal);
    $steps = '';
    foreach ([1, 2, 3] as $i) {
        $steps .= '<li>' . theme_urdfs_str('edt_gcal_step' . $i) . '</li>';
    }
    $PAGE->requires->js_amd_inline("document.addEventListener('click', function(e) {
        var b = e.target.closest('[data-urdfs-copy]');
        if (!b || !navigator.clipboard) { return; }
        navigator.clipboard.writeText(b.dataset.urdfsCopy).then(function() {
            b.querySelector('span').textContent = b.dataset.done;
        });
    });");
    return '<details class="urdfs-edt-gcal"><summary>'
        . '<span class="urdfs-edt-gcal-ico" aria-hidden="true"><i class="fa-brands fa-google"></i></span>'
        . '<span class="urdfs-edt-gcal-txt"><strong>' . theme_urdfs_str('edt_gcal_title') . '</strong>'
        . '<small>' . theme_urdfs_str('edt_gcal_sub') . '</small></span>'
        . '<i class="fa-solid fa-chevron-down urdfs-edt-gcal-chev" aria-hidden="true"></i></summary>'
        . '<div class="urdfs-edt-gcal-body"><ol>' . $steps . '</ol>'
        . '<div class="urdfs-edt-gcal-actions">'
        . '<a class="btn btn-primary" href="' . s($google) . '" target="_blank" rel="noopener">'
        . '<i class="fa-solid fa-calendar-plus me-2" aria-hidden="true"></i>' . theme_urdfs_str('edt_gcal_open') . '</a>'
        . '<button type="button" class="btn btn-outline-secondary" data-urdfs-copy="' . s($ical) . '"'
        . ' data-done="' . s(theme_urdfs_str('edt_gcal_copied')) . '">'
        . '<i class="fa-regular fa-copy me-2" aria-hidden="true"></i><span>' . theme_urdfs_str('edt_gcal_copy') . '</span></button>'
        . '</div><p class="urdfs-edt-gcal-note"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>'
        . theme_urdfs_str('edt_gcal_note') . '</p></div></details>';
}

/**
 * Peut planifier l'emploi du temps (créer des créneaux) : administration,
 * technopédagogue, responsable pédagogique d'au moins une formation.
 *
 * @return bool
 */
function theme_urdfs_is_planner(): bool {
    return is_siteadmin() || theme_urdfs_is_technopedagogue()
        || (theme_urdfs_is_responsable() && !empty(theme_urdfs_get_responsable_category_ids()));
}

/**
 * Calendrier : boutons Mois | Semaine | Jour | Liste (page Semaine). Sur les
 * pages du calendrier de Moodle, le même rendu vient du gabarit
 * core_calendar/view_selector du thème.
 *
 * @param string $current month, week, day ou upcoming
 * @param int $ts jour affiché
 * @param int $courseid cours filtré (SITEID : tous)
 * @return string HTML
 */
function theme_urdfs_cal_views(string $current, int $ts, int $courseid = SITEID): string {
    $course = $courseid != SITEID ? ['course' => $courseid] : [];
    $views = [
        'month' => [theme_urdfs_str('cal_month'), new moodle_url('/calendar/view.php', ['view' => 'month', 'time' => $ts] + $course)],
        'week' => [theme_urdfs_str('cal_week'), new moodle_url('/theme/urdfs/semaine.php', ['y' => userdate($ts, '%Y'),
            'm' => (int) userdate($ts, '%m'), 'd' => (int) userdate($ts, '%d')] + $course)],
        'day' => [get_string('day', 'calendar'), new moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $ts] + $course)],
        'upcoming' => [theme_urdfs_str('cal_list'), new moodle_url('/calendar/view.php', ['view' => 'upcoming'] + $course)],
    ];
    $html = '<div class="urdfs-calviews"><ul>';
    foreach ($views as $key => [$label, $url]) {
        $html .= '<li><a href="' . $url->out() . '"' . ($key === $current ? ' class="active" aria-current="page"' : '') . '>'
            . s($label) . '</a></li>';
    }
    return $html . '</ul></div>';
}

/**
 * Exécute $fn et renvoie $defaut en cas d'erreur (le menu ne doit jamais casser une page).
 *
 * @param callable $fn
 * @param mixed $defaut
 * @return mixed
 */
function theme_urdfs_safe(callable $fn, $defaut) {
    try {
        return $fn();
    } catch (Throwable $e) {
        return $defaut;
    }
}

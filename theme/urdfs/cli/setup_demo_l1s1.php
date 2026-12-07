<?php
// This file is part of the URDFS theme for Moodle.

/**
 * URDFS - Contenu de démonstration des cours de L1 S1 de la Licence Data & IA,
 * pour tester tous les outils installés sur la plateforme.
 *
 * Tous les cours (17 EC) reçoivent un socle :
 *   présentation et plan du cours, forum, annonce de bienvenue, support de la
 *   séance 1, ressource externe, quiz d'auto-évaluation (QCM, vrai/faux, réponse
 *   courte), TD à rendre, feuille de présences (4 séances).
 * Trois cours vitrines reçoivent en plus tous les autres outils :
 *   - Programmation Python I : exercices CodeRunner (Python), quiz varié (texte à
 *     trous, sélection de mots, appariement, numérique, réponse corrigée par l'IA),
 *     leçon, livre, glossaire, wiki, atelier, mur collaboratif, liste de contrôle,
 *     PDF à annoter, fichier et dossier, classe virtuelle BigBlueButton, réunion
 *     Zoom, rendez-vous, sondage, feedback, questionnaire, attestation, blocs
 *     Level Up XP et barre de progression ;
 *   - Programmation C et gestion mémoire I : exercices CodeRunner (C), glossaire,
 *     classe virtuelle ;
 *   - Système de Gestion de Base de Données : banque de requêtes (base de données),
 *     wiki, mur collaboratif, quiz d'appariement.
 *
 * Enseignant de démonstration : « Enseignant Démo » (support.cfs@urdfs.edu.sn,
 * compte Zoom de l'université), inscrit dans les 17 cours. Aucun mot de passe
 * n'est communiqué : un administrateur le teste par « Se connecter en tant que ».
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent : chaque
 * activité porte un identifiant DEMO-<code>-<clé> et n'est créée qu'une fois.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_demo_l1s1.php [--sans-zoom] [--apply]
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->libdir . '/pdflib.php');

[$options] = cli_get_params(['apply' => false, 'sans-zoom' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Contenu de démonstration L1 S1 LDIA. --apply pour exécuter, --sans-zoom pour ne pas créer de réunion Zoom.\n";
    exit(0);
}
$apply = !empty($options['apply']);
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$contenu = require(__DIR__ . '/../presets/demo/l1s1_ldia.php');
$gen = new testing_data_generator();
\core\session\manager::set_user(get_admin());
// Certains modules initialisent l'affichage en se créant (filtres, éditeur) ;
// le générateur le refuse s'il ne l'était pas avant. On l'initialise d'emblée.
$PAGE->set_context(context_system::instance());
$PAGE->get_renderer('core');

// ---------------------------------------------------------------------------
// Cours de L1 S1 LDIA, d'après la maquette.
// ---------------------------------------------------------------------------
$ecs = [];
foreach (\local_urdfs\releve::maquettes()['programmes'] as $p) {
    if (\local_urdfs\releve_pdf::sigle($p['rename'] ?? $p['name']) !== 'LDIA') {
        continue;
    }
    foreach ($p['levels'] as $lv) {
        if ($lv['name'] !== 'L1') {
            continue;
        }
        foreach ($lv['semestres'][0]['ues'] as $ue) {
            foreach ($ue['ecs'] as $ec) {
                $ecs[$ec['code']] = $ec + ['ue' => $ue];
            }
        }
    }
}
if (!$ecs) {
    cli_error('Aucun cours de L1 S1 LDIA trouvé dans la maquette.');
}

// ---------------------------------------------------------------------------
// Enseignant de démonstration.
// ---------------------------------------------------------------------------
$teacheremail = 'support.cfs@urdfs.edu.sn';
$teacher = $DB->get_record('user', ['email' => $teacheremail, 'deleted' => 0]);
echo "\n# Enseignant de démonstration ($teacheremail)\n";
if (!$teacher) {
    echo "  + compte « Enseignant Démo » (aucun mot de passe communiqué)\n";
    if ($apply) {
        $id = user_create_user((object) ['username' => 'enseignant.demo', 'firstname' => 'Enseignant', 'lastname' => 'Démo',
            'email' => $teacheremail, 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
            'password' => random_string(32) . 'A1!', 'lang' => 'fr', 'city' => 'Dakar', 'country' => 'SN'], true, false);
        $teacher = core_user::get_user($id);
    }
} else {
    echo "  = existe (id {$teacher->id})\n";
}
$editingteacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);

// ---------------------------------------------------------------------------
// Outils.
// ---------------------------------------------------------------------------
$stats = ['activites' => 0, 'questions' => 0];

/**
 * Activité identifiée par son idnumber de module, ou null.
 */
function urdfs_demo_cm(int $courseid, string $idnumber): ?stdClass {
    global $DB;
    return $DB->get_record('course_modules', ['course' => $courseid, 'idnumber' => $idnumber]) ?: null;
}

/**
 * Crée une activité si elle n'existe pas ; renvoie l'instance (avec ->cmid).
 */
function urdfs_demo_add(stdClass $course, string $modname, int $section, string $key, array $record): ?object {
    global $DB, $gen, $apply, $stats;
    $idnumber = 'DEMO-' . $course->idnumber . '-' . $key;
    if ($cm = urdfs_demo_cm($course->id, $idnumber)) {
        $instance = $DB->get_record($modname, ['id' => $cm->instance]);
        $instance->cmid = $cm->id;
        return $instance;
    }
    echo "    + $modname « {$record['name']} »\n";
    $stats['activites']++;
    if (!$apply) {
        return null;
    }
    $record += ['course' => $course->id, 'section' => $section, 'idnumber' => $idnumber, 'visible' => 1,
        'introformat' => FORMAT_HTML];
    if ($modname === 'page') {
        // Le générateur refuse les pages hors tests : création par l'API du cours.
        $info = (object) ($record + ['modulename' => 'page', 'display' => 5, 'printintro' => 0, 'printlastmodified' => 1,
            'contentformat' => FORMAT_HTML, 'intro' => '', 'cmidnumber' => $idnumber,
            'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0]]);
        $info->content = $record['content'];
        $info = create_module($info);
        $instance = $DB->get_record('page', ['id' => $info->instance]);
        $instance->cmid = $info->coursemodule;
        return $instance;
    }
    $instance = $gen->create_module($modname, $record, ['idnumber' => $idnumber]);
    $instance->cmid = $instance->cmid ?? $DB->get_field('course_modules', 'id',
        ['course' => $course->id, 'instance' => $instance->id,
         'module' => $DB->get_field('modules', 'id', ['name' => $modname])]);
    // Certains générateurs ignorent l'identifiant : on le pose, pour rester idempotent.
    if ($DB->get_field('course_modules', 'idnumber', ['id' => $instance->cmid]) !== $idnumber) {
        set_coursemodule_idnumber($instance->cmid, $idnumber);
    }
    return $instance;
}

/**
 * Banque de questions par défaut du cours (catégorie de questions).
 */
function urdfs_demo_qcat(stdClass $course): array {
    $cm = \core_question\local\bank\question_bank_helper::get_default_open_instance_system_type($course, true);
    $context = context_module::instance($cm->id);
    return [question_get_default_category($context->id, true), $context];
}

/**
 * Importe des questions (Moodle XML) dans la banque du cours ; renvoie leurs id.
 */
function urdfs_demo_import(stdClass $course, string $questionsxml): array {
    [$category, $context] = urdfs_demo_qcat($course);
    $file = make_request_directory() . '/questions.xml';
    file_put_contents($file, '<?xml version="1.0" encoding="UTF-8"?><quiz>' . $questionsxml . '</quiz>');
    $format = new qformat_xml();
    $format->setCategory($category);
    $format->setContexts([$context]);
    $format->setCourse($course);
    $format->setFilename($file);
    $format->setRealfilename('questions.xml');
    $format->setMatchgrades('error');
    $format->setCatfromfile(false);
    $format->setContextfromfile(false);
    $format->setStoponerror(true);
    ob_start();
    $ok = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
    $out = ob_get_clean();
    if (!$ok) {
        throw new moodle_exception('generalexceptionmessage', 'error', '', 'Import des questions : ' . strip_tags($out));
    }
    return $format->questionids;
}

/**
 * Ajoute des questions à un quiz vide (idempotent) et recalcule le total.
 */
function urdfs_demo_fill_quiz(stdClass $course, ?stdClass $quiz, string $questionsxml): void {
    global $DB, $apply, $stats;
    $n = substr_count($questionsxml, '<question ');
    if ($quiz && $DB->record_exists('quiz_slots', ['quizid' => $quiz->id])) {
        return;
    }
    if (!$apply || !$quiz) {
        echo "      $n question(s)\n";
        $stats['questions'] += $n;
        return;
    }
    $ids = urdfs_demo_import($course, $questionsxml);
    foreach ($ids as $qid) {
        quiz_add_quiz_question($qid, $quiz);
    }
    \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    echo "      " . count($ids) . " question(s) importée(s)\n";
    $stats['questions'] += count($ids);
}

// --- Questions au format Moodle XML -----------------------------------------
$x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$cdata = fn(string $s) => '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
$head = fn(string $type, string $name, string $text, float $grade = 1) =>
    '<question type="' . $type . '"><name><text>' . $x($name) . '</text></name>'
    . '<questiontext format="html"><text>' . $cdata('<p>' . $text . '</p>') . '</text></questiontext>'
    . '<generalfeedback format="html"><text></text></generalfeedback>'
    . '<defaultgrade>' . $grade . '</defaultgrade><penalty>0.3333333</penalty><hidden>0</hidden>';
$fb = '<correctfeedback format="html"><text>Bonne réponse.</text></correctfeedback>'
    . '<partiallycorrectfeedback format="html"><text>Réponse partiellement correcte.</text></partiallycorrectfeedback>'
    . '<incorrectfeedback format="html"><text>Réponse incorrecte.</text></incorrectfeedback>';
$ans = fn(string $text, int $fraction, string $feedback = '') => '<answer fraction="' . $fraction . '" format="html"><text>'
    . $cdata($text) . '</text><feedback format="html"><text>' . $cdata($feedback) . '</text></feedback></answer>';

$q_mc = function (string $name, string $text, array $choices) use ($head, $ans, $fb, $x) {
    $xml = $head('multichoice', $name, $x($text)) . '<single>true</single><shuffleanswers>true</shuffleanswers>'
        . '<answernumbering>abc</answernumbering>' . $fb . '<shownumcorrect/>';
    foreach ($choices as $i => $c) {
        $xml .= $ans($x($c), $i === 0 ? 100 : 0, $i === 0 ? 'Exact.' : '');
    }
    return $xml . '</question>';
};
$q_tf = fn(string $name, string $text, bool $true) => $head('truefalse', $name, $x($text))
    . $ans('true', $true ? 100 : 0, $true ? 'Exact.' : 'Non, c’est faux.')
    . $ans('false', $true ? 0 : 100, $true ? 'Non, c’est vrai.' : 'Exact.') . '</question>';
$q_sa = fn(string $name, string $text, string $answer) => $head('shortanswer', $name, $x($text))
    . '<usecase>0</usecase>' . $ans($x($answer), 100, 'Exact.') . '</question>';
$q_num = fn(string $name, string $text, float $answer) => $head('numerical', $name, $x($text))
    . '<answer fraction="100" format="moodle_auto_format"><text>' . $answer . '</text><feedback format="html"><text>Exact.</text></feedback><tolerance>0</tolerance></answer>'
    . '<unitgradingtype>0</unitgradingtype><unitpenalty>0.1</unitpenalty><showunits>3</showunits><unitsleft>0</unitsleft></question>';
$q_match = function (string $name, string $text, array $pairs) use ($head, $fb, $x, $cdata) {
    $xml = $head('match', $name, $x($text)) . '<shuffleanswers>true</shuffleanswers>' . $fb;
    foreach ($pairs as $q => $a) {
        $xml .= '<subquestion format="html"><text>' . $cdata('<p>' . $x($q) . '</p>') . '</text><answer><text>' . $x($a)
            . '</text></answer></subquestion>';
    }
    return $xml . '</question>';
};
$q_gap = function (string $name, string $text, array $distractors) use ($head, $fb, $ans, $x) {
    preg_match_all('/\[([^\]]+)\]/', $text, $m);
    $xml = $head('gapfill', $name, $text) . '<answerdisplay>dragdrop</answerdisplay><delimitchars>[]</delimitchars>'
        . '<casesensitive>0</casesensitive><noduplicates>0</noduplicates><disableregex>1</disableregex>'
        . '<fixedgapsize>0</fixedgapsize><optionsaftertext>0</optionsaftertext>';
    foreach ($m[1] as $a) {
        $xml .= $ans($x($a), 100);
    }
    foreach ($distractors as $d) {
        $xml .= $ans($x($d), 0);
    }
    return $xml . $fb . '</question>';
};
$q_words = function (string $name, string $intro, string $text) use ($head, $fb, $ans, $x) {
    preg_match_all('/\{([^}]+)\}/', $text, $m);
    $xml = $head('wordselect', $name, $text) . '<introduction>' . $x('<p>' . $intro . '</p>') . '</introduction>'
        . '<delimitchars>{}</delimitchars><wordpenalty>1</wordpenalty>';
    foreach ($m[1] as $a) {
        $xml .= $ans($x($a), 100);
    }
    return $xml . $fb . '</question>';
};
$q_ai = fn(string $name, string $text, string $prompt, string $scheme) => $head('aitext', $name, $x($text), 5)
    . '<responseformat>editor</responseformat><responserequired>1</responserequired><responsefieldlines>8</responsefieldlines>'
    . '<minwordlimit></minwordlimit><maxwordlimit>150</maxwordlimit><aiprompt>' . $x($prompt) . '</aiprompt>'
    . '<markscheme>' . $x($scheme) . '</markscheme><maxbytes>0</maxbytes><filetypeslist></filetypeslist>'
    . '<graderinfo format="html"><text></text></graderinfo><responsetemplate format="html"><text></text></responsetemplate></question>';
$q_code = function (string $name, string $text, string $type, string $answer, array $tests) use ($head, $x, $cdata) {
    $xml = $head('coderunner', $name, $x($text)) . '<coderunnertype>' . $type . '</coderunnertype><prototypetype>0</prototypetype>'
        . '<allornothing>1</allornothing><penaltyregime>0, 10, 20, ...</penaltyregime><precheck>0</precheck>'
        . '<showsource>0</showsource><answerboxlines>12</answerboxlines><answerboxcolumns>90</answerboxcolumns>'
        . '<answerpreload></answerpreload><useace></useace><resultcolumns></resultcolumns><template></template>'
        . '<iscombinatortemplate></iscombinatortemplate><allowmultiplestdins></allowmultiplestdins>'
        . '<answer>' . $cdata($answer) . '</answer><validateonsave>1</validateonsave><testsplitterre></testsplitterre>'
        . '<language></language><acelang></acelang><sandbox></sandbox><grader></grader><cputimelimitsecs></cputimelimitsecs>'
        . '<memlimitmb></memlimitmb><sandboxparams></sandboxparams><templateparams></templateparams><uiplugin></uiplugin><testcases>';
    foreach ($tests as $i => [$code, $expected]) {
        $xml .= '<testcase testtype="0" useasexample="' . ($i === 0 ? 1 : 0) . '" hiderestiffail="0" mark="1.0000000">'
            . '<testcode><text>' . $cdata($code) . '</text></testcode><stdin><text></text></stdin>'
            . '<expected><text>' . $cdata($expected) . '</text></expected><extra><text></text></extra>'
            . '<display><text>SHOW</text></display></testcase>';
    }
    return $xml . '</testcases></question>';
};

/**
 * Petit PDF de démonstration (fiche mémo), déposé dans l'espace brouillon de
 * l'utilisateur courant ; renvoie l'identifiant de brouillon.
 */
function urdfs_demo_pdf_draft(string $title, array $lines, string $filename): int {
    global $USER;
    $pdf = new pdf();
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->AddPage();
    $pdf->SetFont('freesans', 'B', 18);
    $pdf->SetTextColor(20, 56, 118);
    $pdf->Cell(0, 12, $title, 0, 1);
    $pdf->SetFont('freesans', '', 11);
    $pdf->SetTextColor(15, 23, 42);
    foreach ($lines as $l) {
        $pdf->MultiCell(0, 7, $l, 0, 'L');
        $pdf->Ln(1);
    }
    $draft = file_get_unused_draft_itemid();
    get_file_storage()->create_file_from_string(['component' => 'user', 'filearea' => 'draft',
        'contextid' => context_user::instance($USER->id)->id, 'itemid' => $draft, 'filepath' => '/', 'filename' => $filename],
        $pdf->Output($filename, 'S'));
    return $draft;
}

// ---------------------------------------------------------------------------
// Les 17 cours.
// ---------------------------------------------------------------------------
foreach ($ecs as $code => $ec) {
    $course = $DB->get_record('course', ['idnumber' => $code]);
    $c = $contenu[$code] ?? null;
    if (!$course || !$c) {
        echo "\n!! $code : cours ou contenu introuvable\n";
        continue;
    }
    echo "\n# $code {$course->fullname}\n";
    $vitrine = in_array($code, ['DIA01123', 'DIA01122', 'DIA01111'], true);

    // Réglages du cours, enseignant, sections.
    if ($apply) {
        if (!$course->enablecompletion || !$course->startdate) {
            update_course((object) ['id' => $course->id, 'enablecompletion' => 1,
                'startdate' => $course->startdate ?: make_timestamp(2026, 9, 1)]);
            $course = get_course($course->id);
        }
        $ctx = context_course::instance($course->id);
        if ($teacher && !user_has_role_assignment($teacher->id, $editingteacher, $ctx->id)) {
            $manual = enrol_get_plugin('manual');
            $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'])
                ?: $DB->get_record('enrol', ['id' => $manual->add_default_instance($course)]);
            $manual->enrol_user($instance, $teacher->id, $editingteacher);
            echo "    + enseignant inscrit\n";
        }
    }
    $sections = [1 => 'Séance 1 – ' . $c['seance'], 2 => 'Travaux dirigés et évaluation'];
    if ($vitrine) {
        $sections += [3 => 'Pratique et projets', 4 => 'Classes virtuelles et suivi'];
    }
    if ($apply) {
        course_create_sections_if_missing($course, array_keys([0 => 0] + $sections));
        foreach ($sections as $num => $name) {
            $s = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $num]);
            if ($s->name !== $name) {
                course_update_section($course, $s, ['name' => $name]);
            }
        }
    }

    // --- Socle ---
    $vht = array_filter(['CM' => $ec['cm'] ?? null, 'TD' => $ec['td'] ?? null, 'TPE' => $ec['tpe'] ?? null]);
    $plan = '<h3>' . s($course->fullname) . '</h3><p><strong>UE :</strong> ' . s($ec['ue']['code'] . ' – ' . $ec['ue']['name'])
        . ' · <strong>Crédits de l’UE :</strong> ' . s((string) $ec['ue']['credits'])
        . ($vht ? ' · <strong>Volume horaire :</strong> ' . implode(', ', array_map(fn($k, $v) => "$k $v h", array_keys($vht), $vht))
            . (isset($ec['vht']) ? ' (total ' . $ec['vht'] . ' h)' : '') : '') . '</p>'
        . '<h4>Objectifs</h4><ul>' . implode('', array_map(fn($o) => '<li>' . s($o) . '</li>', $c['objectifs'])) . '</ul>'
        . '<h4>Évaluation</h4><p>Contrôle continu (quiz et TD) : 40 % · Examen final : 60 %. La note finale du cours compte dans la moyenne de l’UE.</p>'
        . '<h4>Organisation</h4><p>Supports et activités sont publiés séance par séance. Les questions se posent dans le forum du cours ; l’enseignant y répond sous 48 h.</p>';
    urdfs_demo_add($course, 'label', 0, 'bienvenue', ['name' => 'Bienvenue', 'intro' => '<p><strong>Bienvenue dans le cours « '
        . s($course->fullname) . ' ».</strong> Commencez par le plan du cours, puis suivez la séance 1.</p>']);
    urdfs_demo_add($course, 'page', 0, 'plan', ['name' => 'Plan du cours', 'content' => $plan, 'completion' => 2, 'completionview' => 1]);
    urdfs_demo_add($course, 'forum', 0, 'forum', ['name' => 'Forum du cours', 'type' => 'general',
        'intro' => '<p>Posez vos questions sur le cours et entraidez-vous.</p>']);
    if ($apply && $teacher) {
        $news = forum_get_course_forum($course->id, 'news');
        if ($news && !$DB->record_exists('forum_discussions', ['forum' => $news->id, 'name' => 'Bienvenue dans le cours'])) {
            $gen->get_plugin_generator('mod_forum')->create_discussion(['course' => $course->id, 'forum' => $news->id,
                'userid' => $teacher->id, 'name' => 'Bienvenue dans le cours', 'message' => '<p>Bonjour à toutes et à tous, '
                . 'le cours « ' . s($course->fullname) . ' » commence. Le plan et la séance 1 sont en ligne. Bon semestre !</p>']);
            echo "    + annonce de bienvenue\n";
        }
    }
    urdfs_demo_add($course, 'page', 1, 'support1', ['name' => 'Support de la séance 1',
        'content' => '<h3>' . s($c['seance']) . '</h3><p>' . s($c['support']) . '</p><h4>À retenir</h4><ul>'
            . implode('', array_map(fn($o) => '<li>' . s($o) . '</li>', $c['objectifs'])) . '</ul>',
        'completion' => 2, 'completionview' => 1]);
    urdfs_demo_add($course, 'url', 1, 'url1', ['name' => $c['url'][0], 'externalurl' => $c['url'][1],
        'intro' => '<p>Ressource complémentaire recommandée.</p>', 'display' => 6, 'completion' => 2, 'completionview' => 1]);
    $quiz = urdfs_demo_add($course, 'quiz', 1, 'quiz1', ['name' => 'Quiz d’auto-évaluation – séance 1',
        'intro' => '<p>Trois questions pour vérifier vos acquis. Tentatives illimitées.</p>', 'grade' => 20,
        'attempts' => 0, 'preferredbehaviour' => 'immediatefeedback', 'completion' => 2, 'completionusegrade' => 1]);
    urdfs_demo_fill_quiz($course, $quiz, $q_mc('QCM – ' . $code, $c['qcm'][0], $c['qcm'][1])
        . $q_tf('Vrai ou faux – ' . $code, $c['vf'][0], $c['vf'][1]) . $q_sa('Réponse courte – ' . $code, $c['rc'][0], $c['rc'][1]));
    urdfs_demo_add($course, 'assign', 2, 'td1', ['name' => 'TD 1 à rendre', 'intro' => '<p>' . s($c['td']) . '</p>',
        'grade' => 20, 'duedate' => time() + 14 * DAYSECS, 'assignsubmission_onlinetext_enabled' => 1,
        'assignsubmission_file_enabled' => 1, 'assignsubmission_file_maxfiles' => 3, 'completion' => 2, 'completionsubmit' => 1]);
    $att = urdfs_demo_add($course, 'attendance', 2, 'presences', ['name' => 'Présences', 'grade' => 0,
        'intro' => '<p>Appel à chaque séance.</p>']);
    if ($apply && $att && !$DB->record_exists('attendance_sessions', ['attendanceid' => $att->id])) {
        $start = make_timestamp(2026, 11, 24, 8, 30);
        for ($i = 0; $i < 4; $i++) {
            $DB->insert_record('attendance_sessions', ['attendanceid' => $att->id, 'groupid' => 0,
                'sessdate' => $start + $i * WEEKSECS, 'duration' => 2 * HOURSECS, 'lasttaken' => 0, 'lasttakenby' => 0,
                'timemodified' => time(), 'description' => 'Séance ' . ($i + 1), 'descriptionformat' => FORMAT_HTML,
                'studentscanmark' => 0, 'statusset' => 0, 'calendarevent' => 0]);
        }
        echo "      4 séances de présence\n";
    }

    if (!$vitrine) {
        continue;
    }

    // --- Vitrines ---
    if ($code === 'DIA01123') {
        $cr = urdfs_demo_add($course, 'quiz', 3, 'coderunner', ['name' => 'Exercices de programmation (CodeRunner)',
            'intro' => '<p>Écrivez vos fonctions : elles sont exécutées et testées automatiquement.</p>', 'grade' => 20,
            'attempts' => 0, 'preferredbehaviour' => 'adaptive']);
        urdfs_demo_fill_quiz($course, $cr,
            $q_code('Python – carré', 'Écrivez une fonction carre(n) qui renvoie le carré de n.', 'python3',
                "def carre(n):\n    return n * n", [['print(carre(3))', '9'], ['print(carre(-4))', '16'], ['print(carre(0))', '0']])
            . $q_code('Python – moyenne', 'Écrivez une fonction moyenne(notes) qui renvoie la moyenne d’une liste de notes, arrondie à 2 décimales.',
                'python3', "def moyenne(notes):\n    return round(sum(notes) / len(notes), 2)",
                [['print(moyenne([10, 12, 14]))', '12.0'], ['print(moyenne([15.5, 8]))', '11.75']])
            . $q_code('Python – inverser', 'Écrivez une fonction inverse(texte) qui renvoie le texte à l’envers.', 'python3',
                "def inverse(texte):\n    return texte[::-1]", [['print(inverse("data"))', 'atad'], ['print(inverse(""))', '']]));
        $qv = urdfs_demo_add($course, 'quiz', 3, 'quizvarie', ['name' => 'Quiz varié (tous les types de questions)',
            'intro' => '<p>Texte à trous, sélection de mots, appariement, calcul et réponse rédigée corrigée par l’IA.</p>',
            'grade' => 20, 'attempts' => 0, 'preferredbehaviour' => 'deferredfeedback']);
        urdfs_demo_fill_quiz($course, $qv,
            $q_gap('Texte à trous – mots-clés', 'En Python, on définit une fonction avec [def], on répète avec [for] et on teste avec [if].',
                ['while', 'class', 'return'])
            . $q_words('Sélection – types', 'Cliquez sur les types de données Python.',
                'Python propose les types {int}, {str}, {list} et {dict}, mais pas de type tableau natif.')
            . $q_match('Appariement – structures', 'Associez chaque valeur à son type.',
                ['[1, 2, 3]' => 'list', '{"a": 1}' => 'dict', '"bonjour"' => 'str', '(1, 2)' => 'tuple'])
            . $q_num('Calcul – len', 'Que renvoie len([4, 8, 15, 16]) ?', 4)
            . $q_ai('Réponse rédigée (corrigée par l’IA)', 'Expliquez en quelques phrases la différence entre une liste et un tuple en Python.',
                'Évalue la réponse d’un étudiant de L1 en français. Donne un retour bienveillant et précis.',
                'Sur 5 points : 2 points si la réponse dit que la liste est modifiable et le tuple non, 1 point pour la syntaxe ([] et ()), 2 points pour un exemple d’usage pertinent.'));
        $lesson = urdfs_demo_add($course, 'lesson', 3, 'lecon', ['name' => 'Parcours guidé : les boucles']);
        if ($apply && $lesson && !$DB->record_exists('lesson_pages', ['lessonid' => $lesson->id])) {
            $lg = $gen->get_plugin_generator('mod_lesson');
            $lg->create_content($lesson, ['title' => 'La boucle for', 'contents_editor' => ['text' => '<p>for i in range(3): répète un bloc pour i = 0, 1, 2.</p>', 'format' => FORMAT_HTML, 'itemid' => 0]]);
            $lg->create_content($lesson, ['title' => 'La boucle while', 'contents_editor' => ['text' => '<p>while condition: répète tant que la condition est vraie. Attention aux boucles infinies.</p>', 'format' => FORMAT_HTML, 'itemid' => 0]]);
            $lg->create_question_truefalse($lesson, ['title' => 'Vérification', 'contents_editor' => ['text' => '<p>range(3) produit 0, 1 et 2.</p>', 'format' => FORMAT_HTML, 'itemid' => 0]]);
            echo "      3 pages de leçon\n";
        }
        $book = urdfs_demo_add($course, 'book', 3, 'livre', ['name' => 'Mémento Python']);
        if ($apply && $book && !$DB->record_exists('book_chapters', ['bookid' => $book->id])) {
            $bg = $gen->get_plugin_generator('mod_book');
            foreach (['Variables et types' => 'x = 3 (int), nom = "Ada" (str), notes = [12, 15] (list).',
                      'Conditions et boucles' => 'if / elif / else ; for … in … ; while …',
                      'Fonctions' => 'def nom(paramètres): … return résultat'] as $t => $txt) {
                $bg->create_chapter(['bookid' => $book->id, 'title' => $t, 'content' => '<p>' . s($txt) . '</p>']);
            }
            echo "      3 chapitres\n";
        }
        $glo = urdfs_demo_add($course, 'glossary', 3, 'glossaire', ['name' => 'Glossaire Python']);
        if ($apply && $glo && !$DB->record_exists('glossary_entries', ['glossaryid' => $glo->id])) {
            foreach (['Variable' => 'Nom qui désigne une valeur en mémoire.', 'Fonction' => 'Bloc de code réutilisable, défini avec def.',
                      'Liste' => 'Séquence modifiable de valeurs, notée [ ].', 'Dictionnaire' => 'Ensemble de paires clé : valeur, noté { }.',
                      'Indentation' => 'Décalage des lignes qui délimite les blocs en Python.'] as $concept => $def) {
                $gen->get_plugin_generator('mod_glossary')->create_content($glo, ['concept' => $concept, 'definition' => $def,
                    'userid' => $teacher->id ?? get_admin()->id]);
            }
            echo "      5 définitions\n";
        }
        urdfs_demo_add($course, 'wiki', 3, 'wiki', ['name' => 'Wiki de la promotion', 'firstpagetitle' => 'Accueil du wiki',
            'wikimode' => 'collaborative', 'intro' => '<p>Rédigez ensemble des fiches de synthèse.</p>']);
        urdfs_demo_add($course, 'workshop', 3, 'atelier', ['name' => 'Mini-projet évalué par les pairs',
            'intro' => '<p>Programmez un petit convertisseur de notes ; chacun évalue deux travaux de camarades.</p>']);
        $board = urdfs_demo_add($course, 'board', 3, 'mur', ['name' => 'Mur d’idées de projets',
            'intro' => '<p>Proposez une idée de projet Python sur un post-it.</p>']);
        $chk = urdfs_demo_add($course, 'checklist', 3, 'checklist', ['name' => 'Avancement du mini-projet']);
        if ($apply && $chk && !$DB->record_exists('checklist_item', ['checklist' => $chk->id])) {
            foreach (['Choisir le sujet', 'Écrire les fonctions', 'Tester avec des exemples', 'Rédiger le README', 'Déposer le travail'] as $i => $item) {
                $DB->insert_record('checklist_item', ['checklist' => $chk->id, 'userid' => 0, 'displaytext' => $item,
                    'position' => $i + 1, 'indent' => 0, 'itemoptional' => 0, 'duetime' => 0, 'eventid' => 0, 'colour' => 'black',
                    'moduleid' => 0, 'hidden' => 0, 'groupingid' => 0, 'linkcourseid' => null, 'linkurl' => null, 'openlinkinnewwindow' => 0]);
            }
            echo "      5 étapes\n";
        }
        $memo = ['print(x) : afficher une valeur', 'len(liste) : nombre d’éléments', 'range(n) : 0, 1, …, n-1',
            'liste.append(x) : ajouter un élément', 'def f(a): return a * 2 : définir une fonction'];
        if (!urdfs_demo_cm($course->id, 'DEMO-' . $code . '-pdfannot')) {
            $draft = $apply ? urdfs_demo_pdf_draft('Fiche mémo Python', $memo, 'memo-python.pdf') : 0;
            urdfs_demo_add($course, 'pdfannotator', 3, 'pdfannot', ['name' => 'Fiche mémo à annoter ensemble', 'files' => $draft]);
        }
        if (!urdfs_demo_cm($course->id, 'DEMO-' . $code . '-fichier')) {
            $draft = $apply ? urdfs_demo_pdf_draft('Fiche mémo Python', $memo, 'memo-python.pdf') : 0;
            urdfs_demo_add($course, 'resource', 3, 'fichier', ['name' => 'Fiche mémo (PDF)', 'files' => $draft]);
        }
        urdfs_demo_add($course, 'bigbluebuttonbn', 4, 'bbb', ['name' => 'Classe virtuelle – questions / réponses',
            'intro' => '<p>Permanence en ligne avec l’enseignant.</p>']);
        if (empty($options['sans-zoom']) && !urdfs_demo_cm($course->id, 'DEMO-' . $code . '-zoom')) {
            if ($apply && $teacher) {
                \core\session\manager::set_user($teacher);
                try {
                    urdfs_demo_add($course, 'zoom', 4, 'zoom', ['name' => 'Séance Zoom – correction du TD 1',
                        'intro' => '<p>Correction collective du TD 1.</p>', 'start_time' => make_timestamp(2026, 12, 3, 10, 0),
                        'duration' => 5400, 'exists_on_zoom' => 0, 'meeting_id' => 0, 'host_id' => '',
                        'requirepasscode' => 1, 'meetingcode' => (string) random_int(100000, 999999), 'recurrence_type' => 0,
                        'option_waiting_room' => 1, 'option_mute_upon_entry' => 1]);
                } catch (Throwable $e) {
                    echo "    !! Zoom : " . $e->getMessage() . "\n";
                }
                \core\session\manager::set_user(get_admin());
            } else {
                echo "    + zoom « Séance Zoom – correction du TD 1 »\n";
            }
        }
        $sched = urdfs_demo_add($course, 'scheduler', 4, 'rdv', ['name' => 'Rendez-vous individuels',
            'intro' => '<p>Réservez un créneau de 20 minutes avec l’enseignant.</p>']);
        if ($apply && $sched && $teacher && !$DB->record_exists('scheduler_slots', ['schedulerid' => $sched->id])) {
            $sg = $gen->get_plugin_generator('mod_scheduler');
            for ($i = 0; $i < 3; $i++) {
                // create_slot attend l'identifiant du module de cours, pas celui de l'activité.
                $sg->create_slot(['schedulerid' => $sched->cmid, 'starttime' => make_timestamp(2026, 12, 1, 14, 0) + $i * 20 * MINSECS,
                    'duration' => 20, 'teacherid' => $teacher->id, 'location' => 'Bureau 12', 'exclusivity' => 1]);
            }
            echo "      3 créneaux\n";
        }
        urdfs_demo_add($course, 'choice', 4, 'sondage', ['name' => 'Sondage : rythme des TD',
            'intro' => '<p>Quel rythme vous convient le mieux ?</p>', 'option' => ['Un TD par semaine', 'Un TD toutes les deux semaines', 'TD en ligne']]);
        $fbk = urdfs_demo_add($course, 'feedback', 4, 'feedback', ['name' => 'Retour sur la séance 1']);
        if ($apply && $fbk && !$DB->record_exists('feedback_item', ['feedback' => $fbk->id])) {
            $fg = $gen->get_plugin_generator('mod_feedback');
            $fg->create_item_multichoice($fbk, ['name' => 'La séance était-elle claire ?', 'label' => 'clarte',
                'values' => "Très claire\nClaire\nPeu claire"]);
            $fg->create_item_textarea($fbk, ['name' => 'Une suggestion pour la prochaine séance ?', 'label' => 'suggestion']);
            echo "      2 questions\n";
        }
        urdfs_demo_add($course, 'questionnaire', 4, 'questionnaire', ['name' => 'Évaluation de l’enseignement',
            'intro' => '<p>Questionnaire anonyme de fin de module.</p>']);
        $cert = urdfs_demo_add($course, 'customcert', 4, 'attestation', ['name' => 'Attestation de suivi – Python I',
            'intro' => '<p>Téléchargez votre attestation de suivi du module.</p>']);
        if ($apply && $cert && $page = $DB->get_record('customcert_pages', ['templateid' => $cert->templateid], '*', IGNORE_MULTIPLE)) {
            if (!$DB->record_exists('customcert_elements', ['pageid' => $page->id])) {
                $els = [['text', 'Titre', 'ATTESTATION DE SUIVI', 24, 105, 40], ['studentname', 'Nom', '', 20, 105, 70],
                    ['text', 'Objet', 'a suivi le module « Programmation Python I » - Licence Data & IA', 13, 105, 92],
                    ['date', 'Date', json_encode(['dateitem' => -1, 'dateformat' => 'strftimedate']), 12, 105, 115],
                    ['text', 'Signature', 'Université Rose Dieng France-Sénégal', 11, 105, 150]];
                foreach ($els as $i => [$el, $name, $data, $size, $x2, $y]) {
                    $DB->insert_record('customcert_elements', ['pageid' => $page->id, 'element' => $el, 'name' => $name,
                        'data' => $data, 'font' => 'freesans', 'fontsize' => $size, 'colour' => '#143876', 'posx' => $x2,
                        'posy' => $y, 'width' => 0, 'refpoint' => 1, 'alignment' => 'C', 'sequence' => $i + 1,
                        'timecreated' => time(), 'timemodified' => time()]);
                }
                echo "      modèle d’attestation (5 éléments)\n";
            }
        }
        // Blocs : Level Up XP et barre de progression.
        if ($apply) {
            $ctx = context_course::instance($course->id);
            foreach (['xp', 'completion_progress'] as $b) {
                if (!$DB->record_exists('block_instances', ['blockname' => $b, 'parentcontextid' => $ctx->id])) {
                    $gen->create_block($b, ['parentcontextid' => $ctx->id, 'pagetypepattern' => 'course-view-*',
                        'defaultregion' => 'side-pre']);
                    echo "    + bloc $b\n";
                }
            }
        }
    } else if ($code === 'DIA01122') {
        $cr = urdfs_demo_add($course, 'quiz', 3, 'coderunner', ['name' => 'Exercices en C (CodeRunner)',
            'intro' => '<p>Vos fonctions C sont compilées et testées automatiquement.</p>', 'grade' => 20,
            'attempts' => 0, 'preferredbehaviour' => 'adaptive']);
        urdfs_demo_fill_quiz($course, $cr,
            $q_code('C – carré', 'Écrivez une fonction int carre(int n) qui renvoie le carré de n.', 'c_function',
                "int carre(int n) {\n    return n * n;\n}", [['printf("%d\n", carre(3));', '9'], ['printf("%d\n", carre(-5));', '25']])
            . $q_code('C – somme d’un tableau', 'Écrivez une fonction int somme(int *t, int n) qui renvoie la somme des n éléments de t.',
                'c_function', "int somme(int *t, int n) {\n    int s = 0;\n    for (int i = 0; i < n; i++) s += t[i];\n    return s;\n}",
                [["int t[] = {1, 2, 3, 4};\nprintf(\"%d\\n\", somme(t, 4));", '10'], ["int t[] = {5};\nprintf(\"%d\\n\", somme(t, 1));", '5']]));
        $glo = urdfs_demo_add($course, 'glossary', 3, 'glossaire', ['name' => 'Glossaire du langage C']);
        if ($apply && $glo && !$DB->record_exists('glossary_entries', ['glossaryid' => $glo->id])) {
            foreach (['Pointeur' => 'Variable qui contient l’adresse d’une autre variable.', 'malloc' => 'Fonction qui réserve de la mémoire dynamique.',
                      'free' => 'Fonction qui libère la mémoire réservée par malloc.', 'Compilation' => 'Traduction du code source en programme exécutable (gcc).'] as $concept => $def) {
                $gen->get_plugin_generator('mod_glossary')->create_content($glo, ['concept' => $concept, 'definition' => $def,
                    'userid' => $teacher->id ?? get_admin()->id]);
            }
            echo "      4 définitions\n";
        }
        urdfs_demo_add($course, 'bigbluebuttonbn', 4, 'bbb', ['name' => 'Classe virtuelle – débogage en direct']);
    } else if ($code === 'DIA01111') {
        $data = urdfs_demo_add($course, 'data', 3, 'banque', ['name' => 'Banque de requêtes SQL',
            'intro' => '<p>Partagez vos requêtes SQL commentées.</p>']);
        if ($apply && $data && !$DB->record_exists('data_fields', ['dataid' => $data->id])) {
            $dg = $gen->get_plugin_generator('mod_data');
            $f1 = $dg->create_field((object) ['name' => 'Titre', 'type' => 'text', 'required' => 1], $data);
            $f2 = $dg->create_field((object) ['name' => 'Requête', 'type' => 'textarea', 'required' => 1], $data);
            $f3 = $dg->create_field((object) ['name' => 'Explication', 'type' => 'textarea', 'required' => 0], $data);
            $dg->create_entry($data, [$f1->field->id => 'Compter les étudiants', $f2->field->id => 'SELECT COUNT(*) FROM etudiant;',
                $f3->field->id => 'COUNT(*) compte toutes les lignes de la table.'], 0, [], null, $teacher->id ?? 0);
            echo "      3 champs, 1 fiche\n";
        }
        urdfs_demo_add($course, 'wiki', 3, 'wiki', ['name' => 'Wiki SQL', 'firstpagetitle' => 'Accueil', 'wikimode' => 'collaborative']);
        urdfs_demo_add($course, 'board', 3, 'mur', ['name' => 'Mur : vos questions sur SQL']);
        $qm = urdfs_demo_add($course, 'quiz', 3, 'clauses', ['name' => 'Quiz : les clauses SQL', 'grade' => 20, 'attempts' => 0,
            'preferredbehaviour' => 'immediatefeedback']);
        urdfs_demo_fill_quiz($course, $qm, $q_match('Clauses SQL', 'Associez chaque clause à son rôle.',
            ['SELECT' => 'choisir les colonnes', 'FROM' => 'désigner la table', 'WHERE' => 'filtrer les lignes', 'ORDER BY' => 'trier le résultat']));
    }
}

echo "\nBilan : {$stats['activites']} activité(s), {$stats['questions']} question(s)"
    . ($apply ? " créées.\nTerminé.\n" : " à créer.\nSimulation terminée. Relancez avec --apply.\n");

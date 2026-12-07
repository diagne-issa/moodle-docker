<?php
/**
 * URDFS - CAHIER DE TEXTE : activite Base de donnees aux couleurs de l'URDFS.
 *
 * Moodle n'a pas de cahier de texte natif. Celui-ci est une activite « Base de
 * donnees » dont chaque fiche est une seance : date, heure de debut, duree,
 * type (CM, TD, TP...), intitule, contenu traite, travail a faire, echeance,
 * documents. L'auteur de la fiche est l'enseignant qui a fait la seance : la
 * fiche d'heures enseignant (theme/urdfs/heures.php) se calcule a partir de
 * ces fiches.
 *
 * Le script cree l'activite « Cahier de texte » dans un cours, avec ses champs
 * et ses gabarits (theme/urdfs/presets/cahier_de_texte/), interdit la saisie
 * aux etudiants (ils consultent seulement, sauf le responsable de classe), puis enregistre le tout comme
 * modele de site « Cahier de texte URDFS » : dans les autres cours, l'activite
 * se cree depuis Base de donnees -> Utiliser un modele predefini.
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent : un cours
 * qui a deja un « Cahier de texte » n'en recoit pas un second ; le modele de
 * site n'est enregistre qu'une fois.
 *
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/setup_cahier_de_texte.php --course=3 --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/data/lib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false, 'course' => 0], ['a' => 'apply', 'c' => 'course']);
$apply = !empty($options['apply']);
$courseid = (int) $options['course'];
if (!$courseid) {
    cli_error("Indiquez le cours : --course=<id>");
}

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

const URDFS_CDT_NAME = 'Cahier de texte';
const URDFS_CDT_PRESET = 'Cahier de texte URDFS';

// Champs du cahier de texte. Les noms (sans accent) servent de marqueurs dans
// les gabarits ([[Date]]...) et a la fiche d'heures, qui les retrouve par nom.
$fields = [
    ['date', 'Date', 'Date de la séance', []],
    ['text', 'Debut', 'Heure de début', []],
    ['number', 'Duree', 'Durée en heures', []],
    ['menu', 'Type', 'Type de séance', ['param1' => "CM\nTD\nTP\nExamen\nAutre"]],
    ['text', 'Seance', 'Intitulé de la séance', []],
    ['textarea', 'Contenu', 'Contenu traité', ['param2' => 60, 'param3' => 8, 'param4' => 1]],
    ['textarea', 'Travail', 'Travail à faire', ['param2' => 60, 'param3' => 4, 'param4' => 1]],
    ['date', 'Echeance', 'Travail à rendre pour le', []],
    ['file', 'Documents', 'Supports de la séance', []],
];
$required = ['Date', 'Duree', 'Type', 'Seance'];

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
echo "Cours : {$course->fullname} (id {$course->id}).\n";

$existing = $DB->get_record('data', ['course' => $course->id, 'name' => URDFS_CDT_NAME]);
if ($existing) {
    echo "Activite « " . URDFS_CDT_NAME . " » : existe deja (data {$existing->id}).\n";
} else {
    echo "Activite « " . URDFS_CDT_NAME . " » : absente -> creation, " . count($fields) . " champs.\n";
}

$fs = get_file_storage();
$presetexists = $fs->file_exists(DATA_PRESET_CONTEXT, DATA_PRESET_COMPONENT, DATA_PRESET_FILEAREA, 0,
    '/' . URDFS_CDT_PRESET . '/', 'preset.xml');
echo "Modele de site « " . URDFS_CDT_PRESET . " » : " . ($presetexists ? "existe deja" : "absent -> enregistrement") . ".\n";

if (!$apply || ($existing && $presetexists)) {
    exit(0);
}

$data = $existing;
if (!$data) {
    $moduleinfo = (object) [
        'modulename' => 'data',
        'module' => $DB->get_field('modules', 'id', ['name' => 'data'], MUST_EXIST),
        'course' => $course->id,
        'section' => 0,
        'visible' => 1,
        'name' => URDFS_CDT_NAME,
        // create_module() attend l'introduction sous la forme de l'editeur.
        'introeditor' => [
            'text' => '<p>Les séances du cours : contenu traité et travail à faire. '
                . 'Rempli par l\'enseignant après chaque séance.</p>',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ],
        'comments' => 0,
        'assessed' => 0,
        'approval' => 0,
    ];
    $moduleinfo = create_module($moduleinfo);
    $data = $DB->get_record('data', ['id' => $moduleinfo->instance], '*', MUST_EXIST);

    $sortfieldid = 0;
    foreach ($fields as [$type, $name, $description, $params]) {
        $field = data_get_field_new($type, $data);
        $field->define_default_field();
        $field->field->name = $name;
        $field->field->description = $description;
        $field->field->required = in_array($name, $required) ? 1 : 0;
        foreach ($params as $param => $value) {
            $field->field->$param = $value;
        }
        $field->insert_field();
        if ($name === 'Date') {
            $sortfieldid = $field->field->id;
        }
        echo "Champ : $name ($type).\n";
    }

    // Gabarits URDFS, et tri par date de seance, la plus recente en premier.
    $presetdir = $CFG->dirroot . '/theme/urdfs/presets/cahier_de_texte';
    $templates = [
        'listtemplateheader' => 'listtemplateheader.html',
        'listtemplate' => 'listtemplate.html',
        'listtemplatefooter' => 'listtemplatefooter.html',
        'singletemplate' => 'singletemplate.html',
        'addtemplate' => 'addtemplate.html',
        'csstemplate' => 'csstemplate.css',
    ];
    $update = (object) ['id' => $data->id, 'defaultsort' => $sortfieldid, 'defaultsortdir' => 1];
    foreach ($templates as $template => $file) {
        $update->$template = file_get_contents("$presetdir/$file");
    }
    $DB->update_record('data', $update);
    $data = $DB->get_record('data', ['id' => $data->id], '*', MUST_EXIST);

    // Les etudiants consultent le cahier de texte, ils n'y ecrivent pas. PREVENT
    // et non PROHIBIT : le « Responsable de classe » (role responsableclasse,
    // voir setup_droits_matrice.php) garde son role etudiant ; son droit
    // d'ecriture doit pouvoir l'emporter, ce qu'une interdiction absolue empeche.
    $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
    $cmcontext = context_module::instance($moduleinfo->coursemodule);
    assign_capability('mod/data:writeentry', CAP_PREVENT, $studentrole->id, $cmcontext->id, true);
    echo "Activite creee (data {$data->id}) : saisie interdite aux etudiants.\n";
}

if (!$presetexists) {
    $manager = \mod_data\manager::create_from_instance($data);
    $preset = \mod_data\preset::create_from_instance($manager, URDFS_CDT_PRESET,
        'Cahier de texte de l\'URDFS : une fiche par séance (date, durée, type, contenu, travail à faire).');
    $preset->save();
    echo "Modele de site enregistre : « " . URDFS_CDT_PRESET . " ».\n";
}

echo "Cahier de texte : $CFG->wwwroot/mod/data/view.php?d={$data->id}\n";

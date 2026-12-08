<?php
/**
 * URDFS - VOLUMES HORAIRES : champs de cours « Maquette » remplis depuis la
 * maquette de l'année (presets/maquettes/<annee>.json).
 *
 * Crée la catégorie de champs personnalisés de cours « Maquette » et ses champs
 * (nombre, en heures) : Volume CM, TD, TP, TPE, Volume total, Coefficient. Puis
 * recopie, pour chaque cours dont l'identifiant (idnumber) est un code EC de la
 * maquette, les valeurs de cet EC. Le volume total compte les heures encadrées :
 * CM + TD + TP, plus le projet ou le stage (part du VHT de la maquette au-delà de
 * CM + TD + TP + TPE). Le TPE (travail personnel) n'en fait pas partie.
 *
 * Les champs sont visibles de tous et verrouillés : seule l'administration les
 * modifie à la main. Le volume total sert à l'emploi du temps (theme/urdfs/
 * emploi.php) : heures attribuées aux intervenant(e)s et restant à planifier.
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent : relancé,
 * il ne réécrit que les valeurs qui ont changé dans la maquette.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_volumes.php [--annee=2026-2027] [--apply]
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['apply' => false, 'annee' => '2026-2027', 'help' => false], ['a' => 'apply', 'h' => 'help']);
if ($options['help']) {
    echo "Volumes horaires des cours depuis la maquette. --apply pour exécuter.\n";
    exit(0);
}
$apply = !empty($options['apply']);
\core\session\manager::set_user(get_admin());
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$annee = clean_param($options['annee'], PARAM_FILE);
$file = __DIR__ . '/../presets/maquettes/' . $annee . '.json';
$data = json_decode((string) @file_get_contents($file), true);
if (!$data) {
    cli_error("Maquette introuvable ou illisible : $file");
}

// Champs : nom court => [libellé, clé de la maquette, décimales].
const URDFS_VOLUME_FIELDS = [
    'urdfs_cm' => ['Volume CM', 'cm', 1],
    'urdfs_td' => ['Volume TD', 'td', 1],
    'urdfs_tp' => ['Volume TP', 'tp', 1],
    'urdfs_tpe' => ['Volume TPE', 'tpe', 1],
    'urdfs_vht' => ['Volume total', 'vht', 1],
    'urdfs_coef' => ['Coefficient', 'coef', 2],
];

$handler = \core_course\customfield\course_handler::create();

// --- Catégorie et champs ---------------------------------------------------
$category = null;
foreach ($handler->get_categories_with_fields() as $cat) {
    if ($cat->get('name') === 'Maquette') {
        $category = $cat;
    }
}
echo "Catégorie de champs « Maquette » : " . ($category ? "existe" : "à créer") . "\n";
if (!$category && $apply) {
    $category = \core_customfield\category_controller::create($handler->create_category('Maquette'));
}
$fields = [];
$existing = [];
foreach ($category ? $category->get_fields() : [] as $f) {
    $existing[$f->get('shortname')] = $f;
}
foreach (URDFS_VOLUME_FIELDS as $short => [$label, , $decimals]) {
    $field = $existing[$short] ?? null;
    echo "  champ $short ($label) : " . ($field ? "existe" : "à créer") . "\n";
    if (!$field && $apply) {
        $field = \core_customfield\field_controller::create(0, (object) ['type' => 'number'], $category);
        $handler->save_field_configuration($field, (object) [
            'name' => $label, 'shortname' => $short, 'description' => '', 'descriptionformat' => FORMAT_HTML,
            'configdata' => [
                'required' => 0, 'uniquevalues' => 0, 'locked' => 1, 'visibility' => 2,
                'defaultvalue' => '', 'minimumvalue' => 0, 'maximumvalue' => '',
                'decimalplaces' => $decimals, 'display' => $short === 'urdfs_coef' ? '{value}' : '{value} h',
                'displaywhenzero' => '', 'fieldtype' => '',
            ],
        ]);
    }
    if ($field) {
        $fields[$short] = $field;
    }
}

// --- Valeurs par cours -----------------------------------------------------
$values = []; // Code EC => [nom court => valeur].
foreach ($data['programmes'] ?? [] as $p) {
    foreach ($p['levels'] ?? [] as $lv) {
        foreach ($lv['semestres'] ?? [] as $sem) {
            foreach ($sem['ues'] ?? [] as $ue) {
                foreach ($ue['ecs'] ?? [] as $ec) {
                    $v = [];
                    foreach (URDFS_VOLUME_FIELDS as $short => [, $key]) {
                        if (isset($ec[$key]) && is_numeric($ec[$key]) && (float) $ec[$key] > 0) {
                            $v[$short] = (float) $ec[$key];
                        }
                    }
                    // Volume total = heures encadrées : CM + TD + TP, plus le projet ou le
                    // stage (part du VHT au-delà de CM + TD + TP + TPE). Le travail personnel
                    // (TPE) n'en fait pas partie : VHT 20 dont TPE 4 -> 16. Certaines lignes de
                    // la maquette ont un VHT sans le TPE : elles gardent CM + TD + TP.
                    $encadre = ($v['urdfs_cm'] ?? 0) + ($v['urdfs_td'] ?? 0) + ($v['urdfs_tp'] ?? 0);
                    $projet = max(0, ($v['urdfs_vht'] ?? 0) - $encadre - ($v['urdfs_tpe'] ?? 0));
                    $v['urdfs_vht'] = $encadre + $projet;
                    if ($v['urdfs_vht'] <= 0) {
                        unset($v['urdfs_vht']);
                    }
                    foreach (array_unique(array_merge([$ec['code']], $ec['codes'] ?? [])) as $code) {
                        $values[$code] ??= $v;
                    }
                }
            }
        }
    }
}

$courses = $DB->get_records_select_menu('course', "id <> :site AND idnumber <> ''", ['site' => SITEID], '', 'idnumber, id');
$stats = ['cours' => 0, 'valeurs' => 0, 'sans_volume' => 0];
foreach ($values as $code => $v) {
    if (empty($courses[$code])) {
        continue;
    }
    $courseid = (int) $courses[$code];
    $stats['cours']++;
    if (empty($v['urdfs_vht'])) {
        $stats['sans_volume']++;
    }
    if (!$fields) {
        $stats['valeurs'] += count($v);
        continue;
    }
    $current = [];
    foreach ($handler->get_instance_data($courseid, true) as $d) {
        $current[$d->get_field()->get('shortname')] = $d->get_value();
    }
    $form = (object) ['id' => $courseid];
    $changed = false;
    foreach ($fields as $short => $field) {
        $new = $v[$short] ?? null;
        $old = isset($current[$short]) && $current[$short] !== '' && $current[$short] !== null ? (float) $current[$short] : null;
        $form->{'customfield_' . $short} = $new;
        if ($new !== $old) {
            $changed = true;
            $stats['valeurs']++;
        }
    }
    if ($changed && $apply) {
        $handler->instance_form_save($form);
    }
}
echo "\nBilan : {$stats['cours']} cours de la maquette, {$stats['valeurs']} valeur(s) "
    . ($apply ? "écrite(s)" : "à écrire") . ", {$stats['sans_volume']} cours sans volume dans la maquette.\n";

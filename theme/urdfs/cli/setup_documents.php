<?php
/**
 * URDFS - champs de profil « Scolarité » utilisés par les documents
 * (certificat d'inscription, relevé de notes) et les statistiques :
 *   datenaissance, lieunaissance, ipe, dateinscription, sexe.
 *
 * La scolarité les remplit par l'import CSV des utilisateurs de Moodle
 * (Administration › Utilisateurs › Importer des utilisateurs), avec les
 * colonnes : username, profile_field_datenaissance (JJ/MM/AAAA ou AAAA-MM-JJ),
 * profile_field_lieunaissance, profile_field_ipe, profile_field_dateinscription,
 * profile_field_sexe (Féminin ou Masculin : répartition des statistiques).
 *
 *   php theme/urdfs/cli/setup_documents.php            # simulation
 *   php theme/urdfs/cli/setup_documents.php --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['apply' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Usage : php theme/urdfs/cli/setup_documents.php [--apply]\n";
    exit(0);
}
$apply = !empty($options['apply']);

echo "# Catégorie de champs « Scolarité »\n";
$cat = $DB->get_record('user_info_category', ['name' => 'Scolarité']);
if (!$cat) {
    echo "  + Scolarité\n";
    if ($apply) {
        $cat = (object) ['name' => 'Scolarité',
            'sortorder' => (int) $DB->get_field_sql('SELECT COALESCE(MAX(sortorder), 0) + 1 FROM {user_info_category}')];
        $cat->id = $DB->insert_record('user_info_category', $cat);
    }
}

// Champs visibles par la personne et l'équipe (visible = 1 : propriétaire et
// personnes autorisées), modifiables seulement par l'administration (locked).
$fields = [
    ['datenaissance', 'Date de naissance', 'datetime', ['param1' => 1950, 'param2' => 2015, 'param3' => 0]],
    ['lieunaissance', 'Lieu de naissance', 'text', ['param1' => 30, 'param2' => 100]],
    ['ipe', 'IPE (identifiant permanent étudiant)', 'text', ['param1' => 30, 'param2' => 50]],
    ['dateinscription', 'Date d’inscription', 'datetime', ['param1' => 2015, 'param2' => 2035, 'param3' => 0]],
    ['sexe', 'Sexe', 'menu', ['param1' => "Féminin\nMasculin"]],
];
echo "\n# Champs\n";
$sort = 0;
foreach ($fields as [$short, $name, $type, $params]) {
    $sort++;
    if ($DB->record_exists('user_info_field', ['shortname' => $short])) {
        continue;
    }
    echo "  + $short ($name)\n";
    if ($apply) {
        $DB->insert_record('user_info_field', (object) ([
            'shortname' => $short, 'name' => $name, 'datatype' => $type, 'description' => '', 'descriptionformat' => FORMAT_HTML,
            'categoryid' => $cat->id, 'sortorder' => $sort, 'required' => 0, 'locked' => 1, 'visible' => 1,
            'forceunique' => $short === 'ipe' ? 1 : 0, 'signup' => 0, 'defaultdata' => '', 'defaultdataformat' => 0,
        ] + $params));
    }
}
echo $apply ? "\nTerminé.\n" : "\nSimulation terminée. Relancez avec --apply.\n";

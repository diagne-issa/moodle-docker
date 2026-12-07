<?php
/**
 * URDFS - renomme les formations avec leur intitule complet.
 * Par defaut : SIMULATION. Ajouter --apply pour executer.
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false], ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$map = [
    'BUT GIM'    => 'BUT Génie Industriel et Maintenance (GIM)',
    'BUT MLT'    => 'BUT Management de la Logistique et des Transports (MLT)',
    'BUT GB-BMB' => 'BUT Génie Biologique, parcours Biologie Médicale et Biotechnologie (GB-BMB)',
    'LDIA'       => 'Licence professionnelle Data & IA',
];

foreach ($map as $old => $new) {
    $records = $DB->get_records('course_categories', ['name' => $old]);
    if (!$records) {
        echo "  = {$old} : introuvable (deja renomme ?)\n";
        continue;
    }
    foreach ($records as $r) {
        echo "  {$old}  ->  {$new}  (id {$r->id})\n";
        if ($apply) {
            \core_course_category::get((int)$r->id, MUST_EXIST, true)->update(['name' => $new]);
        }
    }
}

echo $apply ? "\nTermine. Videz le cache.\n" : "\nSimulation terminee. Relancez avec --apply.\n";
<?php
/**
 * URDFS - pondération contrôle continu / examen des cours d'UE.
 *
 *   php local/urdfs/cli/ponderation.php              # tous les cours d'UE
 *   php local/urdfs/cli/ponderation.php --cours=15   # un seul cours
 *
 * Range les activités notées dans « Contrôle continu », ajoute l'élément
 * « Examen » sur 20 et règle les poids (réglages poids_cc et poids_examen).
 * Les notes saisies ne sont pas modifiées ; les cours verrouillés sont ignorés.
 *
 * @package    local_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_urdfs\ponderation;

[$options] = cli_get_params(['cours' => 0, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Usage : php local/urdfs/cli/ponderation.php [--cours=ID]\n";
    exit(0);
}
\core\session\manager::set_user(get_admin());

$ids = $options['cours'] ? [(int) $options['cours']] : $DB->get_fieldset_sql('SELECT c.id FROM {course} c
    JOIN {course_categories} cc ON cc.id = c.category WHERE cc.depth >= 6 ORDER BY c.id');
[$pcc, $pex] = ponderation::poids();
echo "Poids : contrôle continu $pcc, examen $pex\n";
$ok = $ignores = 0;
foreach ($ids as $id) {
    if (!ponderation::concerne((int) $id)) {
        echo "Cours $id : pas un cours d'UE, ignoré\n";
        $ignores++;
    } else if (ponderation::appliquer((int) $id)) {
        $ok++;
    } else {
        echo "Cours $id : notes verrouillées, ignoré\n";
        $ignores++;
    }
}
echo "$ok cours pondérés, $ignores ignorés.\n";

<?php
/**
 * URDFS - salles de cours et adresses de diffusion des classes.
 *
 * Salles : ressources Google Agenda de l'université (liste de la DSI, « Liste
 * des salles.docx »). Diffusion : adresse Google Groupes de chaque promotion ;
 * chaque créneau de l'emploi du temps lui est envoyé en invitation d'agenda.
 * Les deux listes se modifient ensuite sur /theme/urdfs/salles.php.
 *
 *   php theme/urdfs/cli/setup_salles.php            # simulation
 *   php theme/urdfs/cli/setup_salles.php --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['apply' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Usage : php theme/urdfs/cli/setup_salles.php [--apply]\n";
    exit(0);
}
$apply = !empty($options['apply']);

$salles = [
    'Amphi' => 'c_188aiir4vf2lgi5bkl6fisabujs82@resource.calendar.google.com',
    'B201' => 'c_18840l28eb5tci2oh0hfbla6vobi0@resource.calendar.google.com',
    'B301' => 'c_188ckincl8mgui02g02qe6ck6ellm@resource.calendar.google.com',
    'B401' => 'c_1884u0oj8gbtcj71lj41tsg2nbeum@resource.calendar.google.com',
    'B504' => 'c_1889flh7t2000jdoivl83aj4tb508@resource.calendar.google.com',
    'B505' => 'c_1889ubpv2gbhoggrm2t5n0eqiimqs@resource.calendar.google.com',
    'SCOO1' => 'c_188d8ed0jgu6cgskkbkh4uh7m4q84@resource.calendar.google.com',
    'SCOO2' => 'c_188bcqulvdvgqjr2kt7oufobdua8q@resource.calendar.google.com',
    'SC100' => 'c_18841diad805ihuqhjul7stkvc4um@resource.calendar.google.com',
    'SC200' => 'c_1883doqs8bmr6j9ck01ommm8qo6ik@resource.calendar.google.com',
    'SC300' => 'c_1881pfpkdrld0hnvltu59st9s37le@resource.calendar.google.com',
    'SC400' => 'c_188d9dd9t1pnqie9m0sra1p3oi8lu@resource.calendar.google.com',
    'SR100' => 'c_188dv6cgarbaqjm5nshidqcbm3s5c@resource.calendar.google.com',
    'SR400' => 'c_1885j3ns31t5aj92l0isbdprfi23k@resource.calendar.google.com',
    'SR601' => 'c_1886ki6ufrjukisiigm6m45g7irtc@resource.calendar.google.com',
    'Terrasse' => 'c_188d2d22rkakghltl6dt6nobjqtba@resource.calendar.google.com',
];

// Promotion -> niveau de l'année 2026-2027 : entrée 2026 = BUT 1, entrée 2025 = BUT 2.
// Niveau repéré par le nom du programme (catégorie parente) et du niveau.
$diffusion = [
    ['Management de la Logistique et des Transports', 'BUT 1', 'but-mlt-2026@urdfs.edu.sn'],
    ['Management de la Logistique et des Transports', 'BUT 2', 'but-mlt-2025@urdfs.edu.sn'],
    ['Génie Industriel et Maintenance', 'BUT 1', 'but-gim-2026@urdfs.edu.sn'],
    ['Génie Industriel et Maintenance', 'BUT 2', 'but-gim-2025@urdfs.edu.sn'],
    ['Biologie médicale et biotechnologie', 'BUT 1', 'but-gb-bmb-2026@urdfs.edu.sn'],
];

echo "# Salles\n";
foreach ($salles as $nom => $email) {
    $rec = $DB->get_record('local_urdfs_salle', ['nom' => $nom]);
    if (!$rec) {
        echo "  + $nom\n";
        if ($apply) {
            $DB->insert_record('local_urdfs_salle', (object) ['nom' => $nom, 'email' => $email, 'actif' => 1]);
        }
    } else if ($rec->email !== $email) {
        echo "  ~ $nom (adresse)\n";
        if ($apply) {
            $DB->set_field('local_urdfs_salle', 'email', $email, ['id' => $rec->id]);
        }
    }
}

echo "\n# Adresses de diffusion\n";
foreach ($diffusion as [$programme, $niveau, $email]) {
    $cat = $DB->get_record_sql("SELECT c.id FROM {course_categories} c
                                  JOIN {course_categories} p ON p.id = c.parent
                                 WHERE c.name = :n AND " . $DB->sql_like('p.name', ':p', false),
        ['n' => $niveau, 'p' => '%' . $DB->sql_like_escape($programme) . '%'], IGNORE_MULTIPLE);
    if (!$cat) {
        echo "  ! $programme / $niveau introuvable\n";
        continue;
    }
    $rec = $DB->get_record('local_urdfs_diffusion', ['categoryid' => $cat->id]);
    if (!$rec || $rec->email !== $email) {
        echo "  " . ($rec ? '~' : '+') . " $programme / $niveau -> $email\n";
        if ($apply) {
            if ($rec) {
                $DB->set_field('local_urdfs_diffusion', 'email', $email, ['id' => $rec->id]);
            } else {
                $DB->insert_record('local_urdfs_diffusion', (object) ['categoryid' => $cat->id, 'email' => $email]);
            }
        }
    }
}
echo $apply ? "\nTerminé.\n" : "\nSimulation terminée. Relancez avec --apply.\n";

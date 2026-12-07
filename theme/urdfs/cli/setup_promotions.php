<?php
// This file is part of the URDFS theme for Moodle.

/**
 * URDFS - Promotions : une cohorte par niveau de chaque formation de la
 * maquette (ex. « BUT 1 GIM 2026-2027 »), synchronisée avec TOUS les cours de
 * ce niveau (méthode d'inscription « Synchronisation des cohortes », rôle
 * étudiant). Ajouter un étudiant à sa promotion l'inscrit à tous ses cours ;
 * le retirer le désinscrit.
 *
 * Les cohortes sont créées dans le contexte de la formation : le responsable
 * pédagogique et le technopédagogue les gèrent. Le Hub (service academics)
 * pourra les remplir par les services web core_cohort_add_cohort_members /
 * core_cohort_delete_cohort_members (idnumber de cohorte stable).
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_promotions.php [--annee=2026-2027] [--apply]
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/cohort/lib.php');

[$options] = cli_get_params(['apply' => false, 'annee' => '2026-2027', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Promotions (cohortes) par niveau. --apply pour exécuter.\n";
    exit(0);
}
$apply = !empty($options['apply']);
\core\session\manager::set_user(get_admin());
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$annee = clean_param($options['annee'], PARAM_FILE);
$data = json_decode(file_get_contents(__DIR__ . '/../presets/maquettes/' . $annee . '.json'), true);
$short = str_replace('-', '', substr($annee, 2, 2) . substr($annee, 7, 2)); // 2026-2027 -> 2627
$studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$cohortplugin = enrol_get_plugin('cohort');
if (!enrol_is_enabled('cohort')) {
    cli_error("La méthode d'inscription « cohort » doit être activée.");
}

/** Sigle de la formation : texte entre parenthèses, ou initiales. */
function urdfs_sigle(string $name): string {
    if (preg_match('/\(([^)]+)\)\s*$/', $name, $m)) {
        return strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $m[1]));
    }
    $known = ['Licence en Data & Intelligence Artificielle' => 'LDIA', 'Licence professionnelle Data & IA' => 'LDIA',
        'Master Innovation en soin et Recherche clinique' => 'MISRC',
        'BUT Génie biologique parcours Biologie médicale et biotechnologie' => 'GB-BMB'];
    return $known[$name] ?? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 6));
}

$stats = ['cohortes' => 0, 'liens' => 0];
foreach ($data['programmes'] as $p) {
    $name = $p['rename'] ?? $p['name'];
    $prog = $DB->get_record('course_categories', ['name' => $name, 'depth' => 3]);
    if (!$prog) {
        echo "!! formation introuvable : $name\n";
        continue;
    }
    $sigle = urdfs_sigle($name);
    $ctx = context_coursecat::instance($prog->id);
    foreach ($p['levels'] as $lv) {
        $idnumber = 'PROMO-' . $short . '-' . $sigle . '-' . str_replace(' ', '', $lv['name']);
        $cohortname = $lv['name'] . ' ' . $sigle . ' ' . $annee;
        $cohort = $DB->get_record('cohort', ['idnumber' => $idnumber]);
        if (!$cohort) {
            echo "  + promotion « $cohortname » ($idnumber)\n";
            $stats['cohortes']++;
            if ($apply) {
                $cohort = (object) ['contextid' => $ctx->id, 'name' => $cohortname, 'idnumber' => $idnumber,
                    'description' => "Étudiants de $name, {$lv['name']}, année $annee. Membres inscrits "
                        . "automatiquement à tous les cours de l'année.", 'descriptionformat' => FORMAT_PLAIN,
                    'visible' => 1, 'component' => ''];
                $cohort->id = cohort_add_cohort($cohort);
            }
        }
        $codes = [];
        foreach ($lv['semestres'] as $s) {
            foreach ($s['ues'] as $u) {
                foreach ($u['ecs'] as $ec) {
                    $codes[] = $ec['code'];
                }
            }
        }
        [$insql, $params] = $DB->get_in_or_equal($codes);
        $courses = $DB->get_records_select('course', "idnumber $insql", $params, '', 'id, idnumber');
        $n = 0;
        foreach ($courses as $c) {
            $exists = $cohort && $DB->record_exists('enrol', ['courseid' => $c->id, 'enrol' => 'cohort',
                'customint1' => $cohort->id]);
            if ($exists) {
                continue;
            }
            $n++;
            if ($apply && $cohort) {
                $course = get_course($c->id);
                $cohortplugin->add_instance($course, ['customint1' => $cohort->id, 'roleid' => $studentrole,
                    'customint2' => 0, 'name' => $cohortname, 'status' => ENROL_INSTANCE_ENABLED]);
            }
        }
        $stats['liens'] += $n;
        printf("  %-40s %3d cours, %3d liaison(s) à créer\n", $cohortname, count($courses), $n);
    }
}
echo "\nBilan : {$stats['cohortes']} promotion(s) créée(s), {$stats['liens']} liaison(s) cours-promotion.\n";
echo $apply ? "Terminé.\n" : "Simulation terminée. Relancez avec --apply.\n";

<?php
/**
 * URDFS - ADMISSION SUR DOSSIER (demonstration) : plugin Enrollment Application.
 *
 * Cree le cours « Certificat en bioproduction - 2026-2027 » dans la categorie
 * Certificats -> Sante Globale & Biotechnologie -> Certificat en bioproduction,
 * avec une methode d'inscription « Candidature » : lettre de motivation et
 * pieces jointes (CV, diplome) obligatoires, 20 places, periode de candidature.
 * Le candidat depose son dossier depuis la page d'inscription du cours ;
 * l'enseignant ou le gestionnaire l'accepte, le refuse ou le met en liste
 * d'attente (Participants -> Methodes d'inscription -> Candidature -> Gerer).
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent.
 *
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/setup_candidature_demo.php --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false], ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

const URDFS_CAND_COURSE = 'CERT-CBP-2026-DEMO';

if (!core_component::get_component_directory('enrol_gapply')) {
    cli_error('Le plugin enrol_gapply (Enrollment Application) n\'est pas installe.');
}

$enrols = explode(',', $CFG->enrol_plugins_enabled);
echo "Candidature (enrol_gapply) : " . (in_array('gapply', $enrols) ? "deja activee" : "a activer") . ".\n";
$course = $DB->get_record('course', ['shortname' => URDFS_CAND_COURSE]);
echo "Cours " . URDFS_CAND_COURSE . " : " . ($course ? "existe deja" : "a creer") . ".\n";

if (!$apply) {
    exit(0);
}

if (!in_array('gapply', $enrols)) {
    \core\plugininfo\enrol::enable_plugin('gapply', 1);
}
// Pas de candidature ajoutée d'office à chaque nouveau cours : elle se met
// en place, cours par cours, là où il y a une admission sur dossier.
set_config('defaultenrol', 0, 'enrol_gapply');

if (!$course) {
    $category = $DB->get_record('course_categories', ['name' => 'Certificat en bioproduction'], '*', MUST_EXIST);
    $course = create_course((object) [
        'category' => $category->id,
        'fullname' => 'Certificat en bioproduction - 2026-2027',
        'shortname' => URDFS_CAND_COURSE,
        'summary' => '<p>Certificat professionnel en bioproduction. Admission sur dossier : '
            . 'déposez votre candidature depuis la page d\'inscription.</p>',
        'summaryformat' => FORMAT_HTML,
        'format' => 'topics',
        'numsections' => 4,
        'visible' => 1,
    ]);

    $plugin = enrol_get_plugin('gapply');
    // create_course() ajoute deja une instance vide du plugin (instance par
    // defaut) : on la retire au profit de la notre, configuree.
    foreach ($DB->get_records('enrol', ['courseid' => $course->id, 'enrol' => 'gapply']) as $default) {
        $plugin->delete_instance($default);
    }
    $fields = $plugin->get_instance_defaults();
    $fields = array_merge($fields, [
        'name' => 'Candidature',
        'status' => ENROL_INSTANCE_ENABLED,
        'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST),
        'customtext1' => ['text' => '<p>Pour candidater, joignez une <b>lettre de motivation</b> (texte ci-dessous) '
            . 'et vos pièces : <b>CV</b> et <b>dernier diplôme</b>, en PDF. Réponse par courriel après étude du dossier.</p>'],
        'customint1' => 1,                 // Lettre de motivation obligatoire.
        'customint2' => 1,                 // Pièces jointes obligatoires.
        'customint5' => 3,                 // 3 fichiers au plus.
        'customint6' => 5 * 1048576,       // 5 Mo par fichier.
        'customtext2' => '.pdf',
        'customchar1' => 20,               // 20 places.
        'customchar2' => 0,                // Pas de dépassement des places.
        'customchar3' => 1,                // Le candidat peut retirer sa candidature.
        'customint7' => time(),            // Candidatures ouvertes dès maintenant...
        'customint8' => strtotime('2026-12-15 23:59'), // ... jusqu'au 15 décembre 2026.
    ]);
    $plugin->add_instance($course, $fields);
    echo "Cours cree (id {$course->id}) avec la methode « Candidature » : 20 places, jusqu'au 15/12/2026.\n";
}

echo "Page de candidature : $CFG->wwwroot/enrol/index.php?id={$course->id}\n";

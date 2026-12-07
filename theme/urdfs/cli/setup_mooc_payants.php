<?php
// This file is part of the URDFS theme for Moodle.

/**
 * URDFS - Certificats en accès payant (type MOOC) : Bioproduction de vaccins et
 * Recherche clinique, pour montrer le parcours d'une formation payante
 * (fiche publique, prix, paiement, inscription automatique).
 *
 * - Bioproduction : le cours existant devient le certificat, avec les modules
 *   du relevé officiel (BP1 à BP8, CT1 à CT3, 37 ECTS) ; l'inscription sur
 *   candidature est remplacée par l'inscription payante.
 * - Recherche clinique : nouvelle catégorie et nouveau cours.
 *
 * Inscription payante (enrol_fee) : compte de paiement « URDFS (démonstration) ».
 * Le paiement n'aboutit que si une passerelle est activée sur ce compte
 * (Administration du site > Paiements > Comptes de paiement) ; les identifiants
 * de la passerelle sont saisis par un administrateur, jamais ici.
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_mooc_payants.php [--devise=EUR] [--apply]
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['apply' => false, 'devise' => 'EUR', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Certificats payants (MOOC). --apply pour exécuter, --devise=EUR.\n";
    exit(0);
}
$apply = !empty($options['apply']);
$devise = strtoupper(clean_param($options['devise'], PARAM_ALPHA));
\core\session\manager::set_user(get_admin());
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

if (!enrol_is_enabled('fee')) {
    cli_error("La méthode d'inscription « fee » (inscription payante) doit être activée.");
}
$account = $DB->get_record('payment_accounts', ['name' => 'URDFS (démonstration)']);
if (!$account) {
    cli_error("Compte de paiement « URDFS (démonstration) » introuvable.");
}
$espace = $DB->get_record('course_categories', ['idnumber' => 'CERTIFICATS', 'depth' => 1], '*', MUST_EXIST);
$domain = $DB->get_record('course_categories', ['name' => 'Santé Globale & Biotechnologie', 'parent' => $espace->id],
    '*', MUST_EXIST);
$studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);

// Prix de démonstration, à ajuster par l'administration (Paramètres du cours >
// Méthodes d'inscription > Inscription payante).
$certificats = [
    [
        'category' => 'Certificat en bioproduction',
        'shortname' => 'CERT-CBP-2026',
        'oldshortname' => 'CERT-CBP-2026-DEMO',
        'fullname' => 'Certificat en Bioproduction de vaccins - 2026-2027',
        'cost' => 300,
        'summary' => '<p>Certificat professionnalisant en <strong>bioproduction de vaccins</strong>, en partenariat avec '
            . 'l’<strong>Institut Pasteur de Dakar</strong> : fabrication aseptique, procédés upstream / downstream, '
            . 'contrôle de la contamination, assurance et contrôle qualité, qualification des équipements.</p>'
            . '<p><strong>Durée :</strong> septembre 2026 à mai 2027 · <strong>37 crédits ECTS</strong> · '
            . 'théorie (60 %) et pratique (40 %).</p>'
            . '<p><strong>Accès payant</strong> : l’inscription est immédiate après le paiement en ligne.</p>',
        'sections' => [
            ['BP1 – Introduction à la Bioproduction', 'Coefficient 3 · 6 ECTS'],
            ['BP2 – Fabrication aseptique', 'Coefficient 4 · 5 ECTS'],
            ['BP3 – Bioproduction : upstream, downstream, fill & finish', 'Coefficient 5 · 3 ECTS'],
            ['BP4 – Contrôle de la contamination', 'Coefficient 4 · 4 ECTS'],
            ['BP5 – Installations / Facility', 'Coefficient 1 · 1 ECTS'],
            ['BP6 – Assurance qualité', 'Coefficient 2 · 1 ECTS'],
            ['BP7 – Contrôle qualité', 'Coefficient 4 · 5 ECTS'],
            ['BP8 – Qualification des équipements et validation des procédés (CQV)', 'Coefficient 1 · 1 ECTS'],
            ['CT1 – Langues et communication', 'Enseignement transversal · coefficient 2 · 8 ECTS'],
            ['CT2 – Informatique appliquée à la production de vaccins', 'Enseignement transversal · coefficient 1 · 1 ECTS'],
            ['CT3 – Psychologie comportementale appliquée', 'Enseignement transversal · coefficient 2 · 1 ECTS'],
        ],
    ],
    [
        'category' => 'Certificat en recherche clinique',
        'shortname' => 'CERT-CRC-2026',
        'oldshortname' => null,
        'fullname' => 'Certificat en recherche clinique - 2026-2027',
        'cost' => 250,
        'summary' => '<p>Certificat en <strong>recherche clinique</strong> : cadre réglementaire et éthique des essais, '
            . 'bonnes pratiques cliniques, rôle de l’attaché et du coordinateur de recherche clinique, '
            . 'gestion et qualité des données.</p>'
            . '<p><strong>Accès payant</strong> : l’inscription est immédiate après le paiement en ligne.</p>'
            . '<p><em>Programme détaillé à compléter par l’équipe pédagogique.</em></p>',
        'sections' => [
            ['Module 1 – Cadre réglementaire et éthique de la recherche clinique', ''],
            ['Module 2 – Bonnes pratiques cliniques (BPC / ICH-GCP)', ''],
            ['Module 3 – Conduite d’un essai : du protocole à la clôture', ''],
            ['Module 4 – Gestion et qualité des données', ''],
        ],
    ],
];

foreach ($certificats as $c) {
    echo "\n# {$c['fullname']}\n";
    // Catégorie (formation) sous le domaine Santé Globale & Biotechnologie.
    $cat = $DB->get_record('course_categories', ['name' => $c['category'], 'parent' => $domain->id]);
    if (!$cat) {
        echo "  + catégorie « {$c['category']} »\n";
        if ($apply) {
            $cat = \core_course_category::create(['name' => $c['category'], 'parent' => $domain->id,
                'description' => '<p>Certificat en accès payant.</p>', 'descriptionformat' => FORMAT_HTML])->get_db_record();
        }
    }

    // Cours : on reprend l'ancien cours de démonstration s'il existe.
    $course = $DB->get_record('course', ['shortname' => $c['shortname']])
        ?: ($c['oldshortname'] ? $DB->get_record('course', ['shortname' => $c['oldshortname']]) : false);
    $data = (object) ['fullname' => $c['fullname'], 'shortname' => $c['shortname'], 'summary' => $c['summary'],
        'summaryformat' => FORMAT_HTML, 'format' => 'topics', 'visible' => 1,
        'numsections' => count($c['sections'])];
    if (!$course) {
        echo "  + cours « {$c['shortname']} »\n";
        if ($apply && $cat) {
            $data->category = $cat->id;
            $data->startdate = make_timestamp(2026, 9, 1);
            $course = create_course($data);
        }
    } else {
        echo "  = cours existant (id {$course->id}) : intitulé, présentation et modules mis à jour\n";
        if ($apply) {
            $data->id = $course->id;
            update_course($data);
            $course = get_course($course->id);
        }
    }
    if (!$apply || !$course) {
        echo "  modules : " . count($c['sections']) . " ; inscription payante : {$c['cost']} {$devise}\n";
        continue;
    }

    // Sections : un module par section.
    course_create_sections_if_missing($course, range(0, count($c['sections'])));
    foreach ($c['sections'] as $i => [$name, $summary]) {
        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $i + 1], '*', MUST_EXIST);
        if ($section->name !== $name || (string) $section->summary !== ($summary !== '' ? "<p>$summary</p>" : '')) {
            course_update_section($course, $section, ['name' => $name,
                'summary' => $summary !== '' ? "<p>$summary</p>" : '', 'summaryformat' => FORMAT_HTML]);
        }
    }
    echo "  modules : " . count($c['sections']) . "\n";

    // Inscription sur candidature retirée (le paiement en tient lieu).
    foreach ($DB->get_records('enrol', ['courseid' => $course->id, 'enrol' => 'gapply', 'status' => ENROL_INSTANCE_ENABLED]) as $e) {
        enrol_get_plugin('gapply')->update_status($e, ENROL_INSTANCE_DISABLED);
        echo "  inscription sur candidature désactivée\n";
    }

    // Inscription payante.
    $fee = enrol_get_plugin('fee');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'fee']);
    $fields = ['name' => 'Inscription payante', 'cost' => $c['cost'], 'currency' => $devise,
        'customint1' => $account->id, 'roleid' => $studentrole, 'status' => ENROL_INSTANCE_ENABLED,
        'enrolperiod' => 365 * DAYSECS];
    if (!$instance) {
        $fee->add_instance($course, $fields);
        echo "  + inscription payante : {$c['cost']} {$devise}\n";
    } else {
        $fee->update_instance($instance, (object) $fields);
        echo "  = inscription payante : {$c['cost']} {$devise}\n";
    }
}

$gw = $DB->get_records('payment_gateways', ['accountid' => $account->id, 'enabled' => 1]);
echo "\nPasserelle de paiement active sur « {$account->name} » : " . ($gw ? 'oui' : 'AUCUNE')
    . ($gw ? '' : "\n  -> le visiteur voit le prix, mais ne peut pas payer tant qu'aucune passerelle n'est activée.") . "\n";
echo $apply ? "Terminé.\n" : "Simulation terminée. Relancez avec --apply.\n";

<?php
/**
 * URDFS - COURS PAYANT DE DEMONSTRATION : inscription avec paiement (enrol_fee).
 *
 * Active l'inscription avec paiement et la passerelle PayPal (incluses dans
 * Moodle), cree le compte de paiement « URDFS (démonstration) » et un MOOC
 * payant dans « Formations continues ». Un utilisateur non inscrit voit le prix
 * et le bouton de paiement ; une fois le paiement confirme, Moodle l'inscrit
 * comme etudiant.
 *
 * La passerelle PayPal du compte reste DESACTIVEE : elle demande les
 * identifiants PayPal (client ID et secret, « sandbox » pour les tests), que
 * l'administrateur saisit lui-meme dans Administration du site -> Paiements ->
 * Comptes de paiement -> URDFS (démonstration) -> PayPal, puis active.
 * PayPal ne gere pas le franc CFA (XOF) : le prix de demonstration est en euros.
 * Un paiement en XOF par Wave ou Orange Money demandera une passerelle locale.
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent.
 *
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/setup_paiement_demo.php --apply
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

const URDFS_PAY_ACCOUNT = 'URDFS (démonstration)';
const URDFS_PAY_COURSE = 'MOOC-IAGEN-DEMO';
const URDFS_PAY_COST = 40;
const URDFS_PAY_CURRENCY = 'EUR';

// 1. Inscription avec paiement et passerelle PayPal, au niveau du site.
$enrols = explode(',', $CFG->enrol_plugins_enabled);
echo "Inscription avec paiement : " . (in_array('fee', $enrols) ? "deja activee" : "a activer") . ".\n";
$gateways = array_filter(explode(',', $CFG->paygw_plugins_sortorder ?? ''));
echo "Passerelle PayPal : " . (in_array('paypal', $gateways) ? "deja activee" : "a activer") . ".\n";

$account = $DB->get_record('payment_accounts', ['name' => URDFS_PAY_ACCOUNT]);
echo "Compte de paiement « " . URDFS_PAY_ACCOUNT . " » : " . ($account ? "existe deja" : "a creer") . ".\n";

$course = $DB->get_record('course', ['shortname' => URDFS_PAY_COURSE]);
echo "Cours " . URDFS_PAY_COURSE . " : " . ($course ? "existe deja" : "a creer dans Formations continues") . ".\n";

if (!$apply) {
    exit(0);
}

if (!in_array('fee', $enrols)) {
    \core\plugininfo\enrol::enable_plugin('fee', 1);
}
if (!in_array('paypal', $gateways)) {
    \core\plugininfo\paygw::enable_plugin('paypal', 1);
}

// 2. Compte de paiement, avec PayPal enregistre mais desactive (identifiants a saisir).
if (!$account) {
    $account = \core_payment\helper::save_payment_account((object) [
        'name' => URDFS_PAY_ACCOUNT,
        'idnumber' => 'urdfs-demo',
        'enabled' => 1,
    ]);
    \core_payment\helper::save_payment_gateway((object) [
        'accountid' => $account->get('id'),
        'gateway' => 'paypal',
        'enabled' => 0,
        'config' => json_encode(['brandname' => 'Université Rose Dieng', 'environment' => 'sandbox']),
    ]);
    $account = $DB->get_record('payment_accounts', ['name' => URDFS_PAY_ACCOUNT], '*', MUST_EXIST);
    echo "Compte de paiement cree (id {$account->id}), PayPal en attente des identifiants.\n";
}

// 3. MOOC payant de demonstration, inscription avec paiement.
if (!$course) {
    $category = $DB->get_record('course_categories', ['name' => 'Formations continues', 'parent' => 0], '*', MUST_EXIST);
    $course = create_course((object) [
        'category' => $category->id,
        'fullname' => 'MOOC - Introduction à l\'IA générative',
        'shortname' => URDFS_PAY_COURSE,
        'summary' => '<p>Cours en ligne ouvert, payant : comprendre et utiliser l\'IA générative au quotidien. '
            . 'Démonstration de l\'inscription avec paiement.</p>',
        'summaryformat' => FORMAT_HTML,
        'format' => 'topics',
        'numsections' => 4,
        'visible' => 1,
        'enablecompletion' => 1,
    ]);
    $plugin = enrol_get_plugin('fee');
    $plugin->add_instance($course, [
        'name' => 'Accès au MOOC',
        'cost' => URDFS_PAY_COST,
        'currency' => URDFS_PAY_CURRENCY,
        'customint1' => $account->id,
        'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST),
        'status' => ENROL_INSTANCE_ENABLED,
    ]);
    echo "Cours cree (id {$course->id}) : " . URDFS_PAY_COST . ' ' . URDFS_PAY_CURRENCY . ".\n";
}

echo "Page d'inscription : $CFG->wwwroot/enrol/index.php?id={$course->id}\n";

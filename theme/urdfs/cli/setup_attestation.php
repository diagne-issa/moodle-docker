<?php
/**
 * URDFS - cree le MODELE D'ATTESTATION de site « Attestation URDFS ».
 *
 * Modele du plugin Certificat personnalise (mod_customcert), au niveau du site :
 * chaque cours le charge depuis son activite (Modifier le certificat ->
 * Charger un modele) au lieu de composer son attestation a partir de zero.
 *
 * Page A4 paysage aux couleurs de la charte : cadre bleu, logo URDFS, nom de
 * l'etudiant, intitule du cours, date de delivrance, code et QR code de
 * verification. Les positions sont en millimetres et s'ajustent ensuite depuis
 * l'interface (Administration du site -> Plugins -> Certificat personnalise ->
 * Gerer les modeles).
 *
 * Par defaut : SIMULATION. Ajouter --apply pour executer. Idempotent : si un
 * modele de site de ce nom existe deja, le script ne fait rien.
 *
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/setup_attestation.php --apply
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false], ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

const URDFS_TEMPLATE_NAME = 'Attestation URDFS';
const URDFS_BLUE = '#143876';
const URDFS_GREEN = '#06843c';
const URDFS_TEXT = '#172033';
const URDFS_MUTED = '#5b6779';

$systemcontext = context_system::instance();

if ($DB->record_exists('customcert_templates', ['name' => URDFS_TEMPLATE_NAME, 'contextid' => $systemcontext->id])) {
    echo "Modele « " . URDFS_TEMPLATE_NAME . " » : existe deja, rien a faire.\n";
    exit(0);
}
echo "Modele « " . URDFS_TEMPLATE_NAME . " » : absent -> creation.\n";

// Logo du theme, depose dans les images du plugin au niveau du site (comme un
// envoi par « Televerser une image ») pour que l'element Image le retrouve.
$logopath = $CFG->dirroot . '/theme/urdfs/pix/logo.png';
if (!is_readable($logopath)) {
    cli_error("Logo introuvable : $logopath");
}
$logofile = [
    'contextid' => $systemcontext->id,
    'component' => 'mod_customcert',
    'filearea' => 'image',
    'itemid' => 0,
    'filepath' => '/',
    'filename' => 'urdfs-logo.png',
];

if (!$apply) {
    echo "Logo : depot de urdfs-logo.png dans les images du site (mod_customcert).\n";
    echo "Page : A4 paysage, 11 elements (cadre, logo, titre, textes, nom, cours, date, signature, QR code, code).\n";
    exit(0);
}

$fs = get_file_storage();
$logo = $fs->get_file(...array_values($logofile))
    ?: $fs->create_file_from_pathname($logofile, $logopath);
echo "Logo : urdfs-logo.png (fichier {$logo->get_id()}).\n";

$template = \mod_customcert\template::create(URDFS_TEMPLATE_NAME, $systemcontext->id);

// La page est creee en A4 portrait : passage en paysage, marges de 15 mm.
$pageid = $template->add_page(false);
$DB->update_record('customcert_pages', (object) [
    'id' => $pageid,
    'width' => 297,
    'height' => 210,
    'leftmargin' => 15,
    'rightmargin' => 15,
    'timemodified' => time(),
]);

// Centre horizontal de la page : les textes y sont centres (point de reference
// « haut centre »), la largeur limitant les lignes trop longues.
$center = 148;
$topcenter = \mod_customcert\element_helper::CUSTOMCERT_REF_POINT_TOPCENTER;
$topleft = \mod_customcert\element_helper::CUSTOMCERT_REF_POINT_TOPLEFT;

$elements = [
    ['Cadre', 'border', '2', ['colour' => URDFS_BLUE]],
    ['Logo URDFS', 'image', json_encode([
        'width' => 70,
        'height' => 0,
        'contextid' => $logo->get_contextid(),
        'filearea' => $logo->get_filearea(),
        'itemid' => $logo->get_itemid(),
        'filepath' => $logo->get_filepath(),
        'filename' => $logo->get_filename(),
    ]), ['posx' => 113, 'posy' => 18, 'refpoint' => $topleft]],
    ['Titre', 'text', 'ATTESTATION DE SUIVI',
        ['font' => 'freesansb', 'fontsize' => 26, 'colour' => URDFS_BLUE, 'posy' => 48]],
    ['Mention', 'text', 'Décernée à',
        ['fontsize' => 14, 'colour' => URDFS_MUTED, 'posy' => 70]],
    ['Nom de l\'étudiant', 'studentname', null,
        ['font' => 'freesansb', 'fontsize' => 28, 'colour' => URDFS_TEXT, 'posy' => 80]],
    ['Objet', 'text', 'pour avoir suivi avec succès l\'enseignement',
        ['fontsize' => 14, 'colour' => URDFS_MUTED, 'posy' => 100]],
    ['Intitulé du cours', 'coursename', '2',
        ['font' => 'freesansb', 'fontsize' => 18, 'colour' => URDFS_GREEN, 'posy' => 110]],
    ['Date de délivrance', 'date', json_encode(['dateitem' => '-1', 'dateformat' => 'strftimedate']),
        ['fontsize' => 13, 'colour' => URDFS_TEXT, 'posy' => 132]],
    ['Signature', 'text', 'Le responsable pédagogique',
        ['fontsize' => 12, 'colour' => URDFS_MUTED, 'posx' => 30, 'posy' => 160, 'refpoint' => $topleft,
            'alignment' => 'L']],
    ['QR code de vérification', 'qrcode', json_encode(['width' => 28, 'height' => 28]),
        ['posx' => 237, 'posy' => 150, 'refpoint' => $topleft]],
    ['Code de vérification', 'code', null,
        ['fontsize' => 9, 'colour' => URDFS_MUTED, 'posx' => 251, 'posy' => 180]],
];

$sequence = 1;
foreach ($elements as [$name, $type, $data, $layout]) {
    $now = time();
    $DB->insert_record('customcert_elements', (object) ($layout + [
        'pageid' => $pageid,
        'name' => $name,
        'element' => $type,
        'data' => $data,
        'font' => 'freesans',
        'fontsize' => 12,
        'colour' => URDFS_TEXT,
        'posx' => $center,
        'posy' => 0,
        'width' => 250,
        'refpoint' => $topcenter,
        'alignment' => 'C',
        'sequence' => $sequence++,
        'timecreated' => $now,
        'timemodified' => $now,
    ]));
    echo "Element : $name ($type).\n";
}

echo "Modele cree (id {$template->get_id()}). A ajuster et previsualiser dans : "
    . "$CFG->wwwroot/mod/customcert/manage_templates.php\n";

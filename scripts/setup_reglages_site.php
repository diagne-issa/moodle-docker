<?php
/**
 * URDFS - Reglages generaux du site.
 *
 * Regroupe les options globales qui ne relevent d'aucun autre script,
 * pour qu'aucune ne soit saisie a la main dans l'interface.
 *
 * Le point principal : DESACTIVER le mode concepteur de theme. Ce mode
 * recompile le CSS a chaque page et desactive tous les caches. Il est
 * utile pendant le developpement du theme, il divise la vitesse du site
 * par plusieurs le reste du temps.
 *
 * Contrepartie a connaitre : une fois desactive, une modification du
 * SCSS n'apparait plus tant qu'on n'a pas purge les caches.
 *   docker compose exec -u www-data moodle php admin/cli/purge_caches.php
 *
 * Idempotent.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/setup_reglages_site.php | docker compose exec -T -u www-data moodle php
 *
 * Pour repasser en mode developpement du theme :
 *   cat scripts/setup_reglages_site.php | \
 *     docker compose exec -T -e MODE_THEME=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $CFG;

$modetheme = getenv('MODE_THEME') === '1';

$reglages = [
    // Performance. 0 en usage normal, 1 seulement pendant le travail
    // sur le SCSS.
    'themedesignermode' => $modetheme ? 1 : 0,

    // Caches d'agregation : le pendant du reglage precedent.
    'cachejs'           => 1,

    // L'application mobile Moodle exige une adresse publique en HTTPS.
    // On laisse le service ferme tant que la plateforme est locale :
    // l'activer maintenant n'apporterait rien et ouvrirait une API.
    'enablemobilewebservice' => 0,

    // --- LANGUE -----------------------------------------------------
    // La plateforme est proposee en francais et en anglais : le
    // selecteur de langue apparait dans l'en-tete public et dans le menu
    // utilisateur. « langlist » limite le choix a ces deux langues (le
    // paquet fr_wp, installe par dependance, n'est pas propose).
    // L'anglais est fourni avec Moodle : aucun paquet a telecharger.
    'langmenu'          => 1,
    'langlist'          => 'fr,en',

    // --- NOTATION ---------------------------------------------------
    // « gradepointmax » plafonne la note maximale qu'un enseignant peut
    // saisir sur une activite. Tant qu'il vaut 10, un devoir note sur 20
    // est refuse. On le porte a 100 : c'est un plafond, pas une valeur
    // imposee, et il laisse la place aux notations sur 20 comme sur 100.
    'gradepointmax'     => 100,

    // Valeur proposee par defaut a la creation d'une activite notee.
    // 20 correspond a l'usage au Senegal et en France.
    'gradepointdefault' => 20,

    // --- VIE PRIVEE DES ETUDIANTS -----------------------------------
    // Champs masques dans la liste des participants et sur les profils.
    // Un etudiant n'a pas a savoir quand ses camarades se sont connectes
    // pour la derniere fois, ni depuis quelle adresse.
    //
    // Le personnel continue de les voir : la capability
    // « moodle/course:viewhiddenuserfields » leve ce masquage, et elle
    // est accordee au technopedagogue, au responsable pedagogique et a
    // l'enseignant. C'est donc une regle de discretion entre etudiants,
    // pas une perte d'information pour le suivi.
    'hiddenuserfields'  => 'firstaccess,lastaccess,lastip',
];

// =====================================================================
// METHODES D'INSCRIPTION PAR DEFAUT SUR LES NOUVEAUX COURS
//
// Deux corrections de fond :
//   - « Inscriptions manuelles » doit etre ajoutee a chaque nouveau
//     cours. C'est elle qui fait apparaitre le bouton « Inscrire des
//     utilisateurs », indispensable pour affecter un enseignant.
//   - « Auto-inscription » ne doit PAS l'etre. Sans cle, elle permet a
//     n'importe quel compte connecte de rejoindre le cours seul, ce qui
//     contredit toute l'architecture par cohortes.
// =====================================================================
$plugins = array_filter(explode(',', (string) get_config('moodle', 'enrol_plugins_enabled')));
if (!in_array('manual', $plugins, true)) {
    $plugins[] = 'manual';
    set_config('enrol_plugins_enabled', implode(',', $plugins));
    echo "+ plugin d'inscription « manual » active.\n";
} else {
    echo "= plugin d'inscription « manual » deja active.\n";
}

$defauts = [
    ['enrol_manual', 'defaultenrol', 1],
    ['enrol_manual', 'status',       0],   // 0 = ENROL_INSTANCE_ENABLED
    ['enrol_self',   'defaultenrol', 0],
    ['enrol_guest',  'defaultenrol', 0],
];
foreach ($defauts as [$plugin, $nom, $valeur]) {
    $actuel = get_config($plugin, $nom);
    if ((string) $actuel === (string) $valeur) {
        echo "= $plugin/$nom : deja a « $valeur »\n";
        continue;
    }
    set_config($nom, $valeur, $plugin);
    echo "+ $plugin/$nom : « $actuel » -> « $valeur »\n";
}

foreach ($reglages as $nom => $valeur) {
    $actuel = get_config('moodle', $nom);
    if ((string) $actuel === (string) $valeur) {
        echo "= $nom : deja a « $valeur »\n";
        continue;
    }
    set_config($nom, $valeur);
    echo "+ $nom : « $actuel » -> « $valeur »\n";
}

purge_all_caches();

echo "\nOK. Reglages appliques.\n";
if ($modetheme) {
    echo "ATTENTION : mode concepteur de theme ACTIVE. Le site est lent.\n";
    echo "Relancer sans MODE_THEME=1 avant toute demonstration.\n";
} else {
    echo "Mode concepteur de theme desactive : le site retrouve sa vitesse.\n";
    echo "Penser a purger les caches apres chaque modification du SCSS.\n";
}

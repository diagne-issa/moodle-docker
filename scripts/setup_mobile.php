<?php
// This file is part of the URDFS Moodle deployment.

/**
 * URDFS - Application mobile Moodle (Android, iOS).
 *
 * L'application officielle « Moodle » se connecte à la plateforme si :
 *  - le service mobile est activé : il active aussi les services web, le
 *    protocole REST et le droit de l'utiliser pour les utilisateurs
 *    authentifiés (réglage Moodle « enablemobilewebservice ») ;
 *  - la connexion passe par le navigateur du téléphone : la connexion
 *    Google URDFS (OAuth2) refuse les navigateurs intégrés aux applications ;
 *  - l'application charge la feuille de style aux couleurs de l'URDFS
 *    (theme/urdfs/mobile/app.css).
 *
 * L'application ne joint la plateforme qu'à une adresse publique en HTTPS :
 * à tester sur la recette ou la production, pas sur moodle.localhost.
 *
 * Les notifications sur téléphone demandent d'inscrire le site sur
 * apps.moodle.com (compte gratuit) : étape manuelle, voir la documentation.
 *
 * Idempotent.
 *
 *   cat scripts/setup_mobile.php | docker compose exec -T -u www-data moodle php
 *
 * @package    urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/adminlib.php');

\core\session\manager::set_user(get_admin());

// Service mobile, avec ce qu'il entraîne (services web, REST, droit d'usage).
$service = new admin_setting_enablemobileservice('enablemobilewebservice', '', '', 0);
$service->write_setting(1);

// Connexion dans le navigateur du téléphone (2) : obligatoire avec Google.
set_config('typeoflogin', 2, 'tool_mobile');
set_config('forcedurlscheme', 'moodlemobile', 'tool_mobile');
// Couleurs URDFS dans l'application.
set_config('mobilecssurl', $CFG->wwwroot . '/theme/urdfs/mobile/app.css');
// Bannière « Ouvrir dans l'application » sur le site mobile : plus tard,
// quand l'application aura été essayée sur la recette.
set_config('enablesmartappbanners', 0, 'tool_mobile');

$ok = !empty($CFG->enablewebservices) && !empty($CFG->enablemobilewebservice)
    && in_array('rest', explode(',', (string) $CFG->webserviceprotocols), true);
echo 'Service mobile : ' . ($ok ? 'activé' : 'ERREUR') . "\n";
echo 'Connexion : navigateur du téléphone' . "\n";
echo 'Feuille de style : ' . get_config('core', 'mobilecssurl') . "\n";

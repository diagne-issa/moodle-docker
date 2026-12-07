<?php
/**
 * URDFS - Plateforme sans Keycloak : connexion par la page de Moodle.
 *
 * Dans le Hub, la plupart des comptes se connectaient par Keycloak (méthode
 * « oauth2 ») et n'ont pas de mot de passe Moodle. Sans Keycloak, ils ne
 * pourraient plus se connecter. Ce script :
 *   - passe ces comptes en comptes Moodle (méthode « manual ») : chacun
 *     définit son mot de passe par « Mot de passe oublié » (e-mail : le
 *     serveur SMTP doit être configuré, MOODLE_SMTP_HOSTS) ;
 *   - retire le bouton Keycloak (émetteur « URDFS ») de la page de connexion,
 *     sans supprimer l'émetteur : il se réactive avec setup_sso.php.
 * Les liens de connexion Keycloak (auth_oauth2_linked_login) sont gardés :
 * repasser un compte en « oauth2 » suffit pour revenir à Keycloak.
 *
 * Par défaut : SIMULATION. --apply pour exécuter. Idempotent.
 *
 *   docker compose exec -u www-data moodle php /opt/urdfs-scripts/sans_keycloak.php [--apply]
 *
 * @package    local_urdfs
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['apply' => false]);
$apply = !empty($options['apply']);

$users = $DB->count_records('user', ['auth' => 'oauth2', 'deleted' => 0]);
echo "Comptes Keycloak (oauth2) à passer en comptes Moodle : $users\n";
$issuer = $DB->get_record('oauth2_issuer', ['name' => 'URDFS']);
echo "Bouton Keycloak sur la page de connexion : " . ($issuer && (int) $issuer->showonloginpage !== 0 ? 'à retirer' : 'absent') . "\n";

if (!$apply) {
    echo "Simulation : ajoutez --apply pour appliquer.\n";
    exit(0);
}
$DB->set_field('user', 'auth', 'manual', ['auth' => 'oauth2', 'deleted' => 0]);
if ($issuer) {
    // 0 = service seulement : l'émetteur reste configuré mais n'apparaît plus.
    $DB->set_field('oauth2_issuer', 'showonloginpage', 0, ['id' => $issuer->id]);
}
// Mot de passe oublié par la page de Moodle (et non le lien du Hub).
set_config('forgottenpasswordurl', '');
purge_all_caches();
echo "Appliqué : $users compte(s) en connexion Moodle, bouton Keycloak retiré.\n";

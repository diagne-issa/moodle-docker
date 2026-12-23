<?php
/**
 * URDFS - Envoi d'un mail par Moodle : test du serveur SMTP, ou alerte de
 * supervision (supervision.sh).
 *
 *   docker compose exec -T -u www-data moodle php /opt/urdfs-scripts/test_mail.php --to=adresse@urdfs.edu.sn
 *   ... --to=adresse --sujet="Alerte" (texte dans la variable d'environnement MESSAGE)
 *
 * Affiche la configuration utilisée (serveur, sécurité, compte : jamais le mot
 * de passe), envoie le message et dit si le serveur l'a accepté.
 * --debug affiche le dialogue SMTP : il contient le mot de passe encodé en
 * base64, ne l'utiliser qu'en local et ne pas copier la sortie.
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

[$o] = cli_get_params(['to' => '', 'sujet' => '', 'debug' => false, 'help' => false], ['h' => 'help']);
if ($o['help'] || !validate_email($o['to'])) {
    echo "Usage : php test_mail.php --to=adresse [--sujet=texte] [--debug]\n";
    exit($o['help'] ? 0 : 2);
}

echo "Serveur SMTP     : " . ($CFG->smtphosts ?: '(aucun : fonction mail() de PHP)') . "\n";
echo "Sécurité         : " . ($CFG->smtpsecure ?: 'aucune') . "\n";
echo "Authentification : " . ($CFG->smtpauthtype ?? 'LOGIN') . ', compte ' . ($CFG->smtpuser ? s($CFG->smtpuser) : '(aucun)')
    . ', mot de passe ' . (!empty($CFG->smtppass) ? 'renseigné' : 'absent') . "\n";
echo "Expéditeur       : " . $CFG->noreplyaddress . "\n";
if (!empty($CFG->noemailever)) {
    echo "ATTENTION : \$CFG->noemailever est activé, aucun mail ne part.\n";
}
if ($o['debug']) {
    $CFG->debugsmtp = true;
}

$dest = (object) ['id' => -99, 'email' => $o['to'], 'firstname' => '', 'lastname' => $o['to'], 'username' => 'test-smtp',
    'mailformat' => 1, 'maildisplay' => 1, 'auth' => 'manual', 'suspended' => 0, 'deleted' => 0, 'emailstop' => 0,
    'firstnamephonetic' => '', 'lastnamephonetic' => '', 'middlename' => '', 'alternatename' => ''];
$sujet = $o['sujet'] ?: 'Test du serveur de messagerie - ' . format_string($SITE->shortname);
$texte = getenv('MESSAGE') ?: "Ce message de test a été envoyé par la plateforme " . $CFG->wwwroot . " le "
    . userdate(time()) . ".\nSi vous le lisez, l'envoi des notifications fonctionne.";

$t = microtime(true);
$html = implode('', array_map(fn($p) => '<p>' . nl2br(s(trim($p))) . '</p>', preg_split('/\n\s*\n/', trim($texte))));
$ok = email_to_user($dest, core_user::get_noreply_user(), $sujet, $texte, $html);
printf("%s (%.1f s)\n", $ok ? 'ENVOYÉ : le serveur a accepté le message.' : 'ÉCHEC : le message n\'a pas été accepté.', microtime(true) - $t);
exit($ok ? 0 : 1);

<?php
/**
 * URDFS - authentification unique via Keycloak (Hub URDFS).
 *
 * La connexion elle-meme est faite par le service OAuth 2 natif de Moodle
 * (auth_oauth2, emetteur « URDFS » cree par theme/urdfs/cli/setup_sso.php).
 * Ce plugin n'authentifie personne : il ajoute seulement les deux gestes
 * qu'auth_oauth2 ne fait pas.
 *
 *   - Connexion : la page /login/index.php renvoie directement vers la page
 *     de connexion du Hub (Keycloak). Le formulaire Moodle reste joignable
 *     en secours par /login/index.php?manuel=1 (compte administrateur local).
 *   - Deconnexion : un utilisateur connecte par le Hub est aussi deconnecte
 *     de Keycloak, sinon le bouton « Connexion » le reconnecterait aussitot.
 *
 * @package    auth_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/authlib.php');

/**
 * Plugin d'authentification URDFS.
 */
class auth_plugin_urdfs extends auth_plugin_base {

    /**
     * Constructeur.
     */
    public function __construct() {
        $this->authtype = 'urdfs';
        $this->config = get_config('auth_urdfs');
    }

    /**
     * N'authentifie jamais : la connexion passe par auth_oauth2.
     *
     * @param string $username
     * @param string $password
     * @return bool
     */
    public function user_login($username, $password) {
        return false;
    }

    /**
     * Les mots de passe sont geres par Keycloak.
     *
     * @return bool
     */
    public function is_internal() {
        return false;
    }

    /**
     * Pas de changement de mot de passe dans Moodle.
     *
     * @return bool
     */
    public function can_change_password() {
        return false;
    }

    /**
     * Emetteur OAuth 2 du Hub, s'il est configure et actif.
     *
     * @return \core\oauth2\issuer|null
     */
    protected function issuer(): ?\core\oauth2\issuer {
        $id = (int)($this->config->issuerid ?? 0);
        if (!$id || !is_enabled_auth('oauth2')) {
            return null;
        }
        $issuer = \core\oauth2\issuer::get_record(['id' => $id]);
        return ($issuer && $issuer->get('enabled') && $issuer->is_configured()) ? $issuer : null;
    }

    /**
     * Page de connexion : depart immediat vers la page de connexion du Hub.
     */
    public function loginpage_hook() {
        global $SESSION;

        // Secours, formulaire envoye, deja connecte, ou retour d'un echec
        // de connexion par le Hub (sans ce dernier garde-fou : boucle).
        if (optional_param('manuel', 0, PARAM_BOOL) || data_submitted()
                || (isloggedin() && !isguestuser()) || !empty($SESSION->loginerrormsg)) {
            return;
        }
        $issuer = $this->issuer();
        if (!$issuer) {
            return;
        }
        $wantsurl = !empty($SESSION->wantsurl) ? (new moodle_url($SESSION->wantsurl))->out_as_local_url(false) : '/my/';
        redirect(new moodle_url('/auth/oauth2/login.php', [
            'id' => $issuer->get('id'),
            'wantsurl' => $wantsurl,
            'sesskey' => sesskey(),
        ]));
    }

    /**
     * Deconnexion : fermer aussi la session Keycloak des comptes lies au Hub.
     */
    public function logoutpage_hook() {
        global $USER, $DB, $CFG, $redirect;

        $issuer = $this->issuer();
        if (!$issuer || empty($USER->id)
                || !$DB->record_exists('auth_oauth2_linked_login', ['userid' => $USER->id, 'issuerid' => $issuer->get('id')])) {
            return;
        }
        // Keycloak : <realm>/protocol/openid-connect/logout. Le client Moodle
        // est configure pour confirmer automatiquement la deconnexion.
        $redirect = (new moodle_url(rtrim($issuer->get('baseurl'), '/') . '/protocol/openid-connect/logout', [
            'client_id' => $issuer->get('clientid'),
            'post_logout_redirect_uri' => $CFG->wwwroot . '/',
        ]))->out(false);
    }
}

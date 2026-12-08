<?php
/**
 * Theme URDFS - mise en page des pages de connexion (pagelayout « login ») :
 * connexion, mot de passe oublié, changement de mot de passe, confirmation...
 *
 * Reprend la page de connexion du Hub (thème Keycloak urdfs-base / urdfs-moodle) :
 * en-tête (logo, nom de la plateforme, langue, mode clair/sombre), carte à gauche,
 * présentation de la plateforme à droite, pied de page. Ses feuilles de style
 * (theme/urdfs/login/*.css, copiées du thème Keycloak) ne sont chargées que sur
 * ces pages : le reste de Moodle n'est pas touché.
 *
 * @package    theme_urdfs
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

// Après connexion, on arrive sur son tableau de bord. Moodle renvoie à la page
// d'où l'on vient (referer) : depuis la vitrine (« /?redirect=0 » du logo,
// « /?lang=en »…), on restait sur l'accueil public. Ces adresses de l'accueil
// sont oubliées : Moodle suit alors la page d'accueil par défaut (tableau de bord).
global $SESSION;
if (!empty($SESSION->wantsurl)) {
    $path = (string) parse_url($SESSION->wantsurl, PHP_URL_PATH);
    $root = rtrim((string) parse_url($CFG->wwwroot, PHP_URL_PATH), '/');
    if (in_array($path, [$root, $root . '/', $root . '/index.php'], true)) {
        unset($SESSION->wantsurl);
    }
}

$assets = $CFG->wwwroot . '/theme/urdfs/login/';
$rev = (int) theme_get_revision();
$styles = '';
foreach (['variables', 'keycloak-base', 'login', 'plateforme', 'moodle'] as $sheet) {
    $styles .= '<link rel="stylesheet" href="' . $assets . $sheet . '.css?v=' . $rev . '">';
}

// Bascule de langue : un bouton qui propose l'autre langue (FR <-> EN), comme
// sur la connexion du Hub. Sans sélecteur de langue activé, pas de bouton.
$langtoggle = null;
$langs = get_string_manager()->get_list_of_translations();
$current = current_language();
if (!empty($CFG->langmenu) && count($langs) > 1) {
    $other = $current === 'en' ? 'fr' : 'en';
    if (isset($langs[$other])) {
        $url = new moodle_url($PAGE->url, ['lang' => $other]);
        $langtoggle = ['url' => $url->out(false), 'code' => strtoupper($other),
            'label' => theme_urdfs_str('login_switchlang', $langs[$other])];
    }
}

// En-tête de carte pour les pages autres que la connexion (mot de passe oublié,
// nouveau mot de passe...) : icône, titre de la page, sous-titre éventuel.
$panelheader = null;
if ($PAGE->pagetype !== 'login-index' && trim((string) $PAGE->title) !== '') {
    $recovery = in_array($PAGE->pagetype, ['login-forgot_password', 'login-set_password'], true);
    // Le titre de page se termine par « | nom du site » : on ne garde que le début.
    $title = trim(preg_split('/\s+\|\s+/u', (string) $PAGE->title)[0]);
    $panelheader = ['title' => $title, 'subtitle' => $recovery ? theme_urdfs_str('login_recoverysub') : ''];
}

$templatecontext = [
    'panelheader' => $panelheader,
    'sitename' => format_string($SITE->shortname, true, ['context' => context_course::instance(SITEID), 'escape' => false]),
    'output' => $OUTPUT,
    'bodyattributes' => $OUTPUT->body_attributes(['urdfs-login-layout']),
    'styles' => $styles,
    'logo' => $assets . 'logo.png?v=' . $rev,
    'homeurl' => $CFG->wwwroot . '/',
    'langtoggle' => $langtoggle,
    'supporturl' => (new moodle_url('/user/contactsitesupport.php'))->out(false),
    'websiteurl' => 'https://urdfs.sn',
    'year' => date('Y'),
];

echo $OUTPUT->render_from_template('theme_urdfs/login', $templatecontext);

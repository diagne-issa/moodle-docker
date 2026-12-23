<?php
// This file is part of the URDFS theme for Moodle.

namespace theme_urdfs\output;

/**
 * E-mails HTML : ajoute l'adresse du logo au modèle core/email_html (voir
 * templates/core/email_html.mustache). Utilisé par le rendu des pages
 * (core_renderer) et par celui de la ligne de commande (core_renderer_cli),
 * qui sert au cron, d'où partent la plupart des e-mails.
 *
 * L'image doit être joignable depuis Internet : par défaut celle du site, ou
 * MOODLE_MAIL_LOGO_URL (config.php) si le site n'est pas public.
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait logo_email {

    /**
     * @param string $templatename
     * @param array|\stdClass $context
     * @return string
     */
    public function render_from_template($templatename, $context) {
        global $CFG;
        if ($templatename === 'core/email_html') {
            $context = (array) $context;
            $context['urdfslogo'] = !empty($CFG->urdfsmaillogo) ? $CFG->urdfsmaillogo
                : $CFG->wwwroot . '/theme/urdfs/pix/logo-mail.png';
        }
        return parent::render_from_template($templatename, $context);
    }
}

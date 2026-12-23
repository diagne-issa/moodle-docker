<?php
// This file is part of the URDFS theme for Moodle.

namespace theme_urdfs\output;

/**
 * Rendu en ligne de commande (cron, scripts) : logo dans les e-mails.
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class core_renderer_cli extends \core_renderer_cli {
    use logo_email;
}

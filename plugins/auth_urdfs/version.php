<?php
/**
 * URDFS - authentification unique via Keycloak (Hub URDFS).
 *
 * @package    auth_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->version   = 2026102800;
$plugin->requires  = 2024100700;
$plugin->component = 'auth_urdfs';
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.1.0';
$plugin->dependencies = ['auth_oauth2' => ANY_VERSION];

<?php
// This file is part of the URDFS local plugin for Moodle.

/**
 * Observateurs d'événements de local_urdfs.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Assistant IA visible sur toutes les pages pour chaque nouveau compte.
    ['eventname' => '\core\event\user_created', 'callback' => '\local_urdfs\observer::ia_partout'],
    // Pondération contrôle continu / examen des cours d'UE (classes/ponderation.php).
    ['eventname' => '\core\event\course_created', 'callback' => '\local_urdfs\observer::cours_cree'],
    ['eventname' => '\core\event\course_module_created', 'callback' => '\local_urdfs\observer::activite_creee'],
    ['eventname' => '\core\event\course_module_updated', 'callback' => '\local_urdfs\observer::activite_creee'],
];

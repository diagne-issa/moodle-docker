<?php
/**
 * Outils URDFS : fonctions propres à la plateforme qui ne relèvent pas du
 * thème. Aujourd'hui : le rappel envoyé aux étudiants et aux enseignants
 * avant chaque séance de cours (séances du plugin Présence).
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_urdfs';
$plugin->version = 2026122203;
$plugin->requires = 2024100700; // Moodle 4.5.
$plugin->maturity = MATURITY_STABLE;
$plugin->release = '1.0';
$plugin->dependencies = ['mod_attendance' => ANY_VERSION];

<?php
// This file is part of the URDFS local plugin for Moodle.

/**
 * Capacités de local_urdfs.
 *
 * local/urdfs:administration : administration et scolarité (diplômes, demandes
 * de documents, fiches de vacations, signalements, sujets d'examen, suivi des
 * étudiant(e)s, assiduité de tout le site). Donnée au rôle Gestionnaire
 * (manager). Avant, ces écrans reconnaissaient l'administration à
 * moodle/site:viewreports, que le rôle Technopédagogue possède aussi.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/urdfs:administration' => [
        'riskbitmask' => RISK_PERSONAL | RISK_DATALOSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
];

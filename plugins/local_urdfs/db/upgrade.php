<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Mises à jour de la base de local_urdfs.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Applique les changements de schéma depuis la version $oldversion.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_urdfs_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112500) {
        // Volumes horaires et emploi du temps (LMS-057) : affectations des cours
        // aux intervenant(e)s, créneaux de l'emploi du temps.
        foreach (['local_urdfs_affectation', 'local_urdfs_creneau'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026112500, 'local', 'urdfs');
    }

    if ($oldversion < 2026120800) {
        // Emploi du temps : salles, cours en ligne ou hybrides (lien de visio),
        // adresses de diffusion des classes (invitations d'agenda).
        foreach (['local_urdfs_salle', 'local_urdfs_diffusion'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        $table = new xmldb_table('local_urdfs_creneau');
        foreach ([
            new xmldb_field('mode', XMLDB_TYPE_CHAR, '12', null, XMLDB_NOTNULL, null, 'presentiel', 'type'),
            new xmldb_field('salleid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'mode'),
            new xmldb_field('lien', XMLDB_TYPE_TEXT, null, null, null, null, null, 'salleid'),
            new xmldb_field('sequence', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lien'),
        ] as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026120800, 'local', 'urdfs');
    }

    if ($oldversion < 2026120900) {
        // Réclamations : périodes de réclamation de notes, réclamations des étudiants.
        foreach (['local_urdfs_reclam_campagne', 'local_urdfs_reclamation'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026120900, 'local', 'urdfs');
    }

    if ($oldversion < 2026121300) {
        // Podcasts : épisodes audio et écoutes.
        foreach (['local_urdfs_podcast', 'local_urdfs_podcast_ecoute'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121300, 'local', 'urdfs');
    }

    if ($oldversion < 2026121600) {
        // Fiches de vacations signées par les intervenant(e)s.
        if (!$dbman->table_exists('local_urdfs_fiche')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_urdfs_fiche');
        }
        upgrade_plugin_savepoint(true, 2026121600, 'local', 'urdfs');
    }

    if ($oldversion < 2026122200) {
        // Justificatifs d'absence ou de retard des étudiant(e)s.
        if (!$dbman->table_exists('local_urdfs_justif')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_urdfs_justif');
        }
        upgrade_plugin_savepoint(true, 2026122200, 'local', 'urdfs');
    }

    if ($oldversion < 2026122201) {
        // Seuils d'absences : avertissements et alertes déjà envoyés.
        if (!$dbman->table_exists('local_urdfs_abs_alerte')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_urdfs_abs_alerte');
        }
        upgrade_plugin_savepoint(true, 2026122201, 'local', 'urdfs');
    }

    if ($oldversion < 2026122202) {
        // Fiches de vacations : circuit de validation et de paiement.
        $table = new xmldb_table('local_urdfs_fiche');
        $fields = [
            new xmldb_field('categories', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'timecreated'),
            new xmldb_field('statut', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'signee', 'categories'),
            new xmldb_field('motif', XMLDB_TYPE_TEXT, null, null, null, null, null, 'statut'),
            new xmldb_field('validepar', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'motif'),
            new xmldb_field('timevalide', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'validepar'),
            new xmldb_field('payepar', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timevalide'),
            new xmldb_field('timepaye', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'payepar'),
            new xmldb_field('refpaiement', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'timepaye'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026122202, 'local', 'urdfs');
    }

    if ($oldversion < 2026122203) {
        // Évaluation des enseignements : campagnes, participations, réponses anonymes.
        foreach (['local_urdfs_eval_campagne', 'local_urdfs_eval_particip', 'local_urdfs_eval_reponse'] as $t) {
            if (!$dbman->table_exists($t)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $t);
            }
        }
        upgrade_plugin_savepoint(true, 2026122203, 'local', 'urdfs');
    }

    if ($oldversion < 2026122204) {
        // Examens (sessions, épreuves, convocations) et jurys de délibération.
        foreach (['local_urdfs_exam_session', 'local_urdfs_exam_epreuve', 'local_urdfs_jury', 'local_urdfs_jury_decision'] as $t) {
            if (!$dbman->table_exists($t)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $t);
            }
        }
        upgrade_plugin_savepoint(true, 2026122204, 'local', 'urdfs');
    }

    if ($oldversion < 2026122205) {
        // Places d'examen, demandes de documents, stages et mémoires.
        foreach (['local_urdfs_exam_place', 'local_urdfs_demande', 'local_urdfs_stage'] as $t) {
            if (!$dbman->table_exists($t)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $t);
            }
        }
        upgrade_plugin_savepoint(true, 2026122205, 'local', 'urdfs');
    }

    if ($oldversion < 2026122206) {
        // Sujets d'examen (validation), validation des notes, reports de séances, disponibilités.
        $table = new xmldb_table('local_urdfs_exam_epreuve');
        foreach ([new xmldb_field('sujetvalide', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'eventid'),
                new xmldb_field('sujetvalidepar', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'sujetvalide')] as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach (['local_urdfs_exam_valid', 'local_urdfs_report', 'local_urdfs_dispo'] as $t) {
            if (!$dbman->table_exists($t)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $t);
            }
        }
        upgrade_plugin_savepoint(true, 2026122206, 'local', 'urdfs');
    }

    if ($oldversion < 2026122207) {
        // Contrats pédagogiques et registre des diplômes.
        foreach (['local_urdfs_contrat', 'local_urdfs_diplome'] as $t) {
            if (!$dbman->table_exists($t)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $t);
            }
        }
        upgrade_plugin_savepoint(true, 2026122207, 'local', 'urdfs');
    }

    if ($oldversion < 2026122208) {
        // Suivi par les tuteurs, contrôle qualité des cours, signalements des responsables de classe.
        foreach (['local_urdfs_suivi', 'local_urdfs_qualite', 'local_urdfs_signalement'] as $t) {
            if (!$dbman->table_exists($t)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $t);
            }
        }
        upgrade_plugin_savepoint(true, 2026122208, 'local', 'urdfs');
    }

    if ($oldversion < 2026122211) {
        // local/urdfs:administration (db/access.php) : le rôle Technopédagogue, créé
        // sur l'archetype manager, la reçoit d'office ; il ne doit pas l'avoir.
        if ($role = $DB->get_record('role', ['shortname' => 'technopedagogue'])) {
            unassign_capability('local/urdfs:administration', $role->id, context_system::instance()->id);
        }
        upgrade_plugin_savepoint(true, 2026122211, 'local', 'urdfs');
    }

    if ($oldversion < 2026122212) {
        // Documents délivrés une seule fois, puis duplicatas sur demande.
        if (!$dbman->table_exists('local_urdfs_delivrance')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_urdfs_delivrance');
        }
        $table = new xmldb_table('local_urdfs_demande');
        $field = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'type');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026122212, 'local', 'urdfs');
    }

    return true;
}

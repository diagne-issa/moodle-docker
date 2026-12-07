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

    return true;
}

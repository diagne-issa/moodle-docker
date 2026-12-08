<?php
/**
 * URDFS - fonctions de rappel Moodle du plugin.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

/**
 * Pièces jointes des réclamations : visibles par l'auteur·rice et par qui la traite.
 */
function local_urdfs_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;
    if ($context->contextlevel != CONTEXT_SYSTEM || $filearea !== 'reclamation') {
        return false;
    }
    require_login(null, false);
    $itemid = (int) array_shift($args);
    $r = $DB->get_record('local_urdfs_reclamation', ['id' => $itemid]);
    if (!$r || !\local_urdfs\reclamation::peut_voir($r)) {
        return false;
    }
    $filename = array_pop($args);
    $file = get_file_storage()->get_file($context->id, 'local_urdfs', 'reclamation', $itemid, '/', $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
}

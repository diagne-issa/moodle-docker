<?php
/**
 * URDFS - fonctions de rappel Moodle du plugin.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

/**
 * Pièces jointes des réclamations (visibles par l'auteur·rice et par qui la traite)
 * et fichiers audio des podcasts (visibles par qui peut écouter l'épisode).
 */
function local_urdfs_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;
    if ($context->contextlevel != CONTEXT_SYSTEM
            || !in_array($filearea, ['reclamation', 'podcast', 'fiche', 'justif', 'demande', 'stage', 'sujet'], true)) {
        return false;
    }
    require_login(null, false);
    $itemid = (int) array_shift($args);
    if ($filearea === 'sujet') {
        // Sujet et corrigé d'examen : confidentiels (enseignant(e)s du cours, responsable, administration).
        $e = $DB->get_record('local_urdfs_exam_epreuve', ['id' => $itemid]);
        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        $file = $e && \local_urdfs\examen::peut_voir_sujet($e)
            ? get_file_storage()->get_file($context->id, 'local_urdfs', 'sujet', $itemid, $filepath, $filename) : null;
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    if ($filearea === 'demande' || $filearea === 'stage') {
        // Document d'une demande (l'étudiant(e) et la scolarité) ; convention ou rapport de stage
        // (l'étudiant(e), l'encadrant(e), le responsable de la formation, l'administration).
        $table = $filearea === 'demande' ? 'local_urdfs_demande' : 'local_urdfs_stage';
        $rec = $DB->get_record($table, ['id' => $itemid]);
        $ok = $rec && ($filearea === 'demande' ? \local_urdfs\demande::peut_voir($rec) : \local_urdfs\stage::peut_voir($rec));
        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        $file = $ok ? get_file_storage()->get_file($context->id, 'local_urdfs', $filearea, $itemid, $filepath, $filename) : null;
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    if ($filearea === 'fiche') {
        // Fiche de vacations signée : son intervenant(e) et ceux qui consultent les fiches.
        $f = $DB->get_record('local_urdfs_fiche', ['id' => $itemid]);
        if (!$f || !\local_urdfs\fiche::peut_voir($f)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'local_urdfs', 'fiche', $itemid, '/', array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
    }
    if ($filearea === 'justif') {
        // Preuve jointe à un justificatif d'absence : son auteur(e) et qui le traite.
        $j = $DB->get_record('local_urdfs_justif', ['id' => $itemid]);
        if (!$j || !\local_urdfs\justificatif::peut_voir($j)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'local_urdfs', 'justif', $itemid, '/', array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
    }
    if ($filearea === 'podcast') {
        // Épisode de podcast : écoute en continu (avec reprise de lecture) ou téléchargement.
        $p = $DB->get_record('local_urdfs_podcast', ['id' => $itemid]);
        if (!$p || isguestuser() || !\local_urdfs\podcast::peut_ecouter($p)) {
            return false;
        }
        $file = get_file_storage()->get_file($context->id, 'local_urdfs', 'podcast', $itemid, '/', array_pop($args));
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
    }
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

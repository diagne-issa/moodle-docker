<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Pièces jointes du plugin (contexte système, une zone par usage, élément = id).
 *
 * @package    local_urdfs
 */
class pj {

    /** Extensions acceptées par défaut. */
    const EXT = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'odt'];
    /** Taille maximale par fichier (octets). */
    const TAILLE = 10 * 1024 * 1024;

    /** Fichiers d'une zone et d'un élément (dossier facultatif). */
    public static function fichiers(string $area, int $id, string $path = '/'): array {
        $fs = get_file_storage();
        $files = $fs->get_area_files(\context_system::instance()->id, 'local_urdfs', $area, $id, 'filename', false);
        return array_values(array_filter($files, fn($f) => $f->get_filepath() === $path));
    }

    /** URL de téléchargement. */
    public static function url(\stored_file $f): \moodle_url {
        return \moodle_url::make_pluginfile_url($f->get_contextid(), 'local_urdfs', $f->get_filearea(), $f->get_itemid(),
            $f->get_filepath(), $f->get_filename(), true);
    }

    /** Liens de téléchargement (HTML). */
    public static function liens(string $area, int $id, string $path = '/'): string {
        $out = [];
        foreach (self::fichiers($area, $id, $path) as $f) {
            $out[] = '<a class="urdfs-pj" href="' . self::url($f)->out() . '"><i class="fa-solid fa-paperclip me-1" aria-hidden="true"></i>'
                . s($f->get_filename()) . '</a>';
        }
        return implode(' ', $out);
    }

    /**
     * Enregistre le fichier envoyé ($_FILES[$field], un seul). Remplace les
     * fichiers existants du dossier si $remplacer.
     *
     * @return string|null clé d'erreur (theme_urdfs), ou null
     */
    public static function joindre(string $area, int $id, string $field, string $path = '/', bool $remplacer = true): ?string {
        if (empty($_FILES[$field]['name']) || is_array($_FILES[$field]['name'])
                || (int) $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $name = clean_filename($_FILES[$field]['name']);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ((int) $_FILES[$field]['error'] !== UPLOAD_ERR_OK || $_FILES[$field]['size'] > self::TAILLE) {
            return 'pj_err_taille';
        }
        if (!in_array($ext, self::EXT, true)) {
            return 'pj_err_type';
        }
        $tmp = $_FILES[$field]['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            return 'pj_err_taille';
        }
        if ($remplacer) {
            foreach (self::fichiers($area, $id, $path) as $f) {
                $f->delete();
            }
        }
        $ctx = \context_system::instance();
        get_file_storage()->create_file_from_pathname(['contextid' => $ctx->id, 'component' => 'local_urdfs', 'filearea' => $area,
            'itemid' => $id, 'filepath' => $path, 'filename' => $name], $tmp);
        return null;
    }

    /** Supprime tous les fichiers d'un élément. */
    public static function supprimer(string $area, int $id): void {
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'local_urdfs', $area, $id);
    }
}

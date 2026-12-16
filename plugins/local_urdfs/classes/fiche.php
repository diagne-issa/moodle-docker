<?php
/**
 * URDFS - fiches de vacations signées.
 *
 * La fiche de vacations se calcule à partir des cahiers de texte
 * (theme/urdfs/heures.php). L'intervenant(e) la vérifie, la signe en dessinant
 * sa signature, et l'enregistre : elle devient un PDF signé, conservé dans les
 * fichiers de Moodle (zone « fiche »), qu'on peut revoir et télécharger.
 *
 * @package    local_urdfs
 */
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

class fiche {

    /** Taille maximale de l'image de signature reçue (octets). */
    const SIGNATURE_MAX = 400 * 1024;

    /** Qui peut voir une fiche signée : son intervenant(e), l'administration, le responsable pédagogique. */
    public static function peut_voir(\stdClass $f): bool {
        global $CFG, $USER;
        if ((int) $f->userid === (int) $USER->id || has_capability('moodle/site:viewreports', \context_system::instance())) {
            return true;
        }
        require_once($CFG->dirroot . '/theme/urdfs/lib.php');
        return function_exists('theme_urdfs_is_responsable') && theme_urdfs_is_responsable();
    }

    /**
     * Image PNG d'une signature dessinée (adresse « data:image/png;base64,… »).
     *
     * @return string|null contenu PNG, ou null si absent, trop gros ou illisible
     */
    public static function signature(string $dataurl): ?string {
        if (!preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~', trim($dataurl), $m)) {
            return null;
        }
        $png = base64_decode($m[1], true);
        if ($png === false || strlen($png) > self::SIGNATURE_MAX) {
            return null;
        }
        $info = @getimagesizefromstring($png);
        return ($info && $info[2] === IMAGETYPE_PNG && $info[0] >= 50 && $info[1] >= 20) ? $png : null;
    }

    /**
     * Enregistre une fiche signée et son PDF.
     *
     * @return int identifiant de la fiche
     */
    public static function enregistrer(int $userid, int $from, int $to, float $heures, int $seances, string $formation,
            string $pdf, string $filename): int {
        global $DB;
        $id = $DB->insert_record('local_urdfs_fiche', (object) ['userid' => $userid, 'datefrom' => $from, 'dateto' => $to,
            'heures' => $heures, 'seances' => $seances, 'formation' => $formation, 'timecreated' => time()]);
        get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_urdfs', 'filearea' => 'fiche', 'itemid' => $id, 'filepath' => '/',
            'filename' => clean_filename($filename), 'userid' => $userid], $pdf);
        return $id;
    }

    /**
     * Fiches signées, les plus récentes d'abord.
     *
     * @param int|null $userid un(e) intervenant(e), ou null pour toutes
     * @return array fiches, avec le nom de l'intervenant(e) (nom) et l'adresse du PDF (url)
     */
    public static function liste(?int $userid = null, int $limit = 100): array {
        global $DB;
        $where = $userid ? 'WHERE f.userid = :u' : '';
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $rows = $DB->get_records_sql("SELECT f.*, $userfields
                                        FROM {local_urdfs_fiche} f JOIN {user} u ON u.id = f.userid
                                      $where ORDER BY f.timecreated DESC, f.id DESC", ['u' => $userid], 0, $limit);
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        foreach ($rows as $f) {
            $f->nom = fullname($f);
            $f->url = null;
            foreach ($fs->get_area_files($ctx->id, 'local_urdfs', 'fiche', $f->id, 'id', false) as $file) {
                $f->url = \moodle_url::make_pluginfile_url($ctx->id, 'local_urdfs', 'fiche', $f->id, '/', $file->get_filename());
            }
        }
        return $rows;
    }
}

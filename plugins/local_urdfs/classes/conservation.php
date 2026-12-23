<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Conservation des données, purge et archivage de fin d'année.
 *
 * Règles (réglage local_urdfs/conserv_ans, 3 ans par défaut) : passé ce délai
 * après leur clôture, sont supprimés avec leurs fichiers les justificatifs
 * d'absence traités (pièces parfois médicales), les demandes de documents
 * closes, les demandes de report closes, les alertes d'absences et les places
 * d'examen. Les décisions de jury, diplômes et relevés ne sont jamais purgés.
 * Une tâche hebdomadaire applique ces règles ; l'administration peut voir ce qui
 * sera supprimé et lancer la purge, repérer les données de test et exporter les
 * résultats de l'année (archive CSV).
 *
 * @package    local_urdfs
 */
class conservation {

    /** Délai de conservation, en années. */
    public static function annees(): int {
        $n = (int) get_config('local_urdfs', 'conserv_ans');
        return $n > 0 ? $n : 3;
    }

    /** Date limite : ce qui est clos avant est purgé. */
    public static function limite(): int {
        return strtotime('-' . self::annees() . ' years');
    }

    /**
     * Règles : type => [table, condition SQL, paramètres, zone de fichiers ou null].
     */
    protected static function regles(): array {
        $l = self::limite();
        return [
            'justif' => ['local_urdfs_justif', "statut IN ('accepte', 'refuse') AND timemodified < :l", ['l' => $l], 'justif'],
            'demande' => ['local_urdfs_demande', "statut IN ('remise', 'rejetee', 'annulee') AND timemodified < :l", ['l' => $l], 'demande'],
            'report' => ['local_urdfs_report', "statut <> 'soumise' AND timemodified < :l", ['l' => $l], null],
            'alerte' => ['local_urdfs_abs_alerte', 'timecreated < :l', ['l' => $l], null],
            'place' => ['local_urdfs_exam_place', 'epreuveid IN (SELECT e.id FROM {local_urdfs_exam_epreuve} e WHERE e.timestart < :l)',
                ['l' => $l], null],
        ];
    }

    /** Nombre d'éléments à purger, par type. */
    public static function apercu(): array {
        global $DB;
        $out = [];
        foreach (self::regles() as $k => [$table, $where, $params]) {
            $out[$k] = $DB->count_records_select($table, $where, $params);
        }
        return $out;
    }

    /**
     * Purge.
     *
     * @return array type => nombre supprimé
     */
    public static function purger(): array {
        global $DB;
        $out = [];
        foreach (self::regles() as $k => [$table, $where, $params, $zone]) {
            $ids = $DB->get_fieldset_select($table, 'id', $where, $params);
            foreach ($zone ? $ids : [] as $id) {
                pj::supprimer($zone, (int) $id);
            }
            if ($ids) {
                $DB->delete_records_list($table, 'id', $ids);
            }
            $out[$k] = count($ids);
        }
        return $out;
    }

    /** Données de test repérées : sessions d'examen et activités de cours nommées « [TEST] ». */
    public static function donnees_test(): array {
        global $DB;
        $out = ['sessions' => $DB->get_records_select('local_urdfs_exam_session', $DB->sql_like('nom', ':n'), ['n' => '%[TEST]%'],
            'timecreated', 'id, nom, timecreated'), 'activites' => []];
        $modinfo = $DB->get_records_sql("SELECT cm.id, cm.course, m.name AS modname, cm.instance
                                           FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
                                          WHERE cm.deletioninprogress = 0 AND m.name IN ('assign', 'quiz', 'page', 'resource', 'forum')");
        foreach ($modinfo as $cm) {
            $nom = $DB->get_field($cm->modname, 'name', ['id' => $cm->instance]);
            if ($nom !== false && str_contains((string) $nom, '[TEST]')) {
                $cm->nom = $nom;
                $out['activites'][$cm->id] = $cm;
            }
        }
        return $out;
    }

    /** Lignes de l'archive des résultats : une par décision de jury. */
    public static function export_resultats(): array {
        global $DB;
        $rows = [];
        $sql = "SELECT d.id, u.idnumber, u.lastname, u.firstname, j.categoryid, j.session, j.timejury, j.statut,
                       d.moyenne, d.points, d.credits, d.acquis, d.decision, d.mention
                  FROM {local_urdfs_jury_decision} d
                  JOIN {local_urdfs_jury} j ON j.id = d.juryid
                  JOIN {user} u ON u.id = d.userid
              ORDER BY j.categoryid, j.timejury, u.lastname, u.firstname";
        foreach ($DB->get_records_sql($sql) as $r) {
            $rows[] = [$r->idnumber, $r->lastname, $r->firstname, reclamation::libelle_texte((int) $r->categoryid), $r->session,
                userdate((int) $r->timejury, '%d/%m/%Y'), $r->statut, $r->moyenne, $r->points, $r->credits, $r->acquis,
                get_string('jury_dec_' . $r->decision, 'theme_urdfs'),
                $r->mention ? get_string('jury_mention_' . $r->mention, 'theme_urdfs') : ''];
        }
        return $rows;
    }

    /**
     * Cellule CSV sans formule : un texte qui commence par =, +, -, @ (ou une
     * tabulation) est préfixé d'une apostrophe, pour qu'un tableur ne l'exécute pas.
     *
     * @param mixed $v
     * @return mixed
     */
    public static function csv_cellule($v) {
        return is_string($v) && !is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    }

    /** Ligne CSV sans formule. */
    public static function csv_ligne(array $row): array {
        return array_map([self::class, 'csv_cellule'], $row);
    }
}

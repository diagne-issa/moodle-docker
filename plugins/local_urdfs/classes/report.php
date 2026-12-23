<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Report ou annulation d'une séance de l'emploi du temps.
 *
 * - L'intervenant(e) demande, pour une de ses séances à venir, un report (nouvelle
 *   date et heure) ou une annulation, avec un motif.
 * - Le responsable pédagogique de la formation (ou l'administration) accepte ou
 *   refuse (réponse obligatoire en cas de refus).
 * - Acceptée : le créneau est déplacé (emploi::modifier) ou supprimé
 *   (emploi::supprimer) ; séance Présence, calendrier et invitations suivent ;
 *   les étudiant(e)s du cours et l'intervenant(e) sont prévenu(e)s.
 *
 * @package    local_urdfs
 */
class report {

    const TYPES = ['report', 'annulation'];

    /** Responsable de la formation du cours, ou administration. */
    public static function peut_traiter(int $courseid): bool {
        return is_siteadmin() || in_array(examen::formation_du_cours($courseid), reclamation::perimetre_responsable(), true);
    }

    /** Traite des demandes (au moins une formation). */
    public static function gestionnaire(): bool {
        return is_siteadmin() || (bool) reclamation::perimetre_responsable();
    }

    /** Séances à venir de l'intervenant(e), sans demande en attente. */
    public static function mes_seances(int $userid): array {
        global $DB;
        return $DB->get_records_sql("SELECT cr.*, c.fullname, c.shortname, c.idnumber
                                       FROM {local_urdfs_creneau} cr JOIN {course} c ON c.id = cr.courseid
                                      WHERE cr.userid = :u AND cr.timestart > :now
                                        AND NOT EXISTS (SELECT 1 FROM {local_urdfs_report} r
                                                         WHERE r.creneauid = cr.id AND r.statut = 'soumise')
                                   ORDER BY cr.timestart", ['u' => $userid, 'now' => time()], 0, 60);
    }

    /** Demandes, avec le cours et l'intervenant(e). */
    public static function liste(array $where, array $params = [], int $limit = 200): array {
        global $DB;
        $sql = "SELECT r.*, c.fullname, c.shortname, c.idnumber, u.firstname, u.lastname, u.firstnamephonetic,
                       u.lastnamephonetic, u.middlename, u.alternatename
                  FROM {local_urdfs_report} r
                  JOIN {course} c ON c.id = r.courseid
                  JOIN {user} u ON u.id = r.userid";
        return $DB->get_records_sql($sql . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.timecreated DESC',
            $params, 0, $limit);
    }

    /** Demandes à traiter par l'utilisateur. */
    public static function a_traiter(): array {
        return array_filter(self::liste(["r.statut = 'soumise'"]), fn($r) => self::peut_traiter((int) $r->courseid));
    }

    /**
     * L'intervenant(e) demande un report ou une annulation.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function demander(int $creneauid, string $type, int $nouveaudebut, string $motif): ?string {
        global $DB, $USER;
        $cr = $DB->get_record('local_urdfs_creneau', ['id' => $creneauid]);
        if (!$cr || (int) $cr->userid !== (int) $USER->id || (int) $cr->timestart <= time()) {
            return 'rep_err_seance';
        }
        if (!in_array($type, self::TYPES, true)) {
            return 'rep_err_type';
        }
        if (trim($motif) === '') {
            return 'rep_err_motif';
        }
        if ($type === 'report' && $nouveaudebut <= time()) {
            return 'rep_err_date';
        }
        if ($DB->record_exists('local_urdfs_report', ['creneauid' => $creneauid, 'statut' => 'soumise'])) {
            return 'rep_err_deja';
        }
        $r = (object) ['creneauid' => $cr->id, 'courseid' => $cr->courseid, 'userid' => $USER->id, 'type' => $type,
            'anciendebut' => $cr->timestart, 'duree' => $cr->duree, 'nouveaudebut' => $type === 'report' ? $nouveaudebut : 0,
            'motif' => trim($motif), 'statut' => 'soumise', 'handledby' => 0, 'timecreated' => time(), 'timemodified' => time()];
        $r->id = $DB->insert_record('local_urdfs_report', $r);
        foreach (stage::responsables(examen::formation_du_cours((int) $cr->courseid)) ?: array_keys(get_admins()) as $to) {
            self::notifier($r, (int) $to, 'demande', new \moodle_url('/theme/urdfs/reports.php'));
        }
        return null;
    }

    /** L'intervenant(e) retire sa demande. */
    public static function retirer(\stdClass $r): void {
        global $DB, $USER;
        if ((int) $r->userid === (int) $USER->id && $r->statut === 'soumise') {
            $DB->update_record('local_urdfs_report', (object) ['id' => $r->id, 'statut' => 'retiree', 'timemodified' => time()]);
        }
    }

    /**
     * Décision : acceptée (le créneau est déplacé ou supprimé) ou refusée.
     *
     * @return string|null clé d'erreur (theme_urdfs) ou message d'erreur de l'emploi du temps, ou null
     */
    public static function decider(\stdClass $r, bool $accepter, string $reponse): ?string {
        global $DB, $USER;
        if (!self::peut_traiter((int) $r->courseid) || $r->statut !== 'soumise') {
            return 'rep_err_droit';
        }
        if (!$accepter && trim($reponse) === '') {
            return 'rep_err_reponse';
        }
        if ($accepter) {
            $cr = $DB->get_record('local_urdfs_creneau', ['id' => $r->creneauid]);
            if (!$cr) {
                return 'rep_err_seance';
            }
            $err = $r->type === 'report'
                ? emploi::modifier((int) $cr->id, (int) $cr->userid, (int) $r->nouveaudebut, (int) $cr->duree, (string) $cr->type)
                : emploi::supprimer((int) $cr->id);
            if ($err !== null) {
                return $err;
            }
        }
        $DB->update_record('local_urdfs_report', (object) ['id' => $r->id, 'statut' => $accepter ? 'acceptee' : 'refusee',
            'reponse' => trim($reponse) ?: null, 'handledby' => $USER->id, 'timemodified' => time()]);
        $r = $DB->get_record('local_urdfs_report', ['id' => $r->id]);
        self::notifier($r, (int) $r->userid, $accepter ? 'acceptee' : 'refusee', new \moodle_url('/theme/urdfs/reports.php'));
        if ($accepter) {
            $url = new \moodle_url('/calendar/view.php', ['view' => 'month']);
            foreach (array_keys(examen::etudiants((int) $r->courseid)) as $to) {
                self::notifier($r, (int) $to, 'etudiants_' . $r->type, $url);
            }
        }
        return null;
    }

    /** Notification. */
    protected static function notifier(\stdClass $r, int $to, string $evenement, \moodle_url $url): void {
        global $DB;
        $course = $DB->get_record('course', ['id' => $r->courseid], 'id, fullname');
        $u = $DB->get_record('user', ['id' => $r->userid], 'id, firstname, lastname');
        $fmt = get_string('strftimedaydatetime', 'langconfig');
        $a = (object) ['cours' => $course ? format_string($course->fullname) : '', 'nom' => $u ? fullname($u) : '',
            'ancien' => userdate((int) $r->anciendebut, $fmt), 'nouveau' => $r->nouveaudebut ? userdate((int) $r->nouveaudebut, $fmt) : '',
            'motif' => (string) $r->motif, 'reponse' => (string) $r->reponse,
            'type' => get_string('rep_type_' . $r->type, 'theme_urdfs')];
        examen::envoyer('report', $to, get_string('rep_msg_' . $evenement . '_sujet', 'theme_urdfs', $a),
            get_string('rep_msg_' . $evenement, 'theme_urdfs', $a), $url);
    }
}

<?php
// This file is part of Moodle - http://moodle.org/

namespace local_urdfs;

/**
 * Volumes horaires, affectations et emploi du temps (LMS-057).
 *
 * - Volume d'un cours : champs de cours « Maquette » (urdfs_cm, urdfs_td, urdfs_tp,
 *   urdfs_tpe, urdfs_vht), remplis par theme/urdfs/cli/setup_volumes.php.
 * - Affectation : un cours confié à un(e) intervenant(e) avec un nombre d'heures
 *   (table local_urdfs_affectation). Un cours peut avoir plusieurs intervenant(e)s ;
 *   la somme des heures attribuées ne dépasse pas le volume total du cours.
 * - Créneau : une séance planifiée (date, heure, durée, type, intervenant(e)), table
 *   local_urdfs_creneau. Chaque créneau crée la séance du plugin Présence du
 *   cours (appel, calendrier, rappels). Un(e) intervenant(e) ne planifie pas plus
 *   que ses heures attribuées, ni deux créneaux en même temps.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class emploi {

    /** Types de séance proposés. */
    const TYPES = ['CM', 'TD', 'TP', 'TPE', 'Examen'];

    /** Écart toléré (secondes) pour rattacher une séance du cahier à un créneau. */
    const TOLERANCE = 45 * MINSECS;

    /**
     * Volumes horaires d'un cours (heures), d'après ses champs « Maquette ».
     *
     * @param int $courseid
     * @return array cm, td, tp, tpe, vht (null si absent)
     */
    public static function volumes(int $courseid): array {
        $out = ['cm' => null, 'td' => null, 'tp' => null, 'tpe' => null, 'vht' => null];
        try {
            $handler = \core_course\customfield\course_handler::create();
            foreach ($handler->get_instance_data($courseid, true) as $data) {
                $short = $data->get_field()->get('shortname');
                $key = substr($short, 6);
                if (str_starts_with($short, 'urdfs_') && array_key_exists($key, $out)) {
                    $value = $data->get_value();
                    $out[$key] = ($value === null || $value === '') ? null : (float) $value;
                }
            }
        } catch (\Throwable $e) {
            debugging('Volumes : ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $out;
    }

    /**
     * Affectations d'un cours, avec les heures planifiées de chacun(e).
     *
     * @param int $courseid
     * @return array userid => {id, userid, heures, planifie, nom}
     */
    public static function affectations(int $courseid): array {
        global $DB;
        $rows = $DB->get_records('local_urdfs_affectation', ['courseid' => $courseid], '', 'userid, id, heures');
        $planned = self::planifie_par_intervenant($courseid);
        $out = [];
        if ($rows) {
            $users = $DB->get_records_list('user', 'id', array_keys($rows), 'lastname, firstname');
            foreach ($users as $u) {
                $r = $rows[$u->id];
                $out[(int) $u->id] = (object) ['id' => (int) $r->id, 'userid' => (int) $u->id, 'heures' => (float) $r->heures,
                    'planifie' => $planned[$u->id] ?? 0.0, 'nom' => fullname($u)];
            }
        }
        return $out;
    }

    /**
     * Heures planifiées dans un cours, par intervenant(e).
     *
     * @param int $courseid
     * @return array userid => heures
     */
    public static function planifie_par_intervenant(int $courseid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records_sql("SELECT userid, SUM(duree) AS minutes FROM {local_urdfs_creneau}
                                        WHERE courseid = ? GROUP BY userid", [$courseid]) as $r) {
            $out[(int) $r->userid] = round($r->minutes / 60, 2);
        }
        return $out;
    }

    /**
     * Affecte un cours à un(e) intervenant(e), ou change ses heures. L'inscrit
     * comme enseignant(e) du cours s'il ne l'est pas encore.
     *
     * @param int $courseid
     * @param int $userid
     * @param float $heures
     * @return string|null message d'erreur, null si tout va bien
     */
    public static function affecter(int $courseid, int $userid, float $heures): ?string {
        global $DB, $USER;
        if ($heures <= 0) {
            return get_string('edt_err_heures', 'theme_urdfs');
        }
        $volume = self::volumes($courseid)['vht'];
        $others = (float) $DB->get_field_sql("SELECT COALESCE(SUM(heures), 0) FROM {local_urdfs_affectation}
                                              WHERE courseid = ? AND userid <> ?", [$courseid, $userid]);
        if ($volume !== null && $others + $heures > $volume + 0.001) {
            return get_string('edt_err_volume', 'theme_urdfs', (object) [
                'reste' => self::h(max(0, $volume - $others)), 'volume' => self::h($volume)]);
        }
        $planned = self::planifie_par_intervenant($courseid)[$userid] ?? 0;
        if ($heures + 0.001 < $planned) {
            return get_string('edt_err_dejaplanifie', 'theme_urdfs', self::h($planned));
        }
        $now = time();
        if ($row = $DB->get_record('local_urdfs_affectation', ['courseid' => $courseid, 'userid' => $userid])) {
            $DB->update_record('local_urdfs_affectation', (object) ['id' => $row->id, 'heures' => $heures,
                'timemodified' => $now, 'usermodified' => $USER->id]);
        } else {
            $DB->insert_record('local_urdfs_affectation', (object) ['courseid' => $courseid, 'userid' => $userid,
                'heures' => $heures, 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => $USER->id]);
            self::inscrire_enseignant($courseid, $userid);
        }
        return null;
    }

    /**
     * Retire une affectation (refusé s'il reste des créneaux à cet(te) intervenant(e)).
     *
     * @param int $courseid
     * @param int $userid
     * @return string|null message d'erreur
     */
    public static function retirer(int $courseid, int $userid): ?string {
        global $DB;
        if ($DB->record_exists('local_urdfs_creneau', ['courseid' => $courseid, 'userid' => $userid])) {
            return get_string('edt_err_retirer', 'theme_urdfs');
        }
        $DB->delete_records('local_urdfs_affectation', ['courseid' => $courseid, 'userid' => $userid]);
        return null;
    }

    /**
     * Inscrit l'intervenant(e) comme enseignant(e) du cours (inscription manuelle),
     * s'il ou elle n'y a pas déjà un rôle d'enseignement.
     */
    protected static function inscrire_enseignant(int $courseid, int $userid): void {
        global $DB;
        $context = \context_course::instance($courseid);
        foreach (get_user_roles($context, $userid, false) as $role) {
            if (in_array($role->shortname, ['editingteacher', 'teacher', 'tuteur'], true)) {
                return;
            }
        }
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $plugin = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if ($plugin && $instance) {
            $plugin->enrol_user($instance, $userid, $roleid);
        } else {
            role_assign($roleid, $userid, $context->id);
        }
    }

    /**
     * Créneaux d'un cours, du plus ancien au plus récent.
     *
     * @param int $courseid
     * @return array
     */
    public static function creneaux(int $courseid): array {
        global $DB;
        return $DB->get_records('local_urdfs_creneau', ['courseid' => $courseid], 'timestart ASC');
    }

    /**
     * Planifie un créneau (et ses répétitions hebdomadaires) : vérifie les heures
     * attribuées et les chevauchements, puis crée les séances Présence.
     *
     * @param int $courseid
     * @param int $userid intervenant(e), qui doit avoir une affectation dans le cours
     * @param int $timestart début du premier créneau
     * @param int $minutes durée
     * @param string $type CM, TD...
     * @param int $semaines nombre de semaines (1 = pas de répétition)
     * @return string|null message d'erreur
     */
    public static function planifier(int $courseid, int $userid, int $timestart, int $minutes, string $type,
            int $semaines = 1): ?string {
        global $DB, $USER;
        if ($minutes <= 0 || $timestart <= 0) {
            return get_string('edt_err_creneau', 'theme_urdfs');
        }
        if (!in_array($type, self::TYPES, true)) {
            $type = 'CM';
        }
        $semaines = max(1, min(30, $semaines));
        $affectation = self::affectations($courseid)[$userid] ?? null;
        if (!$affectation) {
            return get_string('edt_err_nonaffecte', 'theme_urdfs');
        }
        $besoin = $minutes * $semaines / 60;
        if ($affectation->planifie + $besoin > $affectation->heures + 0.001) {
            return get_string('edt_err_depasse', 'theme_urdfs', (object) [
                'reste' => self::h(max(0, $affectation->heures - $affectation->planifie)), 'besoin' => self::h($besoin)]);
        }
        $starts = [];
        for ($i = 0; $i < $semaines; $i++) {
            $starts[] = strtotime("+$i week", $timestart);
        }
        foreach ($starts as $start) {
            $end = $start + $minutes * MINSECS;
            $clash = $DB->get_record_sql("SELECT cr.*, c.shortname FROM {local_urdfs_creneau} cr
                                            JOIN {course} c ON c.id = cr.courseid
                                           WHERE cr.userid = :u AND cr.timestart < :e
                                             AND cr.timestart + cr.duree * 60 > :s",
                ['u' => $userid, 'e' => $end, 's' => $start], IGNORE_MULTIPLE);
            if ($clash) {
                return get_string('edt_err_chevauchement', 'theme_urdfs', (object) [
                    'date' => userdate($clash->timestart, get_string('strftimedatetimeshort')),
                    'cours' => format_string($clash->shortname)]);
            }
        }
        $attendance = self::presence($courseid);
        foreach ($starts as $start) {
            $sessionid = $attendance ? self::seance_presence($attendance, $start, $minutes, $type, $affectation->nom) : 0;
            $DB->insert_record('local_urdfs_creneau', (object) ['courseid' => $courseid, 'userid' => $userid,
                'sessionid' => $sessionid, 'timestart' => $start, 'duree' => $minutes, 'type' => $type,
                'timecreated' => time(), 'usermodified' => $USER->id]);
        }
        return null;
    }

    /**
     * Supprime un créneau et sa séance Présence (si l'appel n'a pas été fait).
     *
     * @param int $creneauid
     * @return string|null message d'erreur
     */
    public static function supprimer(int $creneauid): ?string {
        global $DB;
        $creneau = $DB->get_record('local_urdfs_creneau', ['id' => $creneauid], '*', MUST_EXIST);
        if ($creneau->sessionid && ($session = $DB->get_record('attendance_sessions', ['id' => $creneau->sessionid]))) {
            if ($session->lasttaken) {
                return get_string('edt_err_appelfait', 'theme_urdfs');
            }
            $attendance = self::presence((int) $creneau->courseid, false);
            if ($attendance && (int) $attendance->id === (int) $session->attendanceid) {
                $attendance->delete_sessions([$session->id]);
            } else {
                $DB->delete_records('attendance_sessions', ['id' => $session->id]);
            }
        }
        $DB->delete_records('local_urdfs_creneau', ['id' => $creneauid]);
        return null;
    }

    /**
     * Activité Présence du cours (la première), créée au besoin.
     *
     * @param int $courseid
     * @param bool $create crée l'activité « Présence » si le cours n'en a pas
     * @return \mod_attendance_structure|null
     */
    public static function presence(int $courseid, bool $create = true): ?\mod_attendance_structure {
        global $CFG, $DB;
        if (!$DB->record_exists('modules', ['name' => 'attendance', 'visible' => 1])) {
            return null;
        }
        require_once($CFG->dirroot . '/mod/attendance/locallib.php');
        $course = get_course($courseid);
        $cms = get_coursemodules_in_course('attendance', $courseid);
        $cm = $cms ? reset($cms) : null;
        if (!$cm && $create) {
            require_once($CFG->dirroot . '/course/modlib.php');
            $info = create_module((object) ['modulename' => 'attendance', 'course' => $courseid, 'section' => 0,
                'name' => get_string('edt_presence', 'theme_urdfs'),
                'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                'visible' => 1, 'grade' => 0]);
            $cm = get_coursemodule_from_id('attendance', $info->coursemodule, $courseid, false, MUST_EXIST);
        }
        if (!$cm) {
            return null;
        }
        $record = $DB->get_record('attendance', ['id' => $cm->instance], '*', MUST_EXIST);
        return new \mod_attendance_structure($record, $cm, $course, \context_module::instance($cm->id));
    }

    /** Crée la séance Présence d'un créneau. */
    protected static function seance_presence(\mod_attendance_structure $attendance, int $start, int $minutes,
            string $type, string $intervenant): int {
        $sess = (object) ['sessdate' => $start, 'duration' => $minutes * MINSECS, 'groupid' => 0,
            'description' => s($type . ' · ' . $intervenant), 'descriptionformat' => FORMAT_HTML,
            'descriptionitemid' => 0, 'timemodified' => time(), 'calendarevent' => 1, 'statusset' => 0,
            'studentscanmark' => 0, 'allowupdatestatus' => 0, 'automark' => 0];
        return $attendance->add_session($sess);
    }

    /**
     * Créneau d'un cours qui correspond à une séance du cahier de texte (même
     * jour, début à TOLERANCE près). Sans heure de début, le seul créneau du jour.
     *
     * @param int $courseid
     * @param int $date jour de la séance (timestamp)
     * @param string $debut heure de début « HH:MM », éventuellement vide
     * @return \stdClass|null
     */
    public static function creneau_pour(int $courseid, int $date, string $debut): ?\stdClass {
        global $DB;
        $day = usergetmidnight($date);
        $creneaux = $DB->get_records_select('local_urdfs_creneau', 'courseid = ? AND timestart >= ? AND timestart < ?',
            [$courseid, $day, $day + DAYSECS], 'timestart ASC');
        if (!$creneaux) {
            return null;
        }
        if (preg_match('/^(\d{1,2})[:hH](\d{2})?$/', trim($debut), $m)) {
            $at = $day + ((int) $m[1] * 60 + (int) ($m[2] ?? 0)) * MINSECS;
            $best = null;
            foreach ($creneaux as $c) {
                $gap = abs($c->timestart - $at);
                if ($gap <= self::TOLERANCE && (!$best || $gap < abs($best->timestart - $at))) {
                    $best = $c;
                }
            }
            return $best;
        }
        return count($creneaux) === 1 ? reset($creneaux) : null;
    }

    /**
     * Heures attribuées à un(e) intervenant(e), éventuellement limitées à des catégories.
     *
     * @param int $userid
     * @param array|null $catids
     * @return float
     */
    public static function heures_attribuees(int $userid, ?array $catids = null): float {
        global $DB;
        $sql = "SELECT COALESCE(SUM(a.heures), 0) FROM {local_urdfs_affectation} a
                  JOIN {course} c ON c.id = a.courseid WHERE a.userid = :u";
        $params = ['u' => $userid];
        if ($catids !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($catids ?: [0], SQL_PARAMS_NAMED);
            $sql .= " AND c.category $insql";
            $params += $inparams;
        }
        return (float) $DB->get_field_sql($sql, $params);
    }

    /** Heures au format français : « 12 h », « 1,5 h ». */
    public static function h(float $heures): string {
        return str_replace('.', ',', (string) round($heures, 2)) . ' h';
    }
}

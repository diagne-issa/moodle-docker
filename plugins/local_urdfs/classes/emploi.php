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

    /** Modalités d'un créneau : en salle, à distance, ou en salle avec un lien pour suivre à distance. */
    const MODES = ['presentiel', 'enligne', 'hybride'];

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
            int $semaines = 1, array $lieu = []): ?string {
        global $DB, $USER;
        if ($minutes <= 0 || $timestart <= 0) {
            return get_string('edt_err_creneau', 'theme_urdfs');
        }
        if (!in_array($type, self::TYPES, true)) {
            $type = 'CM';
        }
        $semaines = max(1, min(30, $semaines));
        $lieu = self::lieu($lieu);
        if (is_string($lieu)) {
            return $lieu;
        }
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
            if ($err = self::salle_occupee($lieu['salleid'], $start, $end)) {
                return $err;
            }
        }
        if ($lieu['lien'] === 'bbb') {
            self::salle_bbb($courseid);
        }
        $attendance = self::presence($courseid);
        foreach ($starts as $start) {
            $creneau = (object) (['courseid' => $courseid, 'userid' => $userid, 'sessionid' => 0,
                'timestart' => $start, 'duree' => $minutes, 'type' => $type, 'timecreated' => time(),
                'usermodified' => $USER->id] + $lieu);
            $creneau->sessionid = $attendance ? self::seance_presence($attendance, $start, $minutes, $type,
                self::description($creneau, $affectation->nom)) : 0;
            $creneau->id = $DB->insert_record('local_urdfs_creneau', $creneau);
            self::inviter((int) $creneau->id);
        }
        return null;
    }

    /**
     * Modifie un créneau : jour, heure, durée, type, intervenant(e). Mêmes
     * contrôles qu'à la planification (heures attribuées, chevauchements), puis
     * la séance Présence et son événement de calendrier suivent.
     *
     * @param int $creneauid
     * @param int $userid intervenant(e), affecté(e) au cours
     * @param int $timestart nouveau début
     * @param int $minutes nouvelle durée
     * @param string $type CM, TD...
     * @return string|null message d'erreur
     */
    public static function modifier(int $creneauid, int $userid, int $timestart, int $minutes, string $type,
            ?array $lieu = null): ?string {
        global $DB, $CFG, $USER;
        $creneau = $DB->get_record('local_urdfs_creneau', ['id' => $creneauid], '*', MUST_EXIST);
        if ($minutes <= 0 || $timestart <= 0) {
            return get_string('edt_err_creneau', 'theme_urdfs');
        }
        if (!in_array($type, self::TYPES, true)) {
            $type = 'CM';
        }
        $lieu = self::lieu($lieu ?? (array) $creneau);
        if (is_string($lieu)) {
            return $lieu;
        }
        $session = $creneau->sessionid ? $DB->get_record('attendance_sessions', ['id' => $creneau->sessionid]) : null;
        if ($session && $session->lasttaken) {
            return get_string('edt_err_appelfait_modif', 'theme_urdfs');
        }
        $affectation = self::affectations((int) $creneau->courseid)[$userid] ?? null;
        if (!$affectation) {
            return get_string('edt_err_nonaffecte', 'theme_urdfs');
        }
        // Heures déjà planifiées pour cet(te) intervenant(e), sans ce créneau.
        $deja = $affectation->planifie - ((int) $creneau->userid === $userid ? $creneau->duree / 60 : 0);
        if ($deja + $minutes / 60 > $affectation->heures + 0.001) {
            return get_string('edt_err_depasse', 'theme_urdfs', (object) [
                'reste' => self::h(max(0, $affectation->heures - $deja)), 'besoin' => self::h($minutes / 60)]);
        }
        $end = $timestart + $minutes * MINSECS;
        $clash = $DB->get_record_sql("SELECT cr.*, c.shortname FROM {local_urdfs_creneau} cr
                                        JOIN {course} c ON c.id = cr.courseid
                                       WHERE cr.userid = :u AND cr.id <> :id AND cr.timestart < :e
                                         AND cr.timestart + cr.duree * 60 > :s",
            ['u' => $userid, 'id' => $creneauid, 'e' => $end, 's' => $timestart], IGNORE_MULTIPLE);
        if ($clash) {
            return get_string('edt_err_chevauchement', 'theme_urdfs', (object) [
                'date' => userdate($clash->timestart, get_string('strftimedatetimeshort')),
                'cours' => format_string($clash->shortname)]);
        }
        if ($err = self::salle_occupee($lieu['salleid'], $timestart, $end, $creneauid)) {
            return $err;
        }
        if ($lieu['lien'] === 'bbb') {
            self::salle_bbb((int) $creneau->courseid);
        }
        $DB->update_record('local_urdfs_creneau', (object) (['id' => $creneauid, 'userid' => $userid,
            'timestart' => $timestart, 'duree' => $minutes, 'type' => $type, 'usermodified' => $USER->id] + $lieu));
        $creneau = $DB->get_record('local_urdfs_creneau', ['id' => $creneauid], '*', MUST_EXIST);
        if ($session) {
            require_once($CFG->dirroot . '/mod/attendance/locallib.php');
            require_once($CFG->dirroot . '/mod/attendance/classes/calendar_helpers.php');
            $session->sessdate = $timestart;
            $session->duration = $minutes * MINSECS;
            $session->description = self::description($creneau, $affectation->nom);
            $session->timemodified = time();
            $DB->update_record('attendance_sessions', $session);
            attendance_update_calendar_event($session);
            self::nommer_evenement((int) $session->id, $type);
        }
        self::inviter($creneauid);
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
        self::inviter($creneauid, true);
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
            string $type, string $description): int {
        $sess = (object) ['sessdate' => $start, 'duration' => $minutes * MINSECS, 'groupid' => 0,
            'description' => $description, 'descriptionformat' => FORMAT_HTML,
            'descriptionitemid' => 0, 'timemodified' => time(), 'calendarevent' => 1, 'statusset' => 0,
            'studentscanmark' => 0, 'allowupdatestatus' => 0, 'automark' => 0];
        $sessionid = $attendance->add_session($sess);
        self::nommer_evenement($sessionid, $type);
        return $sessionid;
    }

    /**
     * Nom de l'événement de calendrier d'une séance : « code du cours · type »
     * (MLT01111 · CM) au lieu du nom de l'activité (« Présence »), pour que le
     * calendrier dise de quel cours il s'agit.
     *
     * @param int $sessionid séance Présence
     * @param string $type CM, TD...
     */
    public static function nommer_evenement(int $sessionid, string $type): void {
        global $DB;
        $eventid = (int) $DB->get_field('attendance_sessions', 'caleventid', ['id' => $sessionid]);
        if (!$eventid || !($event = $DB->get_record('event', ['id' => $eventid], 'id, courseid'))) {
            return;
        }
        $course = $DB->get_record('course', ['id' => $event->courseid], 'idnumber, shortname');
        $code = $course ? ($course->idnumber ?: $course->shortname) : '';
        $DB->set_field('event', 'name', trim($code . ' · ' . $type, ' ·'), ['id' => $eventid]);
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

    // -----------------------------------------------------------------
    // Lieu d'un créneau : salle, en ligne, hybride
    // -----------------------------------------------------------------

    /** Salles actives, par nom. */
    public static function salles(): array {
        global $DB;
        return $DB->get_records('local_urdfs_salle', ['actif' => 1], 'nom', 'id, nom, email');
    }

    /**
     * Contrôle et normalise le lieu d'un créneau.
     * Entrée : mode, salleid, visio (« bbb », « url » ou vide), url — ou un créneau
     * déjà enregistré (mode, salleid, lien).
     *
     * @param array $in
     * @return array|string ['mode', 'salleid', 'lien'] ou message d'erreur
     */
    public static function lieu(array $in) {
        $mode = in_array($in['mode'] ?? '', self::MODES, true) ? $in['mode'] : 'presentiel';
        $salleid = (int) ($in['salleid'] ?? 0);
        if (array_key_exists('visio', $in)) {
            $lien = in_array($in['visio'], ['bbb', 'meet'], true) ? $in['visio']
                : ($in['visio'] === 'url' ? trim((string) ($in['url'] ?? '')) : '');
        } else {
            $lien = (string) ($in['lien'] ?? '');
        }
        if ($salleid && !isset(self::salles()[$salleid])) {
            $salleid = 0;
        }
        if ($mode !== 'enligne' && !$salleid) {
            return get_string('edt_err_salle', 'theme_urdfs');
        }
        if ($mode === 'presentiel') {
            $lien = '';
        } else if ($lien === '') {
            return get_string('edt_err_lien', 'theme_urdfs');
        } else if ($lien === 'meet' && !google_agenda::actif()) {
            return get_string('edt_err_lien', 'theme_urdfs');
        } else if ($lien !== 'bbb' && $lien !== 'meet' && (clean_param($lien, PARAM_URL) !== $lien || !preg_match('#^https?://#i', $lien))) {
            return get_string('edt_err_url', 'theme_urdfs');
        }
        return ['mode' => $mode, 'salleid' => $salleid, 'lien' => $lien];
    }

    /** Message d'erreur si la salle est déjà prise sur ce créneau horaire. */
    protected static function salle_occupee(int $salleid, int $start, int $end, int $saufid = 0): ?string {
        global $DB;
        if (!$salleid) {
            return null;
        }
        $clash = $DB->get_record_sql("SELECT cr.timestart, c.shortname, c.idnumber FROM {local_urdfs_creneau} cr
                                        JOIN {course} c ON c.id = cr.courseid
                                       WHERE cr.salleid = :salle AND cr.id <> :id AND cr.timestart < :e
                                         AND cr.timestart + cr.duree * 60 > :s",
            ['salle' => $salleid, 'id' => $saufid, 'e' => $end, 's' => $start], IGNORE_MULTIPLE);
        if ($clash) {
            return get_string('edt_err_salleprise', 'theme_urdfs', (object) [
                'salle' => self::salles()[$salleid]->nom,
                'date' => userdate($clash->timestart, get_string('strftimedatetimeshort')),
                'cours' => format_string($clash->idnumber ?: $clash->shortname)]);
        }
        // Réservations faites dans Google Agenda en dehors de Moodle (réunions...).
        $salle = self::salles()[$salleid] ?? null;
        if ($salle && !empty($salle->email) && google_agenda::actif()) {
            $ignorer = null;
            if ($saufid && ($old = $DB->get_record('local_urdfs_creneau', ['id' => $saufid])) && (int) $old->salleid === $salleid) {
                $ignorer = [(int) $old->timestart, (int) $old->timestart + (int) $old->duree * MINSECS];
            }
            if (google_agenda::salle_libre($salle->email, $start, $end, $ignorer) === false) {
                return get_string('edt_err_salle_google', 'theme_urdfs', (object) ['salle' => $salle->nom,
                    'date' => userdate($start, get_string('strftimedatetimeshort'))]);
            }
        }
        return null;
    }

    /**
     * Salle BigBlueButton du cours (« Classe virtuelle »), créée au besoin, avec
     * enregistrement : les étudiant·es absent·es revoient la séance plus tard.
     *
     * @param int $courseid
     * @return \moodle_url|null lien de la salle
     */
    public static function salle_bbb(int $courseid): ?\moodle_url {
        global $CFG, $DB;
        if (!$DB->record_exists('modules', ['name' => 'bigbluebuttonbn', 'visible' => 1])) {
            return null;
        }
        $cms = get_coursemodules_in_course('bigbluebuttonbn', $courseid);
        $cm = $cms ? reset($cms) : null;
        if (!$cm) {
            require_once($CFG->dirroot . '/course/modlib.php');
            $info = create_module((object) ['modulename' => 'bigbluebuttonbn', 'course' => $courseid, 'section' => 0,
                'name' => get_string('edt_bbbname', 'theme_urdfs'),
                'introeditor' => ['text' => get_string('edt_bbbintro', 'theme_urdfs'), 'format' => FORMAT_HTML, 'itemid' => 0],
                'visible' => 1, 'type' => 0, 'record' => 1, 'recordallfromstart' => 1, 'wait' => 0,
                'participants' => '[]', 'openingtime' => 0, 'closingtime' => 0]);
            return new \moodle_url('/mod/bigbluebuttonbn/view.php', ['id' => $info->coursemodule]);
        }
        return new \moodle_url('/mod/bigbluebuttonbn/view.php', ['id' => $cm->id]);
    }

    /** Adresse du lien de visio d'un créneau (salle BigBlueButton ou lien externe), '' sans lien. */
    public static function url_visio(\stdClass $creneau): string {
        if (empty($creneau->lien) || $creneau->lien === 'meet') {
            return ''; // Meet : lien connu une fois l'événement Google créé.
        }
        if ($creneau->lien === 'bbb') {
            $url = self::salle_bbb((int) $creneau->courseid);
            return $url ? $url->out(false) : '';
        }
        return $creneau->lien;
    }

    /**
     * Enregistre le lien Meet créé par Google à la place de « meet » : la séance
     * Présence et le calendrier Moodle affichent alors le lien.
     */
    protected static function lien_meet(\stdClass $cr, string $url): void {
        global $CFG, $DB;
        $DB->set_field('local_urdfs_creneau', 'lien', $url, ['id' => $cr->id]);
        $cr->lien = $url;
        self::maj_description($cr);
    }

    /** Recalcule la description de la séance Présence d'un créneau et son événement d'agenda. */
    public static function maj_description(\stdClass $cr): void {
        global $CFG, $DB;
        if ($cr->sessionid && ($session = $DB->get_record('attendance_sessions', ['id' => $cr->sessionid]))) {
            require_once($CFG->dirroot . '/mod/attendance/locallib.php');
            require_once($CFG->dirroot . '/mod/attendance/classes/calendar_helpers.php');
            $prof = $DB->get_record('user', ['id' => $cr->userid]);
            $session->description = self::description($cr, $prof ? fullname($prof) : '');
            $session->timemodified = time();
            $DB->update_record('attendance_sessions', $session);
            attendance_update_calendar_event($session);
            self::nommer_evenement((int) $session->id, $cr->type);
        }
    }

    /** Lieu en clair : « Salle B201 », « En ligne », « Salle B201 + en ligne ». */
    public static function lieu_texte(\stdClass $creneau): string {
        $salle = !empty($creneau->salleid) ? (self::salles()[$creneau->salleid]->nom ?? '') : '';
        $mode = $creneau->mode ?? 'presentiel';
        if ($mode === 'enligne') {
            return $salle !== '' ? get_string('edt_lieu_enligne_salle', 'theme_urdfs', $salle)
                : get_string('edt_mode_enligne', 'theme_urdfs');
        }
        if ($salle === '') {
            return $mode === 'hybride' ? get_string('edt_mode_enligne', 'theme_urdfs') : '';
        }
        return get_string($mode === 'hybride' ? 'edt_lieu_hybride' : 'edt_lieu_salle', 'theme_urdfs', $salle);
    }

    /** Description de la séance (Présence, calendrier) : type, intervenant(e), lieu, lien. */
    protected static function description(\stdClass $creneau, string $intervenant): string {
        // Une information par ligne : type, intervenant(e), lieu.
        $lignes = [s($creneau->type)];
        if ($intervenant !== '') {
            $lignes[] = get_string('edt_intervenant_de', 'theme_urdfs', s($intervenant));
        }
        if (($lieu = self::lieu_texte($creneau)) !== '') {
            $lignes[] = s($lieu);
        }
        $txt = implode('<br>', $lignes);
        if ($url = self::url_visio($creneau)) {
            $txt .= '<br><a href="' . s($url) . '">' . get_string('edt_joinlink', 'theme_urdfs') . '</a>';
        }
        return $txt;
    }

    // -----------------------------------------------------------------
    // Invitation d'agenda à l'adresse de diffusion de la classe
    // -----------------------------------------------------------------

    /** Adresse de diffusion de la classe d'un cours (catégorie de niveau ou parente), '' sinon. */
    public static function diffusion(int $courseid): string {
        global $DB;
        $path = $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                     WHERE c.id = ?", [$courseid]);
        $ids = array_reverse(array_filter(array_map('intval', explode('/', (string) $path))));
        foreach ($ids as $id) {
            if ($email = $DB->get_field('local_urdfs_diffusion', 'email', ['categoryid' => $id])) {
                return $email;
            }
        }
        return '';
    }

    /**
     * Envoie (ou annule) l'invitation d'agenda d'un créneau à l'adresse de
     * diffusion de la classe : Gmail l'ajoute à l'agenda de chaque membre du
     * groupe. Même identifiant à chaque envoi : une modification met à jour
     * l'événement, une annulation le retire.
     *
     * @param int $creneauid
     * @param bool $annuler
     * @return bool vrai si un e-mail est parti
     */
    public static function inviter(int $creneauid, bool $annuler = false): bool {
        global $CFG, $DB;
        $cr = $DB->get_record('local_urdfs_creneau', ['id' => $creneauid]);
        if (!$cr) {
            return false;
        }
        // Google Agenda configuré : un vrai événement (groupe de la classe et salle
        // invités) remplace l'invitation par e-mail.
        if (google_agenda::actif()) {
            $ok = google_agenda::synchroniser($cr, self::contenu_invitation($cr), $annuler);
            if ($ok && $cr->lien === 'meet' && google_agenda::$meet !== '') {
                self::lien_meet($cr, google_agenda::$meet);
            }
            if (!$ok) {
                debugging('local_urdfs : Google Agenda (' . google_agenda::$erreur . ')', DEBUG_DEVELOPER);
                \core\notification::warning(get_string('gcal_echec', 'local_urdfs', s(google_agenda::$erreur)));
            }
            return $ok;
        }
        if (!($to = self::diffusion((int) $cr->courseid)) || !empty($CFG->noemailever)) {
            return false;
        }
        $sequence = (int) $cr->sequence + 1;
        $DB->set_field('local_urdfs_creneau', 'sequence', $sequence, ['id' => $creneauid]);

        $course = $DB->get_record('course', ['id' => $cr->courseid], 'id, fullname, shortname, idnumber');
        $code = $course->idnumber ?: $course->shortname;
        $prof = $DB->get_record('user', ['id' => $cr->userid]);
        $titre = $code . ' · ' . $cr->type . ' – ' . format_string($course->fullname);
        $lieu = self::lieu_texte($cr);
        $visio = self::url_visio($cr);
        $courseurl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        // Heure du site (Dakar) : l'invitation va à toute une classe, pas à la personne connectée.
        $tz = \core_date::get_server_timezone();
        $quand = userdate($cr->timestart, get_string('strftimedaydatetime', 'langconfig'), $tz) . ' – '
            . userdate($cr->timestart + $cr->duree * MINSECS, get_string('strftimetime', 'langconfig'), $tz);
        $lignes = [
            get_string('edt_inv_prof', 'theme_urdfs', $prof ? fullname($prof) : ''),
            get_string('edt_inv_lieu', 'theme_urdfs', $lieu),
        ];
        if ($visio) {
            $lignes[] = get_string('edt_inv_visio', 'theme_urdfs', $visio);
        }
        $lignes[] = get_string('edt_inv_cours', 'theme_urdfs', $courseurl);

        $esc = fn(string $v) => str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $v);
        $fmt = fn(int $t) => gmdate('Ymd\THis\Z', $t);
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $from = \core_user::get_noreply_user();
        $ics = implode("\r\n", array_map(fn($l) => self::plier($l), [
            'BEGIN:VCALENDAR', 'PRODID:-//URDFS//Moodle emploi du temps//FR', 'VERSION:2.0', 'CALSCALE:GREGORIAN',
            'METHOD:' . ($annuler ? 'CANCEL' : 'REQUEST'),
            'BEGIN:VEVENT',
            'UID:creneau-' . $cr->id . '@' . $host,
            'SEQUENCE:' . $sequence,
            'DTSTAMP:' . $fmt(time()),
            'DTSTART:' . $fmt((int) $cr->timestart),
            'DTEND:' . $fmt((int) $cr->timestart + $cr->duree * MINSECS),
            'SUMMARY:' . $esc($titre),
            'LOCATION:' . $esc($lieu),
            'DESCRIPTION:' . $esc(implode("\n", $lignes)),
            'URL:' . ($visio ?: $courseurl),
            'ORGANIZER;CN=' . $esc(get_string('edt_inv_organizer', 'theme_urdfs')) . ':mailto:' . $from->email,
            'ATTENDEE;CUTYPE=GROUP;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:' . $to,
            'STATUS:' . ($annuler ? 'CANCELLED' : 'CONFIRMED'),
            'TRANSP:OPAQUE',
            'END:VEVENT', 'END:VCALENDAR', '']));

        $mail = get_mailer();
        $mail->Sender = $from->email;
        $mail->setFrom($CFG->noreplyaddress, get_string('edt_inv_organizer', 'theme_urdfs'));
        $mail->addAddress($to);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = ($annuler ? get_string('edt_inv_cancelled', 'theme_urdfs') . ' : ' : '') . $titre . ' – ' . $quand;
        $html = '<p><strong>' . s($titre) . '</strong><br>' . s($quand) . '</p><p>'
            . implode('<br>', array_map('s', $lignes)) . '</p>';
        $mail->isHTML(true);
        $mail->Body = $html;
        $mail->AltBody = $titre . "\n" . $quand . "\n\n" . implode("\n", $lignes);
        $mail->Ical = $ics;
        try {
            $ok = $mail->send();
        } catch (\Throwable $e) {
            $ok = false;
        }
        if (!$ok) {
            debugging('local_urdfs : invitation non envoyée à ' . $to . ' (' . $mail->ErrorInfo . ')', DEBUG_DEVELOPER);
        }
        return (bool) $ok;
    }

    /**
     * Contenu de l'événement Google d'un créneau.
     *
     * @return array titre, lieu, description, url, groupe (adresse de diffusion), salle (adresse de ressource)
     */
    public static function contenu_invitation(\stdClass $cr): array {
        global $DB;
        $course = $DB->get_record('course', ['id' => $cr->courseid], 'id, fullname, shortname, idnumber');
        $prof = $DB->get_record('user', ['id' => $cr->userid]);
        $visio = self::url_visio($cr);
        $courseurl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $lignes = [get_string('edt_inv_prof', 'theme_urdfs', $prof ? fullname($prof) : ''),
            get_string('edt_inv_lieu', 'theme_urdfs', self::lieu_texte($cr))];
        if ($visio) {
            $lignes[] = get_string('edt_inv_visio', 'theme_urdfs', $visio);
        }
        $lignes[] = get_string('edt_inv_cours', 'theme_urdfs', $courseurl);
        $salle = ($cr->mode ?? 'presentiel') !== 'enligne' && !empty($cr->salleid)
            ? (self::salles()[$cr->salleid]->email ?? '') : '';
        return [
            'titre' => ($course->idnumber ?: $course->shortname) . ' · ' . $cr->type . ' – ' . format_string($course->fullname, true,
                ['escape' => false]),
            'lieu' => self::lieu_texte($cr),
            'description' => implode("\n", $lignes),
            'url' => $visio ?: $courseurl,
            'groupe' => self::diffusion((int) $cr->courseid),
            'salle' => $salle,
        ];
    }

    /** Ligne iCalendar pliée à 75 octets (RFC 5545). */
    protected static function plier(string $line): string {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line;
    }

}

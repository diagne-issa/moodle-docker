<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Assiduité : seuils d'absences et alertes.
 *
 * Par cours, on compte les absences non justifiées (statut A) et les retards
 * (R), convertis en absences selon le réglage local_urdfs/abs_retards
 * (3 par défaut : 3 retards = 1 absence ; 0 = les retards ne comptent pas).
 * Les absences excusées (E, justificatif accepté) ne comptent pas.
 *
 *  - Avertissement à abs_seuil_avert absences (3 par défaut) : message à
 *    l'étudiant(e).
 *  - Alerte à abs_seuil_alerte absences (5 par défaut) : message à
 *    l'étudiant(e), aux enseignant(e)s du cours et au responsable pédagogique,
 *    qui peut le ou la convoquer.
 *
 * Chaque niveau n'est envoyé qu'une fois par étudiant(e) et par cours
 * (table local_urdfs_abs_alerte) ; la tâche alertes_absences passe chaque heure.
 *
 * @package    local_urdfs
 */
class assiduite {

    /** Seuils et conversion des retards. */
    public static function regles(): \stdClass {
        $avert = (int) get_config('local_urdfs', 'abs_seuil_avert');
        $alerte = (int) get_config('local_urdfs', 'abs_seuil_alerte');
        $retards = get_config('local_urdfs', 'abs_retards');
        $avert = $avert > 0 ? $avert : 3;
        return (object) ['avert' => $avert, 'alerte' => max($alerte > 0 ? $alerte : 5, $avert + 1),
            'retards' => $retards === false || $retards === '' ? 3 : max(0, (int) $retards)];
    }

    /** Absences comptées : absences non justifiées + retards convertis. */
    public static function points(int $absences, int $retards): int {
        $r = self::regles()->retards;
        return $absences + ($r > 0 ? intdiv($retards, $r) : 0);
    }

    /** 0 (rien), 1 (avertissement) ou 2 (alerte). */
    public static function niveau(int $points): int {
        $r = self::regles();
        return $points >= $r->alerte ? 2 : ($points >= $r->avert ? 1 : 0);
    }

    /**
     * Compteurs par étudiant(e) et par cours (appels faits).
     *
     * @param int[]|null $courseids cours concernés (null : tous)
     * @param int $userid un(e) seul(e) étudiant(e) (0 : tous)
     * @return \stdClass[] userid, courseid, absences, retards, excuses, points, niveau
     */
    public static function compteurs(?array $courseids = null, int $userid = 0): array {
        global $DB;
        if ($courseids === []) {
            return [];
        }
        $where = '';
        $params = [];
        if ($courseids !== null) {
            [$in, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
            $where .= " AND a.course $in";
        }
        if ($userid) {
            $where .= ' AND l.studentid = :uid';
            $params['uid'] = $userid;
        }
        $rows = $DB->get_recordset_sql("SELECT l.studentid AS userid, a.course AS courseid,
                                               SUM(CASE WHEN st.acronym = 'A' THEN 1 ELSE 0 END) AS absences,
                                               SUM(CASE WHEN st.acronym = 'R' THEN 1 ELSE 0 END) AS retards,
                                               SUM(CASE WHEN st.acronym = 'E' THEN 1 ELSE 0 END) AS excuses
                                          FROM {attendance_log} l
                                          JOIN {attendance_sessions} s ON s.id = l.sessionid
                                          JOIN {attendance} a ON a.id = s.attendanceid
                                          JOIN {attendance_statuses} st ON st.id = l.statusid
                                         WHERE 1 = 1 $where
                                      GROUP BY l.studentid, a.course", $params);
        $out = [];
        foreach ($rows as $r) {
            $r->userid = (int) $r->userid;
            $r->courseid = (int) $r->courseid;
            $r->absences = (int) $r->absences;
            $r->retards = (int) $r->retards;
            $r->excuses = (int) $r->excuses;
            $r->points = self::points($r->absences, $r->retards);
            $r->niveau = self::niveau($r->points);
            $out[] = $r;
        }
        $rows->close();
        return $out;
    }

    /**
     * Cours suivis par l'utilisateur courant : null pour tout le site
     * (administration), sinon les cours de ses formations (responsable) et
     * ceux où il ou elle fait l'appel.
     *
     * @return int[]|null
     */
    public static function perimetre(): ?array {
        global $DB, $USER;
        if (is_siteadmin() || has_capability('moodle/site:viewreports', \context_system::instance())) {
            return null;
        }
        $ids = [];
        if ($cats = reclamation::perimetre_responsable()) {
            [$in, $params] = $DB->get_in_or_equal($cats);
            foreach ($DB->get_fieldset_select('course', 'id', "category $in", $params) as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }
        foreach (enrol_get_users_courses($USER->id, true, 'id') as $c) {
            if (has_capability('mod/attendance:takeattendances', \context_course::instance($c->id))) {
                $ids[(int) $c->id] = (int) $c->id;
            }
        }
        return array_values($ids);
    }

    /**
     * Séances passées (30 derniers jours) dont l'appel n'est pas fait.
     *
     * @param int[]|null $courseids
     * @return \stdClass[] sessionid, sessdate, duration, courseid, fullname, code, cmid
     */
    public static function appels_manquants(?array $courseids, int $jours = 30): array {
        global $DB;
        if ($courseids === []) {
            return [];
        }
        $now = time();
        $params = ['debut' => $now - $jours * DAYSECS, 'now' => $now, 'mod' => 'attendance'];
        $where = '';
        if ($courseids !== null) {
            [$in, $p] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
            $where = " AND a.course $in";
            $params += $p;
        }
        $rows = $DB->get_records_sql("SELECT s.id AS sessionid, s.sessdate, s.duration, a.course AS courseid,
                                             c.fullname, c.idnumber, c.shortname, cm.id AS cmid
                                        FROM {attendance_sessions} s
                                        JOIN {attendance} a ON a.id = s.attendanceid
                                        JOIN {course} c ON c.id = a.course
                                        JOIN {modules} m ON m.name = :mod
                                        JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = a.id
                                       WHERE s.sessdate >= :debut AND s.sessdate + s.duration < :now
                                             AND (s.lasttaken IS NULL OR s.lasttaken = 0) $where
                                    ORDER BY s.sessdate DESC", $params, 0, 200);
        foreach ($rows as $r) {
            $r->code = $r->idnumber ?: $r->shortname;
            $r->cours = $r->fullname;
        }
        return array_values($rows);
    }

    // -----------------------------------------------------------------
    // Alertes (tâche planifiée)
    // -----------------------------------------------------------------

    /**
     * Envoie les avertissements et alertes pas encore envoyés.
     *
     * @return int nombre de messages de niveau envoyés
     */
    public static function envoyer_alertes(): int {
        global $DB;
        $deja = [];
        foreach ($DB->get_records('local_urdfs_abs_alerte', null, '', 'id, userid, courseid, niveau') as $a) {
            $deja[$a->userid . '-' . $a->courseid . '-' . $a->niveau] = true;
        }
        $n = 0;
        foreach (self::compteurs() as $c) {
            for ($niv = 1; $niv <= $c->niveau; $niv++) {
                if (isset($deja[$c->userid . '-' . $c->courseid . '-' . $niv])) {
                    continue;
                }
                $user = \core_user::get_user($c->userid);
                $course = $DB->get_record('course', ['id' => $c->courseid], 'id, fullname, visible');
                if (!$user || $user->deleted || $user->suspended || !$course
                        || !is_enrolled(\context_course::instance($c->courseid), $user, '', true)) {
                    continue;
                }
                $DB->insert_record('local_urdfs_abs_alerte', (object) ['userid' => $c->userid, 'courseid' => $c->courseid,
                    'niveau' => $niv, 'points' => $c->points, 'timecreated' => time()]);
                // Un niveau 2 atteint d'un coup n'envoie que l'alerte (pas aussi l'avertissement).
                if ($niv === $c->niveau) {
                    self::notifier($c, $user, $course, $niv);
                    $n++;
                }
            }
        }
        return $n;
    }

    /** Équipe d'un cours : enseignant(e)s qui font l'appel et responsables pédagogiques. */
    protected static function equipe(int $courseid): array {
        global $DB;
        $users = [];
        foreach (get_enrolled_users(\context_course::instance($courseid), 'mod/attendance:takeattendances', 0, 'u.id',
                null, 0, 0, true) as $u) {
            $users[$u->id] = (int) $u->id;
        }
        $path = (string) $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                              WHERE c.id = ?", [$courseid]);
        $cats = array_values(array_filter(array_map('intval', explode('/', $path))));
        if ($cats) {
            [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
            foreach ($DB->get_fieldset_sql("SELECT DISTINCT ra.userid FROM {role_assignments} ra
                                              JOIN {role} ro ON ro.id = ra.roleid AND ro.shortname = 'responsablepedagogique'
                                              JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                             WHERE ctx.instanceid $in", $params + ['lvl' => CONTEXT_COURSECAT]) as $id) {
                $users[$id] = (int) $id;
            }
        }
        return $users;
    }

    /** Message à l'étudiant(e) (niveaux 1 et 2) et à l'équipe (niveau 2). */
    protected static function notifier(\stdClass $c, \stdClass $user, \stdClass $course, int $niveau): void {
        $r = self::regles();
        $a = (object) ['cours' => format_string($course->fullname, true, ['context' => \context_system::instance(),
                'escape' => false]), 'n' => $c->points, 'avert' => $r->avert, 'alerte' => $r->alerte,
            'etudiant' => fullname($user), 'absences' => $c->absences, 'retards' => $c->retards];
        $envoyer = function (int $to, string $cle, \moodle_url $url) use ($a, $c): void {
            $m = new \core\message\message();
            $m->component = 'local_urdfs';
            $m->name = 'assiduite';
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $to;
            $m->subject = get_string($cle . '_sujet', 'theme_urdfs', $a);
            $m->fullmessage = get_string($cle, 'theme_urdfs', $a) . "\n\n" . $url->out(false);
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = '<p>' . s(get_string($cle, 'theme_urdfs', $a)) . '</p><p><a href="' . $url->out() . '">'
                . get_string('abs_voir_absences', 'theme_urdfs') . '</a></p>';
            $m->smallmessage = $m->subject;
            $m->notification = 1;
            $m->contexturl = $url->out(false);
            $m->contexturlname = get_string('abs_title', 'theme_urdfs');
            $m->courseid = $c->courseid;
            try {
                message_send($m);
            } catch (\Throwable $e) {
                debugging('Assiduité : message non envoyé (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            }
        };
        $envoyer((int) $c->userid, 'abs_msg_niveau' . $niveau, new \moodle_url('/theme/urdfs/absences.php'));
        if ($niveau === 2) {
            foreach (self::equipe((int) $c->courseid) as $to) {
                if ($to !== (int) $c->userid) {
                    $envoyer($to, 'abs_msg_equipe', new \moodle_url('/theme/urdfs/absences.php', ['vue' => 'suivi']));
                }
            }
        }
    }
}

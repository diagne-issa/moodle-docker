<?php
// This file is part of Moodle - http://moodle.org/

namespace theme_urdfs;

/**
 * Indicateurs pédagogiques des tableaux de bord (étudiant, enseignant,
 * technopédagogue), calculés à partir des données de Moodle.
 *
 * Définitions (une valeur absente vaut null, affichée « - ») :
 *  - progression / complétion : activités terminées / activités suivies
 *    (achèvement d'activité), par étudiant puis en moyenne ;
 *  - résultats / moyenne : total du cours (carnet de notes), en % ;
 *  - réussite : part des étudiants notés dont le total atteint 50 % ;
 *  - participation : présences (présent ou en retard) / appels faits ;
 *  - devoirs remis : remises envoyées / (devoirs × étudiants) ;
 *  - activités réalisées : nombre d'activités terminées ;
 *  - actifs : étudiants venus dans le cours ou présents à une séance
 *    dans les 7 derniers jours ;
 *  - absences : nombre d'absences (statut « Absent ») aux séances dont
 *    l'appel est fait ; les absences excusées ne comptent pas ;
 *  - abandon : étudiants sans aucune trace (accès, remise, présence,
 *    activité terminée) depuis 30 jours.
 *
 * @package    theme_urdfs
 */
class indicators {

    /** Jours sans activité au-delà desquels un étudiant compte comme abandon. */
    const ABANDON_DAYS = 30;

    /** Fenêtre des étudiants « actifs ». */
    const ACTIVE_DAYS = 7;

    /**
     * Étudiants (inscription active, peuvent remettre un devoir) d'un cours.
     *
     * @param int $courseid
     * @return int[]
     */
    public static function students(int $courseid): array {
        $users = get_enrolled_users(\context_course::instance($courseid), 'mod/assign:submit', 0, 'u.id',
            null, 0, 0, true);
        return array_map('intval', array_keys($users));
    }

    /**
     * Indicateurs d'un cours, par étudiant et en synthèse.
     *
     * @param int $courseid
     * @param int[]|null $userids étudiants à prendre en compte ; null = tous les étudiants du cours
     * @return \stdClass synthèse (students, completion, grade, success, presence, submitted,
     *                   expected, done, active, abandon) + peruser[userid] = {progress, grade, presence,
     *                   submitted, expected, done, lastseen}
     */
    public static function course(int $courseid, ?array $userids = null): \stdClass {
        global $DB;

        $userids = $userids ?? self::students($courseid);
        $result = (object) ['courseid' => $courseid, 'students' => count($userids), 'completion' => null,
            'grade' => null, 'success' => null, 'presence' => null, 'submitted' => 0, 'expected' => 0,
            'done' => 0, 'active' => 0, 'abandon' => null, 'absences' => 0, 'peruser' => []];
        if (!$userids) {
            return $result;
        }
        $now = time();
        foreach ($userids as $userid) {
            $result->peruser[$userid] = (object) ['progress' => null, 'grade' => null, 'presence' => null,
                'submitted' => 0, 'expected' => 0, 'done' => 0, 'lastseen' => 0];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params = $inparams + ['courseid' => $courseid];

        // Activités suivies et activités terminées.
        $tracked = (int) $DB->count_records_select('course_modules',
            'course = :courseid AND completion > 0 AND deletioninprogress = 0 AND visible = 1', ['courseid' => $courseid]);
        $completions = $DB->get_records_sql(
            "SELECT cmc.userid, COUNT(1) AS done, MAX(cmc.timemodified) AS lastdone
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cm.course = :courseid AND cm.completion > 0 AND cm.deletioninprogress = 0 AND cm.visible = 1
                AND cmc.completionstate IN (1, 2) AND cmc.userid $insql
           GROUP BY cmc.userid", $params);
        foreach ($completions as $row) {
            $result->peruser[$row->userid]->done = (int) $row->done;
            $result->peruser[$row->userid]->lastseen = max($result->peruser[$row->userid]->lastseen, (int) $row->lastdone);
            $result->done += (int) $row->done;
        }
        if ($tracked) {
            foreach ($result->peruser as $u) {
                $u->progress = min(100, 100 * $u->done / $tracked);
            }
            $result->completion = self::mean(array_column($result->peruser, 'progress'));
        }

        // Total du cours dans le carnet de notes.
        $grades = $DB->get_records_sql(
            "SELECT gg.userid, gg.finalgrade, gi.grademin, gi.grademax
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id
              WHERE gi.courseid = :courseid AND gi.itemtype = 'course' AND gg.finalgrade IS NOT NULL
                AND gg.userid $insql", $params);
        $passed = 0;
        foreach ($grades as $row) {
            $range = (float) $row->grademax - (float) $row->grademin;
            if ($range > 0) {
                $pct = 100 * ((float) $row->finalgrade - (float) $row->grademin) / $range;
                $result->peruser[$row->userid]->grade = $pct;
                $passed += $pct >= 50 ? 1 : 0;
            }
        }
        $graded = array_filter(array_column($result->peruser, 'grade'), fn($g) => $g !== null);
        if ($graded) {
            $result->grade = self::mean($graded);
            $result->success = 100 * $passed / count($graded);
        }

        // Présence aux séances dont l'appel est fait.
        $logs = $DB->get_records_sql(
            "SELECT l.studentid AS userid,
                    SUM(CASE WHEN st.acronym IN ('P', 'R') THEN 1 ELSE 0 END) AS present,
                    SUM(CASE WHEN st.acronym = 'A' THEN 1 ELSE 0 END) AS absent,
                    COUNT(1) AS total,
                    MAX(CASE WHEN st.acronym IN ('P', 'R') THEN s.sessdate ELSE 0 END) AS lastpresent
               FROM {attendance_log} l
               JOIN {attendance_sessions} s ON s.id = l.sessionid
               JOIN {attendance} a ON a.id = s.attendanceid
               JOIN {attendance_statuses} st ON st.id = l.statusid
              WHERE a.course = :courseid AND l.studentid $insql
           GROUP BY l.studentid", $params);
        $present = 0;
        $calls = 0;
        foreach ($logs as $row) {
            $result->peruser[$row->userid]->presence = $row->total ? 100 * $row->present / $row->total : null;
            $result->peruser[$row->userid]->lastseen = max($result->peruser[$row->userid]->lastseen, (int) $row->lastpresent);
            $present += (int) $row->present;
            $result->absences += (int) $row->absent;
            $calls += (int) $row->total;
        }
        $result->presence = $calls ? 100 * $present / $calls : null;

        // Devoirs remis.
        $assigns = (int) $DB->count_records_sql(
            "SELECT COUNT(1) FROM {assign} a
               JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course
               JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
              WHERE a.course = :courseid AND cm.visible = 1 AND cm.deletioninprogress = 0", ['courseid' => $courseid]);
        if ($assigns) {
            $submitted = $DB->get_records_sql(
                "SELECT s.userid, COUNT(1) AS n, MAX(s.timemodified) AS lastsub
                   FROM {assign_submission} s
                   JOIN {assign} a ON a.id = s.assignment
                  WHERE a.course = :courseid AND s.latest = 1 AND s.status = 'submitted' AND s.userid $insql
               GROUP BY s.userid", $params);
            foreach ($result->peruser as $userid => $u) {
                $u->expected = $assigns;
                $u->submitted = isset($submitted[$userid]) ? (int) $submitted[$userid]->n : 0;
                if (isset($submitted[$userid])) {
                    $u->lastseen = max($u->lastseen, (int) $submitted[$userid]->lastsub);
                }
            }
            $result->expected = $assigns * count($userids);
            $result->submitted = array_sum(array_column($result->peruser, 'submitted'));
        }

        // Dernier accès au cours, puis actifs et abandons.
        $access = $DB->get_records_sql(
            "SELECT userid, timeaccess FROM {user_lastaccess} WHERE courseid = :courseid AND userid $insql", $params);
        foreach ($access as $row) {
            $result->peruser[$row->userid]->lastseen = max($result->peruser[$row->userid]->lastseen, (int) $row->timeaccess);
        }
        $abandons = 0;
        foreach ($result->peruser as $u) {
            $result->active += $u->lastseen >= $now - self::ACTIVE_DAYS * DAYSECS ? 1 : 0;
            $abandons += $u->lastseen < $now - self::ABANDON_DAYS * DAYSECS ? 1 : 0;
        }
        $result->abandon = 100 * $abandons / count($userids);

        return $result;
    }

    /**
     * Synthèse de plusieurs cours : moyennes des indicateurs, sommes des volumes.
     *
     * @param \stdClass[] $courses résultats de course()
     * @return \stdClass
     */
    public static function merge(array $courses): \stdClass {
        $merged = (object) ['students' => 0, 'submitted' => 0, 'expected' => 0, 'done' => 0, 'active' => 0,
            'absences' => 0];
        foreach ($courses as $c) {
            foreach (['students', 'submitted', 'expected', 'done', 'active', 'absences'] as $key) {
                $merged->$key += $c->$key;
            }
        }
        foreach (['completion', 'grade', 'success', 'presence', 'abandon'] as $key) {
            $merged->$key = self::mean(array_column($courses, $key));
        }
        return $merged;
    }

    /**
     * Moyenne des notes (total du cours, en %) d'un ensemble d'étudiants sur un ensemble de cours.
     *
     * @param int[] $courseids
     * @param int[]|null $userids null = tous les étudiants de ces cours
     * @return float|null
     */
    public static function average_grade(array $courseids, ?array $userids = null): ?float {
        $grades = [];
        foreach ($courseids as $courseid) {
            $members = $userids === null ? null : array_values(array_intersect($userids, self::students($courseid)));
            if ($members === []) {
                continue;
            }
            foreach (self::course($courseid, $members)->peruser as $u) {
                if ($u->grade !== null) {
                    $grades[] = $u->grade;
                }
            }
        }
        return self::mean($grades);
    }

    /**
     * Classes (cohortes synchronisées) des cours donnés.
     *
     * @param int[] $courseids
     * @return array [cohortid => {id, name, courseids[]}]
     */
    public static function classes(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT e.id, e.courseid, c.id AS cohortid, c.name
               FROM {enrol} e JOIN {cohort} c ON c.id = e.customint1
              WHERE e.enrol = 'cohort' AND e.status = 0 AND e.courseid $insql", $params);
        $classes = [];
        foreach ($rows as $row) {
            $classes[$row->cohortid] ??= (object) ['id' => (int) $row->cohortid, 'name' => $row->name, 'courseids' => []];
            $classes[$row->cohortid]->courseids[] = (int) $row->courseid;
        }
        return $classes;
    }

    /**
     * Formation (catégorie de niveau programme : espace > domaine > programme) d'un cours.
     *
     * @param int $categoryid catégorie du cours
     * @return int|null identifiant de la catégorie programme
     */
    public static function formation_of(int $categoryid): ?int {
        $category = \core_course_category::get($categoryid, IGNORE_MISSING, true);
        if (!$category) {
            return null;
        }
        $ids = array_values(array_filter(explode('/', $category->path)));
        return isset($ids[2]) ? (int) $ids[2] : (int) end($ids);
    }

    /**
     * Connexions d'un utilisateur sur une période.
     *
     * @param int $userid
     * @param int $days
     * @return int
     */
    public static function logins(int $userid, int $days = 30): int {
        global $DB;
        try {
            return (int) $DB->count_records_select('logstore_standard_log',
                "userid = :userid AND eventname = :event AND timecreated >= :since",
                ['userid' => $userid, 'event' => '\\core\\event\\user_loggedin', 'since' => time() - $days * DAYSECS]);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Moyenne d'une liste, en ignorant les valeurs absentes.
     *
     * @param array $values
     * @return float|null
     */
    public static function mean(array $values): ?float {
        $values = array_filter($values, fn($v) => $v !== null);
        return $values ? array_sum($values) / count($values) : null;
    }

    /**
     * Pourcentage affiché, ou « - » sans donnée.
     *
     * @param float|null $value
     * @return string
     */
    public static function pct(?float $value): string {
        return $value === null ? '-' : round($value) . ' %';
    }
}

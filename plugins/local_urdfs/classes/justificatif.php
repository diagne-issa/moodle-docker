<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Justificatifs d'absence ou de retard des étudiant(e)s.
 *
 * - L'étudiant(e) voit ses absences, retards et absences excusées, séance par
 *   séance (appels du plugin Présence).
 * - Pour une absence ou un retard, il ou elle dépose un justificatif (motif,
 *   explication, preuves jointes) jusqu'à DELAI heures après la fin de la séance
 *   (réglage local_urdfs/justif_delai, 48 h par défaut). Tant qu'il n'est pas
 *   traité, le justificatif reste modifiable dans ce délai.
 * - Traitement : enseignant(e)s qui font l'appel dans le cours, responsable
 *   pédagogique de la formation, administration. Accepté : la séance passe
 *   en « Excusé » dans la feuille de présence (et la note de présence est
 *   recalculée) ; refusé : le statut ne change pas. Une réponse écrite
 *   accompagne la décision.
 *
 * @package    local_urdfs
 */
class justificatif {

    /** Motifs proposés. */
    const MOTIFS = ['sante', 'famille', 'transport', 'administratif', 'autre'];
    /** Pièces jointes : nombre, taille (octets), extensions. */
    const PJ_MAX = 5;
    const PJ_TAILLE = 5 * 1024 * 1024;
    const PJ_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'doc'];
    /** Statuts de présence qui peuvent être justifiés. */
    const JUSTIFIABLES = ['A', 'R'];

    /** Délai de dépôt, en heures après la fin de la séance. */
    public static function delai(): int {
        $h = (int) get_config('local_urdfs', 'justif_delai');
        return $h > 0 ? $h : 48;
    }

    /** Date limite de dépôt pour une séance (sessdate, duration). */
    public static function limite(\stdClass $s): int {
        return (int) $s->sessdate + (int) $s->duration + self::delai() * HOURSECS;
    }

    // -----------------------------------------------------------------
    // Côté étudiant(e)
    // -----------------------------------------------------------------

    /**
     * Absences, retards et absences excusées d'un(e) étudiant(e), du plus récent
     * au plus ancien, avec le justificatif éventuel.
     *
     * @return \stdClass[] sessionid, sessdate, duration, acronym, statut, courseid, cours, code, j (justificatif|null)
     */
    public static function absences(int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql("SELECT l.sessionid, s.sessdate, s.duration, st.acronym, st.description AS statut,
                                             a.course AS courseid, c.fullname AS cours, c.idnumber, c.shortname
                                        FROM {attendance_log} l
                                        JOIN {attendance_sessions} s ON s.id = l.sessionid
                                        JOIN {attendance} a ON a.id = s.attendanceid
                                        JOIN {course} c ON c.id = a.course
                                        JOIN {attendance_statuses} st ON st.id = l.statusid
                                       WHERE l.studentid = :u AND st.acronym IN ('A', 'R', 'E')
                                    ORDER BY s.sessdate DESC", ['u' => $userid]);
        $justifs = $DB->get_records('local_urdfs_justif', ['userid' => $userid], '', '*');
        $parsession = [];
        foreach ($justifs as $j) {
            $parsession[(int) $j->sessionid] = $j;
        }
        foreach ($rows as $r) {
            $r->code = $r->idnumber ?: $r->shortname;
            $r->j = $parsession[(int) $r->sessionid] ?? null;
        }
        return array_values($rows);
    }

    /** Peut déposer ou modifier un justificatif pour cette ligne de absences(). */
    public static function peut_deposer(\stdClass $row): bool {
        if ($row->j) {
            return $row->j->statut === 'soumis' && time() <= self::limite($row);
        }
        return in_array($row->acronym, self::JUSTIFIABLES, true) && time() <= self::limite($row);
    }

    /** La ligne de absences() d'une séance, ou null. */
    public static function ligne(int $userid, int $sessionid): ?\stdClass {
        foreach (self::absences($userid) as $r) {
            if ((int) $r->sessionid === $sessionid) {
                return $r;
            }
        }
        return null;
    }

    /**
     * Dépose ou modifie le justificatif de l'utilisateur courant pour une séance.
     *
     * @return int|string id du justificatif, ou clé d'erreur (theme_urdfs)
     */
    public static function enregistrer(int $sessionid, string $motif, string $commentaire) {
        global $DB, $USER;
        $row = self::ligne((int) $USER->id, $sessionid);
        if (!$row || !self::peut_deposer($row)) {
            return 'abs_err_delai';
        }
        if (!in_array($motif, self::MOTIFS, true)) {
            return 'abs_err_motif';
        }
        $now = time();
        if ($row->j) {
            $j = $row->j;
            $j->motif = $motif;
            $j->commentaire = $commentaire;
            $j->timemodified = $now;
            $DB->update_record('local_urdfs_justif', $j);
            $nouveau = false;
        } else {
            $j = (object) ['userid' => $USER->id, 'sessionid' => $sessionid, 'courseid' => $row->courseid,
                'statutinitial' => $row->acronym, 'motif' => $motif, 'commentaire' => $commentaire, 'statut' => 'soumis',
                'timecreated' => $now, 'timemodified' => $now];
            $j->id = $DB->insert_record('local_urdfs_justif', $j);
            $nouveau = true;
        }
        $err = self::joindre((int) $j->id);
        if ($nouveau) {
            self::notifier($j, 'nouveau');
        }
        return $err ?? (int) $j->id;
    }

    // -----------------------------------------------------------------
    // Côté équipe
    // -----------------------------------------------------------------

    /** Catégories (de la plus proche à la plus large) d'un cours. */
    protected static function categories_du_cours(int $courseid): array {
        global $DB;
        $path = $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                     WHERE c.id = ?", [$courseid]);
        return array_values(array_filter(array_map('intval', explode('/', (string) $path))));
    }

    /** Peut accepter ou refuser ce justificatif. */
    public static function peut_traiter(\stdClass $j): bool {
        if (is_siteadmin()) {
            return true;
        }
        $ctx = \context_course::instance((int) $j->courseid, IGNORE_MISSING);
        if ($ctx && has_capability('mod/attendance:takeattendances', $ctx)) {
            return true;
        }
        return (bool) array_intersect(self::categories_du_cours((int) $j->courseid), reclamation::perimetre_responsable());
    }

    /** Peut voir ce justificatif et ses preuves. */
    public static function peut_voir(\stdClass $j): bool {
        global $USER;
        return (int) $j->userid === (int) $USER->id || self::peut_traiter($j);
    }

    /** L'utilisateur courant traite-t-il des justificatifs (enseignant(e), responsable, administration) ? */
    public static function est_equipe(): bool {
        global $USER;
        if (is_siteadmin() || reclamation::perimetre_responsable()) {
            return true;
        }
        foreach (enrol_get_users_courses($USER->id, true, 'id') as $c) {
            if (has_capability('mod/attendance:takeattendances', \context_course::instance($c->id))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Justificatifs que l'utilisateur courant peut traiter.
     *
     * @param string[] $statuts
     * @return \stdClass[] avec etudiant, cours, code, sessdate, duration
     */
    public static function a_traiter(array $statuts = ['soumis'], int $limit = 200): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($statuts, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT j.*, s.sessdate, s.duration, c.fullname AS cours, c.idnumber, c.shortname,
                                             u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                                             u.middlename, u.alternatename
                                        FROM {local_urdfs_justif} j
                                        JOIN {attendance_sessions} s ON s.id = j.sessionid
                                        JOIN {course} c ON c.id = j.courseid
                                        JOIN {user} u ON u.id = j.userid
                                       WHERE j.statut $in
                                    ORDER BY j.timecreated DESC", $params, 0, $limit * 3);
        $out = [];
        foreach ($rows as $r) {
            if (count($out) >= $limit) {
                break;
            }
            if (self::peut_traiter($r)) {
                $r->etudiant = fullname($r);
                $r->code = $r->idnumber ?: $r->shortname;
                $out[] = $r;
            }
        }
        return $out;
    }

    /**
     * Accepte ou refuse un justificatif. Accepté : la séance passe en « Excusé ».
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function decider(\stdClass $j, string $decision, string $reponse): ?string {
        global $CFG, $DB, $USER;
        if (!in_array($decision, ['accepte', 'refuse'], true) || $j->statut !== 'soumis' || !self::peut_traiter($j)) {
            return 'abs_err_decision';
        }
        if ($decision === 'refuse' && trim($reponse) === '') {
            return 'abs_err_reponse';
        }
        if ($decision === 'accepte') {
            $session = $DB->get_record('attendance_sessions', ['id' => $j->sessionid], '*', MUST_EXIST);
            $excuse = $DB->get_record_select('attendance_statuses',
                "attendanceid = ? AND setnumber = ? AND acronym = 'E' AND deleted = 0",
                [$session->attendanceid, $session->statusset], 'id', IGNORE_MULTIPLE);
            if (!$excuse) {
                return 'abs_err_excuse';
            }
            $log = $DB->get_record('attendance_log', ['sessionid' => $j->sessionid, 'studentid' => $j->userid]);
            if ($log) {
                $log->statusid = $excuse->id;
                $log->remarks = trim(get_string('abs_remarque', 'theme_urdfs') . ' ' . $log->remarks);
                $log->timetaken = time();
                $log->takenby = $USER->id;
                $DB->update_record('attendance_log', $log);
                require_once($CFG->dirroot . '/mod/attendance/locallib.php');
                $att = $DB->get_record('attendance', ['id' => $session->attendanceid]);
                if ($att && $att->grade) {
                    attendance_update_users_grade($att, [(int) $j->userid]);
                }
            }
        }
        $j->statut = $decision;
        $j->reponse = $reponse;
        $j->traitepar = $USER->id;
        $j->timetraite = $j->timemodified = time();
        $DB->update_record('local_urdfs_justif', (object) ['id' => $j->id, 'statut' => $j->statut, 'reponse' => $j->reponse,
            'traitepar' => $j->traitepar, 'timetraite' => $j->timetraite, 'timemodified' => $j->timemodified]);
        self::notifier($j, $decision);
        return null;
    }

    // -----------------------------------------------------------------
    // Pièces jointes (contexte système, zone « justif », élément = id)
    // -----------------------------------------------------------------

    /** Fichiers joints. */
    public static function fichiers(int $id): array {
        return array_values(get_file_storage()->get_area_files(\context_system::instance()->id, 'local_urdfs', 'justif', $id,
            'filename', false));
    }

    /** URL de téléchargement d'un fichier joint. */
    public static function url_fichier(\stored_file $f): \moodle_url {
        return \moodle_url::make_pluginfile_url($f->get_contextid(), 'local_urdfs', 'justif', $f->get_itemid(),
            '/', $f->get_filename(), true);
    }

    /** Retire un fichier joint. */
    public static function retirer_fichier(int $id, int $fileid): void {
        foreach (self::fichiers($id) as $f) {
            if ((int) $f->get_id() === $fileid) {
                $f->delete();
            }
        }
    }

    /**
     * Enregistre les fichiers envoyés ($_FILES['pj'], multiple).
     *
     * @return string|null clé d'erreur (theme_urdfs), ou null
     */
    protected static function joindre(int $id): ?string {
        if (empty($_FILES['pj']['name']) || !is_array($_FILES['pj']['name'])) {
            return null;
        }
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $count = count(self::fichiers($id));
        $error = null;
        foreach ($_FILES['pj']['name'] as $i => $name) {
            if ($name === '' || (int) $_FILES['pj']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = clean_filename($name);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ((int) $_FILES['pj']['error'][$i] !== UPLOAD_ERR_OK || $_FILES['pj']['size'][$i] > self::PJ_TAILLE) {
                $error = 'recl_err_pj_taille';
                continue;
            }
            if (!in_array($ext, self::PJ_EXT, true)) {
                $error = 'recl_err_pj_type';
                continue;
            }
            if ($count >= self::PJ_MAX) {
                $error = 'recl_err_pj_nombre';
                break;
            }
            $tmp = $_FILES['pj']['tmp_name'][$i];
            if (!is_uploaded_file($tmp)) {
                continue;
            }
            $record = ['contextid' => $ctx->id, 'component' => 'local_urdfs', 'filearea' => 'justif', 'itemid' => $id,
                'filepath' => '/', 'filename' => $name];
            if ($fs->file_exists($ctx->id, 'local_urdfs', 'justif', $id, '/', $name)) {
                $record['filename'] = pathinfo($name, PATHINFO_FILENAME) . '-' . ($count + 1) . '.' . $ext;
            }
            $fs->create_file_from_pathname($record, $tmp);
            $count++;
        }
        return $error;
    }

    // -----------------------------------------------------------------
    // Notifications
    // -----------------------------------------------------------------

    /** Enseignant(e)s qui font l'appel dans le cours et responsables pédagogiques de la formation. */
    protected static function equipe_de(\stdClass $j): array {
        global $DB;
        $users = [];
        $ctx = \context_course::instance((int) $j->courseid);
        foreach (get_enrolled_users($ctx, 'mod/attendance:takeattendances', 0, 'u.id', null, 0, 0, true) as $u) {
            $users[$u->id] = $u->id;
        }
        if ($cats = self::categories_du_cours((int) $j->courseid)) {
            [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
            foreach ($DB->get_fieldset_sql("SELECT DISTINCT ra.userid FROM {role_assignments} ra
                                              JOIN {role} ro ON ro.id = ra.roleid AND ro.shortname = 'responsablepedagogique'
                                              JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                             WHERE ctx.instanceid $in", $params + ['lvl' => CONTEXT_COURSECAT]) as $id) {
                $users[$id] = $id;
            }
        }
        return $users;
    }

    /** Message à l'équipe (nouveau) ou à l'étudiant(e) (accepte, refuse). */
    protected static function notifier(\stdClass $j, string $evenement): void {
        global $DB, $USER;
        $url = new \moodle_url('/theme/urdfs/absences.php', $evenement === 'nouveau' ? ['id' => $j->id] : []);
        $session = $DB->get_record('attendance_sessions', ['id' => $j->sessionid], 'sessdate');
        $a = (object) ['cours' => format_string((string) $DB->get_field('course', 'fullname', ['id' => $j->courseid]), true,
                ['context' => \context_system::instance(), 'escape' => false]),
            'date' => $session ? userdate($session->sessdate, get_string('strftimedatetimeshort', 'langconfig')) : '',
            'etudiant' => fullname(\core_user::get_user($j->userid))];
        $dest = $evenement === 'nouveau' ? self::equipe_de($j) : [(int) $j->userid => (int) $j->userid];
        foreach ($dest as $userid) {
            if ((int) $userid === (int) $USER->id) {
                continue;
            }
            $m = new \core\message\message();
            $m->component = 'local_urdfs';
            $m->name = 'justificatif';
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $userid;
            $m->subject = get_string('abs_msg_' . $evenement . '_sujet', 'theme_urdfs', $a);
            $m->fullmessage = get_string('abs_msg_' . $evenement, 'theme_urdfs', $a) . "\n\n" . $url->out(false);
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = '<p>' . s(get_string('abs_msg_' . $evenement, 'theme_urdfs', $a)) . '</p><p><a href="'
                . $url->out() . '">' . get_string('abs_voir', 'theme_urdfs') . '</a></p>';
            $m->smallmessage = $m->subject;
            $m->notification = 1;
            $m->contexturl = $url->out(false);
            $m->contexturlname = get_string('abs_title', 'theme_urdfs');
            $m->courseid = $j->courseid;
            try {
                message_send($m);
            } catch (\Throwable $e) {
                debugging('Justificatif : notification non envoyée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            }
        }
    }
}

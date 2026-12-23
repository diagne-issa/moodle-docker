<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Examens : sessions, épreuves, convocations, suivi de la saisie et verrouillage des notes.
 *
 * - Le responsable pédagogique (sur ses formations) ou l'administration crée une
 *   session (normale ou rattrapage) pour une formation, un niveau ou un semestre,
 *   puis planifie ses épreuves : un cours, une date et une heure, une durée, une
 *   salle, des surveillant(e)s et des consignes.
 * - Contrôles : deux épreuves qui se chevauchent pour les mêmes étudiant(e)s, ou
 *   dans la même salle, sont signalées.
 * - Publication des convocations : les étudiant(e)s et les enseignant(e)s sont
 *   prévenu(e)s, chaque épreuve entre dans le calendrier du cours. Une épreuve
 *   modifiée ou supprimée après la publication est signalée de nouveau.
 * - Étudiant(e) : ses épreuves et sa convocation (PDF) ; enseignant(e) : les
 *   épreuves de ses cours et la liste d'émargement (PDF).
 * - Saisie des notes : avancement par cours, relance des enseignant(e)s, puis
 *   verrouillage des notes des cours de la session (plus aucune modification
 *   sans déverrouillage par le responsable ou l'administration).
 *
 * @package    local_urdfs
 */
class examen {

    /** Types de session. */
    const TYPES = ['normale', 'rattrapage'];

    // -----------------------------------------------------------------
    // Périmètres
    // -----------------------------------------------------------------

    /** Administration : tout le site (lecture). */
    public static function est_admin(): bool {
        return evaluation::est_admin();
    }

    /** Peut gérer les sessions de cette catégorie. */
    public static function peut_gerer(int $categoryid): bool {
        return evaluation::peut_gerer($categoryid);
    }

    /** Gère des sessions (administration ou responsable pédagogique). */
    public static function gestionnaire(): bool {
        return evaluation::gestionnaire();
    }

    /** Peut voir cette session (gestion ou lecture administration). */
    public static function peut_voir(\stdClass $s): bool {
        return self::est_admin() || self::peut_gerer((int) $s->categoryid);
    }

    /** Catégories proposées pour une session : formation, niveau, semestre (depth 3 à 5). */
    public static function categories(): array {
        global $DB;
        $scope = is_siteadmin() ? null : reclamation::perimetre_responsable();
        $out = [];
        foreach ($DB->get_records_select('course_categories', 'depth BETWEEN 3 AND 5', null, 'sortorder', 'id') as $c) {
            if ($scope === null || in_array((int) $c->id, $scope, true)) {
                $out[(int) $c->id] = reclamation::libelle_categorie((int) $c->id);
            }
        }
        return $out;
    }

    // -----------------------------------------------------------------
    // Données
    // -----------------------------------------------------------------

    /** Session ou exception. */
    public static function session(int $id): \stdClass {
        global $DB;
        return $DB->get_record('local_urdfs_exam_session', ['id' => $id], '*', MUST_EXIST);
    }

    /** Épreuves d'une session, par date, avec le cours. */
    public static function epreuves(int $sessionid): array {
        global $DB;
        return $DB->get_records_sql("SELECT e.*, c.fullname, c.shortname, c.idnumber
                                       FROM {local_urdfs_exam_epreuve} e JOIN {course} c ON c.id = e.courseid
                                      WHERE e.sessionid = ? ORDER BY e.timestart, c.sortorder", [$sessionid]);
    }

    /** Étudiant(e)s d'un cours (rôle de type étudiant), par nom. */
    public static function etudiants(int $courseid): array {
        global $DB;
        return $DB->get_records_sql("SELECT DISTINCT u.id, u.firstname, u.lastname, u.idnumber, u.email,
                                            u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
                                       FROM {role_assignments} ra
                                       JOIN {role} r ON r.id = ra.roleid AND r.archetype = 'student'
                                       JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                       JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.suspended = 0
                                      WHERE ctx.instanceid = :c
                                   ORDER BY u.lastname, u.firstname", ['lvl' => CONTEXT_COURSE, 'c' => $courseid]);
    }

    /** Enseignant(e)s d'un cours (peuvent noter). */
    public static function enseignants(int $courseid): array {
        $ctx = \context_course::instance($courseid, IGNORE_MISSING);
        return $ctx ? get_enrolled_users($ctx, 'moodle/grade:edit', 0, 'u.*', null, 0, 0, true) : [];
    }

    /**
     * Étudiant(e)s convoqué(e)s à une épreuve, avec leur numéro de place.
     *
     * Session normale : tous les étudiant(e)s du cours. Session de rattrapage :
     * seulement ceux dont le jury a décidé « rattrapage » et qui ont ce cours à
     * repasser (EC sous 10 dans une UE non validée).
     *
     * @return \stdClass[] userid => utilisateur + place (chaîne, ou '')
     */
    public static function convoques(\stdClass $e, ?\stdClass $s = null): array {
        global $DB;
        $s = $s ?? self::session((int) $e->sessionid);
        $users = self::etudiants((int) $e->courseid);
        if ($s->type === 'rattrapage') {
            $sem = jury::semestre_du_cours((int) $e->courseid);
            $users = array_filter($users, fn($u) => in_array((int) $e->courseid, jury::a_repasser((int) $u->id, $sem), true));
        }
        $places = !empty($e->id) ? $DB->get_records_menu('local_urdfs_exam_place', ['epreuveid' => $e->id], '', 'userid, place') : [];
        foreach ($users as $u) {
            $u->place = (string) ($places[$u->id] ?? '');
        }
        uasort($users, fn($a, $b) => ((int) $a->place ?: PHP_INT_MAX) <=> ((int) $b->place ?: PHP_INT_MAX)
            ?: strcoll($a->lastname . ' ' . $a->firstname, $b->lastname . ' ' . $b->firstname));
        return $users;
    }

    /**
     * Numérote les places des convoqué(e)s de chaque épreuve (ordre alphabétique) ;
     * les places déjà données sont conservées, les nouveaux arrivent à la suite.
     */
    public static function attribuer_places(\stdClass $s): void {
        global $DB;
        foreach (self::epreuves((int) $s->id) as $e) {
            $convoques = self::convoques($e, $s);
            $max = 0;
            foreach ($convoques as $u) {
                $max = max($max, (int) $u->place);
            }
            $nouveaux = array_filter($convoques, fn($u) => $u->place === '');
            uasort($nouveaux, fn($a, $b) => strcoll($a->lastname . ' ' . $a->firstname, $b->lastname . ' ' . $b->firstname));
            foreach ($nouveaux as $u) {
                $DB->insert_record('local_urdfs_exam_place', (object) ['epreuveid' => $e->id, 'userid' => $u->id,
                    'place' => (string) ++$max]);
            }
        }
    }

    /** L'utilisateur enseigne-t-il ce cours ? */
    public static function enseigne(int $courseid, int $userid): bool {
        $ctx = \context_course::instance($courseid, IGNORE_MISSING);
        return $ctx && is_enrolled($ctx, $userid, 'moodle/grade:edit', true);
    }

    /**
     * Épreuves publiées d'un(e) étudiant(e).
     *
     * @return \stdClass[] épreuve + cours + session (nom, type, sessionid)
     */
    public static function mes_epreuves(int $userid): array {
        global $DB;
        $courses = enrol_get_users_courses($userid, true, 'id');
        if (!$courses) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT e.*, c.fullname, c.shortname, c.idnumber, s.nom AS sessionnom, s.type AS sessiontype
                                        FROM {local_urdfs_exam_epreuve} e
                                        JOIN {local_urdfs_exam_session} s ON s.id = e.sessionid AND s.publiee > 0
                                        JOIN {course} c ON c.id = e.courseid
                                       WHERE e.courseid $in ORDER BY e.timestart", $params);
        // Seulement les cours suivis comme étudiant(e), et les épreuves où l'on est convoqué(e).
        $out = [];
        foreach ($rows as $e) {
            if (self::enseigne((int) $e->courseid, $userid)) {
                continue;
            }
            $convoques = self::convoques($e);
            if (!isset($convoques[$userid])) {
                continue;
            }
            $e->place = $convoques[$userid]->place;
            $out[$e->id] = $e;
        }
        return $out;
    }

    /** Épreuves (toutes sessions) des cours qu'enseigne l'utilisateur. */
    public static function epreuves_enseignant(int $userid): array {
        global $DB;
        $ids = [];
        foreach (enrol_get_users_courses($userid, true, 'id') as $c) {
            if ($c->id != SITEID && self::enseigne((int) $c->id, $userid)) {
                $ids[] = (int) $c->id;
            }
        }
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        return $DB->get_records_sql("SELECT e.*, c.fullname, c.shortname, c.idnumber, s.nom AS sessionnom, s.publiee, s.verrou,
                                            s.saisielimite
                                       FROM {local_urdfs_exam_epreuve} e
                                       JOIN {local_urdfs_exam_session} s ON s.id = e.sessionid
                                       JOIN {course} c ON c.id = e.courseid
                                      WHERE e.courseid $in ORDER BY e.timestart", $params);
    }

    // -----------------------------------------------------------------
    // Contrôles
    // -----------------------------------------------------------------

    /**
     * Chevauchements : mêmes étudiant(e)s ou même salle au même moment.
     *
     * @return array epreuveid => [['type' => 'etudiants'|'salle', 'avec' => épreuve, 'n' => nb]]
     */
    public static function conflits(int $sessionid): array {
        global $DB;
        $epreuves = array_values(self::epreuves($sessionid));
        $etudiants = [];
        foreach ($epreuves as $e) {
            $etudiants[$e->id] ??= array_keys(self::convoques($e));
        }
        $out = [];
        $chevauche = fn($a, $b) => $a->timestart < $b->timestart + $b->duree * 60 && $b->timestart < $a->timestart + $a->duree * 60;
        foreach ($epreuves as $i => $a) {
            foreach ($epreuves as $j => $b) {
                if ($j <= $i || !$chevauche($a, $b)) {
                    continue;
                }
                $communs = count(array_intersect($etudiants[$a->id], $etudiants[$b->id]));
                if ($communs) {
                    $out[$a->id][] = ['type' => 'etudiants', 'avec' => $b, 'n' => $communs];
                    $out[$b->id][] = ['type' => 'etudiants', 'avec' => $a, 'n' => $communs];
                }
            }
        }
        // Même salle : toutes sessions confondues.
        foreach ($epreuves as $a) {
            $salle = trim((string) $a->salle);
            if ($salle === '') {
                continue;
            }
            $autres = $DB->get_records_sql("SELECT e.*, c.fullname, c.shortname, c.idnumber
                                              FROM {local_urdfs_exam_epreuve} e JOIN {course} c ON c.id = e.courseid
                                             WHERE e.id <> :id AND " . $DB->sql_equal('e.salle', ':salle', false) . "
                                               AND e.timestart < :fin AND e.timestart + e.duree * 60 > :debut",
                ['id' => $a->id, 'salle' => $salle, 'fin' => $a->timestart + $a->duree * 60, 'debut' => $a->timestart]);
            foreach ($autres as $b) {
                $out[$a->id][] = ['type' => 'salle', 'avec' => $b, 'n' => 0];
            }
        }
        return $out;
    }

    // -----------------------------------------------------------------
    // Épreuves
    // -----------------------------------------------------------------

    /**
     * Ajoute ou modifie une épreuve.
     *
     * @return string|null clé d'erreur (theme_urdfs), ou null
     */
    public static function enregistrer_epreuve(\stdClass $s, array $in, ?\stdClass $old = null): ?string {
        global $DB;
        $courseid = (int) ($in['courseid'] ?? 0);
        if (!isset(evaluation::cours_de((int) $s->categoryid)[$courseid])) {
            return 'exam_err_cours';
        }
        $debut = (int) ($in['timestart'] ?? 0);
        $duree = (int) ($in['duree'] ?? 0);
        if (!$debut || $duree < 15 || $duree > 600) {
            return 'exam_err_horaire';
        }
        $rec = (object) ['sessionid' => $s->id, 'courseid' => $courseid, 'timestart' => $debut, 'duree' => $duree,
            'salle' => trim((string) ($in['salle'] ?? '')) ?: null,
            'surveillants' => trim((string) ($in['surveillants'] ?? '')) ?: null,
            'consignes' => trim((string) ($in['consignes'] ?? '')) ?: null, 'timemodified' => time()];
        if ($old) {
            $rec->id = $old->id;
            $rec->eventid = $old->eventid;
            $DB->update_record('local_urdfs_exam_epreuve', $rec);
        } else {
            $rec->eventid = 0;
            $rec->id = $DB->insert_record('local_urdfs_exam_epreuve', $rec);
        }
        if ($s->publiee) {
            self::evenement($rec);
            self::attribuer_places($s);
            $change = !$old || (int) $old->timestart !== $debut || (int) $old->duree !== $duree
                || (string) $old->salle !== (string) $rec->salle || (int) $old->courseid !== $courseid;
            if ($change) {
                self::notifier_epreuve($s, $rec, $old ? 'modifiee' : 'ajoutee');
            }
        }
        $DB->set_field('local_urdfs_exam_session', 'timemodified', time(), ['id' => $s->id]);
        return null;
    }

    /** Supprime une épreuve (et son événement ; prévient si les convocations sont publiées). */
    public static function supprimer_epreuve(\stdClass $s, \stdClass $e): void {
        global $DB;
        if ($s->publiee) {
            self::notifier_epreuve($s, $e, 'annulee');
        }
        self::supprimer_evenement($e);
        $DB->delete_records('local_urdfs_exam_place', ['epreuveid' => $e->id]);
        pj::supprimer('sujet', (int) $e->id);
        $DB->delete_records('local_urdfs_exam_epreuve', ['id' => $e->id]);
    }

    /** Supprime une session et ses épreuves. */
    public static function supprimer_session(\stdClass $s): void {
        global $DB;
        foreach (self::epreuves((int) $s->id) as $e) {
            self::supprimer_evenement($e);
            $DB->delete_records('local_urdfs_exam_place', ['epreuveid' => $e->id]);
            pj::supprimer('sujet', (int) $e->id);
        }
        $DB->delete_records('local_urdfs_exam_valid', ['sessionid' => $s->id]);
        $DB->delete_records('local_urdfs_exam_epreuve', ['sessionid' => $s->id]);
        $DB->delete_records('local_urdfs_exam_session', ['id' => $s->id]);
    }

    // -----------------------------------------------------------------
    // Calendrier
    // -----------------------------------------------------------------

    /** Crée ou met à jour l'événement de calendrier (cours) d'une épreuve. */
    public static function evenement(\stdClass $e): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $course = $DB->get_record('course', ['id' => $e->courseid], 'id, fullname, shortname, idnumber');
        if (!$course) {
            return;
        }
        $desc = [];
        if ($e->salle) {
            $desc[] = get_string('exam_salle', 'theme_urdfs') . ' : ' . s($e->salle);
        }
        $desc[] = get_string('exam_duree', 'theme_urdfs') . ' : ' . self::duree((int) $e->duree);
        if ($e->consignes) {
            $desc[] = nl2br(s($e->consignes));
        }
        $data = (object) ['name' => get_string('exam_evt', 'theme_urdfs', format_string($course->fullname)),
            'description' => '<p>' . implode('<br>', $desc) . '</p>', 'format' => FORMAT_HTML, 'courseid' => $course->id,
            'groupid' => 0, 'userid' => 0, 'modulename' => '', 'instance' => 0, 'eventtype' => 'course',
            'timestart' => (int) $e->timestart, 'timeduration' => (int) $e->duree * 60, 'visible' => 1,
            'location' => (string) ($e->salle ?? '')];
        $evt = $e->eventid ? \calendar_event::load((int) $e->eventid) : null;
        if ($evt && $DB->record_exists('event', ['id' => $e->eventid])) {
            $data->id = $evt->id;
            $evt->update($data, false);
        } else {
            $evt = \calendar_event::create($data, false);
            if ($evt) {
                $DB->set_field('local_urdfs_exam_epreuve', 'eventid', $evt->id, ['id' => $e->id]);
                $e->eventid = $evt->id;
            }
        }
    }

    /** Retire l'événement de calendrier d'une épreuve. */
    public static function supprimer_evenement(\stdClass $e): void {
        global $CFG, $DB;
        if (!$e->eventid || !$DB->record_exists('event', ['id' => $e->eventid])) {
            return;
        }
        require_once($CFG->dirroot . '/calendar/lib.php');
        \calendar_event::load((int) $e->eventid)->delete();
        $DB->set_field('local_urdfs_exam_epreuve', 'eventid', 0, ['id' => $e->id]);
    }

    // -----------------------------------------------------------------
    // Publication des convocations
    // -----------------------------------------------------------------

    /**
     * Publie les convocations : calendrier, messages aux étudiant(e)s et aux enseignant(e)s.
     *
     * @return int nombre de messages envoyés
     */
    public static function publier(\stdClass $s): int {
        global $DB;
        $epreuves = self::epreuves((int) $s->id);
        foreach ($epreuves as $e) {
            self::evenement($e);
        }
        $DB->update_record('local_urdfs_exam_session', (object) ['id' => $s->id, 'publiee' => time(), 'timemodified' => time()]);
        self::attribuer_places($s);
        $etudiants = [];
        $enseignants = [];
        foreach ($epreuves as $e) {
            foreach (self::convoques($e, $s) as $u) {
                $etudiants[$u->id] = (int) $u->id;
            }
            foreach (self::enseignants((int) $e->courseid) as $u) {
                $enseignants[$u->id] = (int) $u->id;
            }
        }
        $a = (object) ['session' => format_string($s->nom), 'formation' => reclamation::libelle_texte((int) $s->categoryid)];
        $url = new \moodle_url('/theme/urdfs/examens.php');
        $n = 0;
        foreach ($etudiants as $to) {
            $n += (int) self::envoyer('examen', $to, get_string('exam_msg_conv_sujet', 'theme_urdfs', $a),
                get_string('exam_msg_conv', 'theme_urdfs', $a), $url);
        }
        foreach (array_diff_key($enseignants, $etudiants) as $to) {
            $n += (int) self::envoyer('examen', $to, get_string('exam_msg_ens_sujet', 'theme_urdfs', $a),
                get_string('exam_msg_ens', 'theme_urdfs', $a), $url);
        }
        return $n;
    }

    /** Retire la publication (les convocations ne sont plus visibles, les événements sont retirés). */
    public static function depublier(\stdClass $s): void {
        global $DB;
        foreach (self::epreuves((int) $s->id) as $e) {
            self::supprimer_evenement($e);
        }
        $DB->update_record('local_urdfs_exam_session', (object) ['id' => $s->id, 'publiee' => 0, 'timemodified' => time()]);
    }

    /** Prévient les étudiant(e)s d'un cours qu'une épreuve est ajoutée, modifiée ou annulée. */
    protected static function notifier_epreuve(\stdClass $s, \stdClass $e, string $quoi): void {
        global $DB;
        $course = $DB->get_record('course', ['id' => $e->courseid], 'id, fullname');
        if (!$course) {
            return;
        }
        $a = (object) ['cours' => format_string($course->fullname), 'session' => format_string($s->nom),
            'date' => userdate((int) $e->timestart, get_string('strftimedaydatetime', 'langconfig')),
            'salle' => $e->salle ?: '–'];
        $url = new \moodle_url('/theme/urdfs/examens.php');
        $dest = array_keys(self::convoques($e, $s));
        foreach (array_keys(self::enseignants((int) $e->courseid)) as $id) {
            $dest[] = $id;
        }
        foreach (array_unique($dest) as $to) {
            self::envoyer('examen', (int) $to, get_string('exam_msg_' . $quoi . '_sujet', 'theme_urdfs', $a),
                get_string('exam_msg_' . $quoi, 'theme_urdfs', $a), $url);
        }
    }

    /** Envoie une notification. */
    public static function envoyer(string $provider, int $to, string $sujet, string $texte, \moodle_url $url): bool {
        $m = new \core\message\message();
        $m->component = 'local_urdfs';
        $m->name = $provider;
        $m->userfrom = \core_user::get_noreply_user();
        $m->userto = $to;
        $m->subject = $sujet;
        $m->fullmessage = $texte . "\n\n" . $url->out(false);
        $m->fullmessageformat = FORMAT_PLAIN;
        $m->fullmessagehtml = '<p>' . s($texte) . '</p><p><a href="' . $url->out() . '">' . s($sujet) . '</a></p>';
        $m->smallmessage = $sujet;
        $m->notification = 1;
        $m->contexturl = $url->out(false);
        $m->contexturlname = $sujet;
        try {
            return (bool) message_send($m);
        } catch (\Throwable $e) {
            debugging('Examens : message non envoyé (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            return false;
        }
    }

    // -----------------------------------------------------------------
    // Saisie et verrouillage des notes
    // -----------------------------------------------------------------

    /** Cours concernés par une session : ceux de ses épreuves, sinon ceux de sa catégorie. */
    public static function cours_session(\stdClass $s): array {
        $ids = array_values(array_unique(array_map(fn($e) => (int) $e->courseid, self::epreuves((int) $s->id))));
        return $ids ?: array_map('intval', array_keys(evaluation::cours_de((int) $s->categoryid)));
    }

    /**
     * Avancement de la saisie : étudiant(e)s ayant une note d'examen (ou, si le
     * cours n'est pas pondéré, une note finale).
     *
     * @return \stdClass notees, total, verrou (bool)
     */
    public static function saisie(int $courseid, ?\stdClass $s = null): \stdClass {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $etudiants = $s && $s->type === 'rattrapage'
            ? array_keys(self::convoques((object) ['id' => 0, 'courseid' => $courseid, 'sessionid' => $s->id], $s))
            : array_keys(self::etudiants($courseid));
        $res = (object) ['notees' => 0, 'total' => count($etudiants), 'verrou' => false];
        $item = \grade_item::fetch_course_item($courseid);
        if (!$item || !$etudiants) {
            $res->verrou = $item ? (bool) $item->is_locked() : false;
            return $res;
        }
        [$in, $params] = $DB->get_in_or_equal($etudiants, SQL_PARAMS_NAMED);
        // Cours pondéré : la saisie porte sur la note d'examen, pas sur le contrôle continu.
        $compte = ponderation::item_examen($courseid) ?: $item;
        $res->notees = $DB->count_records_select('grade_grades', "itemid = :it AND finalgrade IS NOT NULL AND userid $in",
            $params + ['it' => $compte->id]);
        $res->verrou = (bool) $item->is_locked();
        return $res;
    }

    /** Verrouille (ou déverrouille) toutes les notes de ces cours. */
    public static function verrouiller_cours(array $courseids, bool $verrou): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        foreach ($courseids as $cid) {
            grade_regrade_final_grades((int) $cid);
            foreach (\grade_item::fetch_all(['courseid' => (int) $cid]) ?: [] as $gi) {
                $gi->set_locked($verrou ? time() : 0, true, false);
            }
        }
    }

    /** Verrouille ou déverrouille les notes d'une session. */
    public static function verrouiller(\stdClass $s, bool $verrou): void {
        global $DB;
        self::verrouiller_cours(self::cours_session($s), $verrou);
        $DB->update_record('local_urdfs_exam_session', (object) ['id' => $s->id, 'verrou' => $verrou ? time() : 0,
            'timemodified' => time()]);
    }

    /**
     * Relance les enseignant(e)s des cours dont la saisie n'est pas terminée.
     *
     * @return int nombre de messages
     */
    public static function relancer(\stdClass $s): int {
        global $DB;
        $n = 0;
        foreach (self::cours_session($s) as $cid) {
            $st = self::saisie($cid, $s);
            if ($st->verrou || !$st->total || $st->notees >= $st->total) {
                continue;
            }
            $course = $DB->get_record('course', ['id' => $cid], 'id, fullname');
            $a = (object) ['cours' => format_string($course->fullname), 'manque' => $st->total - $st->notees,
                'total' => $st->total, 'limite' => $s->saisielimite
                    ? userdate((int) $s->saisielimite, get_string('strftimedatefullshort', 'langconfig')) : '–'];
            $url = new \moodle_url('/grade/report/grader/index.php', ['id' => $cid]);
            foreach (self::enseignants($cid) as $u) {
                $n += (int) self::envoyer('jury', (int) $u->id, get_string('exam_msg_relance_sujet', 'theme_urdfs', $a),
                    get_string('exam_msg_relance', 'theme_urdfs', $a), $url);
            }
        }
        return $n;
    }

    // -----------------------------------------------------------------
    // Validation des notes par l'enseignant(e)
    // -----------------------------------------------------------------

    /** Formation (catégorie de profondeur 3) d'un cours, ou 0. */
    public static function formation_du_cours(int $courseid): int {
        global $DB;
        $path = (string) $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                              WHERE c.id = ?", [$courseid]);
        $parts = array_values(array_filter(explode('/', $path)));
        return isset($parts[2]) ? (int) $parts[2] : 0;
    }

    /** Validation des notes d'un cours pour une session, ou null. */
    public static function validation(int $sessionid, int $courseid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_urdfs_exam_valid', ['sessionid' => $sessionid, 'courseid' => $courseid]) ?: null;
    }

    /**
     * L'enseignant(e) valide ses notes : elles sont verrouillées et le responsable est prévenu.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function valider_notes(\stdClass $s, int $courseid): ?string {
        global $DB, $USER;
        if (!self::enseigne($courseid, (int) $USER->id) || !in_array($courseid, self::cours_session($s), true)) {
            return 'exam_err_valid_droit';
        }
        $st = self::saisie($courseid, $s);
        if (!$st->total || $st->notees < $st->total) {
            return 'exam_err_valid_incomplet';
        }
        $v = self::validation((int) $s->id, $courseid);
        if ($v && $v->statut === 'validee') {
            return 'exam_err_valid_deja';
        }
        $rec = (object) ['sessionid' => $s->id, 'courseid' => $courseid, 'userid' => $USER->id, 'statut' => 'validee',
            'motif' => null, 'controlepar' => 0, 'timevalide' => time(), 'timecontrole' => 0];
        if ($v) {
            $rec->id = $v->id;
            $DB->update_record('local_urdfs_exam_valid', $rec);
        } else {
            $DB->insert_record('local_urdfs_exam_valid', $rec);
        }
        self::verrouiller_cours([$courseid], true);
        $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname');
        $a = (object) ['cours' => format_string($course->fullname), 'session' => format_string($s->nom), 'nom' => fullname($USER)];
        $url = new \moodle_url('/theme/urdfs/examens.php', ['session' => $s->id], 'saisie');
        foreach (stage::responsables(self::formation_du_cours($courseid)) ?: array_keys(get_admins()) as $to) {
            self::envoyer('jury', (int) $to, get_string('exam_msg_valid_sujet', 'theme_urdfs', $a),
                get_string('exam_msg_valid', 'theme_urdfs', $a), $url);
        }
        return null;
    }

    /**
     * Le responsable renvoie les notes à l'enseignant(e) : elles sont déverrouillées.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function renvoyer_notes(\stdClass $s, int $courseid, string $motif): ?string {
        global $DB, $USER;
        if (!self::peut_gerer((int) $s->categoryid)) {
            return 'recl_err_perimetre';
        }
        if (trim($motif) === '') {
            return 'exam_err_motif';
        }
        $v = self::validation((int) $s->id, $courseid);
        if (!$v || $v->statut !== 'validee') {
            return 'exam_err_valid_absente';
        }
        $DB->update_record('local_urdfs_exam_valid', (object) ['id' => $v->id, 'statut' => 'renvoyee', 'motif' => trim($motif),
            'controlepar' => $USER->id, 'timecontrole' => time()]);
        self::verrouiller_cours([$courseid], false);
        $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname');
        $a = (object) ['cours' => format_string($course->fullname), 'session' => format_string($s->nom), 'motif' => trim($motif)];
        $url = new \moodle_url('/grade/report/grader/index.php', ['id' => $courseid]);
        foreach (self::enseignants($courseid) as $u) {
            self::envoyer('jury', (int) $u->id, get_string('exam_msg_renvoi_sujet', 'theme_urdfs', $a),
                get_string('exam_msg_renvoi', 'theme_urdfs', $a), $url);
        }
        return null;
    }

    // -----------------------------------------------------------------
    // Sujets et corrigés (confidentiels)
    // -----------------------------------------------------------------

    /** Peut voir et télécharger le sujet d'une épreuve (jamais un(e) étudiant(e)). */
    public static function peut_voir_sujet(\stdClass $e): bool {
        global $USER;
        return self::enseigne((int) $e->courseid, (int) $USER->id) || self::peut_voir(self::session((int) $e->sessionid));
    }

    /** L'enseignant(e) peut déposer ou remplacer le sujet (jusqu'au début de l'épreuve). */
    public static function peut_deposer_sujet(\stdClass $e): bool {
        global $USER;
        return self::enseigne((int) $e->courseid, (int) $USER->id) && (int) $e->timestart > time();
    }

    /**
     * Dépôt du sujet ou du corrigé ($_FILES[$field]) ; un nouveau sujet annule la validation.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function deposer_sujet(\stdClass $e, string $quoi, string $field): ?string {
        global $DB;
        if (!self::peut_deposer_sujet($e) || !in_array($quoi, ['sujet', 'corrige'], true)) {
            return 'exam_err_sujet_droit';
        }
        if (empty($_FILES[$field]['name'])) {
            return 'stg_err_fichier';
        }
        $err = pj::joindre('sujet', (int) $e->id, $field, '/' . $quoi . '/');
        if (!$err && $quoi === 'sujet' && $e->sujetvalide) {
            $DB->update_record('local_urdfs_exam_epreuve', (object) ['id' => $e->id, 'sujetvalide' => 0, 'sujetvalidepar' => 0]);
        }
        return $err;
    }

    /** Le responsable valide le sujet (bon à tirer). */
    public static function valider_sujet(\stdClass $s, \stdClass $e): ?string {
        global $DB, $USER;
        if (!self::peut_gerer((int) $s->categoryid)) {
            return 'recl_err_perimetre';
        }
        if (!pj::fichiers('sujet', (int) $e->id, '/sujet/')) {
            return 'exam_err_sujet_absent';
        }
        $DB->update_record('local_urdfs_exam_epreuve', (object) ['id' => $e->id, 'sujetvalide' => time(), 'sujetvalidepar' => $USER->id]);
        return null;
    }

    // -----------------------------------------------------------------
    // Affichage
    // -----------------------------------------------------------------

    /** Durée lisible : 2 h, 1 h 30, 45 min. */
    public static function duree(int $minutes): string {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $h ? $h . ' h' . ($m ? ' ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '') : $m . ' min';
    }
}

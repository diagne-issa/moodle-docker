<?php
// This file is part of Moodle - http://moodle.org/

namespace local_urdfs\task;

/**
 * Rappel avant chaque séance de cours.
 *
 * Toutes les 10 minutes, cherche les séances (plugin Présence) qui commencent
 * bientôt et prévient les étudiants de la séance (et du groupe, si la séance
 * est réservée à un groupe) ainsi que les enseignants qui font l'appel.
 * Délais réglables, en heures avant la séance (par défaut 24 et 1 : la
 * veille et une heure avant). Chaque rappel n'est envoyé qu'une fois ; si
 * plusieurs délais sont déjà atteints (séance ajoutée au dernier moment),
 * seul le plus proche est envoyé.
 *
 * Trente minutes avant la fin, l'intervenant(e) et les tuteur(rice)s qui
 * n'ont pas encore fait l'appel ou rempli le cahier de texte reçoivent un
 * rappel vers « Ma séance » (ligne de suivi avec le délai FIN).
 *
 * @package    local_urdfs
 */
class rappel_seances extends \core\task\scheduled_task {

    /** Rappel avant la fin : minutes avant la fin, et délai enregistré dans local_urdfs_rappels. */
    const AVANT_FIN = 30;
    const FIN = -1;

    /**
     * Nom de la tâche (Administration du site > Serveur > Tâches planifiées).
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_rappel_seances', 'local_urdfs');
    }

    /**
     * Délais configurés, en heures, du plus grand au plus petit.
     *
     * @return int[]
     */
    public static function delais(): array {
        $delais = array_filter(array_map('intval', explode(',', (string) get_config('local_urdfs', 'rappel_delais'))));
        rsort($delais);
        return $delais ?: [24, 1];
    }

    /**
     * Envoie les rappels dus.
     */
    public function execute() {
        global $DB;

        $now = time();
        $delais = self::delais();
        $sessions = $DB->get_records_sql(
            "SELECT s.id, s.sessdate, s.duration, s.groupid, s.description, a.id AS attendanceid, a.course
               FROM {attendance_sessions} s
               JOIN {attendance} a ON a.id = s.attendanceid
              WHERE s.sessdate > :now AND s.sessdate <= :horizon",
            ['now' => $now, 'horizon' => $now + max($delais) * HOURSECS]);

        foreach ($sessions as $session) {
            // Délais atteints pour cette séance ; on envoie le plus proche.
            $atteints = array_values(array_filter($delais, fn($d) => $session->sessdate - $now <= $d * HOURSECS));
            if (!$atteints) {
                continue;
            }
            $delai = min($atteints);
            if ($DB->record_exists('local_urdfs_rappels', ['sessionid' => $session->id, 'delai' => $delai])) {
                continue;
            }
            $sent = $this->notify($session, $delai);
            foreach ($atteints as $d) {
                if (!$DB->record_exists('local_urdfs_rappels', ['sessionid' => $session->id, 'delai' => $d])) {
                    $DB->insert_record('local_urdfs_rappels', (object) ['sessionid' => $session->id, 'delai' => $d,
                        'destinataires' => $d == $delai ? $sent : 0, 'timesent' => $now]);
                }
            }
            mtrace("Séance {$session->id} (cours {$session->course}) : rappel à {$delai} h envoyé à {$sent} personne(s).");
        }
        $this->fin_de_seance($now);
    }

    /**
     * Rappel 30 minutes avant la fin d'un créneau : appel et cahier de texte à faire.
     *
     * @param int $now
     */
    protected function fin_de_seance(int $now): void {
        global $DB;
        $marge = self::AVANT_FIN * MINSECS;
        // Créneaux dont la fin tombe entre maintenant + 30 min et il y a une heure (tâche en retard).
        $creneaux = $DB->get_records_select('local_urdfs_creneau',
            'sessionid > 0 AND timestart + duree * 60 <= :a AND timestart + duree * 60 > :b',
            ['a' => $now + $marge, 'b' => $now - HOURSECS]);
        foreach ($creneaux as $cr) {
            if ($DB->record_exists('local_urdfs_rappels', ['sessionid' => $cr->sessionid, 'delai' => self::FIN])) {
                continue;
            }
            $appel = (bool) $DB->get_field('attendance_sessions', 'lasttaken', ['id' => $cr->sessionid]);
            $cahier = (bool) \local_urdfs\seance::fiche($cr);
            $sent = ($appel && $cahier) ? 0 : $this->notify_fin($cr, $appel, $cahier);
            $DB->insert_record('local_urdfs_rappels', (object) ['sessionid' => $cr->sessionid, 'delai' => self::FIN,
                'destinataires' => $sent, 'timesent' => $now]);
            mtrace("Créneau {$cr->id} : rappel de fin de séance envoyé à {$sent} personne(s).");
        }
    }

    /**
     * Prévient l'intervenant(e) et les tuteur(rice)s qu'il reste l'appel ou le cahier de texte.
     *
     * @return int nombre de destinataires
     */
    protected function notify_fin(\stdClass $cr, bool $appel, bool $cahier): int {
        global $DB;
        $course = get_course($cr->courseid);
        $context = \context_course::instance($course->id);
        $users = array_filter(get_enrolled_users($context, '', 0, 'u.*', null, 0, 0, true),
            fn($u) => \local_urdfs\seance::concerne($cr, (int) $u->id));
        $cours = trim(preg_split('/ [-–-] /u', format_string($course->fullname, true, ['context' => $context]))[0]);
        $url = new \moodle_url('/theme/urdfs/seance.php', ['id' => $cr->id]);
        $reste = !$appel && !$cahier ? 'rappel_fin_tout' : (!$appel ? 'rappel_fin_appel' : 'rappel_fin_cahier');
        foreach ($users as $user) {
            $a = (object) ['cours' => $cours, 'url' => $url->out(false), 'reste' => get_string($reste, 'local_urdfs'),
                'fin' => userdate($cr->timestart + $cr->duree * MINSECS, get_string('strftimetime', 'langconfig'), $user->timezone)];
            $message = new \core\message\message();
            $message->component = 'local_urdfs';
            $message->name = 'rappel_seance';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->courseid = $course->id;
            $message->notification = 1;
            $message->subject = get_string('rappel_fin_sujet', 'local_urdfs', $a);
            $message->fullmessage = get_string('rappel_fin_texte', 'local_urdfs', $a);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = get_string('rappel_fin_html', 'local_urdfs', $a);
            $message->smallmessage = $message->subject;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('seance_titre', 'local_urdfs');
            message_send($message);
        }
        return count($users);
    }

    /**
     * Prévient les participants d'une séance.
     *
     * @param \stdClass $session séance, avec attendanceid et course
     * @param int $delai délai du rappel, en heures
     * @return int nombre de destinataires
     */
    protected function notify(\stdClass $session, int $delai): int {
        global $DB;
        $course = get_course($session->course);
        $cm = get_coursemodule_from_instance('attendance', $session->attendanceid, $course->id, false, IGNORE_MISSING);
        if (!$cm || !$course->visible) {
            return 0;
        }
        $context = \context_module::instance($cm->id);
        $users = get_enrolled_users($context, 'mod/attendance:canbelisted', (int) $session->groupid, 'u.*', null, 0, 0, true)
            + get_enrolled_users($context, 'mod/attendance:takeattendances', 0, 'u.*', null, 0, 0, true);

        // Intitulé du cours sans le niveau et l'année (« Algorithmique - L1 Data & IA - 2026 »).
        $cours = trim(preg_split('/ [-–-] /u', format_string($course->fullname, true, ['context' => $context]))[0]);
        $sujet = trim(strip_tags(str_replace('<br>', ' · ', (string) $session->description)));
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);

        // L'intervenant(e) et les tuteur(rice)s vont directement à « Ma séance » (appel, cahier de texte).
        $creneau = $DB->get_record('local_urdfs_creneau', ['sessionid' => $session->id]);
        foreach ($users as $user) {
            $url = $creneau && \local_urdfs\seance::concerne($creneau, (int) $user->id)
                ? new \moodle_url('/theme/urdfs/seance.php', ['id' => $creneau->id])
                : new \moodle_url('/course/view.php', ['id' => $course->id]);
            $quand = userdate($session->sessdate, get_string('strftimedaydatetime', 'langconfig'), $user->timezone);
            $fin = userdate($session->sessdate + $session->duration, get_string('strftimetime', 'langconfig'), $user->timezone);
            $heure = userdate($session->sessdate, get_string('strftimetime', 'langconfig'), $user->timezone);
            $a = (object) ['cours' => $cours, 'quand' => $quand, 'heure' => $heure, 'fin' => $fin, 'sujet' => $sujet ?: '-',
                'url' => $url->out(false), 'delai' => $delai == 1 ? get_string('dansuneheure', 'local_urdfs')
                    : ($delai == 24 ? get_string('demain', 'local_urdfs') : get_string('dansnheures', 'local_urdfs', $delai))];

            $message = new \core\message\message();
            $message->component = 'local_urdfs';
            $message->name = 'rappel_seance';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->courseid = $course->id;
            $message->notification = 1;
            $message->subject = get_string('rappel_sujet', 'local_urdfs', $a);
            $message->fullmessage = get_string('rappel_texte', 'local_urdfs', $a);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = get_string('rappel_html', 'local_urdfs', $a);
            $message->smallmessage = $message->subject;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $cours;
            message_send($message);
        }
        return count($users);
    }
}

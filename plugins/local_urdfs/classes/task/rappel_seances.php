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
 * @package    local_urdfs
 */
class rappel_seances extends \core\task\scheduled_task {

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
    }

    /**
     * Prévient les participants d'une séance.
     *
     * @param \stdClass $session séance, avec attendanceid et course
     * @param int $delai délai du rappel, en heures
     * @return int nombre de destinataires
     */
    protected function notify(\stdClass $session, int $delai): int {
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
        $sujet = trim(strip_tags($session->description));
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);

        foreach ($users as $user) {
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

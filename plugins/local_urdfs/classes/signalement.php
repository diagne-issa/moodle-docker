<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Remontée de problèmes de la classe par le responsable de classe (délégué).
 *
 * - Le responsable de classe (rôle « responsableclasse » sur un cours ou une
 *   catégorie) signale un problème : enseignement, emploi du temps, salle et
 *   matériel, informatique, vie de classe, autre.
 * - Les problèmes pédagogiques (enseignement, emploi du temps, vie de classe)
 *   vont au responsable pédagogique de la formation ; les autres à
 *   l'administration. Cycle : ouvert -> encours -> resolu, avec une réponse ;
 *   le délégué est prévenu à chaque étape.
 *
 * @package    local_urdfs
 */
class signalement {

    const CATEGORIES = ['enseignement', 'emploi', 'salle', 'informatique', 'vie', 'autre'];
    const PEDAGOGIQUES = ['enseignement', 'emploi', 'vie'];

    /** Cours (classes) où l'utilisateur est responsable de classe. */
    public static function classes(int $userid): array {
        global $DB;
        $ids = [];
        foreach ($DB->get_records_sql("SELECT ctx.id, ctx.contextlevel, ctx.instanceid
                                         FROM {role_assignments} ra
                                         JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'responsableclasse'
                                         JOIN {context} ctx ON ctx.id = ra.contextid
                                        WHERE ra.userid = ?", [$userid]) as $c) {
            if ((int) $c->contextlevel === CONTEXT_COURSE) {
                $ids[(int) $c->instanceid] = (int) $c->instanceid;
            } else if ((int) $c->contextlevel === CONTEXT_COURSECAT) {
                foreach (array_keys(evaluation::cours_de((int) $c->instanceid)) as $cid) {
                    $ids[(int) $cid] = (int) $cid;
                }
            }
        }
        if (!$ids) {
            return [];
        }
        return $DB->get_records_list('course', 'id', array_values($ids), 'sortorder', 'id, fullname, shortname, idnumber');
    }

    /** Traite ce signalement (responsable de la formation pour le pédagogique, administration pour tout). */
    public static function peut_traiter(\stdClass $s): bool {
        if (is_siteadmin() || has_capability('moodle/site:viewreports', \context_system::instance())) {
            return true;
        }
        return in_array($s->categorie, self::PEDAGOGIQUES, true)
            && in_array(examen::formation_du_cours((int) $s->courseid), reclamation::perimetre_responsable(), true);
    }

    /** Traite des signalements. */
    public static function equipe(): bool {
        return is_siteadmin() || has_capability('moodle/site:viewreports', \context_system::instance())
            || (bool) reclamation::perimetre_responsable();
    }

    /** Destinataires d'un nouveau signalement. */
    protected static function destinataires(\stdClass $s): array {
        $admins = array_keys(get_admins());
        if (in_array($s->categorie, self::PEDAGOGIQUES, true)) {
            return stage::responsables(examen::formation_du_cours((int) $s->courseid)) ?: $admins;
        }
        return $admins;
    }

    /**
     * Nouveau signalement.
     *
     * @return int|string identifiant, ou clé d'erreur
     */
    public static function creer(int $courseid, string $categorie, string $titre, string $description) {
        global $DB, $USER;
        if (!isset(self::classes((int) $USER->id)[$courseid])) {
            return 'sig_err_classe';
        }
        if (!in_array($categorie, self::CATEGORIES, true)) {
            return 'sig_err_categorie';
        }
        if (trim($titre) === '' || trim($description) === '') {
            return 'sig_err_texte';
        }
        $s = (object) ['userid' => $USER->id, 'courseid' => $courseid, 'categorie' => $categorie, 'titre' => trim($titre),
            'description' => trim($description), 'statut' => 'ouvert', 'reponse' => null, 'handledby' => 0, 'timecreated' => time(),
            'timemodified' => time(), 'timeclosed' => 0];
        $s->id = $DB->insert_record('local_urdfs_signalement', $s);
        foreach (self::destinataires($s) as $to) {
            self::notifier($s, (int) $to, 'nouveau', new \moodle_url('/theme/urdfs/signalements.php'));
        }
        return (int) $s->id;
    }

    /**
     * Prise en charge ou résolution, avec une réponse.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function changer(\stdClass $s, string $statut, string $reponse): ?string {
        global $DB, $USER;
        $permis = ['ouvert' => ['encours', 'resolu'], 'encours' => ['resolu']];
        if (!self::peut_traiter($s) || !in_array($statut, $permis[$s->statut] ?? [], true)) {
            return 'sig_err_droit';
        }
        if ($statut === 'resolu' && trim($reponse) === '') {
            return 'sig_err_reponse';
        }
        $rec = (object) ['id' => $s->id, 'statut' => $statut, 'handledby' => $USER->id, 'timemodified' => time()];
        if (trim($reponse) !== '') {
            $rec->reponse = trim($reponse);
        }
        if ($statut === 'resolu') {
            $rec->timeclosed = time();
        }
        $DB->update_record('local_urdfs_signalement', $rec);
        $s = $DB->get_record('local_urdfs_signalement', ['id' => $s->id]);
        self::notifier($s, (int) $s->userid, $statut, new \moodle_url('/theme/urdfs/signalements.php'));
        return null;
    }

    /** Signalements, avec la classe et le délégué. */
    public static function liste(array $where, array $params = [], int $limit = 300): array {
        global $DB;
        return $DB->get_records_sql("SELECT s.*, c.fullname, c.shortname, c.idnumber, u.firstname, u.lastname, u.firstnamephonetic,
                                            u.lastnamephonetic, u.middlename, u.alternatename
                                       FROM {local_urdfs_signalement} s
                                       JOIN {course} c ON c.id = s.courseid
                                       JOIN {user} u ON u.id = s.userid"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.timecreated DESC', $params, 0, $limit);
    }

    /** Nombre de signalements ouverts à traiter (menu). */
    public static function nb_a_traiter(): int {
        return self::equipe() ? count(array_filter(self::liste(["s.statut = 'ouvert'"]), fn($s) => self::peut_traiter($s))) : 0;
    }

    /** Notification. */
    protected static function notifier(\stdClass $s, int $to, string $evenement, \moodle_url $url): void {
        global $DB;
        $c = $DB->get_record('course', ['id' => $s->courseid], 'id, fullname');
        $u = $DB->get_record('user', ['id' => $s->userid], 'id, firstname, lastname');
        $a = (object) ['titre' => $s->titre, 'classe' => $c ? format_string($c->fullname) : '', 'nom' => $u ? fullname($u) : '',
            'categorie' => get_string('sig_cat_' . $s->categorie, 'theme_urdfs'), 'reponse' => (string) $s->reponse];
        examen::envoyer('report', $to, get_string('sig_msg_' . $evenement . '_sujet', 'theme_urdfs', $a),
            get_string('sig_msg_' . $evenement, 'theme_urdfs', $a), $url);
    }
}

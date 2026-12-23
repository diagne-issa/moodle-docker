<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Demandes de documents officiels par les étudiant(e)s, avec suivi.
 *
 * Cycle : soumise (l'étudiant(e) peut l'annuler) -> encours (prise en charge
 * par la scolarité) -> prete (document disponible : fichier joint ou à retirer)
 * -> remise ; ou rejetee (réponse obligatoire). annulee : retirée par l'étudiant(e).
 * La scolarité (administration) traite ; chaque changement est notifié.
 *
 * @package    local_urdfs
 */
class demande {

    /** Documents demandables. */
    const TYPES = ['reussite', 'releve', 'scolarite', 'diplome', 'autre'];

    /** Duplicatas : demandés depuis « Mes documents », pas depuis le formulaire (voir delivrance). */
    const DUPLICATAS = ['dupcertificat', 'dupattestation'];
    /** Statuts encore à traiter. */
    const ACTIFS = ['soumise', 'encours'];

    /** La scolarité / l'administration traite les demandes. */
    public static function peut_traiter(): bool {
        return evaluation::est_admin();
    }

    /** Peut voir cette demande. */
    public static function peut_voir(\stdClass $d): bool {
        global $USER;
        return (int) $d->userid === (int) $USER->id || self::peut_traiter();
    }

    /** Demandes d'un(e) étudiant(e). */
    public static function miennes(int $userid): array {
        global $DB;
        return $DB->get_records('local_urdfs_demande', ['userid' => $userid], 'timecreated DESC');
    }

    /** Demandes par statut, avec le nom de l'étudiant(e). */
    public static function liste(array $statuts, int $limit = 200): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($statuts, SQL_PARAMS_NAMED);
        return $DB->get_records_sql("SELECT d.*, u.firstname, u.lastname, u.idnumber, u.firstnamephonetic, u.lastnamephonetic,
                                            u.middlename, u.alternatename
                                       FROM {local_urdfs_demande} d JOIN {user} u ON u.id = d.userid
                                      WHERE d.statut $in ORDER BY d.timecreated ASC", $params, 0, $limit);
    }

    /** Nombre de demandes à traiter (menu). */
    public static function nb_a_traiter(): int {
        global $DB;
        return self::peut_traiter() ? $DB->count_records_select('local_urdfs_demande', "statut = 'soumise'") : 0;
    }

    /**
     * Nouvelle demande.
     *
     * @return int|string identifiant, ou clé d'erreur
     */
    public static function creer(string $type, int $exemplaires, string $commentaire, int $courseid = 0) {
        global $DB, $USER;
        if (!in_array($type, self::TYPES, true) && !in_array($type, self::DUPLICATAS, true)) {
            return 'dem_err_type';
        }
        if (in_array($type, self::DUPLICATAS, true) && trim($commentaire) === '') {
            return 'dem_err_motif';
        }
        if ($type === 'autre' && trim($commentaire) === '') {
            return 'dem_err_precisez';
        }
        $d = (object) ['userid' => $USER->id, 'type' => $type, 'courseid' => $courseid, 'exemplaires' => max(1, min(5, $exemplaires)),
            'commentaire' => trim($commentaire) ?: null, 'statut' => 'soumise', 'reponse' => null, 'handledby' => 0,
            'timecreated' => time(), 'timemodified' => time(), 'timeclosed' => 0];
        $d->id = $DB->insert_record('local_urdfs_demande', $d);
        foreach (get_admins() as $a) {
            self::notifier($d, (int) $a->id, 'nouvelle');
        }
        return (int) $d->id;
    }

    /** L'étudiant(e) annule sa demande (tant qu'elle n'est pas prise en charge). */
    public static function annuler(\stdClass $d): bool {
        global $DB, $USER;
        if ((int) $d->userid !== (int) $USER->id || $d->statut !== 'soumise') {
            return false;
        }
        $DB->update_record('local_urdfs_demande', (object) ['id' => $d->id, 'statut' => 'annulee', 'timemodified' => time(),
            'timeclosed' => time()]);
        return true;
    }

    /**
     * La scolarité fait avancer la demande.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function changer(\stdClass $d, string $statut, string $reponse): ?string {
        global $DB, $USER;
        $permis = ['soumise' => ['encours', 'prete', 'rejetee'], 'encours' => ['prete', 'rejetee'], 'prete' => ['remise']];
        if (!self::peut_traiter() || !in_array($statut, $permis[$d->statut] ?? [], true)) {
            return 'dem_err_statut';
        }
        if ($statut === 'rejetee' && trim($reponse) === '') {
            return 'dem_err_reponse';
        }
        $rec = (object) ['id' => $d->id, 'statut' => $statut, 'handledby' => $USER->id, 'timemodified' => time()];
        if (trim($reponse) !== '') {
            $rec->reponse = trim($reponse);
        }
        if (in_array($statut, ['remise', 'rejetee'], true)) {
            $rec->timeclosed = time();
        }
        $DB->update_record('local_urdfs_demande', $rec);
        $d = $DB->get_record('local_urdfs_demande', ['id' => $d->id]);
        self::notifier($d, (int) $d->userid, $statut);
        return null;
    }

    /** Clôture par la plateforme (duplicata téléchargé) : « remise », sans notification. */
    public static function changer_systeme(\stdClass $d, string $statut): void {
        global $DB;
        $DB->update_record('local_urdfs_demande', (object) ['id' => $d->id, 'statut' => $statut, 'timemodified' => time(),
            'timeclosed' => time()]);
    }

    /** Intitulé du document demandé (avec le cours pour un duplicata d'attestation). */
    public static function libelle(\stdClass $d): string {
        global $DB;
        $l = get_string('dem_type_' . $d->type, 'theme_urdfs');
        if (!empty($d->courseid) && ($c = $DB->get_record('course', ['id' => $d->courseid], 'id, idnumber, shortname'))) {
            $l .= ' – ' . ($c->idnumber ?: $c->shortname);
        }
        return $l;
    }

    /** Notification (étudiant(e) ou scolarité). */
    protected static function notifier(\stdClass $d, int $to, string $evenement): void {
        global $DB;
        $u = $DB->get_record('user', ['id' => $d->userid], 'id, firstname, lastname');
        $a = (object) ['doc' => self::libelle($d), 'nom' => $u ? fullname($u) : '',
            'reponse' => (string) $d->reponse];
        $url = new \moodle_url('/theme/urdfs/demandes.php', $evenement === 'nouvelle' ? ['vue' => 'traiter'] : []);
        if ($evenement !== 'nouvelle' && in_array($d->type, self::DUPLICATAS, true)) {
            $url = new \moodle_url('/theme/urdfs/documents.php'); // Le duplicata se télécharge depuis « Mes documents ».
        }
        examen::envoyer('demande', $to, get_string('dem_msg_' . $evenement . '_sujet', 'theme_urdfs', $a),
            get_string('dem_msg_' . $evenement, 'theme_urdfs', $a), $url);
    }
}

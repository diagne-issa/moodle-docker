<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Réclamations des étudiant·e·s.
 *
 * - Sur une note (type « note ») : une matière (cours) du relevé, seulement
 *   pendant une période de réclamation ouverte par le responsable pédagogique
 *   (ou l'administration) pour la formation, le niveau ou le semestre.
 * - Générale (type « generale ») : service, locaux, informatique… à tout moment.
 *
 * Cycle : soumise (l'étudiant·e peut la modifier ou l'annuler) -> encours (prise
 * en charge, verrouillée) -> acceptee / rejetee (note) ou traitee / rejetee
 * (générale), avec une réponse écrite. annulee : retirée par l'étudiant·e.
 *
 * Traitement : réclamation de note -> administration, responsable pédagogique de
 * la formation, enseignant·e·s du cours ; générale -> administration et
 * technopédagogues.
 *
 * @package    local_urdfs
 */
class reclamation {

    /** Motifs d'une réclamation de note. */
    const MOTIFS = ['saisie', 'absente', 'correction', 'calcul', 'autre'];
    /** Services concernés par une réclamation générale. */
    const SERVICES = ['scolarite', 'informatique', 'locaux', 'proprete', 'restauration', 'autre'];
    /** Statuts où la réclamation attend une réponse. */
    const ACTIFS = ['soumise', 'encours'];
    /** Pièces jointes : nombre, taille (octets), extensions. */
    const PJ_MAX = 5;
    const PJ_TAILLE = 5 * 1024 * 1024;
    const PJ_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'doc'];

    // -----------------------------------------------------------------
    // Périodes de réclamation de notes
    // -----------------------------------------------------------------

    /** Catégories (de la plus proche à la plus large) d'un cours. */
    protected static function categories_du_cours(int $courseid): array {
        global $DB;
        $path = $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                     WHERE c.id = ?", [$courseid]);
        return array_reverse(array_values(array_filter(array_map('intval', explode('/', (string) $path)))));
    }

    /** Période ouverte maintenant pour ce cours, ou null. */
    public static function campagne_ouverte(int $courseid): ?\stdClass {
        global $DB;
        $cats = self::categories_du_cours($courseid);
        if (!$cats) {
            return null;
        }
        [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
        $now = time();
        $rec = $DB->get_records_select('local_urdfs_reclam_campagne', "categoryid $in AND timestart <= :a AND timeend >= :b",
            $params + ['a' => $now, 'b' => $now], 'timeend DESC', '*', 0, 1);
        return $rec ? reset($rec) : null;
    }

    /** Libellé d'une catégorie à partir de la formation : « Formation › Niveau › Semestre ». */
    public static function libelle_categorie(int $categoryid): string {
        global $DB;
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        $ids = array_slice(array_values(array_filter(explode('/', $path))), 2);
        if (!$ids) {
            return format_string((string) $DB->get_field('course_categories', 'name', ['id' => $categoryid]));
        }
        $names = $DB->get_records_list('course_categories', 'id', $ids, '', 'id, name');
        return implode(' › ', array_map(fn($i) => format_string($names[$i]->name ?? ''), $ids));
    }

    /** Même libellé, en texte brut (messages, PDF). */
    public static function libelle_texte(int $categoryid): string {
        return html_entity_decode(self::libelle_categorie($categoryid), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** La période est-elle ouverte en ce moment ? */
    public static function est_ouverte(\stdClass $campagne): bool {
        $now = time();
        return $campagne->timestart <= $now && $campagne->timeend >= $now;
    }

    // -----------------------------------------------------------------
    // Droits
    // -----------------------------------------------------------------

    /** Administration ou technopédagogue (traitent les réclamations générales). */
    public static function equipe_generale(): bool {
        return is_siteadmin() || has_capability('moodle/course:create', \context_system::instance());
    }

    /** Catégories où l'utilisateur·rice courant·e est responsable pédagogique (avec les sous-catégories). */
    public static function perimetre_responsable(): array {
        global $DB, $USER;
        static $cache = [];
        if (isset($cache[$USER->id])) {
            return $cache[$USER->id];
        }
        $ids = [];
        $cats = $DB->get_records_sql("SELECT DISTINCT cc.id, cc.path
                                        FROM {role_assignments} ra
                                        JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'responsablepedagogique'
                                        JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                        JOIN {course_categories} cc ON cc.id = ctx.instanceid
                                       WHERE ra.userid = :u", ['lvl' => CONTEXT_COURSECAT, 'u' => $USER->id]);
        foreach ($cats as $c) {
            $ids[(int) $c->id] = (int) $c->id;
            foreach ($DB->get_fieldset_select('course_categories', 'id', $DB->sql_like('path', ':p'),
                    ['p' => $c->path . '/%']) as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }
        return $cache[$USER->id] = array_values($ids);
    }

    /** Peut ouvrir ou fermer une période de réclamation pour cette catégorie. */
    public static function peut_gerer_campagne(int $categoryid): bool {
        return is_siteadmin() || in_array($categoryid, self::perimetre_responsable(), true);
    }

    /** Peut traiter (prendre en charge, répondre) cette réclamation. */
    public static function peut_traiter(\stdClass $r): bool {
        global $DB;
        if (is_siteadmin()) {
            return true;
        }
        if ($r->type === 'generale') {
            return self::equipe_generale();
        }
        $cat = (int) $DB->get_field('course', 'category', ['id' => $r->courseid]);
        if ($cat && in_array($cat, self::perimetre_responsable(), true)) {
            return true;
        }
        $ctx = \context_course::instance($r->courseid, IGNORE_MISSING);
        return $ctx && has_capability('moodle/grade:edit', $ctx);
    }

    /** Peut voir cette réclamation : son auteur·rice ou qui la traite. */
    public static function peut_voir(\stdClass $r): bool {
        global $USER;
        return (int) $r->userid === (int) $USER->id || self::peut_traiter($r);
    }

    /** L'utilisateur·rice courant·e traite-t-il·elle des réclamations ? */
    public static function est_equipe(): bool {
        global $USER;
        if (self::equipe_generale() || self::perimetre_responsable()) {
            return true;
        }
        foreach (enrol_get_users_courses($USER->id, true, 'id') as $c) {
            if (has_capability('moodle/grade:edit', \context_course::instance($c->id))) {
                return true;
            }
        }
        return false;
    }

    /** L'auteur·rice peut-il·elle encore modifier ou annuler ? */
    public static function modifiable(\stdClass $r): bool {
        global $DB, $USER;
        if ((int) $r->userid !== (int) $USER->id || $r->statut !== 'soumise') {
            return false;
        }
        if ($r->type === 'note') {
            $c = $DB->get_record('local_urdfs_reclam_campagne', ['id' => $r->campagneid]);
            return $c && self::est_ouverte($c);
        }
        return true;
    }

    // -----------------------------------------------------------------
    // Lecture
    // -----------------------------------------------------------------

    /** Réclamations de l'utilisateur·rice, les plus récentes d'abord. */
    public static function miennes(int $userid): array {
        global $DB;
        return $DB->get_records_sql("SELECT r.*, c.idnumber, c.fullname
                                       FROM {local_urdfs_reclamation} r
                                  LEFT JOIN {course} c ON c.id = r.courseid
                                      WHERE r.userid = ?
                                   ORDER BY r.timecreated DESC", [$userid]);
    }

    /** Réclamation de note en cours (non annulée) pour ce cours et cette période. */
    public static function existante(int $userid, int $courseid, int $campagneid): ?\stdClass {
        global $DB;
        $r = $DB->get_records_select('local_urdfs_reclamation',
            "userid = ? AND courseid = ? AND campagneid = ? AND type = 'note' AND statut <> 'annulee'",
            [$userid, $courseid, $campagneid], 'id DESC', '*', 0, 1);
        return $r ? reset($r) : null;
    }

    /** Réclamations que l'utilisateur·rice courant·e peut traiter, filtrées par statut. */
    public static function a_traiter(array $statuts, string $type = ''): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($statuts, SQL_PARAMS_NAMED);
        $where = "r.statut $in";
        if ($type !== '') {
            $where .= ' AND r.type = :t';
            $params['t'] = $type;
        }
        $rows = $DB->get_records_sql("SELECT r.*, c.idnumber, c.fullname, u.firstname, u.lastname, u.firstnamephonetic,
                                             u.lastnamephonetic, u.middlename, u.alternatename, u.username
                                        FROM {local_urdfs_reclamation} r
                                        JOIN {user} u ON u.id = r.userid
                                   LEFT JOIN {course} c ON c.id = r.courseid
                                       WHERE $where
                                    ORDER BY CASE r.statut WHEN 'soumise' THEN 0 WHEN 'encours' THEN 1 ELSE 2 END,
                                             r.timecreated DESC", $params, 0, 500);
        return array_filter($rows, fn($r) => self::peut_traiter($r));
    }

    // -----------------------------------------------------------------
    // Écriture
    // -----------------------------------------------------------------

    /**
     * Crée ou modifie une réclamation de l'utilisateur·rice courant·e.
     *
     * @param array $in type, courseid, motif, objet, description
     * @param ?\stdClass $existing réclamation à modifier
     * @return int|string id, ou clé de chaîne d'erreur
     */
    public static function enregistrer(array $in, ?\stdClass $existing = null) {
        global $DB, $USER;
        $type = $existing->type ?? ($in['type'] === 'generale' ? 'generale' : 'note');
        $motif = (string) ($in['motif'] ?? '');
        $description = trim((string) ($in['description'] ?? ''));
        $objet = trim(\core_text::substr((string) ($in['objet'] ?? ''), 0, 255));
        if (!in_array($motif, $type === 'note' ? self::MOTIFS : self::SERVICES, true)) {
            return 'recl_err_motif';
        }
        if (\core_text::strlen($description) < 10) {
            return 'recl_err_description';
        }
        if ($type === 'generale' && $objet === '') {
            return 'recl_err_objet';
        }
        $now = time();
        if ($existing) {
            if (!self::modifiable($existing)) {
                return 'recl_err_verrou';
            }
            $DB->update_record('local_urdfs_reclamation', (object) ['id' => $existing->id, 'motif' => $motif,
                'objet' => $objet, 'description' => $description, 'timemodified' => $now]);
            return (int) $existing->id;
        }

        $rec = (object) ['type' => $type, 'userid' => $USER->id, 'courseid' => 0, 'campagneid' => 0, 'note' => null,
            'motif' => $motif, 'objet' => $objet, 'description' => $description, 'statut' => 'soumise',
            'timecreated' => $now, 'timemodified' => $now];
        if ($type === 'note') {
            $courseid = (int) ($in['courseid'] ?? 0);
            $campagne = $courseid ? self::campagne_ouverte($courseid) : null;
            if (!$campagne) {
                return 'recl_err_fermee';
            }
            if (!is_enrolled(\context_course::instance($courseid), $USER, '', true)) {
                return 'recl_err_cours';
            }
            if (self::existante((int) $USER->id, $courseid, (int) $campagne->id)) {
                return 'recl_err_doublon';
            }
            $rec->courseid = $courseid;
            $rec->campagneid = $campagne->id;
            $rec->note = self::note_du_cours((int) $USER->id, $courseid);
        }
        $rec->id = $DB->insert_record('local_urdfs_reclamation', $rec);
        self::notifier($rec, 'nouvelle');
        return (int) $rec->id;
    }

    /** Annulation par l'auteur·rice (seulement tant qu'elle est « soumise »). */
    public static function annuler(\stdClass $r): bool {
        global $DB, $USER;
        // Possible même après la fin de la période, tant que personne ne l'a prise en charge.
        if ((int) $r->userid !== (int) $USER->id || $r->statut !== 'soumise') {
            return false;
        }
        $DB->update_record('local_urdfs_reclamation', (object) ['id' => $r->id, 'statut' => 'annulee',
            'timemodified' => time(), 'timeclosed' => time()]);
        return true;
    }

    /** Prise en charge : la réclamation est verrouillée pour l'étudiant·e. */
    public static function prendre(\stdClass $r): void {
        global $DB, $USER;
        if ($r->statut !== 'soumise' || !self::peut_traiter($r)) {
            return;
        }
        $DB->update_record('local_urdfs_reclamation', (object) ['id' => $r->id, 'statut' => 'encours',
            'handledby' => $USER->id, 'timemodified' => time()]);
        $r->statut = 'encours';
        self::notifier($r, 'statut');
    }

    /**
     * Réponse finale.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function repondre(\stdClass $r, string $decision, string $reponse, ?float $notecorrigee): ?string {
        global $DB, $USER;
        if (!in_array($r->statut, self::ACTIFS, true) || !self::peut_traiter($r)) {
            return 'recl_err_verrou';
        }
        $ok = $r->type === 'note' ? ['acceptee', 'rejetee'] : ['traitee', 'rejetee'];
        if (!in_array($decision, $ok, true)) {
            return 'recl_err_decision';
        }
        if (trim($reponse) === '') {
            return 'recl_err_reponse';
        }
        if ($notecorrigee !== null && ($notecorrigee < 0 || $notecorrigee > 20)) {
            return 'recl_err_note';
        }
        $now = time();
        $DB->update_record('local_urdfs_reclamation', (object) ['id' => $r->id, 'statut' => $decision,
            'reponse' => trim($reponse), 'notecorrigee' => $r->type === 'note' && $decision === 'acceptee' ? $notecorrigee : null,
            'handledby' => $USER->id, 'timemodified' => $now, 'timeclosed' => $now]);
        $r->statut = $decision;
        self::notifier($r, 'statut');
        return null;
    }

    /** Note finale du cours sur 20 (ou null). */
    public static function note_du_cours(int $userid, int $courseid): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch_course_item($courseid);
        if (!$item) {
            return null;
        }
        $g = $item->get_final($userid);
        if (!$g || $g->finalgrade === null || $item->grademax <= $item->grademin) {
            return null;
        }
        return round(($g->finalgrade - $item->grademin) / ($item->grademax - $item->grademin) * 20, 2);
    }

    // -----------------------------------------------------------------
    // Pièces jointes (contexte système, zone « reclamation », élément = id)
    // -----------------------------------------------------------------

    /** Fichiers joints. */
    public static function fichiers(int $id): array {
        $fs = get_file_storage();
        return array_values($fs->get_area_files(\context_system::instance()->id, 'local_urdfs', 'reclamation', $id,
            'filename', false));
    }

    /** URL de téléchargement d'un fichier joint. */
    public static function url_fichier(\stored_file $f): \moodle_url {
        return \moodle_url::make_pluginfile_url($f->get_contextid(), 'local_urdfs', 'reclamation', $f->get_itemid(),
            '/', $f->get_filename(), true);
    }

    /**
     * Enregistre les fichiers envoyés ($_FILES[$field], multiple).
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function joindre(int $id, string $field = 'pj'): ?string {
        if (empty($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) {
            return null;
        }
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        $count = count(self::fichiers($id));
        $error = null;
        foreach ($_FILES[$field]['name'] as $i => $name) {
            if ($name === '' || (int) $_FILES[$field]['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = clean_filename($name);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ((int) $_FILES[$field]['error'][$i] !== UPLOAD_ERR_OK || $_FILES[$field]['size'][$i] > self::PJ_TAILLE) {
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
            $tmp = $_FILES[$field]['tmp_name'][$i];
            if (!is_uploaded_file($tmp)) {
                continue;
            }
            $record = ['contextid' => $ctx->id, 'component' => 'local_urdfs', 'filearea' => 'reclamation', 'itemid' => $id,
                'filepath' => '/', 'filename' => $name];
            if ($fs->file_exists($ctx->id, 'local_urdfs', 'reclamation', $id, '/', $name)) {
                $record['filename'] = pathinfo($name, PATHINFO_FILENAME) . '-' . ($count + 1) . '.' . $ext;
            }
            $fs->create_file_from_pathname($record, $tmp);
            $count++;
        }
        return $error;
    }

    /** Retire un fichier joint (auteur·rice, tant que modifiable). */
    public static function retirer_fichier(\stdClass $r, int $fileid): void {
        foreach (self::fichiers((int) $r->id) as $f) {
            if ((int) $f->get_id() === $fileid) {
                $f->delete();
            }
        }
    }

    // -----------------------------------------------------------------
    // Notifications
    // -----------------------------------------------------------------

    /** Qui traite cette réclamation (pour la notification d'une nouvelle). */
    protected static function equipe_de(\stdClass $r): array {
        global $DB;
        $users = [];
        if ($r->type === 'generale') {
            foreach (get_users_by_capability(\context_system::instance(), 'moodle/course:create', 'u.id') as $u) {
                $users[$u->id] = $u->id;
            }
            foreach (get_admins() as $u) {
                $users[$u->id] = $u->id;
            }
            return $users;
        }
        $ctx = \context_course::instance($r->courseid);
        foreach (get_enrolled_users($ctx, 'moodle/grade:edit', 0, 'u.id', null, 0, 0, true) as $u) {
            $users[$u->id] = $u->id;
        }
        $cats = self::categories_du_cours((int) $r->courseid);
        if ($cats) {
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

    /** Message à l'équipe (nouvelle) ou à l'étudiant·e (changement de statut). */
    public static function notifier(\stdClass $r, string $evenement): void {
        global $DB;
        $url = new \moodle_url('/theme/urdfs/reclamations.php', ['id' => $r->id]);
        $sujet = $r->type === 'note'
            ? $DB->get_field('course', 'fullname', ['id' => $r->courseid])
            : $r->objet;
        $a = (object) ['sujet' => format_string((string) $sujet, true, ['context' => \context_system::instance(), 'escape' => false]),
            'statut' => get_string('recl_statut_' . $r->statut, 'theme_urdfs'),
            'auteur' => fullname(\core_user::get_user($r->userid))];
        $dest = $evenement === 'nouvelle' ? self::equipe_de($r) : [(int) $r->userid => (int) $r->userid];
        foreach ($dest as $userid) {
            if ((int) $userid === (int) $GLOBALS['USER']->id) {
                continue;
            }
            $m = new \core\message\message();
            $m->component = 'local_urdfs';
            $m->name = 'reclamation';
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $userid;
            $m->subject = get_string('recl_msg_' . $evenement . '_sujet', 'theme_urdfs', $a);
            $m->fullmessage = get_string('recl_msg_' . $evenement, 'theme_urdfs', $a) . "\n\n" . $url->out(false);
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = '<p>' . s(get_string('recl_msg_' . $evenement, 'theme_urdfs', $a)) . '</p><p><a href="'
                . $url->out() . '">' . get_string('recl_voir', 'theme_urdfs') . '</a></p>';
            $m->smallmessage = $m->subject;
            $m->notification = 1;
            $m->contexturl = $url->out(false);
            $m->contexturlname = get_string('recl_title', 'theme_urdfs');
            $m->courseid = $r->courseid ?: SITEID;
            try {
                message_send($m);
            } catch (\Throwable $e) {
                debugging('Réclamation : notification non envoyée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            }
        }
    }
}

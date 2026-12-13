<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Podcasts : épisodes audio écoutés en ligne ou téléchargés pour l'écoute hors connexion.
 *
 * Portée d'un épisode : toute la plateforme (courseid = categoryid = 0), une formation,
 * un niveau ou un semestre (categoryid, avec ses sous-catégories), ou un cours (courseid).
 *
 * Publication :
 * - administration et technopédagogues : toutes les portées ;
 * - responsable pédagogique : ses formations et leurs cours ;
 * - enseignant·e : ses cours.
 * Un épisode peut rester en brouillon (visible seulement par qui peut le gérer).
 *
 * Fichier audio : contexte système, zone « podcast », élément = id de l'épisode.
 *
 * @package    local_urdfs
 */
class podcast {

    /** Thèmes (séries) d'épisodes. */
    const THEMES = ['cours', 'revision', 'orientation', 'campus', 'interview', 'info'];
    /** Formats audio acceptés. */
    const EXT = ['mp3', 'm4a', 'aac', 'ogg', 'oga', 'opus', 'wav', 'webm'];
    /** Taille maximale d'un fichier (octets), dans la limite de PHP. */
    const TAILLE = 100 * 1024 * 1024;
    /** Épisodes par page. */
    const PAR_PAGE = 12;

    // -----------------------------------------------------------------
    // Droits
    // -----------------------------------------------------------------

    /** Administration ou technopédagogue : toutes les portées. */
    public static function equipe(): bool {
        return is_siteadmin() || has_capability('moodle/course:create', \context_system::instance());
    }

    /** Cours où l'utilisateur·rice courant·e enseigne (peut ajouter des activités). */
    public static function cours_enseignes(): array {
        global $USER;
        static $cache = [];
        if (!isset($cache[$USER->id])) {
            $cache[$USER->id] = [];
            foreach (enrol_get_users_courses($USER->id, true, 'id, fullname, idnumber, category') as $c) {
                if ($c->id != SITEID && has_capability('moodle/course:manageactivities', \context_course::instance($c->id))) {
                    $cache[$USER->id][(int) $c->id] = $c;
                }
            }
        }
        return $cache[$USER->id];
    }

    /** Peut publier au moins pour une portée. */
    public static function peut_publier(): bool {
        return self::equipe() || reclamation::perimetre_responsable() || self::cours_enseignes();
    }

    /** Peut publier pour cette portée. */
    public static function peut_publier_portee(int $courseid, int $categoryid): bool {
        global $DB;
        if (self::equipe()) {
            return true;
        }
        $perimetre = reclamation::perimetre_responsable();
        if ($categoryid) {
            return in_array($categoryid, $perimetre, true);
        }
        if ($courseid) {
            $cat = (int) $DB->get_field('course', 'category', ['id' => $courseid]);
            return in_array($cat, $perimetre, true) || isset(self::cours_enseignes()[$courseid]);
        }
        return false;
    }

    /** Peut modifier, supprimer ou voir les écoutes de cet épisode. */
    public static function peut_gerer(\stdClass $p): bool {
        global $USER;
        return (int) $p->userid === (int) $USER->id || self::peut_publier_portee((int) $p->courseid, (int) $p->categoryid);
    }

    /** Catégories (avec leurs parentes) des cours où l'utilisateur·rice est inscrit·e. */
    protected static function mes_categories(int $userid): array {
        global $DB;
        $ids = [];
        $courses = enrol_get_users_courses($userid, true, 'id, category');
        $cats = array_unique(array_map(fn($c) => (int) $c->category, $courses));
        if ($cats) {
            foreach ($DB->get_records_list('course_categories', 'id', $cats, '', 'id, path') as $c) {
                foreach (array_filter(explode('/', $c->path)) as $id) {
                    $ids[(int) $id] = (int) $id;
                }
            }
        }
        return array_values($ids);
    }

    /**
     * Condition SQL des épisodes que l'utilisateur·rice courant·e peut voir.
     *
     * @return array [sql, params]
     */
    protected static function condition_visibles(): array {
        global $DB, $USER;
        if (self::equipe()) {
            return ['1 = 1', []];
        }
        $courses = array_map('intval', array_keys(enrol_get_users_courses($USER->id, true, 'id')));
        $cats = self::mes_categories((int) $USER->id);
        $perimetre = reclamation::perimetre_responsable();
        $params = ['me' => $USER->id];
        $portee = ['(p.courseid = 0 AND p.categoryid = 0)'];
        $gere = ['p.userid = :me'];
        if ($courses) {
            [$in, $pa] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED, 'pc');
            $portee[] = "p.courseid $in";
            $params += $pa;
        }
        if ($cats) {
            [$in, $pa] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED, 'pk');
            $portee[] = "p.categoryid $in";
            $params += $pa;
        }
        if ($perimetre) {
            [$in, $pa] = $DB->get_in_or_equal($perimetre, SQL_PARAMS_NAMED, 'pr');
            [$in2, $pa2] = $DB->get_in_or_equal($perimetre, SQL_PARAMS_NAMED, 'ps');
            $resp = "(p.categoryid $in OR p.courseid IN (SELECT id FROM {course} WHERE category $in2))";
            $portee[] = $resp;
            $gere[] = $resp;
            $params += $pa + $pa2;
        }
        if ($ens = array_keys(self::cours_enseignes())) {
            [$in, $pa] = $DB->get_in_or_equal($ens, SQL_PARAMS_NAMED, 'pe');
            $gere[] = "p.courseid $in";
            $params += $pa;
        }
        // Publié et dans la portée, ou brouillon que l'on peut gérer.
        return ['((p.publie = 1 AND (' . implode(' OR ', $portee) . ')) OR ' . implode(' OR ', $gere) . ')', $params];
    }

    /** Peut écouter (ou télécharger) cet épisode. */
    public static function peut_ecouter(\stdClass $p): bool {
        global $DB;
        [$where, $params] = self::condition_visibles();
        return $DB->record_exists_sql("SELECT 1 FROM {local_urdfs_podcast} p WHERE p.id = :pid AND $where",
            $params + ['pid' => $p->id]);
    }

    // -----------------------------------------------------------------
    // Lecture
    // -----------------------------------------------------------------

    /**
     * Épisodes visibles, les plus récents d'abord.
     *
     * @param array $filtres theme, q (recherche), id
     * @return array [épisodes, total]
     */
    public static function liste(array $filtres = [], int $page = 0): array {
        global $DB;
        [$where, $params] = self::condition_visibles();
        if (!empty($filtres['theme']) && in_array($filtres['theme'], self::THEMES, true)) {
            $where .= ' AND p.theme = :theme';
            $params['theme'] = $filtres['theme'];
        }
        if (!empty($filtres['id'])) {
            $where .= ' AND p.id = :id';
            $params['id'] = (int) $filtres['id'];
        }
        if (($q = trim((string) ($filtres['q'] ?? ''))) !== '') {
            $where .= ' AND (' . $DB->sql_like('p.titre', ':q1', false) . ' OR ' . $DB->sql_like('p.description', ':q2', false) . ')';
            $params['q1'] = $params['q2'] = '%' . $DB->sql_like_escape($q) . '%';
        }
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {local_urdfs_podcast} p WHERE $where", $params);
        $rows = $DB->get_records_sql("SELECT p.*, c.idnumber, c.fullname
                                        FROM {local_urdfs_podcast} p
                                   LEFT JOIN {course} c ON c.id = p.courseid
                                       WHERE $where
                                    ORDER BY p.publie ASC, CASE WHEN p.timepublished > 0 THEN p.timepublished ELSE p.timecreated END DESC,
                                             p.id DESC",
            $params, $page * self::PAR_PAGE, self::PAR_PAGE);
        return [$rows, $total];
    }

    /** Libellé de la portée : « Toute la plateforme », formation ou cours. */
    public static function libelle_portee(\stdClass $p): string {
        global $DB;
        if ($p->courseid) {
            $c = isset($p->fullname) ? $p : $DB->get_record('course', ['id' => $p->courseid], 'idnumber, fullname');
            return $c ? trim(s($c->idnumber ?? '') . ' – ' . format_string($c->fullname), ' –') : '–';
        }
        if ($p->categoryid) {
            return reclamation::libelle_categorie((int) $p->categoryid);
        }
        return get_string('pod_portee_site', 'theme_urdfs');
    }

    /** Fichier audio de l'épisode, ou null. */
    public static function fichier(int $id): ?\stored_file {
        $files = get_file_storage()->get_area_files(\context_system::instance()->id, 'local_urdfs', 'podcast', $id,
            'id DESC', false);
        return $files ? reset($files) : null;
    }

    /** URL du fichier audio (écoute en continu, ou téléchargement). */
    public static function url_fichier(\stored_file $f, bool $telecharger = false): \moodle_url {
        return \moodle_url::make_pluginfile_url($f->get_contextid(), 'local_urdfs', 'podcast', $f->get_itemid(),
            '/', $f->get_filename(), $telecharger);
    }

    /** Nombre de personnes ayant écouté chaque épisode. */
    public static function ecoutes(array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids);
        return $DB->get_records_sql_menu("SELECT podcastid, COUNT(1) FROM {local_urdfs_podcast_ecoute}
                                           WHERE podcastid $in GROUP BY podcastid", $params);
    }

    /** Épisodes déjà écoutés par l'utilisateur·rice parmi $ids. */
    public static function deja_ecoutes(int $userid, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids);
        return array_map('intval', $DB->get_fieldset_select('local_urdfs_podcast_ecoute', 'podcastid',
            "userid = ? AND podcastid $in", array_merge([$userid], $params)));
    }

    /** Durée lisible : « 12 min », « 1 h 05 ». */
    public static function duree_lisible(int $s): string {
        if ($s <= 0) {
            return '';
        }
        $m = (int) round($s / 60);
        if ($m < 60) {
            return max(1, $m) . ' min';
        }
        return intdiv($m, 60) . ' h ' . sprintf('%02d', $m % 60);
    }

    // -----------------------------------------------------------------
    // Écriture
    // -----------------------------------------------------------------

    /** Décode la portée du formulaire : site, cat:ID, course:ID. */
    public static function decoder_portee(string $v): array {
        if (preg_match('/^cat:(\d+)$/', $v, $m)) {
            return [0, (int) $m[1]];
        }
        if (preg_match('/^course:(\d+)$/', $v, $m)) {
            return [(int) $m[1], 0];
        }
        return [0, 0];
    }

    /**
     * Crée ou modifie un épisode. Le fichier audio vient de $_FILES['audio'].
     *
     * @param array $in titre, description, theme, portee, duree, publie, notifier
     * @return int|string id, ou clé de chaîne d'erreur
     */
    public static function enregistrer(array $in, ?\stdClass $existing = null) {
        global $DB, $USER;
        $titre = trim(\core_text::substr((string) ($in['titre'] ?? ''), 0, 255));
        $theme = (string) ($in['theme'] ?? '');
        [$courseid, $categoryid] = self::decoder_portee((string) ($in['portee'] ?? ''));
        if ($titre === '') {
            return 'pod_err_titre';
        }
        if (!in_array($theme, self::THEMES, true)) {
            $theme = 'cours';
        }
        if ($existing && !self::peut_gerer($existing)) {
            return 'pod_err_droit';
        }
        // On ne change de portée que vers une portée où l'on peut publier.
        $memeportee = $existing && (int) $existing->courseid === $courseid && (int) $existing->categoryid === $categoryid;
        if (!$memeportee && !self::peut_publier_portee($courseid, $categoryid)) {
            return 'pod_err_portee';
        }
        $audio = self::audio_envoye();
        if (is_string($audio)) {
            return $audio;
        }
        if (!$existing && !$audio) {
            return 'pod_err_audio';
        }

        $now = time();
        $publie = !empty($in['publie']) ? 1 : 0;
        $rec = (object) ['titre' => $titre, 'description' => trim((string) ($in['description'] ?? '')), 'theme' => $theme,
            'courseid' => $courseid, 'categoryid' => $categoryid, 'publie' => $publie, 'timemodified' => $now];
        $duree = max(0, min(6 * HOURSECS, (int) ($in['duree'] ?? 0)));
        if ($audio || $duree) {
            $rec->duree = $duree;
        }
        $nouvellepublication = $publie && (!$existing || !$existing->publie);
        if ($nouvellepublication) {
            $rec->timepublished = $now;
        }
        if ($existing) {
            $rec->id = $existing->id;
            $DB->update_record('local_urdfs_podcast', $rec);
        } else {
            $rec->userid = $USER->id;
            $rec->timecreated = $now;
            $rec->id = $DB->insert_record('local_urdfs_podcast', $rec);
        }
        if ($audio) {
            $fs = get_file_storage();
            $ctx = \context_system::instance();
            $fs->delete_area_files($ctx->id, 'local_urdfs', 'podcast', $rec->id);
            $fs->create_file_from_pathname(['contextid' => $ctx->id, 'component' => 'local_urdfs', 'filearea' => 'podcast',
                'itemid' => $rec->id, 'filepath' => '/', 'filename' => $audio['name']], $audio['tmp']);
        }
        if ($nouvellepublication && !empty($in['notifier'])) {
            self::notifier($DB->get_record('local_urdfs_podcast', ['id' => $rec->id]));
        }
        return (int) $rec->id;
    }

    /**
     * Fichier audio envoyé et valide.
     *
     * @return array|string|null ['name', 'tmp'], clé d'erreur, ou null si aucun fichier
     */
    protected static function audio_envoye() {
        $f = $_FILES['audio'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || ($f['name'] ?? '') === '') {
            return null;
        }
        if ((int) $f['error'] !== UPLOAD_ERR_OK || $f['size'] > self::TAILLE) {
            return 'pod_err_taille';
        }
        $name = clean_filename($f['name']);
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXT, true)) {
            return 'pod_err_format';
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            return 'pod_err_audio';
        }
        return ['name' => $name, 'tmp' => $f['tmp_name']];
    }

    /** Supprime l'épisode, son fichier et ses écoutes. */
    public static function supprimer(\stdClass $p): bool {
        global $DB;
        if (!self::peut_gerer($p)) {
            return false;
        }
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'local_urdfs', 'podcast', $p->id);
        $DB->delete_records('local_urdfs_podcast_ecoute', ['podcastid' => $p->id]);
        $DB->delete_records('local_urdfs_podcast', ['id' => $p->id]);
        return true;
    }

    /** Note qu'une personne a lancé l'écoute (une fois par épisode). */
    public static function marquer_ecoute(\stdClass $p, int $userid): void {
        global $DB;
        if (!$p->publie || $DB->record_exists('local_urdfs_podcast_ecoute', ['podcastid' => $p->id, 'userid' => $userid])) {
            return;
        }
        try {
            $DB->insert_record('local_urdfs_podcast_ecoute', (object) ['podcastid' => $p->id, 'userid' => $userid,
                'timecreated' => time()]);
        } catch (\dml_write_exception $e) {
            // Deux écoutes lancées en même temps : la première suffit.
        }
    }

    // -----------------------------------------------------------------
    // Notifications
    // -----------------------------------------------------------------

    /** Personnes inscrites concernées par un épisode de cours ou de formation. */
    protected static function destinataires(\stdClass $p): array {
        global $DB;
        $courses = [];
        if ($p->courseid) {
            $courses = [(int) $p->courseid];
        } else if ($p->categoryid) {
            $path = (string) $DB->get_field('course_categories', 'path', ['id' => $p->categoryid]);
            $courses = $DB->get_fieldset_sql("SELECT c.id FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                               WHERE cc.id = ? OR " . $DB->sql_like('cc.path', '?'),
                [$p->categoryid, $path . '/%']);
        }
        $users = [];
        foreach ($courses as $cid) {
            foreach (get_enrolled_users(\context_course::instance($cid), '', 0, 'u.id', null, 0, 0, true) as $u) {
                $users[(int) $u->id] = (int) $u->id;
            }
        }
        return $users;
    }

    /** Prévient les personnes concernées d'un nouvel épisode (pas pour toute la plateforme). */
    public static function notifier(\stdClass $p): int {
        global $USER;
        if (!$p->courseid && !$p->categoryid) {
            return 0;
        }
        $url = new \moodle_url('/theme/urdfs/podcasts.php', ['id' => $p->id]);
        $a = (object) ['titre' => format_string($p->titre, true, ['context' => \context_system::instance(), 'escape' => false]),
            'portee' => html_entity_decode(strip_tags(self::libelle_portee($p)), ENT_QUOTES, 'UTF-8'),
            'auteur' => fullname(\core_user::get_user($p->userid))];
        $n = 0;
        foreach (self::destinataires($p) as $userid) {
            if ($userid === (int) $USER->id) {
                continue;
            }
            $m = new \core\message\message();
            $m->component = 'local_urdfs';
            $m->name = 'podcast';
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $userid;
            $m->subject = get_string('pod_msg_sujet', 'theme_urdfs', $a);
            $m->fullmessage = get_string('pod_msg', 'theme_urdfs', $a) . "\n\n" . $url->out(false);
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = '<p>' . s(get_string('pod_msg', 'theme_urdfs', $a)) . '</p><p><a href="' . $url->out() . '">'
                . get_string('pod_ecouter', 'theme_urdfs') . '</a></p>';
            $m->smallmessage = $m->subject;
            $m->notification = 1;
            $m->contexturl = $url->out(false);
            $m->contexturlname = get_string('pod_title', 'theme_urdfs');
            $m->courseid = $p->courseid ?: SITEID;
            try {
                message_send($m);
                $n++;
            } catch (\Throwable $e) {
                debugging('Podcast : notification non envoyée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            }
        }
        return $n;
    }
}

<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Grille de contrôle qualité d'un cours avant son ouverture (technopédagogue).
 *
 * Dix critères, notés conforme, à revoir ou sans objet ; des indices sont
 * calculés automatiquement (présentation renseignée, sections nommées,
 * activités, évaluations, activité Présence, cahier de texte, carnet de notes,
 * cours visible). Un cours est « conforme » quand aucun critère n'est à revoir ;
 * sinon les enseignant(e)s du cours sont prévenu(e)s avec le commentaire.
 * Chaque contrôle est conservé (historique).
 *
 * @package    local_urdfs
 */
class qualite {

    const CRITERES = ['presentation', 'objectifs', 'plan', 'ressources', 'activites', 'evaluation', 'calendrier', 'cahier',
        'accessibilite', 'liens'];
    const VALEURS = ['ok', 'ko', 'na'];

    /** Technopédagogue ou administration. */
    public static function peut_evaluer(): bool {
        return is_siteadmin() || has_capability('moodle/course:create', \context_system::instance());
    }

    /** Peut voir le contrôle d'un cours (évaluateur ou enseignant(e) du cours, responsable). */
    public static function peut_voir(int $courseid): bool {
        global $USER;
        return self::peut_evaluer() || examen::enseigne($courseid, (int) $USER->id) || evaluation::peut_voir_resultats($courseid);
    }

    /** Dernier contrôle d'un cours, ou null. */
    public static function dernier(int $courseid): ?\stdClass {
        global $DB;
        $r = $DB->get_records('local_urdfs_qualite', ['courseid' => $courseid], 'timecreated DESC, id DESC', '*', 0, 1);
        if (!$r) {
            return null;
        }
        $r = reset($r);
        $r->criteres = json_decode((string) $r->criteres, true) ?: [];
        return $r;
    }

    /**
     * Indices automatiques : critère => [ok (bool|null), détail].
     */
    public static function indices(int $courseid): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = get_course($courseid);
        $modinfo = get_fast_modinfo($course);
        $mods = array_filter($modinfo->get_cms(), fn($cm) => !$cm->deletioninprogress);
        $types = array_count_values(array_map(fn($cm) => $cm->modname, $mods));
        $sections = array_filter($modinfo->get_section_info_all(), fn($s) => $s->section > 0);
        $nommees = count(array_filter($sections, fn($s) => trim((string) $s->name) !== ''));
        $notes = $DB->count_records_select('grade_items', "courseid = ? AND itemtype = 'mod'", [$courseid]);
        $cahier = false;
        foreach ($mods as $cm) {
            if ($cm->modname === 'data' && function_exists('theme_urdfs_is_cahier') && theme_urdfs_is_cahier((int) $cm->instance)) {
                $cahier = true;
            }
        }
        $ressources = ($types['resource'] ?? 0) + ($types['page'] ?? 0) + ($types['url'] ?? 0) + ($types['book'] ?? 0)
            + ($types['folder'] ?? 0);
        $activites = count($mods) - $ressources;
        return [
            'presentation' => [($r = trim(strip_tags((string) $course->summary)) !== ''),
                get_string($r ? 'qua_ind_resume' : 'qua_ind_sans_resume', 'theme_urdfs')],
            'plan' => [$sections && $nommees >= max(1, (int) ceil(count($sections) / 2)),
                get_string('qua_ind_sections', 'theme_urdfs', (object) ['n' => $nommees, 'total' => count($sections)])],
            'ressources' => [$ressources > 0, get_string('qua_ind_ressources', 'theme_urdfs', $ressources)],
            'activites' => [$activites > 0, get_string('qua_ind_activites', 'theme_urdfs', $activites)],
            'evaluation' => [$notes > 0, get_string('qua_ind_notes', 'theme_urdfs', $notes)],
            'calendrier' => [isset($types['attendance']), get_string(isset($types['attendance']) ? 'qua_ind_presence' : 'qua_ind_sans_presence',
                'theme_urdfs')],
            'cahier' => [$cahier, get_string($cahier ? 'qua_ind_cahier' : 'qua_ind_sans_cahier', 'theme_urdfs')],
            'accessibilite' => self::indice_accessibilite($course, $mods),
        ];
    }

    /**
     * Accessibilité du contenu : cours visible, vidéos avec sous-titres
     * (piste .vtt ajoutée dans l'éditeur, ou vidéo YouTube / Vimeo, sous-titrée
     * par la plateforme), images avec un texte alternatif.
     *
     * @param \stdClass $course
     * @param \cm_info[] $mods
     * @return array [ok (bool), détail]
     */
    public static function indice_accessibilite(\stdClass $course, array $mods): array {
        global $DB;
        if (!$course->visible) {
            return [false, get_string('qua_ind_cache', 'theme_urdfs')];
        }
        // Textes du cours : résumé, sections, descriptions, pages, étiquettes, chapitres de livre.
        $html = [(string) $course->summary];
        foreach ($DB->get_fieldset_select('course_sections', 'summary', 'course = ?', [$course->id]) as $t) {
            $html[] = (string) $t;
        }
        $videos = 0;
        $fichiers = [];
        foreach ($mods as $cm) {
            $html[] = (string) ($cm->content ?? '');
            if ($cm->modname === 'resource') {
                $fichiers[] = \context_module::instance($cm->id)->id;
            }
        }
        if ($fichiers) {
            // Vidéo déposée comme ressource « Fichier » : lue sans piste de sous-titres.
            [$in, $params] = $DB->get_in_or_equal($fichiers);
            $videos += $DB->count_records_select('files', "contextid $in AND component = 'mod_resource' AND filearea = 'content'"
                . " AND filename <> '.' AND " . $DB->sql_like('mimetype', '?'), array_merge($params, ['video/%']));
        }
        foreach (['page' => 'content', 'label' => 'intro'] as $table => $champ) {
            $ids = array_map(fn($cm) => (int) $cm->instance, array_filter($mods, fn($cm) => $cm->modname === $table));
            if ($ids) {
                [$in, $params] = $DB->get_in_or_equal($ids);
                $html = array_merge($html, $DB->get_fieldset_select($table, $champ, "id $in", $params));
            }
        }
        $ids = array_map(fn($cm) => (int) $cm->instance, array_filter($mods, fn($cm) => $cm->modname === 'book'));
        if ($ids) {
            [$in, $params] = $DB->get_in_or_equal($ids);
            $html = array_merge($html, $DB->get_fieldset_select('book_chapters', 'content', "bookid $in", $params));
        }
        $tout = implode("\n", $html);
        // Vidéos intégrées sans piste de sous-titres.
        preg_match_all('~<video\b.*?</video>~is', $tout, $m);
        foreach ($m[0] as $v) {
            if (!preg_match('~<track\b[^>]*kind=["\']?(subtitles|captions)~i', $v)) {
                $videos++;
            }
        }
        // Images sans attribut alt (alt="" est permis : image décorative).
        preg_match_all('~<img\b[^>]*>~i', $tout, $m);
        $images = count(array_filter($m[0], fn($img) => !preg_match('~\balt\s*=~i', $img)));
        if (!$videos && !$images) {
            return [true, get_string('qua_ind_access_ok', 'theme_urdfs')];
        }
        $details = [];
        if ($videos) {
            $details[] = get_string('qua_ind_videos_sans_st', 'theme_urdfs', $videos);
        }
        if ($images) {
            $details[] = get_string('qua_ind_images_sans_alt', 'theme_urdfs', $images);
        }
        return [false, implode(' · ', $details)];
    }

    /**
     * Enregistre un contrôle.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function enregistrer(int $courseid, array $criteres, string $commentaire): ?string {
        global $DB, $USER;
        if (!self::peut_evaluer()) {
            return 'qua_err_droit';
        }
        $propre = [];
        foreach (self::CRITERES as $k) {
            $v = $criteres[$k] ?? '';
            if (!in_array($v, self::VALEURS, true)) {
                return 'qua_err_incomplet';
            }
            $propre[$k] = $v;
        }
        $statut = in_array('ko', $propre, true) ? 'a_ameliorer' : 'conforme';
        if ($statut === 'a_ameliorer' && trim($commentaire) === '') {
            return 'qua_err_commentaire';
        }
        $DB->insert_record('local_urdfs_qualite', (object) ['courseid' => $courseid, 'userid' => $USER->id,
            'criteres' => json_encode($propre), 'commentaire' => trim($commentaire) ?: null, 'statut' => $statut,
            'timecreated' => time(), 'timemodified' => time()]);
        $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname');
        $aRevoir = array_map(fn($k) => get_string('qua_c_' . $k, 'theme_urdfs'), array_keys(array_filter($propre, fn($v) => $v === 'ko')));
        $a = (object) ['cours' => format_string($course->fullname), 'points' => implode(', ', $aRevoir), 'commentaire' => trim($commentaire)];
        $url = new \moodle_url('/theme/urdfs/qualite.php', ['courseid' => $courseid]);
        foreach (examen::enseignants($courseid) as $u) {
            examen::envoyer('stage', (int) $u->id, get_string('qua_msg_' . $statut . '_sujet', 'theme_urdfs', $a),
                get_string('qua_msg_' . $statut, 'theme_urdfs', $a), $url);
        }
        return null;
    }
}

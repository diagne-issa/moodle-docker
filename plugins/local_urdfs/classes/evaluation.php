<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Évaluation des enseignements par les étudiant(e)s (démarche qualité).
 *
 * - Le responsable pédagogique (sur ses formations) ou l'administration ouvre
 *   une campagne pour une formation, un niveau ou un semestre, entre deux dates.
 * - Pendant la campagne, chaque étudiant(e) évalue chacun de ses cours de cette
 *   catégorie une seule fois : 9 affirmations notées de 1 (pas du tout
 *   d'accord) à 4 (tout à fait d'accord), points forts et points à améliorer.
 * - Anonymat : la réponse (local_urdfs_eval_reponse) ne contient pas
 *   l'étudiant(e) ; seule la participation (local_urdfs_eval_particip) est
 *   enregistrée, pour éviter les doublons. La date de la réponse est arrondie
 *   au jour pour ne pas pouvoir rapprocher les deux.
 * - Résultats : après la clôture, et seulement à partir de MIN_REPONSES
 *   réponses pour un cours (réglage local_urdfs/eval_min, 5 par défaut).
 *   L'enseignant(e) voit ceux de ses cours ; le responsable ceux de ses
 *   formations ; l'administration tous. Pendant la campagne, on suit le taux
 *   de participation.
 *
 * @package    local_urdfs
 */
class evaluation {

    /** Affirmations de la grille (clés des chaînes theme_urdfs eval_q_*). */
    const QUESTIONS = ['objectifs', 'contenu', 'clarte', 'supports', 'organisation', 'disponibilite', 'evaluations', 'charge',
        'global'];
    /** Échelle : 1 pas du tout d'accord … 4 tout à fait d'accord. */
    const ECHELLE = 4;

    /** Nombre minimal de réponses pour afficher les résultats d'un cours. */
    public static function min_reponses(): int {
        $n = (int) get_config('local_urdfs', 'eval_min');
        return $n > 0 ? $n : 5;
    }

    /** État d'une campagne : avenir, ouverte, terminee. */
    public static function etat(\stdClass $c): string {
        $now = time();
        return $c->timestart > $now ? 'avenir' : ($c->timeend < $now ? 'terminee' : 'ouverte');
    }

    // -----------------------------------------------------------------
    // Périmètres
    // -----------------------------------------------------------------

    /** Administration : tout le site. */
    public static function est_admin(): bool {
        return is_siteadmin() || has_capability('moodle/site:viewreports', \context_system::instance());
    }

    /** Peut ouvrir ou fermer une campagne pour cette catégorie. */
    public static function peut_gerer(int $categoryid): bool {
        return is_siteadmin() || in_array($categoryid, reclamation::perimetre_responsable(), true);
    }

    /** Gère des campagnes (administration ou responsable pédagogique). */
    public static function gestionnaire(): bool {
        return is_siteadmin() || (bool) reclamation::perimetre_responsable();
    }

    /** Cours (visibles) d'une catégorie et de ses sous-catégories. */
    public static function cours_de(int $categoryid): array {
        global $DB;
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        if ($path === '') {
            return [];
        }
        return $DB->get_records_sql("SELECT c.id, c.fullname, c.shortname, c.idnumber, c.category
                                       FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                      WHERE c.id <> :site AND (cc.id = :cat OR " . $DB->sql_like('cc.path', ':p') . ")
                                   ORDER BY c.sortorder", ['site' => SITEID, 'cat' => $categoryid, 'p' => $path . '/%']);
    }

    /** Peut voir les résultats de ce cours. */
    public static function peut_voir_resultats(int $courseid): bool {
        global $DB;
        if (self::est_admin()) {
            return true;
        }
        $ctx = \context_course::instance($courseid, IGNORE_MISSING);
        if ($ctx && is_enrolled($ctx, null, 'moodle/grade:edit', true)) {
            return true;
        }
        $path = (string) $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                              WHERE c.id = ?", [$courseid]);
        return (bool) array_intersect(array_filter(array_map('intval', explode('/', $path))), reclamation::perimetre_responsable());
    }

    // -----------------------------------------------------------------
    // Étudiant(e)
    // -----------------------------------------------------------------

    /**
     * Cours à évaluer de l'étudiant(e) dans les campagnes ouvertes.
     *
     * @return \stdClass[] campagne, course, fait (bool)
     */
    public static function a_evaluer(int $userid): array {
        global $DB;
        $now = time();
        $campagnes = $DB->get_records_select('local_urdfs_eval_campagne', 'timestart <= ? AND timeend >= ?', [$now, $now],
            'timeend ASC');
        if (!$campagnes) {
            return [];
        }
        $inscrits = enrol_get_users_courses($userid, true, 'id');
        $faits = [];
        foreach ($DB->get_records('local_urdfs_eval_particip', ['userid' => $userid], '', 'id, campagneid, courseid') as $p) {
            $faits[$p->campagneid . '-' . $p->courseid] = true;
        }
        $out = [];
        foreach ($campagnes as $c) {
            foreach (self::cours_de((int) $c->categoryid) as $course) {
                if (!isset($inscrits[$course->id])) {
                    continue;
                }
                $ctx = \context_course::instance($course->id);
                // Seulement les cours suivis comme étudiant(e) (pas ceux qu'on enseigne).
                if (has_capability('moodle/grade:edit', $ctx, $userid)) {
                    continue;
                }
                $out[] = (object) ['campagne' => $c, 'course' => $course, 'fait' => isset($faits[$c->id . '-' . $course->id])];
            }
        }
        return $out;
    }

    /** Nombre de cours restant à évaluer (pour le menu). */
    public static function nb_a_faire(int $userid): int {
        return count(array_filter(self::a_evaluer($userid), fn($x) => !$x->fait));
    }

    /**
     * Enregistre une évaluation anonyme.
     *
     * @param int[] $notes question => 1..4
     * @return string|null clé d'erreur (theme_urdfs), ou null
     */
    public static function repondre(int $campagneid, int $courseid, array $notes, string $forts, string $ameliorer): ?string {
        global $DB, $USER;
        $ok = false;
        foreach (self::a_evaluer((int) $USER->id) as $x) {
            if ((int) $x->campagne->id === $campagneid && (int) $x->course->id === $courseid) {
                if ($x->fait) {
                    return 'eval_err_deja';
                }
                $ok = true;
            }
        }
        if (!$ok) {
            return 'eval_err_ferme';
        }
        $propres = [];
        foreach (self::QUESTIONS as $q) {
            $n = (int) ($notes[$q] ?? 0);
            if ($n < 1 || $n > self::ECHELLE) {
                return 'eval_err_incomplet';
            }
            $propres[$q] = $n;
        }
        $tx = $DB->start_delegated_transaction();
        $DB->insert_record('local_urdfs_eval_particip', (object) ['campagneid' => $campagneid, 'courseid' => $courseid,
            'userid' => $USER->id, 'timecreated' => time()]);
        $DB->insert_record('local_urdfs_eval_reponse', (object) ['campagneid' => $campagneid, 'courseid' => $courseid,
            'notes' => json_encode($propres), 'forts' => trim($forts) ?: null, 'ameliorer' => trim($ameliorer) ?: null,
            'timecreated' => usergetmidnight(time())]);
        $tx->allow_commit();
        return null;
    }

    // -----------------------------------------------------------------
    // Résultats
    // -----------------------------------------------------------------

    /**
     * Participation par cours d'une campagne.
     *
     * @return \stdClass[] courseid => course + inscrits, reponses
     */
    public static function participation(\stdClass $c): array {
        global $DB;
        $out = [];
        $nb = $DB->get_records_sql_menu("SELECT courseid, COUNT(1) FROM {local_urdfs_eval_reponse}
                                          WHERE campagneid = ? GROUP BY courseid", [$c->id]);
        foreach (self::cours_de((int) $c->categoryid) as $course) {
            $ctx = \context_course::instance($course->id);
            $etudiants = 0;
            foreach (get_enrolled_users($ctx, '', 0, 'u.id', null, 0, 0, true) as $u) {
                if (!has_capability('moodle/grade:edit', $ctx, $u->id)) {
                    $etudiants++;
                }
            }
            $course->inscrits = $etudiants;
            $course->reponses = (int) ($nb[$course->id] ?? 0);
            $out[$course->id] = $course;
        }
        return $out;
    }

    /**
     * Résultats d'un cours pour une campagne : moyennes, répartition, commentaires.
     *
     * @return \stdClass n, questions (q => [moy, repartition[1..4]]), global (moyenne générale), forts[], ameliorer[]
     */
    public static function resultats(int $campagneid, int $courseid): \stdClass {
        global $DB;
        $res = (object) ['n' => 0, 'questions' => [], 'global' => null, 'forts' => [], 'ameliorer' => []];
        foreach (self::QUESTIONS as $q) {
            $res->questions[$q] = (object) ['somme' => 0, 'n' => 0, 'rep' => array_fill(1, self::ECHELLE, 0), 'moy' => null];
        }
        $rows = $DB->get_records('local_urdfs_eval_reponse', ['campagneid' => $campagneid, 'courseid' => $courseid]);
        $res->n = count($rows);
        $total = 0;
        $ntotal = 0;
        foreach ($rows as $r) {
            $notes = json_decode((string) $r->notes, true) ?: [];
            foreach (self::QUESTIONS as $q) {
                if (isset($notes[$q])) {
                    $n = (int) $notes[$q];
                    $res->questions[$q]->somme += $n;
                    $res->questions[$q]->n++;
                    $res->questions[$q]->rep[$n]++;
                    $total += $n;
                    $ntotal++;
                }
            }
            if ($r->forts) {
                $res->forts[] = $r->forts;
            }
            if ($r->ameliorer) {
                $res->ameliorer[] = $r->ameliorer;
            }
        }
        foreach ($res->questions as $q) {
            $q->moy = $q->n ? $q->somme / $q->n : null;
        }
        $res->global = $ntotal ? $total / $ntotal : null;
        // Commentaires dans un ordre aléatoire (pas l'ordre des réponses).
        shuffle($res->forts);
        shuffle($res->ameliorer);
        return $res;
    }

    /** Les résultats d'un cours peuvent-ils être montrés (campagne terminée, assez de réponses) ? */
    public static function publiable(\stdClass $c, int $reponses): bool {
        return self::etat($c) === 'terminee' && $reponses >= self::min_reponses();
    }

    // -----------------------------------------------------------------
    // Notifications
    // -----------------------------------------------------------------

    /** Prévient les étudiant(e)s des cours de la campagne qu'elle est ouverte. */
    public static function annoncer(\stdClass $c): int {
        global $DB;
        $n = 0;
        $dest = [];
        foreach (self::cours_de((int) $c->categoryid) as $course) {
            $ctx = \context_course::instance($course->id);
            foreach (get_enrolled_users($ctx, '', 0, 'u.id', null, 0, 0, true) as $u) {
                if (!has_capability('moodle/grade:edit', $ctx, $u->id)) {
                    $dest[$u->id] = (int) $u->id;
                }
            }
        }
        $url = new \moodle_url('/theme/urdfs/evaluations.php');
        $a = (object) ['fin' => userdate($c->timeend, get_string('strftimedatefullshort', 'langconfig')),
            'formation' => reclamation::libelle_categorie((int) $c->categoryid)];
        foreach ($dest as $to) {
            $m = new \core\message\message();
            $m->component = 'local_urdfs';
            $m->name = 'evaluation';
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $to;
            $m->subject = get_string('eval_msg_sujet', 'theme_urdfs', $a);
            $m->fullmessage = get_string('eval_msg', 'theme_urdfs', $a) . "\n\n" . $url->out(false);
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = '<p>' . s(get_string('eval_msg', 'theme_urdfs', $a)) . '</p><p><a href="' . $url->out() . '">'
                . get_string('eval_title', 'theme_urdfs') . '</a></p>';
            $m->smallmessage = $m->subject;
            $m->notification = 1;
            $m->contexturl = $url->out(false);
            $m->contexturlname = get_string('eval_title', 'theme_urdfs');
            try {
                message_send($m);
                $n++;
            } catch (\Throwable $e) {
                debugging('Évaluation : message non envoyé (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            }
        }
        $DB->set_field('local_urdfs_eval_campagne', 'annoncee', 1, ['id' => $c->id]);
        return $n;
    }
}

<?php
// This file is part of the URDFS local plugin for Moodle.

namespace local_urdfs;

/**
 * Relevé de notes par UE et par semestre, calculé depuis les maquettes.
 *
 * Source de la structure : theme/urdfs/presets/maquettes/<année>.json (UE,
 * crédits, coefficients). Source des notes : la note finale de chaque cours
 * (un cours = un élément constitutif, repéré par son idnumber = code EC).
 *
 * Règles :
 *  - note d'un EC : note finale du cours ramenée sur 20 ;
 *  - moyenne d'UE : moyenne des EC notés, pondérée par le coefficient de l'EC
 *    DANS CETTE UE (coefficient absent = 1). Une ressource partagée entre
 *    plusieurs UE (BUT) compte dans chacune ;
 *  - moyenne de semestre : moyenne des UE notées, pondérée par leurs crédits ;
 *  - UE validée si sa moyenne est au moins 10 : ses crédits sont acquis.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class releve {

    /** @var float Seuil de validation d'une UE, sur 20. */
    public const SEUIL = 10.0;

    /** @var array|null Maquettes chargées. */
    private static ?array $maquettes = null;

    /**
     * Maquettes de l'année configurée (local_urdfs/annee, défaut 2026-2027).
     *
     * @return array
     */
    public static function maquettes(): array {
        global $CFG;
        if (self::$maquettes === null) {
            $annee = clean_param(get_config('local_urdfs', 'annee') ?: '2026-2027', PARAM_FILE);
            $file = $CFG->dirroot . '/theme/urdfs/presets/maquettes/' . $annee . '.json';
            $data = is_readable($file) ? json_decode(file_get_contents($file), true) : null;
            self::$maquettes = is_array($data) ? $data : ['annee' => $annee, 'programmes' => []];
        }
        return self::$maquettes;
    }

    /**
     * Où se trouve chaque code d'EC : [code => [programme, niveau, semestre]].
     *
     * @return array
     */
    public static function index_ec(): array {
        $index = [];
        foreach (self::maquettes()['programmes'] as $pi => $p) {
            foreach ($p['levels'] as $li => $lv) {
                foreach ($lv['semestres'] as $si => $s) {
                    foreach ($s['ues'] as $u) {
                        foreach ($u['ecs'] as $ec) {
                            $index[$ec['code']] = [$pi, $li, $si];
                        }
                    }
                }
            }
        }
        return $index;
    }

    /**
     * Note finale d'un cours sur 20, ou null (pas de note, ou masquée pour ce lecteur).
     *
     * @param int $courseid
     * @param int $userid
     * @param bool $canseehidden le lecteur peut-il voir les notes masquées ?
     * @return float|null
     */
    public static function note_cours(int $courseid, int $userid, bool $canseehidden): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch_course_item($courseid);
        if (!$item) {
            return null;
        }
        $grade = new \grade_grade(['itemid' => $item->id, 'userid' => $userid]);
        if (empty($grade->id) || $grade->finalgrade === null) {
            return null;
        }
        if (!$canseehidden && ($grade->is_hidden() || $item->is_hidden())) {
            return null;
        }
        $range = (float) $item->grademax - (float) $item->grademin;
        if ($range <= 0) {
            return null;
        }
        return round(((float) $grade->finalgrade - (float) $item->grademin) / $range * 20, 2);
    }

    /**
     * Relevé complet d'un étudiant : les semestres où il suit au moins un EC.
     *
     * @param int $userid
     * @param bool $canseehidden
     * @return array liste de semestres :
     *   ['programme', 'niveau', 'semestre', 'moyenne', 'credits', 'acquis', 'ues' => [
     *     ['code', 'nom', 'credits', 'moyenne', 'validee', 'notees', 'total', 'ecs' => [
     *       ['code', 'nom', 'coef', 'note', 'courseid', 'partage']]]]]
     */
    public static function etudiant(int $userid, bool $canseehidden = false): array {
        global $DB;
        $index = self::index_ec();
        if (!$index) {
            return [];
        }
        // Cours de la maquette auxquels l'étudiant est inscrit (code EC -> cours).
        $courses = [];
        foreach (enrol_get_users_courses($userid, true, 'id, idnumber') as $c) {
            if (isset($index[$c->idnumber])) {
                $courses[$c->idnumber] = (int) $c->id;
            }
        }
        if (!$courses) {
            return [];
        }
        // Tous les cours de la maquette (une ressource partagée peut compter dans une
        // UE dont l'étudiant ne suit pas l'autre code : la note est celle du cours).
        [$insql, $params] = $DB->get_in_or_equal(array_keys($index), SQL_PARAMS_NAMED);
        $allcourses = $DB->get_records_select_menu('course', "idnumber $insql", $params, '', 'idnumber, id');

        $semestres = [];
        foreach (array_unique(array_map(fn($code) => implode('/', $index[$code]), array_keys($courses))) as $key) {
            [$pi, $li, $si] = array_map('intval', explode('/', $key));
            $p = self::maquettes()['programmes'][$pi];
            $s = $p['levels'][$li]['semestres'][$si];
            $notes = [];
            $ues = [];
            foreach ($s['ues'] as $u) {
                // EC de cette UE : les siens, plus les ressources partagées qui y comptent.
                $ecs = [];
                foreach ($s['ues'] as $u2) {
                    foreach ($u2['ecs'] as $ec) {
                        if (in_array($u['code'], $ec['ues'] ?? [$u2['code']], true)) {
                            $ecs[] = $ec;
                        }
                    }
                }
                $sum = $wsum = 0.0;
                $rows = [];
                foreach ($ecs as $ec) {
                    $courseid = isset($allcourses[$ec['code']]) ? (int) $allcourses[$ec['code']] : 0;
                    if ($courseid && !array_key_exists($courseid, $notes)) {
                        $notes[$courseid] = self::note_cours($courseid, $userid, $canseehidden);
                    }
                    $note = $courseid ? $notes[$courseid] : null;
                    $coef = $ec['coefs'][$u['code']] ?? $ec['coef'] ?? null;
                    $w = $coef !== null ? (float) $coef : 1.0;
                    if ($note !== null && $w > 0) {
                        $sum += $note * $w;
                        $wsum += $w;
                    }
                    $rows[] = ['code' => $ec['code'], 'nom' => $ec['name'], 'coef' => $coef, 'note' => $note,
                        'courseid' => $courseid, 'partage' => count($ec['ues'] ?? []) > 1];
                }
                $moyenne = $wsum > 0 ? round($sum / $wsum, 2) : null;
                $ues[] = ['code' => $u['code'], 'nom' => $u['name'], 'credits' => $u['credits'],
                    'moyenne' => $moyenne, 'validee' => $moyenne !== null && $moyenne >= self::SEUIL,
                    'notees' => count(array_filter($rows, fn($r) => $r['note'] !== null)), 'total' => count($rows),
                    'ecs' => $rows];
            }
            $sum = $wsum = $acquis = $total = 0.0;
            foreach ($ues as $ue) {
                $cr = (float) ($ue['credits'] ?? 0);
                $total += $cr;
                if ($ue['moyenne'] !== null) {
                    $w = $cr > 0 ? $cr : 1.0;
                    $sum += $ue['moyenne'] * $w;
                    $wsum += $w;
                }
                if ($ue['validee']) {
                    $acquis += $cr;
                }
            }
            $semestres[] = ['programme' => $p['rename'] ?? $p['name'], 'niveau' => $p['levels'][$li]['name'],
                'semestre' => $s['name'], 'moyenne' => $wsum > 0 ? round($sum / $wsum, 2) : null,
                'credits' => $total, 'acquis' => $acquis, 'ues' => $ues, 'tri' => sprintf('%03d%03d%03d', $pi, $li, $si)];
        }
        usort($semestres, fn($a, $b) => strcmp($a['tri'], $b['tri']));

        // Semestre « ouvert » : il a au moins une note, ou ses cours ont commencé
        // (date de début renseignée et passée). Le premier semestre suivi d'un
        // niveau l'est toujours, pour que l'étudiant voie où il en est.
        $starts = [];
        $ids = array_merge(...array_map(fn($s) => self::courseids($s), $semestres ?: [[]]));
        if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal(array_unique($ids));
            $starts = $DB->get_records_select_menu('course', "id $insql", $params, '', 'id, startdate');
        }
        $seen = [];
        foreach ($semestres as &$s) {
            $level = $s['programme'] . '|' . $s['niveau'];
            $started = false;
            foreach (self::courseids($s) as $cid) {
                $t = (int) ($starts[$cid] ?? 0);
                if ($t > 0 && $t <= time()) {
                    $started = true;
                    break;
                }
            }
            $s['ouvert'] = $s['moyenne'] !== null || $started || !isset($seen[$level]);
            $seen[$level] = true;
        }
        unset($s);
        return $semestres;
    }

    /**
     * Cours d'un semestre du relevé.
     *
     * @param array $s semestre de etudiant()
     * @return int[]
     */
    public static function courseids(array $s): array {
        $ids = [];
        foreach ($s['ues'] ?? [] as $ue) {
            foreach ($ue['ecs'] as $ec) {
                if (!empty($ec['courseid'])) {
                    $ids[] = (int) $ec['courseid'];
                }
            }
        }
        return array_values(array_unique($ids));
    }
}

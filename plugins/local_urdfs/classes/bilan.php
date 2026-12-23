<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Bilan de fin de semestre : résultats du jury, heures faites et prévues,
 * assiduité, examens et évaluation des enseignements, au même endroit.
 *
 * @package    local_urdfs
 */
class bilan {

    /**
     * Bilan d'un semestre (catégorie de profondeur 5).
     *
     * @return \stdClass jury, stats, cours[], heures, assiduite, examens, evaluation
     */
    public static function semestre(int $categoryid): \stdClass {
        global $DB;
        $b = (object) ['jury' => null, 'stats' => null, 'decisions' => [], 'cours' => [], 'heures' => null,
            'assiduite' => null, 'examens' => [], 'campagne' => null];

        // Résultats : le jury le plus récent (délibéré ou publié de préférence).
        $jurys = $DB->get_records('local_urdfs_jury', ['categoryid' => $categoryid], 'timejury DESC, id DESC');
        $retenu = null;
        foreach ($jurys as $j) {
            if (in_array($j->statut, ['delibere', 'publie'], true)) {
                $retenu = $j;
                break;
            }
        }
        $b->jury = $retenu ?? ($jurys ? reset($jurys) : null);
        if ($b->jury) {
            $b->decisions = jury::decisions((int) $b->jury->id);
            $b->stats = jury::stats($b->decisions);
            $b->mentions = array_count_values(array_filter(array_map(fn($d) => $d->mention, $b->decisions)));
        }

        // Cours : heures prévues (maquette), attribuées, planifiées, faites ; appel ; évaluation.
        $cours = evaluation::cours_de($categoryid);
        $ids = array_map('intval', array_keys($cours));
        $now = time();
        $campagnes = self::campagnes($categoryid);
        $b->campagne = $campagnes ? reset($campagnes) : null;
        $tot = (object) ['prevu' => 0.0, 'attribue' => 0.0, 'planifie' => 0.0, 'fait' => 0.0];
        foreach ($cours as $c) {
            $vol = emploi::volumes((int) $c->id);
            $aff = emploi::affectations((int) $c->id);
            $attribue = array_sum(array_map(fn($a) => $a->heures, $aff));
            $planifie = array_sum(array_map(fn($a) => $a->planifie, $aff));
            $fait = (float) $DB->get_field_sql("SELECT COALESCE(SUM(duree), 0) FROM {local_urdfs_creneau}
                                                 WHERE courseid = ? AND timestart + duree * 60 <= ?", [$c->id, $now]) / 60;
            $c->prevu = $vol['vht'];
            $c->attribue = $attribue;
            $c->planifie = $planifie;
            $c->fait = round($fait, 2);
            $c->intervenants = implode(', ', array_map(fn($a) => $a->nom, $aff));
            // Évaluation : moyenne générale si les résultats sont publiables.
            $c->eval = null;
            $c->evaln = 0;
            foreach ($campagnes as $camp) {
                $n = $DB->count_records('local_urdfs_eval_reponse', ['campagneid' => $camp->id, 'courseid' => $c->id]);
                if ($n) {
                    $c->evaln = $n;
                    $c->eval = evaluation::publiable($camp, $n) ? evaluation::resultats((int) $camp->id, (int) $c->id)->global : null;
                    break;
                }
            }
            $tot->prevu += (float) $vol['vht'];
            $tot->attribue += $attribue;
            $tot->planifie += $planifie;
            $tot->fait += $fait;
            $b->cours[$c->id] = $c;
        }
        $b->heures = $tot;

        // Assiduité : statuts relevés et appels non faits.
        $b->assiduite = (object) ['P' => 0, 'A' => 0, 'R' => 0, 'E' => 0, 'seances' => 0, 'nonfaits' => 0, 'taux' => null];
        if ($ids && $DB->get_manager()->table_exists('attendance')) {
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            foreach ($DB->get_records_sql("SELECT st.acronym, COUNT(1) AS n
                                             FROM {attendance_log} l
                                             JOIN {attendance_sessions} s ON s.id = l.sessionid
                                             JOIN {attendance} a ON a.id = s.attendanceid
                                             JOIN {attendance_statuses} st ON st.id = l.statusid
                                            WHERE a.course $in GROUP BY st.acronym", $params) as $r) {
                $k = strtoupper((string) $r->acronym);
                if (isset($b->assiduite->$k)) {
                    $b->assiduite->$k = (int) $r->n;
                }
            }
            $b->assiduite->seances = $DB->count_records_sql("SELECT COUNT(1) FROM {attendance_sessions} s
                                                               JOIN {attendance} a ON a.id = s.attendanceid
                                                              WHERE a.course $in AND s.sessdate < :now", $params + ['now' => $now]);
            $b->assiduite->nonfaits = $DB->count_records_sql("SELECT COUNT(1) FROM {attendance_sessions} s
                                                                JOIN {attendance} a ON a.id = s.attendanceid
                                                               WHERE a.course $in AND s.sessdate + s.duration < :now AND s.lasttaken = 0",
                $params + ['now' => $now]);
            $releves = $b->assiduite->P + $b->assiduite->A + $b->assiduite->R + $b->assiduite->E;
            $b->assiduite->taux = $releves ? round(($b->assiduite->P + $b->assiduite->R) / $releves * 100) : null;
        }

        // Examens : sessions et épreuves de ce semestre (ou d'un niveau / d'une formation parente).
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        $cats = array_filter(array_map('intval', explode('/', $path)));
        if ($cats) {
            [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
            foreach ($DB->get_records_select('local_urdfs_exam_session', "categoryid $in", $params, 'timestart') as $s) {
                $epreuves = array_filter(examen::epreuves((int) $s->id), fn($e) => in_array((int) $e->courseid, $ids, true));
                if ($epreuves) {
                    $s->nbepreuves = count($epreuves);
                    $s->sujets = count(array_filter($epreuves, fn($e) => (bool) pj::fichiers('sujet', (int) $e->id, '/sujet/')));
                    $b->examens[] = $s;
                }
            }
        }
        return $b;
    }

    /** Campagnes d'évaluation qui couvrent ce semestre, la plus récente d'abord. */
    public static function campagnes(int $categoryid): array {
        global $DB;
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        $cats = array_filter(array_map('intval', explode('/', $path)));
        if (!$cats) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
        return $DB->get_records_select('local_urdfs_eval_campagne', "categoryid $in", $params, 'timeend DESC');
    }
}

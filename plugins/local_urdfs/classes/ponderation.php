<?php
// This file is part of the URDFS local plugin for Moodle.

namespace local_urdfs;

/**
 * Pondération des notes d'un cours : contrôle continu et examen.
 *
 * Carnet de notes de chaque cours :
 *   Total du cours (sur 20, moyenne pondérée)
 *   ├─ Contrôle continu (catégorie, moyenne des devoirs, quiz…) : poids poids_cc (40 par défaut)
 *   └─ Examen (élément manuel sur 20) : poids poids_examen (60 par défaut)
 *
 * Les activités notées ajoutées ensuite au cours sont rangées dans le contrôle
 * continu (voir observer::activite_creee). Tant que l'examen n'est pas noté, la
 * note du cours est celle du contrôle continu (seules les notes saisies comptent).
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ponderation {

    /** Identifiant (idnumber) de l'élément de la catégorie Contrôle continu. */
    const CC = 'urdfs_cc';
    /** Identifiant (idnumber) de l'élément Examen. */
    const EXAMEN = 'urdfs_examen';

    /** @return array [poids du contrôle continu, poids de l'examen] */
    public static function poids(): array {
        $cc = (float) (get_config('local_urdfs', 'poids_cc') ?: 40);
        $ex = (float) (get_config('local_urdfs', 'poids_examen') ?: 60);
        return [max(0, $cc), max(0, $ex)];
    }

    /** Élément Examen du cours, ou null si le cours n'est pas pondéré. */
    public static function item_examen(int $courseid): ?\grade_item {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        return \grade_item::fetch(['courseid' => $courseid, 'idnumber' => self::EXAMEN]) ?: null;
    }

    /** Catégorie Contrôle continu du cours, ou null. */
    public static function categorie_cc(int $courseid): ?\grade_category {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch(['courseid' => $courseid, 'idnumber' => self::CC, 'itemtype' => 'category']);
        return $item ? (\grade_category::fetch(['id' => $item->iteminstance]) ?: null) : null;
    }

    /** Le cours est-il un EC de maquette (catégorie UE, profondeur 6 ou plus) ? */
    public static function concerne(int $courseid): bool {
        global $DB;
        return (bool) $DB->record_exists_sql('SELECT 1 FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
            WHERE c.id = :id AND cc.depth >= 6', ['id' => $courseid]);
    }

    /**
     * Met en place (ou remet à jour) la pondération d'un cours. Sans effet sur
     * les notes saisies ; un cours aux notes verrouillées n'est pas modifié.
     *
     * @return bool vrai si le carnet a été modifié
     */
    public static function appliquer(int $courseid): bool {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $racine = \grade_category::fetch_course_category($courseid);
        $total = $racine ? $racine->load_grade_item() : null;
        if (!$total || $total->is_locked()) {
            return false;
        }
        [$pcc, $pex] = self::poids();

        // Total du cours : moyenne pondérée sur 20, notes saisies seulement.
        $racine->aggregation = GRADE_AGGREGATE_WEIGHTED_MEAN;
        $racine->aggregateonlygraded = 1;
        $racine->update('local_urdfs');
        $total = $racine->load_grade_item();
        $total->grademin = 0;
        $total->grademax = 20;
        $total->update('local_urdfs');

        // Contrôle continu : moyenne des activités, ramenée sur 20.
        $cc = self::categorie_cc($courseid);
        if (!$cc) {
            $cc = new \grade_category(['courseid' => $courseid], false);
            $cc->apply_default_settings();
            $cc->fullname = get_string('pond_cc', 'local_urdfs');
            $cc->aggregation = GRADE_AGGREGATE_MEAN;
            $cc->aggregateonlygraded = 1;
            $cc->insert('local_urdfs');
            $cc->set_parent($racine->id, 'local_urdfs');
        }
        $itemcc = $cc->load_grade_item();
        $itemcc->idnumber = self::CC;
        $itemcc->grademin = 0;
        $itemcc->grademax = 20;
        $itemcc->aggregationcoef = $pcc;
        $itemcc->update('local_urdfs');

        // Examen : note manuelle sur 20.
        $ex = self::item_examen($courseid);
        if (!$ex) {
            $ex = new \grade_item(['courseid' => $courseid, 'itemtype' => 'manual',
                'itemname' => get_string('pond_examen', 'local_urdfs'), 'idnumber' => self::EXAMEN,
                'gradetype' => GRADE_TYPE_VALUE, 'grademin' => 0, 'grademax' => 20,
                'categoryid' => $racine->id], false);
            $ex->insert('local_urdfs');
        }
        if ((int) $ex->categoryid !== (int) $racine->id) {
            $ex->set_parent($racine->id);
        }
        $ex->aggregationcoef = $pex;
        $ex->update('local_urdfs');

        self::ranger($courseid);
        grade_regrade_final_grades($courseid);
        return true;
    }

    /**
     * Range dans le contrôle continu les éléments de note restés à la racine
     * du cours (hors Examen et Contrôle continu).
     *
     * @return int nombre d'éléments déplacés
     */
    public static function ranger(int $courseid): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $cc = self::categorie_cc($courseid);
        $racine = \grade_category::fetch_course_category($courseid);
        if (!$cc || !$racine) {
            return 0;
        }
        $n = 0;
        foreach (\grade_item::fetch_all(['courseid' => $courseid, 'categoryid' => $racine->id]) ?: [] as $gi) {
            if ($gi->idnumber === self::EXAMEN || $gi->is_locked()) {
                continue;
            }
            $gi->set_parent($cc->id);
            $n++;
        }
        // Sous-catégories créées par l'enseignant à la racine : aussi dans le contrôle continu.
        foreach (\grade_category::fetch_all(['courseid' => $courseid, 'parent' => $racine->id]) ?: [] as $cat) {
            if ((int) $cat->id !== (int) $cc->id) {
                $cat->set_parent($cc->id, 'local_urdfs');
                $n++;
            }
        }
        return $n;
    }
}

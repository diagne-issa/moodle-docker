<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Stages et mémoires.
 *
 * Cycle :
 *  - propose : l'étudiant(e) déclare son stage ou son mémoire (sujet, organisme,
 *    tuteur externe, dates) pour une de ses formations ;
 *  - valide : le responsable pédagogique de la formation (ou l'administration)
 *    valide et désigne l'encadrant(e) ; ou a_corriger avec un motif, l'étudiant(e)
 *    modifie et repropose ;
 *  - l'étudiant(e) dépose la convention signée, puis le rapport (rapport_depose) ;
 *    l'encadrant(e) donne son avis ;
 *  - soutenance : date, salle et jury fixés par le responsable ;
 *  - soutenu : note sur 20.
 * Chaque étape est notifiée (étudiant(e), encadrant(e), responsables).
 *
 * @package    local_urdfs
 */
class stage {

    const TYPES = ['stage', 'memoire'];
    const STATUTS = ['propose', 'a_corriger', 'valide', 'rapport_depose', 'soutenance', 'soutenu'];

    /** Formations (catégories de profondeur 3) où l'utilisateur suit un cours comme étudiant(e). */
    public static function formations_de(int $userid): array {
        global $DB;
        $ids = [];
        foreach (enrol_get_users_courses($userid, true, 'id, category') as $c) {
            if ($c->id == SITEID || examen::enseigne((int) $c->id, $userid)) {
                continue;
            }
            $path = (string) $DB->get_field('course_categories', 'path', ['id' => $c->category]);
            $parts = array_values(array_filter(explode('/', $path)));
            if (isset($parts[2])) {
                $ids[(int) $parts[2]] = (int) $parts[2];
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = reclamation::libelle_categorie($id);
        }
        return $out;
    }

    /** Gère les stages de cette formation (responsable ou administration). */
    public static function peut_gerer(\stdClass $st): bool {
        return is_siteadmin() || in_array((int) $st->categoryid, reclamation::perimetre_responsable(), true);
    }

    /** Gère des stages (au moins une formation). */
    public static function gestionnaire(): bool {
        return is_siteadmin() || (bool) reclamation::perimetre_responsable();
    }

    /** Peut voir ce stage. */
    public static function peut_voir(\stdClass $st): bool {
        global $USER;
        return (int) $st->userid === (int) $USER->id || (int) $st->encadrantid === (int) $USER->id || self::peut_gerer($st)
            || evaluation::est_admin();
    }

    /** L'étudiant(e) peut modifier sa déclaration. */
    public static function modifiable(\stdClass $st): bool {
        return in_array($st->statut, ['propose', 'a_corriger'], true);
    }

    /** Enseignant(e)s des cours d'une formation (encadrant(e)s possibles). */
    public static function encadrants(int $categoryid): array {
        $out = [];
        foreach (array_keys(evaluation::cours_de($categoryid)) as $cid) {
            foreach (examen::enseignants((int) $cid) as $u) {
                $out[$u->id] = $u;
            }
        }
        uasort($out, fn($a, $b) => strcoll($a->lastname . ' ' . $a->firstname, $b->lastname . ' ' . $b->firstname));
        return $out;
    }

    /** Responsables pédagogiques d'une formation (rôle sur la catégorie ou un parent). */
    public static function responsables(int $categoryid): array {
        global $DB;
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        $cats = array_filter(array_map('intval', explode('/', $path)));
        if (!$cats) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
        return $DB->get_fieldset_sql("SELECT DISTINCT ra.userid FROM {role_assignments} ra
                                        JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'responsablepedagogique'
                                        JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                       WHERE ctx.instanceid $in", $params + ['lvl' => CONTEXT_COURSECAT]);
    }

    /** Stages visibles par l'utilisateur, par rôle. */
    public static function liste(string $vue): array {
        global $DB, $USER;
        $sql = "SELECT s.*, u.firstname, u.lastname, u.idnumber, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                       u.alternatename
                  FROM {local_urdfs_stage} s JOIN {user} u ON u.id = s.userid";
        if ($vue === 'mes') {
            return $DB->get_records_sql("$sql WHERE s.userid = ? ORDER BY s.timecreated DESC", [$USER->id]);
        }
        if ($vue === 'encadre') {
            return $DB->get_records_sql("$sql WHERE s.encadrantid = ? ORDER BY s.timemodified DESC", [$USER->id]);
        }
        $rows = $DB->get_records_sql("$sql ORDER BY s.timemodified DESC", [], 0, 500);
        return array_filter($rows, fn($s) => self::peut_gerer($s) || evaluation::est_admin());
    }

    /**
     * Déclaration ou modification par l'étudiant(e).
     *
     * @return int|string identifiant, ou clé d'erreur
     */
    public static function enregistrer(array $in, ?\stdClass $old = null) {
        global $DB, $USER;
        $cat = (int) ($in['categoryid'] ?? 0);
        if (!isset(self::formations_de((int) $USER->id)[$cat])) {
            return 'stg_err_formation';
        }
        $type = in_array($in['type'] ?? '', self::TYPES, true) ? $in['type'] : 'stage';
        $sujet = trim((string) ($in['sujet'] ?? ''));
        if ($sujet === '') {
            return 'stg_err_sujet';
        }
        $debut = (int) ($in['datedebut'] ?? 0);
        $fin = (int) ($in['datefin'] ?? 0);
        if ($debut && $fin && $fin < $debut) {
            return 'recl_err_dates';
        }
        $rec = (object) ['categoryid' => $cat, 'type' => $type, 'sujet' => $sujet,
            'organisme' => trim((string) ($in['organisme'] ?? '')) ?: null, 'tuteur' => trim((string) ($in['tuteur'] ?? '')) ?: null,
            'datedebut' => $debut, 'datefin' => $fin, 'statut' => 'propose', 'timemodified' => time()];
        if ($old) {
            if ((int) $old->userid !== (int) $USER->id || !self::modifiable($old)) {
                return 'stg_err_verrou';
            }
            $rec->id = $old->id;
            $DB->update_record('local_urdfs_stage', $rec);
        } else {
            $rec->userid = $USER->id;
            $rec->encadrantid = 0;
            $rec->timecreated = time();
            $rec->id = $DB->insert_record('local_urdfs_stage', $rec);
        }
        $st = $DB->get_record('local_urdfs_stage', ['id' => $rec->id]);
        // Pas de responsable pédagogique désigné pour la formation : l'administration est prévenue.
        foreach (self::responsables($cat) ?: array_keys(get_admins()) as $to) {
            self::notifier($st, (int) $to, 'propose');
        }
        return (int) $rec->id;
    }

    /**
     * Décision du responsable : valider (avec encadrant(e)) ou renvoyer à corriger.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function decider(\stdClass $st, string $decision, int $encadrantid, string $motif): ?string {
        global $DB;
        if (!self::peut_gerer($st) || !in_array($st->statut, ['propose', 'a_corriger', 'valide'], true)) {
            return 'stg_err_verrou';
        }
        if ($decision === 'valider') {
            if (!isset(self::encadrants((int) $st->categoryid)[$encadrantid])) {
                return 'stg_err_encadrant';
            }
            $DB->update_record('local_urdfs_stage', (object) ['id' => $st->id, 'statut' => 'valide', 'encadrantid' => $encadrantid, 'motif' => null, 'timemodified' => time()]);
            $st = $DB->get_record('local_urdfs_stage', ['id' => $st->id]);
            self::notifier($st, (int) $st->userid, 'valide');
            self::notifier($st, $encadrantid, 'encadrant');
            return null;
        }
        if (trim($motif) === '') {
            return 'stg_err_motif';
        }
        $DB->update_record('local_urdfs_stage', (object) ['id' => $st->id, 'statut' => 'a_corriger', 'motif' => trim($motif),
            'timemodified' => time()]);
        $st = $DB->get_record('local_urdfs_stage', ['id' => $st->id]);
        self::notifier($st, (int) $st->userid, 'a_corriger');
        return null;
    }

    /** L'étudiant(e) a déposé son rapport. */
    public static function rapport_depose(\stdClass $st): void {
        global $DB;
        if (in_array($st->statut, ['valide', 'rapport_depose'], true)) {
            $DB->update_record('local_urdfs_stage', (object) ['id' => $st->id, 'statut' => 'rapport_depose', 'timemodified' => time()]);
            $st->statut = 'rapport_depose';
            $dest = self::responsables((int) $st->categoryid);
            if ($st->encadrantid) {
                $dest[] = $st->encadrantid;
            }
            foreach (array_unique($dest) as $to) {
                self::notifier($st, (int) $to, 'rapport');
            }
        }
    }

    /** Avis de l'encadrant(e). */
    public static function avis(\stdClass $st, string $avis): void {
        global $DB, $USER;
        if ((int) $st->encadrantid === (int) $USER->id || self::peut_gerer($st)) {
            $DB->update_record('local_urdfs_stage', (object) ['id' => $st->id, 'avis' => trim($avis) ?: null, 'timemodified' => time()]);
        }
    }

    /**
     * Planifie la soutenance.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function planifier(\stdClass $st, int $quand, string $salle, string $jury): ?string {
        global $DB;
        if (!self::peut_gerer($st) || !in_array($st->statut, ['valide', 'rapport_depose', 'soutenance'], true)) {
            return 'stg_err_verrou';
        }
        if (!$quand) {
            return 'recl_err_dates';
        }
        $DB->update_record('local_urdfs_stage', (object) ['id' => $st->id, 'statut' => 'soutenance', 'timesoutenance' => $quand,
            'salle' => trim($salle) ?: null, 'jury' => trim($jury) ?: null, 'timemodified' => time()]);
        $st = $DB->get_record('local_urdfs_stage', ['id' => $st->id]);
        self::notifier($st, (int) $st->userid, 'soutenance');
        if ($st->encadrantid) {
            self::notifier($st, (int) $st->encadrantid, 'soutenance');
        }
        return null;
    }

    /**
     * Note de soutenance.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function noter(\stdClass $st, ?float $note): ?string {
        global $DB;
        if (!self::peut_gerer($st) || $st->statut !== 'soutenance') {
            return 'stg_err_verrou';
        }
        if ($note === null || $note < 0 || $note > 20) {
            return 'recl_err_note';
        }
        $DB->update_record('local_urdfs_stage', (object) ['id' => $st->id, 'statut' => 'soutenu', 'note' => $note,
            'timemodified' => time()]);
        $st = $DB->get_record('local_urdfs_stage', ['id' => $st->id]);
        self::notifier($st, (int) $st->userid, 'soutenu');
        return null;
    }

    /** Notification. */
    protected static function notifier(\stdClass $st, int $to, string $evenement): void {
        global $DB;
        $u = $DB->get_record('user', ['id' => $st->userid], 'id, firstname, lastname');
        $a = (object) ['type' => get_string('stg_type_' . $st->type, 'theme_urdfs'), 'sujet' => $st->sujet,
            'nom' => $u ? fullname($u) : '', 'motif' => (string) $st->motif,
            'date' => $st->timesoutenance ? userdate((int) $st->timesoutenance, get_string('strftimedaydatetime', 'langconfig')) : '',
            'salle' => $st->salle ?: '–', 'note' => $st->note === null ? '' : str_replace('.', ',', (string) (float) $st->note)];
        examen::envoyer('stage', $to, get_string('stg_msg_' . $evenement . '_sujet', 'theme_urdfs', $a),
            get_string('stg_msg_' . $evenement, 'theme_urdfs', $a), new \moodle_url('/theme/urdfs/stages.php', ['id' => $st->id]));
    }
}

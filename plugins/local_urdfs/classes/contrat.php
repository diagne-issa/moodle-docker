<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Inscription pédagogique et contrat pédagogique, par semestre.
 *
 * - L'étudiant(e) voit, pour chaque semestre ouvert, les UE et EC de la maquette,
 *   avec ceux auxquels il (elle) est déjà inscrit(e) et les UE non acquises des
 *   semestres précédents ; il (elle) signe son contrat.
 * - Le responsable pédagogique (ou l'administration) valide : l'étudiant(e) est
 *   inscrit(e) aux EC manquants du semestre ; ou renvoie avec un motif.
 *
 * @package    local_urdfs
 */
class contrat {

    /**
     * Semestres ouverts de l'étudiant(e), avec le contenu de la maquette.
     *
     * @return array categoryid => ['libelle', 'ues' => [['code', 'nom', 'credits', 'ecs' => [['courseid', 'code', 'nom', 'inscrit']]]],
     *               'manquants' => int[], 'contrat' => record|null]
     */
    public static function semestres(int $userid): array {
        global $DB;
        $out = [];
        foreach (releve::etudiant($userid, false) as $s) {
            $cat = jury::semestre_du_releve($s);
            if (!$cat || empty($s['ouvert'])) {
                continue;
            }
            $ues = [];
            $manquants = [];
            foreach ($s['ues'] as $ue) {
                $ecs = [];
                foreach ($ue['ecs'] as $ec) {
                    $inscrit = !empty($ec['courseid']) && is_enrolled(\context_course::instance((int) $ec['courseid']), $userid);
                    if (!empty($ec['courseid']) && !$inscrit) {
                        $manquants[(int) $ec['courseid']] = (int) $ec['courseid'];
                    }
                    $ecs[] = ['courseid' => (int) ($ec['courseid'] ?? 0), 'code' => $ec['code'], 'nom' => $ec['nom'], 'inscrit' => $inscrit];
                }
                $ues[] = ['code' => $ue['code'], 'nom' => $ue['nom'], 'credits' => $ue['credits'], 'ecs' => $ecs];
            }
            $out[$cat] = ['libelle' => reclamation::libelle_categorie($cat), 'ues' => $ues, 'manquants' => array_values($manquants),
                'credits' => $s['credits'],
                'contrat' => $DB->get_record('local_urdfs_contrat', ['userid' => $userid, 'categoryid' => $cat]) ?: null];
        }
        return $out;
    }

    /** UE non acquises (moyenne < 10) des semestres précédents : la « dette ». */
    public static function dette(int $userid): array {
        $out = [];
        foreach (releve::etudiant($userid, false) as $s) {
            foreach ($s['ues'] as $ue) {
                if ($ue['moyenne'] !== null && !$ue['validee']) {
                    $out[] = $s['niveau'] . ' ' . $s['semestre'] . ' · ' . $ue['code'] . ' ' . $ue['nom'];
                }
            }
        }
        return $out;
    }

    /** Gère les contrats de ce semestre. */
    public static function peut_gerer(int $categoryid): bool {
        return is_siteadmin() || in_array($categoryid, reclamation::perimetre_responsable(), true);
    }

    /** Gère des contrats (au moins une formation). */
    public static function gestionnaire(): bool {
        return is_siteadmin() || (bool) reclamation::perimetre_responsable();
    }

    /**
     * L'étudiant(e) signe le contrat d'un semestre.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function signer(int $categoryid): ?string {
        global $DB, $USER;
        $sems = self::semestres((int) $USER->id);
        if (!isset($sems[$categoryid])) {
            return 'ctr_err_semestre';
        }
        $c = $sems[$categoryid]['contrat'];
        if ($c && in_array($c->statut, ['signe', 'valide'], true)) {
            return 'ctr_err_deja';
        }
        $ids = [];
        foreach ($sems[$categoryid]['ues'] as $ue) {
            foreach ($ue['ecs'] as $ec) {
                if ($ec['courseid']) {
                    $ids[] = $ec['courseid'];
                }
            }
        }
        $rec = (object) ['userid' => $USER->id, 'categoryid' => $categoryid, 'annee' => documents::annee(),
            'cours' => json_encode(array_values(array_unique($ids))), 'statut' => 'signe', 'motif' => null, 'timesigne' => time(),
            'validepar' => 0, 'timevalide' => 0, 'timemodified' => time()];
        if ($c) {
            $rec->id = $c->id;
            $DB->update_record('local_urdfs_contrat', $rec);
        } else {
            $rec->timecreated = time();
            $rec->id = $DB->insert_record('local_urdfs_contrat', $rec);
        }
        $a = (object) ['nom' => fullname($USER), 'semestre' => reclamation::libelle_texte($categoryid)];
        foreach (stage::responsables($categoryid) ?: array_keys(get_admins()) as $to) {
            examen::envoyer('stage', (int) $to, get_string('ctr_msg_signe_sujet', 'theme_urdfs', $a),
                get_string('ctr_msg_signe', 'theme_urdfs', $a), new \moodle_url('/theme/urdfs/contrat.php', ['vue' => 'equipe']));
        }
        return null;
    }

    /**
     * Le responsable valide (inscription aux EC manquants) ou renvoie le contrat.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function decider(\stdClass $c, bool $valider, string $motif): ?string {
        global $DB, $USER;
        if (!self::peut_gerer((int) $c->categoryid) || $c->statut !== 'signe') {
            return 'ctr_err_droit';
        }
        if (!$valider && trim($motif) === '') {
            return 'ctr_err_motif';
        }
        $n = 0;
        if ($valider) {
            $n = self::inscrire((int) $c->userid, json_decode((string) $c->cours, true) ?: []);
        }
        $DB->update_record('local_urdfs_contrat', (object) ['id' => $c->id, 'statut' => $valider ? 'valide' : 'a_corriger',
            'motif' => $valider ? null : trim($motif), 'validepar' => $USER->id, 'timevalide' => time(), 'timemodified' => time()]);
        $a = (object) ['semestre' => reclamation::libelle_texte((int) $c->categoryid), 'motif' => trim($motif), 'n' => $n];
        $cle = $valider ? 'valide' : 'a_corriger';
        examen::envoyer('stage', (int) $c->userid, get_string('ctr_msg_' . $cle . '_sujet', 'theme_urdfs', $a),
            get_string('ctr_msg_' . $cle, 'theme_urdfs', $a), new \moodle_url('/theme/urdfs/contrat.php'));
        return null;
    }

    /**
     * Inscrit l'étudiant(e) (inscription manuelle, rôle étudiant) aux cours où il (elle) ne l'est pas.
     *
     * @return int nombre de nouvelles inscriptions
     */
    public static function inscrire(int $userid, array $courseids): int {
        global $DB;
        $plugin = enrol_get_plugin('manual');
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        if (!$plugin || !$role) {
            return 0;
        }
        $n = 0;
        foreach (array_unique(array_map('intval', $courseids)) as $cid) {
            if (!$cid || !$DB->record_exists('course', ['id' => $cid])) {
                continue;
            }
            if (is_enrolled(\context_course::instance($cid), $userid)) {
                continue;
            }
            $instance = $DB->get_record('enrol', ['courseid' => $cid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
            if (!$instance) {
                $course = $DB->get_record('course', ['id' => $cid]);
                $instance = $DB->get_record('enrol', ['id' => $plugin->add_instance($course)]);
            }
            $plugin->enrol_user($instance, $userid, (int) $role);
            $n++;
        }
        return $n;
    }

    /** Contrats d'un statut, dans le périmètre de l'utilisateur. */
    public static function liste(array $statuts): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($statuts, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql("SELECT c.*, u.firstname, u.lastname, u.idnumber, u.firstnamephonetic, u.lastnamephonetic,
                                             u.middlename, u.alternatename
                                        FROM {local_urdfs_contrat} c JOIN {user} u ON u.id = c.userid
                                       WHERE c.statut $in ORDER BY c.timemodified DESC", $params, 0, 300);
        return array_filter($rows, fn($c) => self::peut_gerer((int) $c->categoryid) || evaluation::est_admin());
    }
}

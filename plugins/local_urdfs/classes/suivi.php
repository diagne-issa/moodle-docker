<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Comptes rendus de suivi des étudiant(e)s par leur tuteur (tutrice).
 *
 * - Le tuteur (rôle « tuteur » sur un cours ou une catégorie) voit les
 *   étudiant(e)s qu'il accompagne et rédige un compte rendu par échange
 *   (entretien, appel, message, séance de soutien) : objet, compte rendu, actions
 *   convenues, niveau (tout va bien, vigilance, difficulté), partage facultatif
 *   avec l'étudiant(e).
 * - Une difficulté est signalée au responsable pédagogique de la formation.
 * - Le responsable (ses formations) et l'administration consultent les comptes
 *   rendus ; l'étudiant(e) voit ceux qui lui sont partagés.
 *
 * @package    local_urdfs
 */
class suivi {

    const TYPES = ['entretien', 'appel', 'message', 'soutien'];
    const NIVEAUX = ['ok', 'vigilance', 'difficulte'];

    /** Cours où l'utilisateur a le rôle tuteur (sur le cours ou une catégorie parente). */
    public static function cours_tuteur(int $userid): array {
        global $DB;
        $ids = [];
        $ctxs = $DB->get_records_sql("SELECT ctx.id, ctx.contextlevel, ctx.instanceid
                                        FROM {role_assignments} ra
                                        JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'tuteur'
                                        JOIN {context} ctx ON ctx.id = ra.contextid
                                       WHERE ra.userid = ?", [$userid]);
        foreach ($ctxs as $c) {
            if ((int) $c->contextlevel === CONTEXT_COURSE) {
                $ids[(int) $c->instanceid] = (int) $c->instanceid;
            } else if ((int) $c->contextlevel === CONTEXT_COURSECAT) {
                foreach (array_keys(evaluation::cours_de((int) $c->instanceid)) as $cid) {
                    $ids[(int) $cid] = (int) $cid;
                }
            }
        }
        return array_values($ids);
    }

    /** L'utilisateur est-il tuteur (au moins un cours) ? */
    public static function est_tuteur(int $userid): bool {
        return (bool) self::cours_tuteur($userid);
    }

    /**
     * Étudiant(e)s accompagné(e)s, avec leurs cours suivis par le tuteur et le dernier compte rendu.
     *
     * @return \stdClass[] userid => utilisateur + cours (ids), dernier (compte rendu|null), nb
     */
    public static function etudiants(int $tuteurid): array {
        global $DB;
        $out = [];
        foreach (self::cours_tuteur($tuteurid) as $cid) {
            foreach (examen::etudiants($cid) as $u) {
                if ((int) $u->id === $tuteurid) {
                    continue;
                }
                $out[$u->id] = $out[$u->id] ?? $u;
                $out[$u->id]->cours[] = $cid;
            }
        }
        uasort($out, fn($a, $b) => strcoll($a->lastname . ' ' . $a->firstname, $b->lastname . ' ' . $b->firstname));
        foreach ($out as $u) {
            $last = $DB->get_records('local_urdfs_suivi', ['tuteurid' => $tuteurid, 'userid' => $u->id], 'timesuivi DESC', '*', 0, 1);
            $u->dernier = $last ? reset($last) : null;
            $u->nb = $DB->count_records('local_urdfs_suivi', ['tuteurid' => $tuteurid, 'userid' => $u->id]);
        }
        return $out;
    }

    /** Formation d'un compte rendu (celle du cours, sinon d'un cours de l'étudiant(e)). */
    public static function formation(\stdClass $s): int {
        if ($s->courseid) {
            return examen::formation_du_cours((int) $s->courseid);
        }
        foreach (enrol_get_users_courses((int) $s->userid, true, 'id') as $c) {
            if ($f = examen::formation_du_cours((int) $c->id)) {
                return $f;
            }
        }
        return 0;
    }

    /** Peut lire ce compte rendu. */
    public static function peut_voir(\stdClass $s): bool {
        global $USER;
        if ((int) $s->tuteurid === (int) $USER->id || evaluation::est_admin()) {
            return true;
        }
        if ((int) $s->userid === (int) $USER->id) {
            return (bool) $s->partage;
        }
        return in_array(self::formation($s), reclamation::perimetre_responsable(), true);
    }

    /**
     * Nouveau compte rendu, ou modification par son auteur.
     *
     * @return int|string identifiant, ou clé d'erreur
     */
    public static function enregistrer(array $in, ?\stdClass $old = null) {
        global $DB, $USER;
        $userid = (int) ($in['userid'] ?? 0);
        $etudiants = self::etudiants((int) $USER->id);
        if (!isset($etudiants[$userid])) {
            return 'sui_err_etudiant';
        }
        $courseid = (int) ($in['courseid'] ?? 0);
        if ($courseid && !in_array($courseid, $etudiants[$userid]->cours, true)) {
            $courseid = 0;
        }
        $type = in_array($in['type'] ?? '', self::TYPES, true) ? $in['type'] : 'entretien';
        $niveau = in_array($in['niveau'] ?? '', self::NIVEAUX, true) ? $in['niveau'] : 'ok';
        if (trim((string) ($in['compterendu'] ?? '')) === '') {
            return 'sui_err_texte';
        }
        $rec = (object) ['tuteurid' => $USER->id, 'userid' => $userid, 'courseid' => $courseid, 'type' => $type,
            'timesuivi' => (int) ($in['timesuivi'] ?? 0) ?: time(), 'objet' => trim((string) ($in['objet'] ?? '')) ?: null,
            'compterendu' => trim((string) $in['compterendu']), 'actions' => trim((string) ($in['actions'] ?? '')) ?: null,
            'niveau' => $niveau, 'partage' => empty($in['partage']) ? 0 : 1, 'timemodified' => time()];
        if ($old) {
            if ((int) $old->tuteurid !== (int) $USER->id) {
                return 'sui_err_droit';
            }
            $rec->id = $old->id;
            $DB->update_record('local_urdfs_suivi', $rec);
        } else {
            $rec->timecreated = time();
            $rec->id = $DB->insert_record('local_urdfs_suivi', $rec);
        }
        $nouvelle = !$old || $old->niveau !== 'difficulte';
        if ($niveau === 'difficulte' && $nouvelle) {
            $u = $etudiants[$userid];
            $a = (object) ['etudiant' => fullname($u), 'tuteur' => fullname($USER), 'objet' => (string) $rec->objet];
            foreach (stage::responsables(self::formation($rec)) ?: array_keys(get_admins()) as $to) {
                examen::envoyer('stage', (int) $to, get_string('sui_msg_sujet', 'theme_urdfs', $a), get_string('sui_msg', 'theme_urdfs', $a),
                    new \moodle_url('/theme/urdfs/suivi.php', ['userid' => $userid]));
            }
        }
        return (int) $rec->id;
    }

    /** Comptes rendus visibles, filtrés (étudiant(e), tuteur, niveau). */
    public static function liste(array $filtre = [], int $limit = 300): array {
        global $DB;
        $where = [];
        $params = [];
        foreach (['userid', 'tuteurid', 'niveau'] as $k) {
            if (isset($filtre[$k]) && $filtre[$k] !== '' && $filtre[$k] !== 0) {
                $where[] = "s.$k = :$k";
                $params[$k] = $filtre[$k];
            }
        }
        $rows = $DB->get_records_sql("SELECT s.*, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                                             u.alternatename, t.firstname AS tfirstname, t.lastname AS tlastname
                                        FROM {local_urdfs_suivi} s
                                        JOIN {user} u ON u.id = s.userid
                                        JOIN {user} t ON t.id = s.tuteurid"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.timesuivi DESC', $params, 0, $limit);
        return array_filter($rows, fn($s) => self::peut_voir($s));
    }
}

<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Jurys de délibération d'un semestre.
 *
 * Cycle :
 *  1. préparation : le responsable pédagogique (ses formations) ou l'administration
 *     crée le jury d'un semestre (session normale ou rattrapage), avec sa date,
 *     sa présidence et ses membres ; les décisions sont proposées d'après le
 *     relevé de notes (moyennes par UE pondérées, moyenne du semestre pondérée
 *     par les crédits) ;
 *  2. délibération : le jury ajuste (points de jury, décision, observation) puis
 *     clôt la délibération : les notes des cours du semestre sont verrouillées,
 *     le procès-verbal (PDF) est disponible ;
 *  3. publication : chaque étudiant(e) voit sa décision sur son relevé et en est
 *     prévenu(e) ; le relevé officiel (PDF) reprend la décision et la date du jury.
 *
 * Règle de proposition (barème LMD) :
 *  - toutes les UE validées (moyenne d'UE ≥ 10) : semestre validé ;
 *  - moyenne du semestre (points de jury compris) ≥ 10 avec des UE non validées :
 *    validé par compensation si le réglage local_urdfs/jury_compensation est actif
 *    (par défaut), sinon comme ci-dessous ;
 *  - sinon : rattrapage (session normale) ou ajourné(e) (session de rattrapage) ;
 *  - notes manquantes : incomplet (le jury doit trancher avant de clore).
 * Une décision modifiée par le jury n'est plus recalculée.
 *
 * @package    local_urdfs
 */
class jury {

    /** Décisions possibles. */
    const DECISIONS = ['valide', 'compense', 'rattrapage', 'ajourne', 'defaillant', 'incomplet'];
    /** Décisions qui valident le semestre (crédits acquis). */
    const VALIDANTES = ['valide', 'compense'];
    /** Statuts du jury. */
    const STATUTS = ['preparation', 'delibere', 'publie'];

    /** Compensation entre UE d'un même semestre. */
    public static function compensation(): bool {
        $v = get_config('local_urdfs', 'jury_compensation');
        return $v === false || $v === '' ? true : (bool) $v;
    }

    // -----------------------------------------------------------------
    // Périmètres
    // -----------------------------------------------------------------

    /** Peut gérer les jurys de ce semestre. */
    public static function peut_gerer(int $categoryid): bool {
        return evaluation::peut_gerer($categoryid);
    }

    /** Peut voir ce jury. */
    public static function peut_voir(\stdClass $j): bool {
        return evaluation::est_admin() || self::peut_gerer((int) $j->categoryid);
    }

    /** Semestres (catégories de profondeur 5) proposés pour un jury. */
    public static function semestres(): array {
        global $DB;
        $scope = is_siteadmin() ? null : reclamation::perimetre_responsable();
        $out = [];
        foreach ($DB->get_records('course_categories', ['depth' => 5], 'sortorder', 'id') as $c) {
            if ($scope === null || in_array((int) $c->id, $scope, true)) {
                $out[(int) $c->id] = reclamation::libelle_categorie((int) $c->id);
            }
        }
        return $out;
    }

    /** Jury ou exception. */
    public static function get(int $id): \stdClass {
        global $DB;
        return $DB->get_record('local_urdfs_jury', ['id' => $id], '*', MUST_EXIST);
    }

    // -----------------------------------------------------------------
    // Calcul
    // -----------------------------------------------------------------

    /** Catégorie de semestre (profondeur 5) d'un cours, ou 0. */
    public static function semestre_du_cours(int $courseid): int {
        global $DB;
        static $cache = [];
        if (!isset($cache[$courseid])) {
            $path = (string) $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                                  WHERE c.id = ?", [$courseid]);
            $parts = array_values(array_filter(explode('/', $path)));
            $cache[$courseid] = isset($parts[4]) ? (int) $parts[4] : 0;
        }
        return $cache[$courseid];
    }

    /** Catégorie de semestre d'un semestre du relevé (releve::etudiant), ou 0. */
    public static function semestre_du_releve(array $s): int {
        $counts = [];
        foreach (releve::courseids($s) as $cid) {
            $cat = self::semestre_du_cours($cid);
            if ($cat) {
                $counts[$cat] = ($counts[$cat] ?? 0) + 1;
            }
        }
        arsort($counts);
        return $counts ? (int) array_key_first($counts) : 0;
    }

    /** Étudiant(e)s inscrit(e)s à au moins un cours du semestre, par nom. */
    public static function etudiants(int $categoryid): array {
        $out = [];
        foreach (array_keys(evaluation::cours_de($categoryid)) as $cid) {
            foreach (examen::etudiants((int) $cid) as $u) {
                $out[$u->id] = $u;
            }
        }
        uasort($out, fn($a, $b) => strcoll($a->lastname . ' ' . $a->firstname, $b->lastname . ' ' . $b->firstname));
        return $out;
    }

    /**
     * Résultats calculés d'un(e) étudiant(e) pour ce semestre.
     *
     * @return \stdClass moyenne|null, credits, acquis, uesko, complet
     */
    public static function resultats(int $userid, int $categoryid): \stdClass {
        $r = (object) ['moyenne' => null, 'credits' => 0.0, 'acquis' => 0.0, 'uesko' => 0, 'complet' => false];
        foreach (releve::etudiant($userid, true) as $s) {
            if (self::semestre_du_releve($s) !== $categoryid) {
                continue;
            }
            $r->moyenne = $s['moyenne'];
            $r->credits = (float) $s['credits'];
            $r->acquis = (float) $s['acquis'];
            $complet = (bool) $s['ues'];
            foreach ($s['ues'] as $ue) {
                if ($ue['notees'] < $ue['total'] || $ue['moyenne'] === null) {
                    $complet = false;
                }
                if (!$ue['validee']) {
                    $r->uesko++;
                }
            }
            $r->complet = $complet;
            break;
        }
        return $r;
    }

    /** Décision proposée. */
    public static function regle(?float $moyenne, float $points, int $uesko, bool $complet, string $session): string {
        if (!$complet || $moyenne === null) {
            return 'incomplet';
        }
        if ($uesko === 0) {
            return 'valide';
        }
        if ($moyenne + $points >= releve::SEUIL && self::compensation()) {
            return 'compense';
        }
        return $session === 'rattrapage' ? 'ajourne' : 'rattrapage';
    }

    /** Mention d'une décision : seulement si le semestre est validé. */
    public static function mention(string $decision, ?float $moyenne, float $points): ?string {
        if (!in_array($decision, self::VALIDANTES, true) || $moyenne === null) {
            return null;
        }
        $m = $moyenne + $points;
        return $m >= 16 ? 'tresbien' : ($m >= 14 ? 'bien' : ($m >= 12 ? 'assezbien' : 'passable'));
    }

    /**
     * (Re)calcule les décisions du jury d'après les notes. Les décisions modifiées
     * par le jury gardent leur décision, mais leurs moyennes sont mises à jour.
     *
     * @return int nombre d'étudiant(e)s
     */
    public static function calculer(\stdClass $j): int {
        global $DB, $USER;
        $existantes = $DB->get_records('local_urdfs_jury_decision', ['juryid' => $j->id], '', '*');
        $parUser = [];
        foreach ($existantes as $d) {
            $parUser[(int) $d->userid] = $d;
        }
        $vus = [];
        foreach (self::etudiants((int) $j->categoryid) as $u) {
            $r = self::resultats((int) $u->id, (int) $j->categoryid);
            $d = $parUser[(int) $u->id] ?? null;
            $points = $d ? (float) $d->points : 0.0;
            $rec = (object) ['juryid' => $j->id, 'userid' => $u->id, 'moyenne' => $r->moyenne, 'credits' => $r->credits,
                'acquis' => $r->acquis, 'uesko' => $r->uesko, 'timemodified' => time()];
            if (!$d || !$d->manuelle) {
                $rec->decision = self::regle($r->moyenne, $points, $r->uesko, $r->complet, (string) $j->session);
            } else {
                $rec->decision = $d->decision;
            }
            $rec->mention = self::mention($rec->decision, $r->moyenne, $points);
            if ($d) {
                $rec->id = $d->id;
                $DB->update_record('local_urdfs_jury_decision', $rec);
            } else {
                $rec->points = 0;
                $rec->manuelle = 0;
                $rec->usermodified = $USER->id;
                $DB->insert_record('local_urdfs_jury_decision', $rec);
            }
            $vus[(int) $u->id] = true;
        }
        // Étudiant(e)s qui ne suivent plus le semestre.
        foreach ($parUser as $uid => $d) {
            if (!isset($vus[$uid])) {
                $DB->delete_records('local_urdfs_jury_decision', ['id' => $d->id]);
            }
        }
        $DB->set_field('local_urdfs_jury', 'timemodified', time(), ['id' => $j->id]);
        return count($vus);
    }

    /**
     * Le jury modifie une décision.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function modifier(\stdClass $j, \stdClass $d, string $decision, float $points, string $observation): ?string {
        global $DB, $USER;
        if ($j->statut !== 'preparation') {
            return 'jury_err_clos';
        }
        if (!in_array($decision, self::DECISIONS, true) || $points < 0 || $points > 2) {
            return 'jury_err_saisie';
        }
        $moy = $d->moyenne === null ? null : (float) $d->moyenne;
        // Décision laissée telle quelle sur une proposition : elle suit les points de jury.
        $manuelle = (int) $d->manuelle || $decision !== $d->decision;
        if (!$manuelle) {
            $decision = self::regle($moy, $points, (int) $d->uesko, $d->decision !== 'incomplet', (string) $j->session);
        }
        $DB->update_record('local_urdfs_jury_decision', (object) ['id' => $d->id, 'decision' => $decision,
            'points' => $points, 'manuelle' => (int) $manuelle, 'mention' => self::mention($decision, $moy, $points),
            'observation' => trim($observation) ?: null, 'usermodified' => $USER->id, 'timemodified' => time()]);
        return null;
    }

    /** Remet une décision sur la proposition calculée. */
    public static function reinitialiser(\stdClass $j, \stdClass $d): void {
        global $DB, $USER;
        if ($j->statut !== 'preparation') {
            return;
        }
        $r = self::resultats((int) $d->userid, (int) $j->categoryid);
        $decision = self::regle($r->moyenne, (float) $d->points, $r->uesko, $r->complet, (string) $j->session);
        $DB->update_record('local_urdfs_jury_decision', (object) ['id' => $d->id, 'decision' => $decision, 'manuelle' => 0,
            'mention' => self::mention($decision, $r->moyenne, (float) $d->points), 'usermodified' => $USER->id,
            'timemodified' => time()]);
    }

    /** Décisions du jury, avec l'étudiant(e), classées par moyenne (points compris). */
    public static function decisions(int $juryid): array {
        global $DB;
        $rows = $DB->get_records_sql("SELECT d.*, u.firstname, u.lastname, u.idnumber, u.email, u.firstnamephonetic,
                                             u.lastnamephonetic, u.middlename, u.alternatename
                                        FROM {local_urdfs_jury_decision} d JOIN {user} u ON u.id = d.userid
                                       WHERE d.juryid = ?", [$juryid]);
        uasort($rows, function($a, $b) {
            $ma = $a->moyenne === null ? -1 : (float) $a->moyenne + (float) $a->points;
            $mb = $b->moyenne === null ? -1 : (float) $b->moyenne + (float) $b->points;
            return $mb <=> $ma ?: strcoll($a->lastname . $a->firstname, $b->lastname . $b->firstname);
        });
        // Rang (ex æquo possibles).
        $rang = 0;
        $prec = null;
        $i = 0;
        foreach ($rows as $r) {
            $i++;
            $m = $r->moyenne === null ? null : round((float) $r->moyenne + (float) $r->points, 2);
            if ($m !== $prec) {
                $rang = $i;
                $prec = $m;
            }
            $r->rang = $m === null ? null : $rang;
            $r->finale = $m;
        }
        return $rows;
    }

    /** Statistiques : effectif, par décision, taux de réussite, moyenne. */
    public static function stats(array $decisions): \stdClass {
        $st = (object) ['n' => count($decisions), 'par' => array_fill_keys(self::DECISIONS, 0), 'reussite' => 0, 'moyenne' => null,
            'max' => null, 'min' => null];
        $sum = 0.0;
        $nm = 0;
        foreach ($decisions as $d) {
            $st->par[$d->decision] = ($st->par[$d->decision] ?? 0) + 1;
            if ($d->finale !== null) {
                $sum += $d->finale;
                $nm++;
                $st->max = $st->max === null ? $d->finale : max($st->max, $d->finale);
                $st->min = $st->min === null ? $d->finale : min($st->min, $d->finale);
            }
        }
        $st->reussite = $st->n ? round(($st->par['valide'] + $st->par['compense']) / $st->n * 100) : 0;
        $st->moyenne = $nm ? round($sum / $nm, 2) : null;
        return $st;
    }

    // -----------------------------------------------------------------
    // Clôture et publication
    // -----------------------------------------------------------------

    /**
     * Clôt la délibération : plus de décision « incomplet », notes du semestre verrouillées.
     *
     * @return string|null clé d'erreur, ou null
     */
    public static function clore(\stdClass $j): ?string {
        global $DB;
        if ($j->statut !== 'preparation') {
            return 'jury_err_clos';
        }
        if (!$DB->record_exists('local_urdfs_jury_decision', ['juryid' => $j->id])) {
            return 'jury_err_vide';
        }
        if ($DB->record_exists('local_urdfs_jury_decision', ['juryid' => $j->id, 'decision' => 'incomplet'])) {
            return 'jury_err_incomplet';
        }
        examen::verrouiller_cours(array_map('intval', array_keys(evaluation::cours_de((int) $j->categoryid))), true);
        $DB->update_record('local_urdfs_jury', (object) ['id' => $j->id, 'statut' => 'delibere', 'timemodified' => time()]);
        return null;
    }

    /** Rouvre la délibération (tant que les résultats ne sont pas publiés) : les notes sont déverrouillées. */
    public static function rouvrir(\stdClass $j): void {
        global $DB;
        if ($j->statut === 'delibere') {
            examen::verrouiller_cours(array_map('intval', array_keys(evaluation::cours_de((int) $j->categoryid))), false);
            $DB->update_record('local_urdfs_jury', (object) ['id' => $j->id, 'statut' => 'preparation', 'timemodified' => time()]);
        }
    }

    /**
     * Publie les résultats et prévient les étudiant(e)s.
     *
     * @return int nombre de messages
     */
    public static function publier(\stdClass $j): int {
        global $DB;
        if ($j->statut !== 'delibere') {
            return 0;
        }
        $DB->update_record('local_urdfs_jury', (object) ['id' => $j->id, 'statut' => 'publie', 'timepublie' => time(),
            'timemodified' => time()]);
        $a = (object) ['semestre' => reclamation::libelle_texte((int) $j->categoryid)];
        $url = new \moodle_url('/local/urdfs/releve.php');
        $n = 0;
        foreach ($DB->get_fieldset_select('local_urdfs_jury_decision', 'userid', 'juryid = ?', [$j->id]) as $uid) {
            $n += (int) examen::envoyer('jury', (int) $uid, get_string('jury_msg_sujet', 'theme_urdfs', $a),
                get_string('jury_msg', 'theme_urdfs', $a), $url);
        }
        return $n;
    }

    /** Retire la publication (correction d'une erreur) : retour à « délibéré ». */
    public static function depublier(\stdClass $j): void {
        global $DB;
        if ($j->statut === 'publie') {
            $DB->update_record('local_urdfs_jury', (object) ['id' => $j->id, 'statut' => 'delibere', 'timepublie' => 0,
                'timemodified' => time()]);
        }
    }

    // -----------------------------------------------------------------
    // Étudiant(e)
    // -----------------------------------------------------------------

    /**
     * Cours à repasser en rattrapage : le jury de la session normale du semestre
     * (délibéré ou publié) a décidé « rattrapage » ; ce sont les EC notés sous 10
     * (ou sans note) des UE non validées.
     *
     * @return int[] identifiants de cours
     */
    public static function a_repasser(int $userid, int $categoryid): array {
        global $DB;
        static $cache = [];
        $key = $userid . '-' . $categoryid;
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $cache[$key] = [];
        if (!$categoryid) {
            return [];
        }
        $d = $DB->get_records_sql("SELECT d.decision FROM {local_urdfs_jury_decision} d
                                     JOIN {local_urdfs_jury} j ON j.id = d.juryid
                                    WHERE d.userid = ? AND j.categoryid = ? AND j.session = 'normale'
                                      AND j.statut IN ('delibere', 'publie')
                                 ORDER BY j.timejury DESC, j.id DESC", [$userid, $categoryid], 0, 1);
        $d = reset($d);
        if (!$d || $d->decision !== 'rattrapage') {
            return [];
        }
        foreach (releve::etudiant($userid, true) as $s) {
            if (self::semestre_du_releve($s) !== $categoryid) {
                continue;
            }
            $ids = [];
            foreach ($s['ues'] as $ue) {
                if ($ue['validee']) {
                    continue;
                }
                foreach ($ue['ecs'] as $ec) {
                    if (!empty($ec['courseid']) && ($ec['note'] === null || $ec['note'] < releve::SEUIL)) {
                        $ids[] = (int) $ec['courseid'];
                    }
                }
            }
            $cache[$key] = array_values(array_unique($ids));
        }
        return $cache[$key];
    }

    /**
     * Matières à repasser d'un(e) étudiant(e), d'après les décisions publiées.
     *
     * @return array categoryid => cours (id, fullname, shortname, idnumber)
     */
    public static function mes_rattrapages(int $userid): array {
        global $DB;
        $out = [];
        foreach (self::publiees($userid) as $cat => $d) {
            if ($d->decision !== 'rattrapage' || $d->session !== 'normale') {
                continue;
            }
            $ids = self::a_repasser($userid, (int) $cat);
            if ($ids) {
                $out[$cat] = $DB->get_records_list('course', 'id', $ids, 'sortorder', 'id, fullname, shortname, idnumber');
            }
        }
        return $out;
    }

    /**
     * Décisions publiées d'un(e) étudiant(e), la plus récente par semestre.
     *
     * @return \stdClass[] categoryid => décision + session, timejury
     */
    public static function publiees(int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql("SELECT d.*, j.categoryid, j.session, j.timejury
                                        FROM {local_urdfs_jury_decision} d
                                        JOIN {local_urdfs_jury} j ON j.id = d.juryid AND j.statut = 'publie'
                                       WHERE d.userid = ? ORDER BY j.timejury ASC, j.id ASC", [$userid]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->categoryid] = $r;
        }
        return $out;
    }
}

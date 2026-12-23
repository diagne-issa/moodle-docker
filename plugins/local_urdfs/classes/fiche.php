<?php
/**
 * URDFS - fiches de vacations signées.
 *
 * La fiche de vacations se calcule à partir des cahiers de texte
 * (theme/urdfs/heures.php). L'intervenant(e) la vérifie, la signe en dessinant
 * sa signature, et l'enregistre : elle devient un PDF signé, conservé dans les
 * fichiers de Moodle (zone « fiche »), qu'on peut revoir et télécharger.
 *
 * @package    local_urdfs
 */
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

class fiche {

    /** Taille maximale de l'image de signature reçue (octets). */
    const SIGNATURE_MAX = 400 * 1024;

    /** Statuts du circuit : signée (à valider) → validée → payée, ou à corriger. */
    const STATUTS = ['signee', 'corriger', 'validee', 'payee'];

    /** Administration (et service financier) : voit tout, valide en l'absence de responsable, met en paiement. */
    public static function est_admin(): bool {
        return evaluation::est_admin();
    }

    /**
     * Catégories de la fiche : enregistrées à la signature ; pour les fiches
     * plus anciennes, celles des cours où l'intervenant(e) enseigne.
     */
    public static function categories(\stdClass $f): array {
        global $DB;
        $ids = array_filter(array_map('intval', explode(',', (string) ($f->categories ?? ''))));
        if (!$ids) {
            foreach (enrol_get_users_courses((int) $f->userid, true, 'id, category') as $c) {
                if ($c->id != SITEID) {
                    $ids[] = (int) $c->category;
                }
            }
        }
        $all = [];
        foreach (array_unique($ids) as $id) {
            $path = (string) $DB->get_field('course_categories', 'path', ['id' => $id]);
            foreach (array_filter(array_map('intval', explode('/', $path))) as $c) {
                $all[$c] = $c;
            }
        }
        return array_values($all);
    }

    /** Fiche d'une formation du responsable pédagogique courant. */
    protected static function dans_perimetre(\stdClass $f): bool {
        $scope = reclamation::perimetre_responsable();
        return $scope && array_intersect(self::categories($f), $scope);
    }

    /** Qui peut voir une fiche signée : son intervenant(e), l'administration, le responsable de la formation. */
    public static function peut_voir(\stdClass $f): bool {
        global $USER;
        // Consultation : aussi le technopédagogue (moodle/site:viewreports), comme la page des heures.
        return (int) $f->userid === (int) $USER->id || self::est_admin() || self::dans_perimetre($f)
            || has_capability('moodle/site:viewreports', \context_system::instance());
    }

    /** Valider ou demander une correction : responsable de la formation, ou administration. */
    public static function peut_valider(\stdClass $f): bool {
        global $USER;
        return ($f->statut ?? 'signee') === 'signee' && (int) $f->userid !== (int) $USER->id
            && (self::est_admin() || self::dans_perimetre($f));
    }

    /** Mettre en paiement une fiche validée : administration. */
    public static function peut_payer(\stdClass $f): bool {
        return ($f->statut ?? '') === 'validee' && self::est_admin();
    }

    /**
     * Fait avancer une fiche dans le circuit.
     *
     * @param string $action valider, corriger, payer
     * @param string $texte motif (corriger) ou référence du paiement (payer)
     * @return string|null clé d'erreur (theme_urdfs), ou null
     */
    public static function decider(\stdClass $f, string $action, string $texte): ?string {
        global $DB, $USER;
        $now = time();
        if ($action === 'valider' && self::peut_valider($f)) {
            $maj = ['statut' => 'validee', 'validepar' => $USER->id, 'timevalide' => $now, 'motif' => null];
        } else if ($action === 'corriger' && self::peut_valider($f)) {
            if (trim($texte) === '') {
                return 'fiche_err_motif';
            }
            $maj = ['statut' => 'corriger', 'validepar' => $USER->id, 'timevalide' => $now, 'motif' => trim($texte)];
        } else if ($action === 'payer' && self::peut_payer($f)) {
            $maj = ['statut' => 'payee', 'payepar' => $USER->id, 'timepaye' => $now, 'refpaiement' => trim($texte) ?: null];
        } else {
            return 'fiche_err_action';
        }
        $DB->update_record('local_urdfs_fiche', (object) (['id' => $f->id] + $maj));
        foreach ($maj as $k => $v) {
            $f->$k = $v;
        }
        self::notifier($f, $maj['statut']);
        return null;
    }

    /** Responsables pédagogiques des formations de la fiche (sinon l'administration). */
    protected static function valideurs(\stdClass $f): array {
        global $DB;
        $users = [];
        if ($cats = self::categories($f)) {
            [$in, $params] = $DB->get_in_or_equal($cats, SQL_PARAMS_NAMED);
            foreach ($DB->get_fieldset_sql("SELECT DISTINCT ra.userid FROM {role_assignments} ra
                                              JOIN {role} ro ON ro.id = ra.roleid AND ro.shortname = 'responsablepedagogique'
                                              JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                             WHERE ctx.instanceid $in", $params + ['lvl' => CONTEXT_COURSECAT]) as $id) {
                $users[$id] = (int) $id;
            }
        }
        return $users ?: self::payeurs();
    }

    /** Administration : comptes administrateurs du site. */
    protected static function payeurs(): array {
        $users = [];
        foreach (get_admins() as $u) {
            $users[$u->id] = (int) $u->id;
        }
        return $users;
    }

    /** Messages du circuit : signee (valideurs), corriger / payee (intervenant(e)), validee (intervenant(e) et administration). */
    public static function notifier(\stdClass $f, string $statut): void {
        global $USER;
        $a = (object) ['nom' => fullname(\core_user::get_user($f->userid)),
            'periode' => userdate($f->datefrom, '%d/%m/%Y') . ' – ' . userdate($f->dateto, '%d/%m/%Y'),
            'heures' => str_replace('.', ',', (string) round((float) $f->heures, 2)), 'motif' => (string) ($f->motif ?? ''),
            'ref' => (string) ($f->refpaiement ?? '')];
        $dest = [];
        if ($statut === 'signee') {
            foreach (self::valideurs($f) as $id) {
                $dest[$id] = 'fiche_msg_signee';
            }
        } else {
            $dest[(int) $f->userid] = 'fiche_msg_' . $statut;
            if ($statut === 'validee') {
                foreach (self::payeurs() as $id) {
                    $dest[$id] ??= 'fiche_msg_apayer';
                }
            }
        }
        foreach ($dest as $to => $cle) {
            if ((int) $to === (int) $USER->id) {
                continue;
            }
            $url = new \moodle_url('/theme/urdfs/heures.php', $to === (int) $f->userid ? [] : ['statut' => $cle === 'fiche_msg_apayer'
                ? 'validee' : 'signee']);
            $url->set_anchor('fiches');
            $m = new \core\message\message();
            $m->component = 'local_urdfs';
            $m->name = 'fiche';
            $m->userfrom = \core_user::get_noreply_user();
            $m->userto = $to;
            $m->subject = get_string($cle . '_sujet', 'theme_urdfs', $a);
            $m->fullmessage = get_string($cle, 'theme_urdfs', $a) . "\n\n" . $url->out(false);
            $m->fullmessageformat = FORMAT_PLAIN;
            $m->fullmessagehtml = '<p>' . s(get_string($cle, 'theme_urdfs', $a)) . '</p><p><a href="' . $url->out() . '">'
                . get_string('nav_hoursheets', 'theme_urdfs') . '</a></p>';
            $m->smallmessage = $m->subject;
            $m->notification = 1;
            $m->contexturl = $url->out(false);
            $m->contexturlname = get_string('nav_hoursheets', 'theme_urdfs');
            try {
                message_send($m);
            } catch (\Throwable $e) {
                debugging('Fiche : notification non envoyée (' . $e->getMessage() . ')', DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Image PNG d'une signature dessinée (adresse « data:image/png;base64,… »).
     *
     * @return string|null contenu PNG, ou null si absent, trop gros ou illisible
     */
    public static function signature(string $dataurl): ?string {
        if (!preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~', trim($dataurl), $m)) {
            return null;
        }
        $png = base64_decode($m[1], true);
        if ($png === false || strlen($png) > self::SIGNATURE_MAX) {
            return null;
        }
        $info = @getimagesizefromstring($png);
        return ($info && $info[2] === IMAGETYPE_PNG && $info[0] >= 50 && $info[1] >= 20) ? $png : null;
    }

    /**
     * Enregistre une fiche signée et son PDF.
     *
     * @return int identifiant de la fiche
     */
    public static function enregistrer(int $userid, int $from, int $to, float $heures, int $seances, string $formation,
            string $pdf, string $filename, array $categories = []): int {
        global $DB;
        $f = (object) ['userid' => $userid, 'datefrom' => $from, 'dateto' => $to, 'heures' => $heures, 'seances' => $seances,
            'formation' => $formation, 'timecreated' => time(), 'statut' => 'signee',
            'categories' => implode(',', array_unique(array_map('intval', $categories))) ?: null];
        $id = $f->id = $DB->insert_record('local_urdfs_fiche', $f);
        self::notifier($f, 'signee');
        get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_urdfs', 'filearea' => 'fiche', 'itemid' => $id, 'filepath' => '/',
            'filename' => clean_filename($filename), 'userid' => $userid], $pdf);
        return $id;
    }

    /**
     * Fiches signées, les plus récentes d'abord.
     *
     * @param int|null $userid un(e) intervenant(e), ou null pour toutes celles qu'on peut voir
     * @param string $statut un statut du circuit, ou '' pour tous
     * @return array fiches, avec le nom de l'intervenant(e) (nom) et l'adresse du PDF (url)
     */
    public static function liste(?int $userid = null, int $limit = 100, string $statut = ''): array {
        global $DB;
        $conds = [];
        if ($userid) {
            $conds[] = 'f.userid = :u';
        }
        if (in_array($statut, self::STATUTS, true)) {
            $conds[] = 'f.statut = :st';
        }
        $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $rows = $DB->get_records_sql("SELECT f.*, $userfields
                                        FROM {local_urdfs_fiche} f JOIN {user} u ON u.id = f.userid
                                      $where ORDER BY f.timecreated DESC, f.id DESC", ['u' => $userid, 'st' => $statut], 0, $limit * 3);
        $rows = array_slice(array_filter($rows, fn($f) => self::peut_voir($f)), 0, $limit, true);
        $fs = get_file_storage();
        $ctx = \context_system::instance();
        foreach ($rows as $f) {
            $f->nom = fullname($f);
            $f->url = null;
            foreach ($fs->get_area_files($ctx->id, 'local_urdfs', 'fiche', $f->id, 'id', false) as $file) {
                $f->url = \moodle_url::make_pluginfile_url($ctx->id, 'local_urdfs', 'fiche', $f->id, '/', $file->get_filename());
            }
        }
        return $rows;
    }
}

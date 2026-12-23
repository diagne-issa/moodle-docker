<?php
/**
 * URDFS - « Ma séance » : appel et cahier de texte d'un créneau, sur une page.
 *
 * Tout part du créneau de l'emploi du temps (local_urdfs_creneau) : il porte
 * déjà le cours, la date, l'heure, la durée, le type et la séance Présence.
 * L'intervenant(e) n'a donc rien à créer :
 *  - l'appel s'enregistre dans la séance Présence du créneau ;
 *  - la fiche du cahier de texte est préremplie (date, heure, durée, type) et
 *    enregistrée au nom de l'intervenant(e) du créneau : la fiche de vacations
 *    (theme/urdfs/heures.php) la compte sans autre saisie.
 *
 * Qui : l'intervenant(e) du créneau ou un(e) tuteur(rice) du cours.
 * Quand : de 15 minutes avant le début jusqu'à 24 h après la fin. Ensuite,
 * seule l'administration peut corriger.
 *
 * @package    local_urdfs
 */
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

class seance {

    /** Ouverture de la page avant le début de la séance. */
    const AVANT = 15 * MINSECS;

    /** Délai de saisie après la fin de la séance. */
    const APRES = 24 * HOURSECS;

    /** Nom de l'activité « Cahier de texte » d'un cours. */
    const CAHIER = 'Cahier de texte';

    /**
     * Champs du cahier de texte, d'après le modèle de la DIC (objectifs,
     * compétences, contenu, supports, méthodes, évaluation). Mêmes noms que
     * theme/urdfs/cli/setup_cahier_de_texte.php ; la fiche de vacations lit
     * Date, Debut, Duree, Type et Seance.
     */
    const CHAMPS = [
        ['date', 'Date', 'Date de la séance', []],
        ['text', 'Debut', 'Heure de début', []],
        ['number', 'Duree', 'Durée en heures', []],
        ['menu', 'Type', 'Type de séance', ['param1' => "CM\nTD\nTP\nExamen\nAutre"]],
        ['text', 'Seance', 'Intitulé de la séance', []],
        ['textarea', 'Objectifs', 'Objectifs de la séance', ['param2' => 60, 'param3' => 3, 'param4' => 1]],
        ['textarea', 'Competences', 'Compétences visées', ['param2' => 60, 'param3' => 3, 'param4' => 1]],
        ['textarea', 'Contenu', 'Contenu traité', ['param2' => 60, 'param3' => 6, 'param4' => 1]],
        ['textarea', 'Supports', 'Supports et outils utilisés', ['param2' => 60, 'param3' => 3, 'param4' => 1]],
        ['textarea', 'Methodes', 'Méthodes pédagogiques', ['param2' => 60, 'param3' => 3, 'param4' => 1]],
        ['textarea', 'Travail', 'Évaluation : devoirs et travaux demandés', ['param2' => 60, 'param3' => 3, 'param4' => 1]],
        ['date', 'Echeance', 'À rendre pour le', []],
        ['file', 'Documents', 'Document de la séance', []],
        ['file', 'Document2', 'Document 2 de la séance', []],
        ['file', 'Document3', 'Document 3 de la séance', []],
    ];

    /** Emplacements de documents d'une fiche (un fichier chacun : champ « Fichier » de Moodle). */
    const DOCUMENTS = ['Documents', 'Document2', 'Document3'];

    /** Extensions acceptées pour les documents de séance. */
    const DOC_EXT = ['pdf', 'doc', 'docx', 'odt', 'ppt', 'pptx', 'odp', 'xls', 'xlsx', 'ods', 'txt', 'csv',
        'jpg', 'jpeg', 'png', 'zip', 'py', 'ipynb', 'r', 'sql'];

    /** Taille maximale d'un document de séance (octets). */
    const DOC_TAILLE = 20 * 1024 * 1024;

    /** Rubriques rédigées par l'intervenant(e), dans l'ordre du modèle de la DIC. */
    const RUBRIQUES = ['Objectifs', 'Competences', 'Contenu', 'Supports', 'Methodes', 'Travail'];

    /** Marqueur de version des gabarits du cahier (rafraîchis quand il manque). */
    const GABARITS = 'urdfs-cdt-v4';

    /** Début et fin de la période de saisie d'un créneau. */
    public static function fenetre(\stdClass $cr): array {
        $fin = (int) $cr->timestart + (int) $cr->duree * MINSECS;
        return [(int) $cr->timestart - self::AVANT, $fin + self::APRES];
    }

    /**
     * Droit de l'utilisateur sur la page d'un créneau.
     *
     * @return string « saisie » (peut enregistrer), « tot » (pas encore ouvert),
     *                « ferme » (délai passé), « refus » (pas concerné)
     */
    public static function acces(\stdClass $cr, ?int $userid = null): string {
        global $USER;
        $userid = $userid ?? (int) $USER->id;
        if (is_siteadmin($userid)) {
            return 'saisie'; // L'administration corrige à tout moment.
        }
        if (!self::concerne($cr, $userid)) {
            return 'refus';
        }
        [$debut, $fin] = self::fenetre($cr);
        $now = time();
        return $now < $debut ? 'tot' : ($now > $fin ? 'ferme' : 'saisie');
    }

    /** L'utilisateur est l'intervenant(e) du créneau ou un(e) tuteur(rice) du cours. */
    public static function concerne(\stdClass $cr, int $userid): bool {
        if ((int) $cr->userid === $userid) {
            return true;
        }
        static $tuteur = [];
        $key = $cr->courseid . '-' . $userid;
        if (!isset($tuteur[$key])) {
            $tuteur[$key] = false;
            foreach (get_user_roles(\context_course::instance($cr->courseid), $userid, true) as $role) {
                if ($role->shortname === 'tuteur') {
                    $tuteur[$key] = true;
                    break;
                }
            }
        }
        return $tuteur[$key];
    }

    /**
     * Créneau à compléter pour un(e) intervenant(e) : en cours ou terminé depuis
     * moins de 24 h, sans appel ou sans fiche de cahier de texte. Le plus ancien d'abord.
     */
    public static function a_completer(int $userid): ?\stdClass {
        global $DB;
        $now = time();
        $crs = $DB->get_records_sql("SELECT cr.*, s.lasttaken
                                       FROM {local_urdfs_creneau} cr
                                  LEFT JOIN {attendance_sessions} s ON s.id = cr.sessionid
                                      WHERE cr.userid = :u AND cr.timestart <= :debut
                                        AND cr.timestart + cr.duree * 60 >= :fin
                                   ORDER BY cr.timestart",
            ['u' => $userid, 'debut' => $now + self::AVANT, 'fin' => $now - self::APRES]);
        foreach ($crs as $cr) {
            if (empty($cr->lasttaken) || !self::fiche($cr)) {
                return $cr;
            }
        }
        return null;
    }

    // -----------------------------------------------------------------
    // Appel
    // -----------------------------------------------------------------

    /** Activité Présence du créneau, ou null. */
    public static function presence(\stdClass $cr): ?\mod_attendance_structure {
        global $DB;
        if (empty($cr->sessionid) || !$DB->record_exists('attendance_sessions', ['id' => $cr->sessionid])) {
            return null;
        }
        $attendance = emploi::presence((int) $cr->courseid, false);
        if ($attendance) {
            $attendance->pageparams = (object) ['sessionid' => (int) $cr->sessionid, 'grouptype' => 0];
        }
        return $attendance;
    }

    /**
     * Liste d'appel : étudiant(e)s du cours, statuts possibles, statut enregistré.
     *
     * @return array [users, statuses (id => statut), log (userid => statusid)]
     */
    public static function liste(\stdClass $cr): array {
        $attendance = self::presence($cr);
        if (!$attendance) {
            return [[], [], []];
        }
        $users = get_enrolled_users($attendance->context, 'mod/attendance:canbelisted', 0,
            'u.*', 'u.lastname, u.firstname', 0, 0, true);
        $log = [];
        foreach ($attendance->get_session_log((int) $cr->sessionid) as $uid => $l) {
            $log[$uid] = (int) $l->statusid;
        }
        return [$users, $attendance->get_statuses(), $log];
    }

    /**
     * Enregistre l'appel. Un(e) étudiant(e) sans choix est noté(e) présent(e).
     *
     * @param array $choix userid => statusid
     */
    public static function enregistrer_appel(\stdClass $cr, array $choix): void {
        global $USER;
        $attendance = self::presence($cr);
        if (!$attendance) {
            return;
        }
        [$users, $statuses] = self::liste($cr);
        $present = self::statut($statuses, 'P');
        $set = implode(',', array_keys($statuses));
        $now = time();
        $log = [];
        foreach ($users as $u) {
            $sid = (int) ($choix[$u->id] ?? 0);
            if (!isset($statuses[$sid])) {
                $sid = $present;
            }
            $log[$u->id] = (object) ['studentid' => $u->id, 'statusid' => $sid, 'statusset' => $set, 'remarks' => '',
                'sessionid' => (int) $cr->sessionid, 'timetaken' => $now, 'takenby' => $USER->id];
        }
        $attendance->save_log($log);
    }

    /** Identifiant du statut d'acronyme donné (P, A, R, E), ou le premier statut. */
    public static function statut(array $statuses, string $acronyme): int {
        foreach ($statuses as $s) {
            if (strtoupper($s->acronym) === $acronyme) {
                return (int) $s->id;
            }
        }
        return (int) array_key_first($statuses);
    }

    // -----------------------------------------------------------------
    // Cahier de texte
    // -----------------------------------------------------------------

    /**
     * Cahier de texte du cours (activité Base de données reconnue à ses champs),
     * créé au besoin avec les gabarits URDFS.
     */
    public static function cahier(int $courseid, bool $create = true): ?\stdClass {
        global $CFG, $DB;
        $data = $DB->get_records_sql("SELECT d.* FROM {data} d
                                        JOIN {data_fields} f ON f.dataid = d.id AND f.name = 'Seance'
                                       WHERE d.course = ? ORDER BY d.id", [$courseid], 0, 1);
        if ($data) {
            return self::assurer(reset($data));
        }
        if (!$create || !$DB->record_exists('modules', ['name' => 'data', 'visible' => 1])) {
            return null;
        }
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/data/lib.php');
        $info = create_module((object) ['modulename' => 'data', 'course' => $courseid, 'section' => 0, 'visible' => 1,
            'name' => self::CAHIER, 'comments' => 0, 'assessed' => 0, 'approval' => 0,
            'introeditor' => ['text' => '<p>' . get_string('seance_cahierintro', 'local_urdfs') . '</p>',
                'format' => FORMAT_HTML, 'itemid' => 0]]);
        $data = self::assurer($DB->get_record('data', ['id' => $info->instance], '*', MUST_EXIST));
        // Les étudiant(e)s consultent ; le responsable de classe garde son droit d'écriture.
        if ($studentrole = $DB->get_record('role', ['shortname' => 'student'])) {
            assign_capability('mod/data:writeentry', CAP_PREVENT, $studentrole->id,
                \context_module::instance($info->coursemodule)->id, true);
        }
        return $data;
    }

    /**
     * Met un cahier de texte au modèle actuel : ajoute les champs manquants et
     * remplace les gabarits s'ils sont d'une version antérieure.
     */
    public static function assurer(\stdClass $data): \stdClass {
        global $CFG, $DB;
        $champs = self::champs($data);
        $manquants = array_filter(self::CHAMPS, fn($c) => !isset($champs[$c[1]]));
        $agabarit = strpos((string) $data->addtemplate, self::GABARITS) === false;
        if (!$manquants && !$agabarit) {
            return $data;
        }
        require_once($CFG->dirroot . '/mod/data/lib.php');
        foreach ($manquants as [$type, $name, $description, $params]) {
            $field = data_get_field_new($type, $data);
            $field->define_default_field();
            $field->field->name = $name;
            $field->field->description = $description;
            $field->field->required = in_array($name, ['Date', 'Duree', 'Type', 'Seance'], true) ? 1 : 0;
            foreach ($params as $param => $value) {
                $field->field->$param = $value;
            }
            $field->insert_field();
        }
        // Ordre des champs : celui du modèle (les nouveaux viennent sinon à la fin).
        foreach (self::champs($data) as $name => $f) {
            if ($name === 'Date') {
                $DB->set_field('data', 'defaultsort', $f->id, ['id' => $data->id]);
            }
        }
        if ($agabarit) {
            $dir = $CFG->dirroot . '/theme/urdfs/presets/cahier_de_texte';
            $update = (object) ['id' => $data->id, 'defaultsortdir' => 1];
            foreach (['listtemplateheader', 'listtemplate', 'listtemplatefooter', 'singletemplate', 'addtemplate'] as $t) {
                if (is_readable("$dir/$t.html")) {
                    $update->$t = file_get_contents("$dir/$t.html");
                }
            }
            if (is_readable("$dir/csstemplate.css")) {
                $update->csstemplate = file_get_contents("$dir/csstemplate.css");
            }
            $DB->update_record('data', $update);
        }
        return $DB->get_record('data', ['id' => $data->id], '*', MUST_EXIST);
    }

    /** Champs du cahier : nom => champ. */
    protected static function champs(\stdClass $data): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('data_fields', ['dataid' => $data->id]) as $f) {
            $out[$f->name] = $f;
        }
        return $out;
    }

    /**
     * Fiche du cahier de texte qui correspond au créneau (même jour, heure de
     * début proche), avec ses valeurs : recordid, Seance, Contenu, Travail, Echeance.
     */
    public static function fiche(\stdClass $cr): ?\stdClass {
        global $DB;
        $data = self::cahier((int) $cr->courseid, false);
        if (!$data) {
            return null;
        }
        $day = usergetmidnight((int) $cr->timestart);
        // Fiches datées autour du jour du créneau (filtrées en PHP : le contenu est du texte).
        $ids = [];
        foreach ($DB->get_records_sql("SELECT ct.recordid, ct.content FROM {data_content} ct
                                         JOIN {data_fields} f ON f.id = ct.fieldid
                                        WHERE f.dataid = ? AND f.name = 'Date'", [$data->id]) as $d) {
            $ts = (int) $d->content;
            if ($ts >= $day - 12 * HOURSECS && $ts < $day + DAYSECS + 12 * HOURSECS) {
                $ids[] = (int) $d->recordid;
            }
        }
        if (!$ids) {
            return null;
        }
        [$in, $params] = $DB->get_in_or_equal($ids);
        $rows = $DB->get_records_sql("SELECT ct.id, ct.recordid, f.name, ct.content
                                        FROM {data_content} ct
                                        JOIN {data_fields} f ON f.id = ct.fieldid
                                       WHERE ct.recordid $in", $params);
        $fiches = [];
        foreach ($rows as $row) {
            $fiches[$row->recordid] ??= (object) ['recordid' => (int) $row->recordid];
            $fiches[$row->recordid]->{$row->name} = $row->content;
        }
        foreach ($fiches as $f) {
            $date = (int) ($f->Date ?? 0);
            $match = emploi::creneau_pour((int) $cr->courseid, $date, (string) ($f->Debut ?? ''));
            if ($match && (int) $match->id === (int) $cr->id) {
                return $f;
            }
        }
        return null;
    }

    /**
     * Crée ou met à jour la fiche du cahier de texte du créneau, au nom de
     * l'intervenant(e) du créneau.
     *
     * @param array $saisie Seance et les RUBRIQUES (texte), Echeance (timestamp ou 0)
     */
    public static function enregistrer_cahier(\stdClass $cr, array $saisie): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/data/lib.php');
        $data = self::cahier((int) $cr->courseid);
        if (!$data) {
            return;
        }
        $champs = self::champs($data);
        $fiche = self::fiche($cr);
        if ($fiche) {
            $recordid = $fiche->recordid;
            $DB->set_field('data_records', 'timemodified', time(), ['id' => $recordid]);
        } else {
            $recordid = data_add_record($data, 0, (int) $cr->userid);
            $DB->set_field('data_records', 'approved', 1, ['id' => $recordid]);
        }
        $tz = \core_date::get_server_timezone();
        $jour = usergetdate((int) $cr->timestart, $tz);
        $type = in_array($cr->type, ['CM', 'TD', 'TP', 'Examen'], true) ? $cr->type : 'Autre';
        $html = fn(string $t) => $t === '' ? '' : nl2br(s($t), false);
        $valeurs = [
            'Date' => [make_timestamp($jour['year'], $jour['mon'], $jour['mday'], 0, 0, 0, $tz), null],
            'Debut' => [userdate((int) $cr->timestart, '%H:%M', $tz), null],
            'Duree' => [str_replace('.', ',', (string) round($cr->duree / 60, 2)), null],
            'Type' => [$type, null],
            'Seance' => [$saisie['Seance'], null],
            'Echeance' => [$saisie['Echeance'] ?: null, null],
        ];
        foreach (self::RUBRIQUES as $r) {
            $valeurs[$r] = [$html((string) ($saisie[$r] ?? '')), FORMAT_HTML];
        }
        foreach ($valeurs as $name => [$content, $format]) {
            if (!isset($champs[$name])) {
                continue;
            }
            $fieldid = $champs[$name]->id;
            $old = $DB->get_record('data_content', ['fieldid' => $fieldid, 'recordid' => $recordid]);
            if ($content === null || $content === '') {
                if ($old) {
                    $DB->delete_records('data_content', ['id' => $old->id]);
                }
                continue;
            }
            $rec = (object) ['fieldid' => $fieldid, 'recordid' => $recordid, 'content' => (string) $content,
                'content1' => $format];
            if ($old) {
                $rec->id = $old->id;
                $DB->update_record('data_content', $rec);
            } else {
                $DB->insert_record('data_content', $rec);
            }
        }
        $cm = get_coursemodule_from_instance('data', $data->id, $data->course, false, MUST_EXIST);
        $event = $fiche ? \mod_data\event\record_updated::class : null;
        if ($event) {
            $event::create(['objectid' => $recordid, 'context' => \context_module::instance($cm->id),
                'other' => ['dataid' => $data->id]])->trigger();
        }
    }

    /**
     * Documents joints à la fiche du créneau : nom du champ => fichier.
     *
     * @return \stored_file[]
     */
    public static function documents(\stdClass $cr): array {
        global $DB;
        $fiche = self::fiche($cr);
        $data = $fiche ? self::cahier((int) $cr->courseid, false) : null;
        if (!$data) {
            return [];
        }
        $cm = get_coursemodule_from_instance('data', $data->id, $data->course, false, MUST_EXIST);
        $ctx = \context_module::instance($cm->id);
        $fs = get_file_storage();
        $out = [];
        foreach (self::champs($data) as $name => $field) {
            if (!in_array($name, self::DOCUMENTS, true)) {
                continue;
            }
            $ct = $DB->get_record('data_content', ['fieldid' => $field->id, 'recordid' => $fiche->recordid]);
            if ($ct && $ct->content !== '' && ($f = $fs->get_file($ctx->id, 'mod_data', 'content', $ct->id, '/', $ct->content))) {
                $out[$name] = $f;
            }
        }
        return $out;
    }

    /** Lien de téléchargement d'un document de séance. */
    public static function url_document(\stored_file $f): \moodle_url {
        return \moodle_url::make_pluginfile_url($f->get_contextid(), 'mod_data', 'content', $f->get_itemid(),
            $f->get_filepath(), $f->get_filename(), true);
    }

    /**
     * Retire les documents demandés puis place les fichiers envoyés dans les
     * emplacements libres de la fiche du créneau (enregistrée au préalable).
     *
     * @param array $fichiers Fichiers envoyés, au format de $_FILES pour un champ multiple
     * @param string[] $retirer Noms de champs à vider
     * @return string[] Clés d'erreur (local_urdfs), une par fichier refusé
     */
    public static function enregistrer_documents(\stdClass $cr, array $fichiers, array $retirer): array {
        global $DB;
        $fiche = self::fiche($cr);
        $data = $fiche ? self::cahier((int) $cr->courseid, false) : null;
        if (!$data) {
            return [];
        }
        $cm = get_coursemodule_from_instance('data', $data->id, $data->course, false, MUST_EXIST);
        $ctx = \context_module::instance($cm->id);
        $fs = get_file_storage();
        $champs = array_filter(self::champs($data), fn($f) => in_array($f->name, self::DOCUMENTS, true));
        $libres = [];
        foreach (self::DOCUMENTS as $name) {
            if (!isset($champs[$name])) {
                continue;
            }
            $ct = $DB->get_record('data_content', ['fieldid' => $champs[$name]->id, 'recordid' => $fiche->recordid]);
            if ($ct && in_array($name, $retirer, true)) {
                $fs->delete_area_files($ctx->id, 'mod_data', 'content', $ct->id);
                $DB->delete_records('data_content', ['id' => $ct->id]);
                $ct = null;
            }
            if (!$ct || $ct->content === '') {
                $libres[] = $champs[$name];
            }
        }
        $erreurs = [];
        $noms = (array) ($fichiers['name'] ?? []);
        foreach ($noms as $i => $nom) {
            $err = (int) ($fichiers['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($nom === '' || $err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $nom = clean_filename($nom);
            $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
            $tmp = (string) ($fichiers['tmp_name'][$i] ?? '');
            if (!$libres) {
                $erreurs[] = 'seance_doc_err_plein';
                break;
            }
            if ($err !== UPLOAD_ERR_OK || (int) $fichiers['size'][$i] > self::DOC_TAILLE || !is_uploaded_file($tmp)) {
                $erreurs[] = 'seance_doc_err_taille';
                continue;
            }
            if (!in_array($ext, self::DOC_EXT, true)) {
                $erreurs[] = 'seance_doc_err_type';
                continue;
            }
            $field = array_shift($libres);
            $ct = $DB->get_record('data_content', ['fieldid' => $field->id, 'recordid' => $fiche->recordid]);
            if ($ct) {
                $ct->content = $nom;
                $ct->content1 = null;
                $DB->update_record('data_content', $ct);
            } else {
                $ct = (object) ['fieldid' => $field->id, 'recordid' => $fiche->recordid, 'content' => $nom];
                $ct->id = $DB->insert_record('data_content', $ct);
            }
            $fs->delete_area_files($ctx->id, 'mod_data', 'content', $ct->id);
            $fs->create_file_from_pathname(['contextid' => $ctx->id, 'component' => 'mod_data', 'filearea' => 'content',
                'itemid' => $ct->id, 'filepath' => '/', 'filename' => $nom], $tmp);
        }
        return $erreurs;
    }

    /** Texte brut d'un contenu HTML de fiche, pour le formulaire. */
    public static function texte(?string $html): string {
        return trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", (string) $html)), ENT_QUOTES, 'UTF-8'));
    }
}

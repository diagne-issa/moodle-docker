<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Diplômes : registre, édition en PDF avec QR code et vérification publique.
 *
 * - L'administration (scolarité) délivre un diplôme à un(e) étudiant(e) d'une
 *   formation ; la page indique combien de semestres sont validés par le jury.
 * - Chaque diplôme reçoit un numéro d'ordre et un code de vérification ; le QR
 *   code du PDF mène à /theme/urdfs/verifier.php?code=..., consultable sans
 *   compte (un diplôme révoqué y est signalé comme tel).
 *
 * @package    local_urdfs
 */
class diplome {

    /** Délivre et gère les diplômes. */
    public static function gestionnaire(): bool {
        return is_siteadmin() || has_capability('moodle/site:viewreports', \context_system::instance());
    }

    /** Formations (profondeur 3). */
    public static function formations(): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('course_categories', ['depth' => 3], 'sortorder', 'id, name') as $c) {
            $out[(int) $c->id] = format_string($c->name);
        }
        return $out;
    }

    /** Semestres d'une formation qui contiennent des cours. */
    public static function semestres(int $formation): array {
        global $DB;
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $formation]);
        if ($path === '') {
            return [];
        }
        return $DB->get_fieldset_sql("SELECT DISTINCT cc.id FROM {course_categories} cc
                                        WHERE cc.depth = 5 AND " . $DB->sql_like('cc.path', ':p') . "
                                          AND EXISTS (SELECT 1 FROM {course_categories} s JOIN {course} c ON c.category = s.id
                                                       WHERE s.id = cc.id OR " . $DB->sql_like('s.path', $DB->sql_concat('cc.path', "'/%'")) . ")",
            ['p' => $path . '/%']);
    }

    /** Étudiant(e)s inscrit(e)s à au moins un cours de la formation, avec les semestres validés. */
    public static function etudiants(int $formation): array {
        global $DB;
        $sems = array_map('intval', self::semestres($formation));
        $users = [];
        foreach (array_keys(evaluation::cours_de($formation)) as $cid) {
            foreach (examen::etudiants((int) $cid) as $u) {
                $users[$u->id] = $u;
            }
        }
        uasort($users, fn($a, $b) => strcoll($a->lastname . ' ' . $a->firstname, $b->lastname . ' ' . $b->firstname));
        foreach ($users as $u) {
            $pub = jury::publiees((int) $u->id);
            $u->valides = count(array_filter($sems, fn($s) => isset($pub[$s]) && in_array($pub[$s]->decision, jury::VALIDANTES, true)));
            $u->total = count($sems);
            $u->diplome = $DB->get_record('local_urdfs_diplome', ['userid' => $u->id, 'categoryid' => $formation, 'revoque' => 0]) ?: null;
        }
        return $users;
    }

    /**
     * Délivre un diplôme.
     *
     * @return int|string identifiant, ou clé d'erreur
     */
    public static function delivrer(int $userid, int $formation, string $intitule, string $mention, int $date) {
        global $DB, $USER;
        if (!self::gestionnaire()) {
            return 'dip_err_droit';
        }
        if (!isset(self::etudiants($formation)[$userid])) {
            return 'dip_err_etudiant';
        }
        if ($DB->record_exists('local_urdfs_diplome', ['userid' => $userid, 'categoryid' => $formation, 'revoque' => 0])) {
            return 'dip_err_deja';
        }
        if (trim($intitule) === '' || !$date) {
            return 'dip_err_saisie';
        }
        $rec = (object) ['userid' => $userid, 'categoryid' => $formation, 'intitule' => trim($intitule),
            'mention' => trim($mention) ?: null, 'numero' => 'tmp-' . random_string(12), 'code' => strtoupper(random_string(16)),
            'timedelivre' => $date, 'delivrepar' => $USER->id, 'revoque' => 0, 'motif' => null, 'timecreated' => time()];
        $rec->id = $DB->insert_record('local_urdfs_diplome', $rec);
        $numero = 'URDFS-' . userdate($date, '%Y', 99, false) . '-' . str_pad((string) $rec->id, 5, '0', STR_PAD_LEFT);
        $DB->set_field('local_urdfs_diplome', 'numero', $numero, ['id' => $rec->id]);
        examen::envoyer('demande', $userid, get_string('dip_msg_sujet', 'theme_urdfs'), get_string('dip_msg', 'theme_urdfs', $rec->intitule),
            new \moodle_url('/theme/urdfs/diplomes.php'));
        return (int) $rec->id;
    }

    /** Révoque un diplôme (erreur, fraude) : il reste au registre, marqué révoqué. */
    public static function revoquer(\stdClass $d, string $motif): ?string {
        global $DB;
        if (!self::gestionnaire()) {
            return 'dip_err_droit';
        }
        if (trim($motif) === '') {
            return 'dip_err_motif';
        }
        $DB->update_record('local_urdfs_diplome', (object) ['id' => $d->id, 'revoque' => time(), 'motif' => trim($motif)]);
        return null;
    }

    /** Adresse de vérification publique. */
    public static function url_verification(\stdClass $d): \moodle_url {
        return new \moodle_url('/theme/urdfs/verifier.php', ['code' => $d->code]);
    }

    /** Diplôme PDF (paysage) avec QR code de vérification. */
    public static function pdf(\stdClass $d, string $dest = 'D'): string {
        global $CFG, $DB;
        require_once($CFG->libdir . '/pdflib.php');
        $u = $DB->get_record('user', ['id' => $d->userid], '*', MUST_EXIST);
        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetTitle('Diplôme - ' . fullname($u));
        $pdf->SetAuthor('Université Rose Dieng France-Sénégal');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(20, 15, 20);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $navy = [20, 56, 118];
        $pdf->SetDrawColor(...$navy);
        $pdf->SetLineWidth(1.2);
        $pdf->Rect(10, 10, 277, 190);
        $pdf->SetLineWidth(0.3);
        $pdf->Rect(13, 13, 271, 184);
        $pdf->Image($CFG->dirroot . '/theme/urdfs/pix/logo.png', 118, 20, 60);
        $txt = fn($v) => html_entity_decode(format_string($v), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $pdf->SetY(52);
        $pdf->SetFont('freeserif', 'B', 30);
        $pdf->SetTextColor(...$navy);
        $pdf->Cell(0, 14, 'DIPLÔME', 0, 1, 'C');
        $pdf->SetFont('freesans', '', 12);
        $pdf->SetTextColor(60, 70, 90);
        $pdf->Cell(0, 8, 'Le Recteur de l’Université Rose Dieng France-Sénégal certifie que', 0, 1, 'C');
        $pdf->SetFont('freeserif', 'B', 22);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(0, 14, \core_text::strtoupper($u->lastname) . ' ' . $u->firstname, 0, 1, 'C');
        $naissance = trim(documents::profil((int) $u->id, 'datenaissance') . ' ' . (($l = documents::profil((int) $u->id, 'lieunaissance'))
            ? 'à ' . $l : ''));
        $pdf->SetFont('freesans', '', 11);
        $pdf->SetTextColor(60, 70, 90);
        if ($naissance !== '') {
            $pdf->Cell(0, 7, 'né(e) le ' . $naissance, 0, 1, 'C');
        }
        $pdf->Cell(0, 8, 'a obtenu le diplôme de', 0, 1, 'C');
        $pdf->SetFont('freeserif', 'B', 18);
        $pdf->SetTextColor(...$navy);
        $pdf->MultiCell(0, 10, $txt($d->intitule), 0, 'C');
        if ($d->mention) {
            $pdf->SetFont('freesans', '', 12);
            $pdf->SetTextColor(6, 132, 60);
            $pdf->Cell(0, 8, 'avec la mention ' . $txt($d->mention), 0, 1, 'C');
        }
        $pdf->SetFont('freesans', '', 10);
        $pdf->SetTextColor(60, 70, 90);
        $pdf->SetXY(25, 165);
        $pdf->Cell(120, 6, 'Délivré à Dakar, le ' . userdate((int) $d->timedelivre, '%d/%m/%Y'), 0, 2, 'L');
        $pdf->Cell(120, 6, 'N° ' . $d->numero, 0, 2, 'L');
        $pdf->SetFont('freesans', 'B', 10);
        $pdf->SetXY(170, 165);
        $pdf->Cell(70, 6, 'Le Recteur', 0, 0, 'C');
        $url = self::url_verification($d)->out(false);
        $pdf->write2DBarcode($url, 'QRCODE,M', 250, 158, 28, 28, ['border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0],
            'bgcolor' => false], 'N');
        $pdf->SetFont('freesans', '', 6.5);
        $pdf->SetXY(240, 187);
        $pdf->Cell(48, 4, 'Vérification : ' . $d->code, 0, 0, 'C');
        return (string) $pdf->Output(clean_filename('diplome-' . $u->lastname . '-' . $u->firstname . '.pdf'), $dest);
    }
}

<?php
// This file is part of the URDFS local plugin for Moodle.

namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Documents administratifs en PDF, d'après les modèles de la DIC :
 *  - certificat d'inscription (étudiant·e) ;
 *  - attestation de service fait (intervenant·e, par cours terminé) ;
 *  - cahier de texte de l'enseignant·e (par cours, pré-rempli).
 *
 * Signature et cachet du DIC : images déposées dans les réglages du plugin
 * (dic_signature, dic_cachet), imprimées quand dic_actif est coché ; sinon
 * emplacement vide, signé à la main.
 *
 * Un cours est « terminé » pour un·e intervenant·e quand les heures faites
 * atteignent ses heures attribuées. Heures faites = créneaux de l'emploi du
 * temps déjà passés dont l'appel (séance Présence) a été fait : c'est
 * l'émargement de la fiche de suivi des vacations.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class documents {

    /** Couleurs de la charte (RVB). */
    private const NAVY = [20, 56, 118];
    private const GREEN = [6, 132, 60];
    private const MUTED = [100, 116, 139];
    private const TEXT = [15, 23, 42];

    // -----------------------------------------------------------------
    // Données
    // -----------------------------------------------------------------

    /** Année universitaire en cours (maquettes), ex. « 2026-2027 ». */
    public static function annee(): string {
        return (string) (releve::maquettes()['annee'] ?? get_config('local_urdfs', 'annee') ?: '2026-2027');
    }

    /** Champ de profil d'un compte (date formatée pour les champs date). */
    public static function profil(int $userid, string $shortname): string {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $value = profile_user_record($userid, false)->{$shortname} ?? '';
        if (in_array($shortname, ['datenaissance', 'dateinscription'], true)) {
            return is_numeric($value) && (int) $value > 0 ? userdate((int) $value, '%d/%m/%Y', 99, false) : '';
        }
        return trim((string) $value);
    }

    /** Formation (catégorie de profondeur 3) et niveau (profondeur 4) d'un cours. */
    public static function formation_cours(int $courseid): array {
        global $DB;
        $path = (string) $DB->get_field_sql("SELECT cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
                                              WHERE c.id = ?", [$courseid]);
        $ids = array_values(array_filter(array_map('intval', explode('/', $path))));
        $name = fn(int $i) => isset($ids[$i]) ? format_string($DB->get_field('course_categories', 'name', ['id' => $ids[$i]])) : '';
        $semestre = $name(4);
        return ['formation' => $name(2), 'niveau' => $name(3),
            'semestre' => preg_match('/^S\d+$/i', $semestre) ? $semestre : ''];
    }

    /** Filière d'un·e étudiant·e (formation et niveau), d'après ses cours. */
    public static function filiere(int $userid): array {
        foreach (releve::etudiant($userid) as $sem) {
            if (!empty($sem['programme'])) {
                return ['formation' => $sem['programme'], 'niveau' => $sem['niveau'] ?? ''];
            }
        }
        foreach (enrol_get_users_courses($userid, true, 'id') as $c) {
            $f = self::formation_cours((int) $c->id);
            if ($f['formation'] !== '') {
                return $f;
            }
        }
        return ['formation' => '', 'niveau' => ''];
    }

    /** Date d'inscription : champ de profil, sinon première inscription à un cours. */
    public static function date_inscription(int $userid): string {
        global $DB;
        if (($d = self::profil($userid, 'dateinscription')) !== '') {
            return $d;
        }
        $t = $DB->get_field_sql("SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                                   FROM {user_enrolments} ue WHERE ue.userid = ?", [$userid]);
        return $t ? userdate((int) $t, '%d/%m/%Y', 99, false) : '';
    }

    /**
     * Cours confiés à un·e intervenant·e, avec heures attribuées, faites et
     * planifiées, période et état (terminé ou non).
     *
     * @param int $userid
     * @return \stdClass[] par id de cours
     */
    public static function services(int $userid): array {
        global $DB;
        $rows = $DB->get_records_sql("SELECT a.courseid, a.heures, c.fullname, c.shortname, c.idnumber
                                        FROM {local_urdfs_affectation} a
                                        JOIN {course} c ON c.id = a.courseid
                                       WHERE a.userid = ? ORDER BY c.idnumber, c.fullname", [$userid]);
        $now = time();
        foreach ($rows as $r) {
            $crs = $DB->get_records_sql("SELECT cr.id, cr.timestart, cr.duree, s.lasttaken
                                           FROM {local_urdfs_creneau} cr
                                      LEFT JOIN {attendance_sessions} s ON s.id = cr.sessionid
                                          WHERE cr.courseid = ? AND cr.userid = ?", [$r->courseid, $userid]);
            $r->planifie = 0.0;
            $r->faites = 0.0;
            $r->debut = $r->fin = 0;
            foreach ($crs as $cr) {
                $r->planifie += $cr->duree / 60;
                if ($cr->timestart + $cr->duree * MINSECS <= $now && !empty($cr->lasttaken)) {
                    $r->faites += $cr->duree / 60;
                    $r->debut = $r->debut ? min($r->debut, (int) $cr->timestart) : (int) $cr->timestart;
                    $r->fin = max($r->fin, (int) $cr->timestart);
                }
            }
            $r->heures = (float) $r->heures;
            $r->termine = $r->heures > 0 && $r->faites + 0.001 >= $r->heures;
            $r->code = $r->idnumber ?: $r->shortname;
        }
        return $rows;
    }

    // -----------------------------------------------------------------
    // PDF
    // -----------------------------------------------------------------

    /** Certificat d'inscription. */
    /**
     * Certificat d'inscription.
     *
     * @param array|null $ref Délivrance (numéro, duplicata, date) : voir delivrance::delivrer()
     */
    public static function certificat(\stdClass $user, string $dest = 'D', ?array $ref = null): string {
        $f = self::filiere((int) $user->id);
        $filiere = trim($f['formation'] . ($f['niveau'] !== '' ? ' – ' . $f['niveau'] : ''));
        $pdf = self::start('Certificat d’inscription - ' . fullname($user));
        self::titre($pdf, 'CERTIFICAT D’INSCRIPTION');
        self::reference($pdf, $ref);
        $pdf->SetFont('freesans', '', 11.5);
        $pdf->MultiCell(0, 6, "Le Directeur de l'Ingénierie et de la Certification (DIC) de l’Université Rose Dieng "
            . 'France-Sénégal, soussigné, certifie que :', 0, 'L');
        $pdf->Ln(5);
        $kv = [
            ['Nom de l’étudiant(e)', \core_text::strtoupper($user->lastname)],
            ['Prénom de l’étudiant(e)', $user->firstname],
            ['Date de naissance', trim(self::profil((int) $user->id, 'datenaissance') . ' '
                . (($l = self::profil((int) $user->id, 'lieunaissance')) !== '' ? 'à ' . $l : ''))],
            ['IPE', self::profil((int) $user->id, 'ipe')],
            ['Date d’inscription', self::date_inscription((int) $user->id)],
        ];
        foreach ($kv as [$k, $v]) {
            self::ligne($pdf, $k, $v);
        }
        $pdf->Ln(5);
        $pdf->SetFont('freesans', '', 11.5);
        $pdf->writeHTMLCell(0, 0, '', '', 'Est régulièrement inscrit(e) pour l’année académique <b>' . s(self::annee())
            . '</b> dans la filière <b>' . s($filiere !== '' ? $filiere : '……………………………') . '</b>.', 0, 1, false, true, 'J');
        $pdf->Ln(4);
        $pdf->MultiCell(0, 6, 'En foi de quoi, ce certificat lui est délivré pour servir et valoir ce que de droit.', 0, 'J');
        self::signature($pdf, 'Le DIC', 'Signature et cachet', true);
        return self::finish($pdf, 'certificat-inscription-' . self::slug(fullname($user)) . '.pdf', $dest);
    }

    /** Attestation de service fait pour un cours terminé. */
    public static function attestation(\stdClass $user, \stdClass $service, string $dest = 'D', ?array $ref = null): string {
        $f = self::formation_cours((int) $service->courseid);
        $formation = trim($f['formation'] . ($f['niveau'] !== '' ? ' – ' . $f['niveau'] : ''));
        $pdf = self::start('Attestation de service fait - ' . fullname($user));
        self::titre($pdf, 'ATTESTATION DE SERVICE FAIT');
        self::reference($pdf, $ref);
        $pdf->SetFont('freesans', '', 11.5);
        $periode = $service->debut ? userdate($service->debut, '%d/%m/%Y', 99, false) . ' au '
            . userdate($service->fin, '%d/%m/%Y', 99, false) : '……… au ………';
        $dic = self::dic();
        $html = '<p style="text-align:justify;line-height:1.7">Je soussigné(e), '
            . ($dic ? s($dic['nom']) . ', Directeur de l’Ingénierie et de la Certification (DIC),'
                : 'M./Mme ______________________________') . ' '
            . 'certifie que l’intervenant(e), ci-après désigné(e) :</p>'
            . '<p style="text-align:justify;line-height:1.7">Monsieur/Madame <b>' . s(fullname($user)) . '</b> a effectivement '
            . 'assuré <b>' . s(emploi::h($service->faites)) . '</b> de vacations pédagogiques dans le cours <b>' . s($service->code
            . ' – ' . format_string($service->fullname)) . ',</b> dans le cadre de la formation <b>' . s($formation) . ',</b> '
            . 'au titre de la période du <b>' . s($periode) . '</b>.</p>'
            . '<p style="text-align:justify;line-height:1.7">Les prestations ont été réalisées conformément aux plannings '
            . 'pédagogiques validés et aux fiches de suivi des vacations dûment signées.</p>'
            . '<p style="text-align:justify;line-height:1.7">En foi de quoi, la présente attestation de service fait est '
            . 'établie pour servir et valoir ce que de droit.</p>';
        $pdf->writeHTMLCell(0, 0, '', '', $html, 0, 1, false, true, 'J');
        self::signature($pdf, $dic ? 'Le DIC' : 'Signature', $dic ? 'Signature et cachet' : 'Nom, signature et cachet', true);
        return self::finish($pdf, 'attestation-service-fait-' . self::slug($service->code . '-' . fullname($user)) . '.pdf', $dest);
    }

    /** Cahier de texte de l'enseignant·e pour un cours (informations générales pré-remplies). */
    public static function cahier(\stdClass $user, \stdClass $service, string $dest = 'D'): string {
        $f = self::formation_cours((int) $service->courseid);
        $pdf = self::start('Cahier de texte - ' . $service->code . ' - ' . fullname($user));
        self::titre($pdf, 'CAHIER DE TEXTE');
        $cell = fn(string $k, string $v) => '<tr><td width="38%" style="background-color:#EEF2F8;color:#143876"><b>' . s($k)
            . '</b></td><td width="62%">' . s($v) . '</td></tr>';
        $tbl = '<table cellpadding="5" border="0.3" style="border-color:#D7DEE8">';
        $html = '<p style="color:#143876"><b>INFORMATIONS GÉNÉRALES</b></p>' . $tbl
            . $cell('Intitulé de la formation', $f['formation'])
            . $cell('Intitulé E.C', $service->code . ' – ' . format_string($service->fullname))
            . $cell('Niveau', $f['niveau']) . $cell('Semestre', $f['semestre'])
            . $cell('Année universitaire', self::annee())
            . $cell('Volume horaire total', emploi::h($service->heures)) . '</table>'
            . '<p style="color:#143876"><b>IDENTIFICATION DE L’ENSEIGNANT(E)</b></p>' . $tbl
            . $cell('Nom', \core_text::strtoupper($user->lastname)) . $cell('Prénom', $user->firstname) . '</table>';
        $pdf->SetFont('freesans', '', 10.5);
        $pdf->writeHTML($html, true, false, true, false, '');
        foreach (['Objectifs du cours', 'Compétences visées', 'Contenu du cours', 'Supports et outils utilisés',
                'Méthodes pédagogiques utilisées', 'Évaluation des apprentissages (devoirs et travaux demandés)'] as $section) {
            $pdf->SetFont('freesans', 'B', 10.5);
            $pdf->SetTextColor(...self::NAVY);
            $pdf->Cell(0, 7, $section, 0, 1);
            $pdf->SetFont('freesans', '', 10.5);
            $pdf->SetTextColor(...self::TEXT);
            for ($i = 0; $i < 3; $i++) {
                $pdf->Cell(0, 7, '- ' . str_repeat('.', 150), 0, 1);
            }
            $pdf->Ln(1);
        }
        if ($pdf->GetY() > 225) {
            $pdf->AddPage();
        }
        $pdf->Ln(4);
        $y = $pdf->GetY();
        $pdf->SetDrawColor(203, 213, 225);
        $box = fn(float $x, string $who) => $pdf->writeHTMLCell(82, 38, $x, $y, '<b>' . s($who) . '</b><br><br>'
            . 'Date : le ……/………/…………<br><br>Signature', 1, 0, false, true, 'L');
        $box(20, 'Prénom et nom de l’enseignant(e) : ' . fullname($user));
        $box(108, 'Prénom et nom du responsable de classe :');
        return self::finish($pdf, 'cahier-de-texte-' . self::slug($service->code . '-' . fullname($user)) . '.pdf', $dest);
    }

    // -----------------------------------------------------------------
    // Mise en page commune
    // -----------------------------------------------------------------

    private static function start(string $title): \pdf {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetTitle($title);
        $pdf->SetAuthor('Université Rose Dieng France-Sénégal');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(20, 15, 20);
        $pdf->SetAutoPageBreak(true, 30);
        $pdf->AddPage();
        $pdf->Image($CFG->dirroot . '/theme/urdfs/pix/logo.png', 20, 12, 58);
        $pdf->SetY(42);
        $pdf->SetTextColor(...self::TEXT);
        return $pdf;
    }

    private static function titre(\pdf $pdf, string $titre): void {
        $pdf->SetFont('freesans', 'B', 17);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(0, 10, $titre, 0, 1, 'C');
        $y = $pdf->GetY();
        $pdf->SetDrawColor(...self::GREEN);
        $pdf->SetLineWidth(0.8);
        $pdf->Line(90, $y + 1, 120, $y + 1);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTextColor(...self::TEXT);
        $pdf->Ln(10);
    }

    /**
     * Numéro du document, et mention DUPLICATA pour une copie : sous le titre,
     * et en filigrane léger en travers de la page.
     */
    private static function reference(\pdf $pdf, ?array $ref): void {
        if (!$ref) {
            return;
        }
        $y = $pdf->GetY();
        if (!empty($ref['duplicata'])) {
            $pdf->StartTransform();
            $pdf->Rotate(35, 105, 160);
            $pdf->SetFont('freesans', 'B', 64);
            $pdf->SetTextColor(226, 232, 240);
            $pdf->Text(38, 150, 'DUPLICATA');
            $pdf->StopTransform();
            $pdf->SetY($y);
        }
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(...self::MUTED);
        $texte = 'N° ' . $ref['numero'];
        if (!empty($ref['duplicata'])) {
            $texte = 'DUPLICATA délivré le ' . userdate($ref['date'], '%d/%m/%Y', 99, false) . ' · ' . $texte;
        }
        $pdf->SetY($y - 7);
        $pdf->Cell(0, 5, $texte, 0, 1, 'C');
        $pdf->SetY($y + 3);
        $pdf->SetTextColor(...self::TEXT);
    }

    private static function ligne(\pdf $pdf, string $label, string $value): void {
        $pdf->SetFont('freesans', '', 11.5);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(60, 8, $label . ' :', 0, 0);
        $pdf->SetFont('freesans', 'B', 11.5);
        $pdf->SetTextColor(...self::TEXT);
        $pdf->Cell(0, 8, $value !== '' ? $value : '______________________________', 0, 1);
    }

    /**
     * Signature du DIC, si elle est activée et déposée dans les réglages :
     * nom, image de la signature, image du cachet (facultative).
     *
     * @return array|null ['nom' => string, 'signature' => string, 'cachet' => string] (contenus des images)
     */
    public static function dic(): ?array {
        if (!get_config('local_urdfs', 'dic_actif')) {
            return null;
        }
        $ctx = \context_system::instance();
        $fs = get_file_storage();
        $image = function (string $area) use ($fs, $ctx): string {
            $files = $fs->get_area_files($ctx->id, 'local_urdfs', $area, 0, 'id DESC', false);
            return $files ? reset($files)->get_content() : '';
        };
        $signature = $image('dicsignature');
        $nom = trim((string) get_config('local_urdfs', 'dic_nom'));
        if ($signature === '' || $nom === '') {
            return null;
        }
        return ['nom' => $nom, 'signature' => $signature, 'cachet' => $image('diccachet')];
    }

    /**
     * « Fait à Dakar, le … » puis la signature : celle du DIC si $dic et
     * qu'elle est activée, sinon un emplacement vide, signé à la main.
     */
    private static function signature(\pdf $pdf, string $qui, string $mention, bool $dic = false): void {
        $pdf->Ln(10);
        if ($pdf->GetY() > 215) {
            $pdf->AddPage();
            $pdf->SetY(42);
        }
        $pdf->SetFont('freesans', '', 11.5);
        $pdf->SetX(110);
        $pdf->Cell(80, 7, 'Fait à Dakar, le ' . userdate(time(), '%d/%m/%Y', 99, false), 0, 1, 'L');
        $pdf->SetX(110);
        $pdf->SetFont('freesans', 'B', 11.5);
        $pdf->Cell(80, 7, $qui, 0, 1, 'L');
        $pdf->SetX(110);
        $pdf->SetFont('freesans', 'I', 9);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(80, 5, $mention, 0, 1, 'L');
        $signe = $dic ? self::dic() : null;
        if ($signe) {
            $y = $pdf->GetY() + 2;
            if ($signe['cachet'] !== '') {
                $pdf->Image('@' . $signe['cachet'], 150, $y, 30, 30, '', '', '', true, 300, '', false, false, 0, 'CM');
            }
            $pdf->Image('@' . $signe['signature'], 110, $y + 2, 50, 24, '', '', '', true, 300, '', false, false, 0, 'LM');
            $pdf->SetY($y + 28);
            $pdf->SetX(110);
            $pdf->SetFont('freesans', 'B', 10.5);
            $pdf->SetTextColor(...self::TEXT);
            $pdf->Cell(80, 6, $signe['nom'], 0, 1, 'L');
            return;
        }
        $pdf->SetDrawColor(203, 213, 225);
        $pdf->RoundedRect(110, $pdf->GetY() + 2, 80, 32, 2, '1111', 'D', ['dash' => '2,2', 'color' => [203, 213, 225]]);
        $pdf->SetLineStyle(['dash' => 0, 'width' => 0.2]);
        $pdf->SetTextColor(...self::TEXT);
    }

    private static function finish(\pdf $pdf, string $filename, string $dest): string {
        $pdf->SetAutoPageBreak(false);
        $pdf->SetY(-22);
        $pdf->SetLineStyle(['dash' => 0, 'width' => 0.3, 'color' => self::GREEN]);
        $pdf->Line(20, $pdf->GetY(), 190, $pdf->GetY());
        $pdf->SetFont('freesans', '', 7.5);
        $pdf->SetTextColor(...self::MUTED);
        $adresse = get_config('local_urdfs', 'releve_adresse')
            ?: "7, rue Jean Mermoz x Maréchal Foch - Dakar, Sénégal\nTél. : 33 920 20 40 - www.urdfs.sn";
        $pdf->Ln(2);
        $pdf->MultiCell(0, 3.6, $adresse, 0, 'C');
        return (string) $pdf->Output($filename, $dest);
    }

    private static function slug(string $s): string {
        return trim(preg_replace('/[^a-z0-9]+/', '-', \core_text::strtolower(\core_text::specialtoascii($s))), '-');
    }
}

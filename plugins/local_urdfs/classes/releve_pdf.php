<?php
// This file is part of the URDFS local plugin for Moodle.

namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Relevé de notes et de crédits au format PDF, sur le modèle officiel de
 * l'université (en-tête, bandeau tricolore, cartouches étudiant et année,
 * tableau par bloc, synthèse, décision du jury, pied de page).
 *
 * Adaptation à la maquette LMD de Moodle : un « bloc » est une UE, chaque
 * ligne est un élément constitutif (EC) avec son coefficient et sa note ;
 * moyenne, ECTS et résultat sont donnés par UE. Une page par semestre.
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class releve_pdf {

    /** Couleurs de la charte (RVB). */
    private const NAVY = [20, 56, 118];
    private const GREEN = [6, 132, 60];
    private const RED = [200, 30, 30];
    private const MUTED = [100, 116, 139];
    private const LINE = [215, 222, 232];

    /** @var \pdf */
    private \pdf $pdf;

    /**
     * Génère et envoie le PDF.
     *
     * @param \stdClass $student étudiant
     * @param array $semestres semestres de releve::etudiant()
     * @param array $promo moyenne de la promotion par clé de semestre (tri) : [moyenne|null, effectif]
     * @param string $filename nom du fichier
     * @param string $dest destination TCPDF ('D' téléchargement, 'S' chaîne)
     * @return string contenu si $dest = 'S'
     */
    public function output(\stdClass $student, array $semestres, array $promo, string $filename, string $dest = 'D'): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8');
        $this->pdf->SetTitle('Relevé de notes et de crédits - ' . fullname($student));
        $this->pdf->SetAuthor('Université Rose Dieng France-Sénégal');
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->SetMargins(15, 12, 15);
        $this->pdf->SetAutoPageBreak(true, 34);
        foreach ($semestres as $s) {
            $this->page($student, $s, $promo[$s['tri']] ?? [null, 0]);
        }
        return (string) $this->pdf->Output($filename, $dest);
    }

    /**
     * Une page : le relevé d'un semestre.
     *
     * @param \stdClass $student
     * @param array $s semestre
     * @param array $promo [moyenne de la promotion|null, effectif]
     */
    private function page(\stdClass $student, array $s, array $promo): void {
        global $CFG;
        $pdf = $this->pdf;
        $pdf->AddPage();
        $annee = releve::maquettes()['annee'] ?? '';
        $fmt = fn(?float $n) => $n === null ? '–' : number_format($n, 2, ',', ' ');
        $num = fn($n) => $n === null ? '–' : rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');

        // --- En-tête : logo, référence ---
        $pdf->Image($CFG->dirroot . '/theme/urdfs/pix/logo.png', 15, 10, 58);
        $ref = 'URDFS/' . self::sigle($s['programme']) . '/' . str_replace('-', '', substr($annee, 0, 4)) . '/'
            . preg_replace('/\s+/', '', $s['semestre']) . '/' . str_pad((string) $student->id, 4, '0', STR_PAD_LEFT);
        $pdf->SetFont('courier', '', 11);
        $pdf->SetTextColor(150, 158, 170);
        $pdf->SetXY(110, 26);
        $pdf->Cell(85, 5, $ref, 0, 0, 'R');

        // --- Titre ---
        $pdf->SetY(31);
        $pdf->SetFont('freeserif', 'B', 20);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(0, 9, 'RELEVÉ DE NOTES ET DE CRÉDITS', 0, 1, 'C');
        $pdf->SetFont('freesans', 'B', 11);
        $pdf->Cell(0, 6, $s['programme'], 0, 1, 'C');
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(0, 5, $s['niveau'] . ' · Semestre ' . preg_replace('/^S/i', '', $s['semestre'])
            . ' · Année académique ' . $annee . ' · Session n° 1', 0, 1, 'C');
        $this->stripe($pdf->GetY() + 2);

        // --- Cartouches étudiant / année ---
        $y = $pdf->GetY() + 5;
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.25);
        $pdf->RoundedRect(15, $y, 100, 22, 2.5, '1111', 'D');
        $pdf->SetFillColor(246, 248, 251);
        $pdf->RoundedRect(119, $y, 76, 22, 2.5, '1111', 'DF');
        $birth = trim(implode(' - ', array_filter([self::profile($student, 'datenaissance'),
            self::profile($student, 'lieunaissance')])));
        $this->kv(18, $y + 1.8, 'Nom : ', \core_text::strtoupper($student->lastname), true);
        $this->kv(18, $y + 6.6, 'Prénom(s) : ', $student->firstname, true);
        $this->kv(18, $y + 11.4, 'Date et lieu de naissance : ', $birth !== '' ? $birth : '–');
        $this->kv(18, $y + 16.2, 'N° d’identification : ', $student->idnumber !== '' ? $student->idnumber : '–');
        $this->kv(122, $y + 1.8, 'Année académique : ', $annee);
        $this->kv(122, $y + 6.6, 'Statut : ', 'Inscrit');
        $this->kv(122, $y + 11.4, 'Date d’inscription : ', self::date_inscription((int) $student->id, $s));
        $this->kv(122, $y + 16.2, 'Effectif de la promotion : ', $promo[1] ? (string) $promo[1] : '–', true);
        $pdf->SetY($y + 25);

        // --- Tableau : une ligne par EC, regroupées par UE ---
        // Largeurs répétées sur chaque cellule : TCPDF ne les déduit pas de l'en-tête
        // quand le tableau contient des cellules fusionnées (rowspan).
        $w = ['ue' => 19, 'code' => 10, 'ec' => 31, 'coef' => 6, 'note' => 7, 'moy' => 8, 'ep' => 6, 'ea' => 6, 'res' => 7];
        $cell = function (string $tag, string $col, string $style, string $content, array $attrs = []) use ($w): string {
            $a = '';
            foreach ($attrs as $k => $v) {
                $a .= ' ' . $k . '="' . $v . '"';
            }
            return '<' . $tag . ' width="' . $w[$col] . '%"' . $a . ' style="' . $style . '">' . $content . '</' . $tag . '>';
        };
        $th = 'background-color:#143876;color:#ffffff;font-weight:bold;font-size:7pt;';
        $c = 'text-align:center;';
        $td = 'font-size:7.5pt;border-bottom:0.2px solid #d7dee8;';
        $html = '<table cellpadding="1.6" cellspacing="0"><thead><tr>'
            . $cell('th', 'ue', $th, 'Unité d’enseignement (UE)') . $cell('th', 'code', $th, 'Code')
            . $cell('th', 'ec', $th, 'Élément constitutif (EC)') . $cell('th', 'coef', $th . $c, 'Coef.')
            . $cell('th', 'note', $th . $c, 'Note<br/>/20') . $cell('th', 'moy', $th . $c, 'Moy. UE<br/>/20')
            . $cell('th', 'ep', $th . $c, 'ECTS<br/>prévus') . $cell('th', 'ea', $th . $c, 'ECTS<br/>acquis')
            . $cell('th', 'res', $th . $c, 'Résultat') . '</tr></thead><tbody>';
        $coefs = 0.0;
        $nvalid = $nko = 0;
        foreach ($s['ues'] as $ue) {
            $n = max(1, count($ue['ecs']));
            if ($ue['moyenne'] === null) {
                [$res, $col] = ['En attente', '#64748b'];
            } else if ($ue['validee']) {
                [$res, $col] = ['Validé', '#06843c'];
                $nvalid++;
            } else {
                [$res, $col] = ['Non validé', '#c81e1e'];
                $nko++;
            }
            $acq = $ue['validee'] ? $ue['credits'] : 0;
            $first = true;
            foreach ($ue['ecs'] ?: [['code' => '', 'nom' => '–', 'coef' => null, 'note' => null]] as $ec) {
                // Coefficient absent dans la maquette = 1 (règle de calcul du relevé).
                $coef = $ec['coef'] ?? ($ec['code'] !== '' ? 1 : null);
                $coefs += (float) ($coef ?? 0);
                $html .= '<tr nobr="true">';
                if ($first) {
                    $html .= $cell('td', 'ue', $td . 'color:#143876;', '<b>' . s($ue['code']) . '</b><br/>'
                        . '<span style="color:#334155;">' . s($ue['nom']) . '</span>', ['rowspan' => $n]);
                }
                $html .= $cell('td', 'code', $td . 'font-family:courier;font-size:6.5pt;color:#475569;', s($ec['code']))
                    . $cell('td', 'ec', $td, s($ec['nom']))
                    . $cell('td', 'coef', $td . $c, $num($coef))
                    . $cell('td', 'note', $td . $c, $fmt($ec['note']));
                if ($first) {
                    $html .= $cell('td', 'moy', $td . $c . 'font-weight:bold;', $fmt($ue['moyenne']), ['rowspan' => $n])
                        . $cell('td', 'ep', $td . $c, $num($ue['credits']), ['rowspan' => $n])
                        . $cell('td', 'ea', $td . $c, $ue['moyenne'] === null ? '–' : $num($acq), ['rowspan' => $n])
                        . $cell('td', 'res', $td . $c . 'font-weight:bold;color:' . $col . ';', $res, ['rowspan' => $n]);
                    $first = false;
                }
                $html .= '</tr>';
            }
        }
        $tot = 'background-color:#eef3fc;font-weight:bold;color:#143876;font-size:8pt;';
        $html .= '<tr>' . $cell('td', 'ue', $tot, '') . $cell('td', 'code', $tot, '')
            . $cell('td', 'ec', $tot . 'text-align:right;', 'TOTAUX') . $cell('td', 'coef', $tot . $c, $num($coefs))
            . $cell('td', 'note', $tot, '') . $cell('td', 'moy', $tot . $c, $fmt($s['moyenne']))
            . $cell('td', 'ep', $tot . $c, $num($s['credits'])) . $cell('td', 'ea', $tot . $c, $num($s['acquis']))
            . $cell('td', 'res', $tot, '') . '</tr></tbody></table>';
        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('freesans', '', 7.5);
        $pdf->writeHTML($html, true, false, true, false, '');

        // --- Synthèse et décision du jury (ensemble, sur la même page) ---
        // Synthèse, observations et signature : environ 66 mm, jusqu'au bandeau du bas (263 mm).
        if ($pdf->GetY() > 263 - 66) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY() + 2;
        $nues = count($s['ues']);
        $pdf->RoundedRect(15, $y, 100, 33, 2.5, '1111', 'D');
        $rows = [
            ['Moyenne générale', $fmt($s['moyenne']) . ' / 20', self::NAVY, 'freeserif', 11],
            ['Moyenne de la promotion', $promo[0] === null ? '–' : $fmt($promo[0]) . ' / 20', [15, 23, 42], 'freesans', 9],
            ['ECTS prévus au programme', $num($s['credits']), [15, 23, 42], 'freesans', 9],
            ['ECTS capitalisés (acquis)', $num($s['acquis']) . ' / ' . $num($s['credits']), self::GREEN, 'freesans', 9],
            ['UE validées', $nvalid . ' / ' . $nues, [15, 23, 42], 'freesans', 9],
            ['UE non validées', $nko . ' / ' . $nues, [15, 23, 42], 'freesans', 9],
        ];
        foreach ($rows as $i => [$label, $value, $color, $font, $size]) {
            $pdf->SetXY(19, $y + 2 + $i * 4.9);
            $pdf->SetFont('freesans', '', 9);
            $pdf->SetTextColor(51, 65, 85);
            $pdf->Cell(58, 5, $label, 0, 0, 'L');
            $pdf->SetFont($font, 'B', $size);
            $pdf->SetTextColor(...$color);
            $pdf->Cell(34, 5, $value, 0, 0, 'L');
        }

        // Décision du jury : proposée d'après les résultats, à confirmer par le jury.
        $complete = $nues > 0 && ($nvalid + $nko) === $nues;
        $valide = $complete && $nko === 0;
        $ajourne = $complete && $nko > 0;
        $defaillant = false;
        // Décision publiée par le jury : elle remplace la proposition.
        $jd = $s['jury'] ?? null;
        if ($jd) {
            $valide = in_array($jd->decision, jury::VALIDANTES, true);
            $ajourne = in_array($jd->decision, ['ajourne', 'rattrapage'], true);
            $defaillant = $jd->decision === 'defaillant';
        }
        $pdf->SetDrawColor(...self::GREEN);
        $pdf->SetLineWidth(0.5);
        $pdf->Line(121, $y, 193, $y);
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.25);
        $pdf->RoundedRect(119, $y, 76, 33, 2.5, '1111', 'D');
        $pdf->SetXY(123, $y + 2.2);
        $pdf->SetFont('freesans', 'B', 8);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(68, 4, 'DÉCISION DU JURY', 0, 2, 'L');
        $pdf->SetFont('freesans', '', 8);
        $pdf->SetTextColor(51, 65, 85);
        $labelvalide = $jd && $jd->decision === 'compense' ? 'Semestre validé par compensation' : 'Semestre validé';
        $labelko = $jd && $jd->decision === 'rattrapage' ? 'Admis(e) au rattrapage' : 'Ajourné(e)';
        foreach ([[$valide, $labelvalide], [$ajourne, $labelko], [$defaillant, 'Abandon / Défaillance']] as [$on, $label]) {
            $this->checkbox($pdf->GetX(), $pdf->GetY() + 1, $on);
            $pdf->SetX($pdf->GetX() + 4.5);
            $pdf->Cell(63.5, 4.3, $label, 0, 2, 'L');
            $pdf->SetX(123);
        }
        $pdf->SetDrawColor(...self::LINE);
        $pdf->Line(123, $y + 20, 191, $y + 20);
        $pdf->SetXY(123, $y + 21.5);
        $pdf->Cell(68, 4.6, 'Date du jury : ' . ($jd ? userdate((int) $jd->timejury, '%d/%m/%Y') : '……………………'), 0, 2, 'L');
        $mention = $jd ? ($jd->mention ? get_string('jury_mention_' . $jd->mention, 'theme_urdfs') : '–')
            : self::mention($s['moyenne'], $valide);
        $pdf->Write(4.6, 'Mention éventuelle : ');
        $pdf->SetTextColor(...self::GREEN);
        $pdf->Write(4.6, $mention);
        $pdf->SetTextColor(51, 65, 85);

        // Observations du jury.
        $y += 36;
        $pdf->RoundedRect(15, $y, 180, 11, 2.5, '1111', 'D');
        $pdf->SetXY(19, $y + 2.5);
        $pdf->SetFont('freesans', 'B', 8);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(0, 4, 'OBSERVATIONS DU JURY', 0, 1, 'L');
        if ($jd && ($jd->observation || (float) $jd->points > 0)) {
            $pdf->SetXY(70, $y + 2.5);
            $pdf->SetFont('freesans', '', 8);
            $pdf->SetTextColor(51, 65, 85);
            $obs = trim(((float) $jd->points > 0 ? 'Points de jury : +' . str_replace('.', ',', (string) (float) $jd->points) . '. ' : '')
                . (string) $jd->observation);
            $pdf->Cell(121, 4, \core_text::substr($obs, 0, 120), 0, 1, 'L');
        }

        // --- Mentions de bas de page ---
        $y += 14;
        $pdf->SetXY(15, $y);
        $pdf->SetFont('freesans', 'I', 7.5);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(0, 4, 'Il n’est délivré qu’un seul exemplaire.', 0, 1, 'L');
        $pdf->SetFont('freesans', '', 8);
        $pdf->Cell(95, 5, 'Relevé établi par le service de scolarité et des examens', 0, 0, 'L');
        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('freesans', '', 9);
        $pdf->Cell(85, 5, 'Fait à Dakar, le ' . userdate(time(), '%d/%m/%Y'), 0, 1, 'R');
        $pdf->SetX(75);
        $pdf->SetFont('freesans', 'B', 9);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->MultiCell(120, 5, get_config('local_urdfs', 'releve_signataire')
            ?: 'Le Directeur de l’ingénierie pédagogique et de la Certification', 0, 'R');

        $this->footer();
    }

    /**
     * Pied de page fixe : bandeau tricolore et coordonnées.
     */
    private function footer(): void {
        $pdf = $this->pdf;
        $break = $pdf->getAutoPageBreak();
        $pdf->SetAutoPageBreak(false);
        $this->stripe(277);
        $pdf->SetFont('freesans', '', 7);
        $pdf->SetTextColor(...self::MUTED);
        $adresse = get_config('local_urdfs', 'releve_adresse')
            ?: "7, rue Jean Mermoz x Maréchal Foch - Dakar, Sénégal\nTél. : 33 920 20 40 - www.urdfs.sn";
        $pdf->SetXY(15, 280);
        $pdf->MultiCell(180, 3.6, $adresse, 0, 'C');
        $pdf->SetAutoPageBreak($break, 34);
    }

    /**
     * Case à cocher dessinée (2,8 mm), cochée en vert.
     *
     * @param float $x
     * @param float $y
     * @param bool $on
     */
    private function checkbox(float $x, float $y, bool $on): void {
        $pdf = $this->pdf;
        $pdf->SetDrawColor(100, 116, 139);
        $pdf->SetLineWidth(0.25);
        $pdf->Rect($x, $y, 2.8, 2.8, 'D');
        if ($on) {
            $pdf->SetDrawColor(...self::GREEN);
            $pdf->SetLineWidth(0.45);
            $pdf->Line($x + 0.5, $y + 1.5, $x + 1.2, $y + 2.3);
            $pdf->Line($x + 1.2, $y + 2.3, $x + 2.4, $y + 0.5);
        }
        $pdf->SetDrawColor(...self::LINE);
        $pdf->SetLineWidth(0.25);
    }

    /**
     * Bandeau aux couleurs de l'université, sur toute la largeur utile.
     *
     * @param float $y
     */
    private function stripe(float $y): void {
        $colors = [[20, 56, 118], [226, 232, 240], [220, 38, 38], [6, 132, 60], [234, 179, 8], [220, 38, 38]];
        $w = 180 / count($colors);
        foreach ($colors as $i => $c) {
            $this->pdf->SetFillColor(...$c);
            $this->pdf->Rect(15 + $i * $w, $y, $w, 1, 'F');
        }
        $this->pdf->SetY($y + 1);
    }

    /**
     * Libellé gris + valeur.
     *
     * @param float $x
     * @param float $y
     * @param string $label
     * @param string $value
     * @param bool $strong valeur en gras bleu
     */
    private function kv(float $x, float $y, string $label, string $value, bool $strong = false): void {
        $pdf = $this->pdf;
        $pdf->SetXY($x, $y);
        $pdf->SetFont('freesans', '', 8.5);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Write(4.5, $label);
        $pdf->SetFont('freesans', $strong ? 'B' : '', 8.5);
        $pdf->SetTextColor(...($strong ? self::NAVY : [15, 23, 42]));
        $pdf->Write(4.5, $value);
    }

    /**
     * Sigle d'une formation : texte entre parenthèses, ou sigle connu.
     *
     * @param string $name
     * @return string
     */
    public static function sigle(string $name): string {
        if (preg_match('/\(([^)]+)\)\s*$/', $name, $m)) {
            return \core_text::strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $m[1]));
        }
        $known = ['Licence en Data & Intelligence Artificielle' => 'LDIA',
            'Master Innovation en soin et Recherche clinique' => 'MISRC',
            'BUT Génie biologique parcours Biologie médicale et biotechnologie' => 'GB-BMB'];
        return $known[$name] ?? \core_text::strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 6));
    }

    /**
     * Mention d'après la moyenne (barème LMD), seulement si le semestre est validé.
     *
     * @param float|null $moyenne
     * @param bool $valide
     * @return string
     */
    public static function mention(?float $moyenne, bool $valide): string {
        if (!$valide || $moyenne === null) {
            return '–';
        }
        return $moyenne >= 16 ? 'Très bien' : ($moyenne >= 14 ? 'Bien' : ($moyenne >= 12 ? 'Assez bien' : 'Passable'));
    }

    /**
     * Champ de profil personnalisé (datenaissance, lieunaissance), s'il existe.
     *
     * @param \stdClass $student
     * @param string $shortname
     * @return string
     */
    private static function profile(\stdClass $student, string $shortname): string {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $fields = profile_user_record($student->id, false);
        $value = $fields->{$shortname} ?? '';
        if ($value !== '' && is_numeric($value) && (int) $value > 0 && $shortname === 'datenaissance') {
            return userdate((int) $value, '%d/%m/%Y');
        }
        return trim((string) $value);
    }

    /**
     * Première inscription de l'étudiant à un cours du semestre.
     *
     * @param int $userid
     * @param array $s semestre
     * @return string
     */
    private static function date_inscription(int $userid, array $s): string {
        global $DB;
        $ids = [];
        foreach ($s['ues'] as $ue) {
            foreach ($ue['ecs'] as $ec) {
                if (!empty($ec['courseid'])) {
                    $ids[] = (int) $ec['courseid'];
                }
            }
        }
        if (!$ids) {
            return '–';
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED);
        $t = $DB->get_field_sql("SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                                   FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                  WHERE ue.userid = :uid AND e.courseid $insql", $params + ['uid' => $userid]);
        return $t ? userdate((int) $t, '%d/%m/%Y') : '–';
    }
}

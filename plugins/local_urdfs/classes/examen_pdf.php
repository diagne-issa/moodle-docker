<?php
namespace local_urdfs;

defined('MOODLE_INTERNAL') || die();

/**
 * Documents d'examen au format PDF, à la charte du relevé de notes :
 *  - convocation d'un(e) étudiant(e) à une session ;
 *  - liste d'émargement d'une épreuve ;
 *  - procès-verbal de délibération d'un jury.
 *
 * @package    local_urdfs
 */
class examen_pdf {

    private const NAVY = [20, 56, 118];
    private const GREEN = [6, 132, 60];
    private const MUTED = [100, 116, 139];
    private const LINE = [215, 222, 232];

    /** @var \pdf */
    private \pdf $pdf;

    /** Nouveau document. */
    private function init(string $titre, string $orientation = 'P'): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $this->pdf = new \pdf($orientation, 'mm', 'A4', true, 'UTF-8');
        $this->pdf->SetTitle($titre);
        $this->pdf->SetAuthor('Université Rose Dieng France-Sénégal');
        $this->pdf->setPrintHeader(false);
        $this->pdf->setPrintFooter(false);
        $this->pdf->SetMargins(15, 12, 15);
        $this->pdf->SetAutoPageBreak(true, 24);
    }

    /** Largeur utile. */
    private function largeur(): float {
        return $this->pdf->getPageWidth() - 30;
    }

    /** En-tête : logo, titre, sous-titres, bandeau. */
    private function entete(string $titre, array $lignes): void {
        global $CFG;
        $pdf = $this->pdf;
        $pdf->AddPage();
        $pdf->Image($CFG->dirroot . '/theme/urdfs/pix/logo.png', 15, 10, 52);
        $pdf->SetY(30);
        $pdf->SetFont('freeserif', 'B', 18);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(0, 8, $titre, 0, 1, 'C');
        foreach ($lignes as $i => $l) {
            $pdf->SetFont('freesans', $i === 0 ? 'B' : '', $i === 0 ? 10.5 : 9);
            $pdf->SetTextColor(...($i === 0 ? self::NAVY : self::MUTED));
            $pdf->Cell(0, 5, $l, 0, 1, 'C');
        }
        $this->bandeau($pdf->GetY() + 2);
        $pdf->SetY($pdf->GetY() + 5);
    }

    /** Bandeau aux couleurs de l'université. */
    private function bandeau(float $y): void {
        $colors = [[20, 56, 118], [226, 232, 240], [220, 38, 38], [6, 132, 60], [234, 179, 8], [220, 38, 38]];
        $w = $this->largeur() / count($colors);
        foreach ($colors as $i => $c) {
            $this->pdf->SetFillColor(...$c);
            $this->pdf->Rect(15 + $i * $w, $y, $w, 1, 'F');
        }
        $this->pdf->SetY($y + 1);
    }

    /** Pied de page de toutes les pages : bandeau et coordonnées. */
    private function pieds(): void {
        $pdf = $this->pdf;
        $adresse = get_config('local_urdfs', 'releve_adresse')
            ?: "7, rue Jean Mermoz x Maréchal Foch - Dakar, Sénégal\nTél. : 33 920 20 40 - www.urdfs.sn";
        $n = $pdf->getNumPages();
        for ($p = 1; $p <= $n; $p++) {
            $pdf->setPage($p);
            $pdf->SetAutoPageBreak(false);
            $h = $pdf->getPageHeight();
            $this->bandeau($h - 20);
            $pdf->SetFont('freesans', '', 7);
            $pdf->SetTextColor(...self::MUTED);
            $pdf->SetXY(15, $h - 17);
            $pdf->MultiCell($this->largeur(), 3.4, $adresse, 0, 'C');
            $pdf->SetXY(15, $h - 10);
            $pdf->Cell($this->largeur(), 3, 'Page ' . $p . ' / ' . $n, 0, 0, 'R');
        }
    }

    /** Libellé + valeur. */
    private function kv(string $label, string $value): void {
        $pdf = $this->pdf;
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Write(5, $label);
        $pdf->SetFont('freesans', 'B', 9);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Write(5, $value);
        $pdf->Ln(5.2);
    }

    /** Tableau HTML (en-tête bleu). */
    private function tableau(array $cols, array $rows, float $font = 8.5, float $pad = 3): void {
        $th = 'background-color:#143876;color:#ffffff;font-weight:bold;font-size:' . ($font - 0.5) . 'pt;';
        $td = 'font-size:' . $font . 'pt;border-bottom:0.2px solid #d7dee8;';
        $html = '<table cellpadding="' . $pad . '" cellspacing="0"><thead><tr>';
        foreach ($cols as [$label, $w, $align]) {
            $html .= '<th width="' . $w . '%" style="' . $th . 'text-align:' . $align . ';">' . $label . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $i => $r) {
            $bg = $i % 2 ? 'background-color:#f6f8fb;' : '';
            $html .= '<tr nobr="true">';
            foreach (array_values($cols) as $k => [, $w, $align]) {
                $html .= '<td width="' . $w . '%" style="' . $td . $bg . 'text-align:' . $align . ';">' . ($r[$k] ?? '') . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $this->pdf->SetTextColor(15, 23, 42);
        $this->pdf->writeHTML($html, true, false, true, false, '');
    }

    /** Texte brut d'un nom (filtres appliqués, entités décodées). */
    private static function txt(string $v): string {
        return html_entity_decode(format_string($v), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Date et heure lisibles. */
    private static function quand(int $t): string {
        return userdate($t, '%A %d %B %Y') . ' à ' . userdate($t, '%H:%M');
    }

    // -----------------------------------------------------------------
    // Convocation
    // -----------------------------------------------------------------

    /**
     * Convocation d'un(e) étudiant(e) aux épreuves d'une session.
     *
     * @param \stdClass $etudiant
     * @param \stdClass $session
     * @param \stdClass[] $epreuves épreuves de l'étudiant(e) dans la session
     */
    public function convocation(\stdClass $etudiant, \stdClass $session, array $epreuves, string $filename): void {
        $this->init('Convocation - ' . fullname($etudiant));
        $annee = releve::maquettes()['annee'] ?? '';
        $this->entete('CONVOCATION AUX EXAMENS', [self::txt($session->nom),
            reclamation::libelle_texte((int) $session->categoryid) . ($annee ? ' · Année académique ' . $annee : '')]);
        $pdf = $this->pdf;
        $this->kv('Nom : ', \core_text::strtoupper($etudiant->lastname));
        $this->kv('Prénom(s) : ', $etudiant->firstname);
        $this->kv('N° d’identification : ', $etudiant->idnumber !== '' ? $etudiant->idnumber : '–');
        $pdf->Ln(2);
        $pdf->SetFont('freesans', '', 9.5);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->MultiCell(0, 5, 'Vous êtes convoqué(e) aux épreuves ci-dessous. Présentez-vous 15 minutes avant le début de '
            . 'chaque épreuve, muni(e) de cette convocation et d’une pièce d’identité.', 0, 'L');
        $pdf->Ln(2);
        $rows = [];
        foreach ($epreuves as $e) {
            $rows[] = ['<b>' . s($e->idnumber ?: $e->shortname) . '</b><br/>' . s(self::txt($e->fullname)),
                s(self::quand((int) $e->timestart)), examen::duree((int) $e->duree), s($e->salle ?: '–'),
                '<b>' . s(($e->place ?? '') !== '' ? $e->place : '–') . '</b>',
                $e->consignes ? nl2br(s($e->consignes)) : ''];
        }
        $this->tableau([['Épreuve', 28, 'left'], ['Date et heure', 22, 'left'], ['Durée', 8, 'center'], ['Salle', 11, 'left'],
            ['Place', 8, 'center'], ['Consignes', 23, 'left']], $rows);
        $pdf->Ln(4);
        $pdf->SetFont('freesans', 'I', 8);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->MultiCell(0, 4, 'Tout retard de plus de 30 minutes peut entraîner le refus d’accès à la salle. Téléphones et '
            . 'documents non autorisés doivent être rangés. Toute fraude ou tentative de fraude est sanctionnée.', 0, 'L');
        $pdf->Ln(4);
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(0, 5, 'Fait à Dakar, le ' . userdate(time(), '%d/%m/%Y'), 0, 1, 'R');
        $pdf->SetFont('freesans', 'B', 9);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(0, 5, 'Le service de la scolarité et des examens', 0, 1, 'R');
        $this->pieds();
        $pdf->Output($filename, 'D');
    }

    // -----------------------------------------------------------------
    // Liste d'émargement
    // -----------------------------------------------------------------

    /**
     * Liste d'émargement d'une épreuve.
     *
     * @param \stdClass $session
     * @param \stdClass $epreuve épreuve avec le cours (fullname, shortname, idnumber)
     * @param \stdClass[] $etudiants
     */
    public function emargement(\stdClass $session, \stdClass $epreuve, array $etudiants, string $filename): void {
        $this->init('Liste d’émargement - ' . self::txt($epreuve->fullname));
        $this->entete('LISTE D’ÉMARGEMENT', [($epreuve->idnumber ? $epreuve->idnumber . ' · ' : '') . self::txt($epreuve->fullname),
            self::txt($session->nom) . ' · ' . reclamation::libelle_texte((int) $session->categoryid)]);
        $pdf = $this->pdf;
        $this->kv('Date : ', self::quand((int) $epreuve->timestart) . ' · durée ' . examen::duree((int) $epreuve->duree));
        $this->kv('Salle : ', $epreuve->salle ?: '–');
        $this->kv('Surveillant(e)s : ', $epreuve->surveillants ?: '……………………………………………');
        $this->kv('Convoqué(e)s : ', (string) count($etudiants));
        $pdf->Ln(2);
        $rows = [];
        $i = 0;
        foreach ($etudiants as $u) {
            $rows[] = ['<b>' . s(($u->place ?? '') !== '' ? $u->place : (string) ($i + 1)) . '</b>', s($u->idnumber ?: '–'),
                '<b>' . s(\core_text::strtoupper($u->lastname)) . '</b>', s($u->firstname), '', '', ''];
            $i++;
        }
        $this->tableau([['Place', 7, 'center'], ['Matricule', 14, 'left'], ['Nom', 20, 'left'], ['Prénom(s)', 19, 'left'],
            ['Entrée', 13, 'center'], ['Sortie', 13, 'center'], ['N° copie', 14, 'center']], $rows, 9, 5);
        $pdf->Ln(4);
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(90, 5, 'Présent(e)s : ……………      Absent(e)s : ……………', 0, 0, 'L');
        $pdf->Cell(0, 5, 'Copies remises : ……………', 0, 1, 'R');
        $pdf->Ln(6);
        $pdf->SetFont('freesans', 'B', 9);
        $pdf->SetTextColor(...self::NAVY);
        $pdf->Cell(90, 5, 'Signature des surveillant(e)s', 0, 0, 'L');
        $pdf->Cell(0, 5, 'Incidents éventuels', 0, 1, 'R');
        $this->pieds();
        $pdf->Output($filename, 'D');
    }

    // -----------------------------------------------------------------
    // Procès-verbal de délibération
    // -----------------------------------------------------------------

    /**
     * Procès-verbal d'un jury.
     *
     * @param \stdClass $jury
     * @param \stdClass[] $decisions jury::decisions()
     * @param \stdClass $stats jury::stats()
     */
    public function pv(\stdClass $jury, array $decisions, \stdClass $stats, string $filename): void {
        $this->init('Procès-verbal de délibération', 'L');
        $annee = releve::maquettes()['annee'] ?? '';
        $this->entete('PROCÈS-VERBAL DE DÉLIBÉRATION', [reclamation::libelle_texte((int) $jury->categoryid),
            'Session ' . ($jury->session === 'rattrapage' ? 'de rattrapage' : 'normale') . ($annee ? ' · Année académique ' . $annee : '')
            . ' · Jury du ' . userdate((int) $jury->timejury, '%d/%m/%Y')]);
        $pdf = $this->pdf;
        $this->kv('Président(e) du jury : ', $jury->president ?: '–');
        $this->kv('Membres : ', $jury->membres ? preg_replace('/\s*\R\s*/', ', ', trim($jury->membres)) : '–');
        $fmt = fn($n) => $n === null ? '–' : number_format((float) $n, 2, ',', ' ');
        $num = fn($n) => rtrim(rtrim(number_format((float) $n, 1, ',', ''), '0'), ',');
        $pdf->Ln(1);
        $rows = [];
        foreach ($decisions as $d) {
            $col = in_array($d->decision, jury::VALIDANTES, true) ? '#06843c' : ($d->decision === 'rattrapage' ? '#b45309' : '#c81e1e');
            $acquis = in_array($d->decision, jury::VALIDANTES, true) ? $d->credits : $d->acquis;
            $rows[] = [$d->rang ?? '–', s($d->idnumber ?: '–'), '<b>' . s(\core_text::strtoupper($d->lastname)) . '</b> ' . s($d->firstname),
                $fmt($d->moyenne), (float) $d->points > 0 ? '+' . $fmt($d->points) : '', '<b>' . $fmt($d->finale) . '</b>',
                $num($acquis) . ' / ' . $num($d->credits), (int) $d->uesko,
                '<b style="color:' . $col . ';">' . get_string('jury_dec_' . $d->decision, 'theme_urdfs') . '</b>',
                $d->mention ? get_string('jury_mention_' . $d->mention, 'theme_urdfs') : '', s((string) $d->observation)];
        }
        $this->tableau([['Rang', 5, 'center'], ['Matricule', 9, 'left'], ['Nom et prénom(s)', 19, 'left'], ['Moy.', 6, 'center'],
            ['Pts jury', 6, 'center'], ['Moy. finale', 7, 'center'], ['ECTS acquis', 8, 'center'], ['UE non val.', 6, 'center'],
            ['Décision', 15, 'left'], ['Mention', 8, 'left'], ['Observation', 11, 'left']], $rows, 8);
        $pdf->Ln(2);
        $parts = [];
        foreach ($stats->par as $k => $n) {
            if ($n) {
                $parts[] = get_string('jury_dec_' . $k, 'theme_urdfs') . ' : ' . $n;
            }
        }
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->MultiCell(0, 5, 'Effectif : ' . $stats->n . ' · ' . implode(' · ', $parts) . ' · Taux de réussite : ' . $stats->reussite
            . ' % · Moyenne de la promotion : ' . $fmt($stats->moyenne) . ' (max. ' . $fmt($stats->max) . ', min. ' . $fmt($stats->min)
            . ')', 0, 'L');
        if ($jury->observations) {
            $pdf->Ln(1);
            $this->kv('Observations du jury : ', preg_replace('/\s*\R\s*/', ' ', trim($jury->observations)));
        }
        if ($pdf->GetY() > $pdf->getPageHeight() - 60) {
            $pdf->AddPage();
        }
        $pdf->Ln(4);
        $pdf->SetFont('freesans', '', 9);
        $pdf->Cell(0, 5, 'Fait à Dakar, le ' . userdate((int) $jury->timejury, '%d/%m/%Y'), 0, 1, 'R');
        $pdf->Ln(2);
        $pdf->SetFont('freesans', 'B', 9);
        $pdf->SetTextColor(...self::NAVY);
        $w = $this->largeur() / 2;
        $pdf->Cell($w, 5, 'Le/La Président(e) du jury', 0, 0, 'L');
        $pdf->Cell($w, 5, 'Les membres du jury', 0, 1, 'R');
        $this->pieds();
        $pdf->Output($filename, 'D');
    }
}

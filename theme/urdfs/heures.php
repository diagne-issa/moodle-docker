<?php
/**
 * URDFS - FICHE DE SUIVI DES VACATIONS (fiche d'heures d'un intervenant).
 *
 * Reprend la fiche papier de la Direction de l'ingénierie pédagogique et de la
 * certification : en-tête (direction, formation, niveau, année universitaire),
 * intervenant, puis une ligne par séance (date, heure de début et de fin,
 * nombre d'heures, UE/EC, émargement) et la validation du coordonnateur de
 * programme.
 *
 * Les séances viennent des cahiers de texte (activités Base de données créées
 * depuis le modèle « Cahier de texte URDFS », voir cli/setup_cahier_de_texte.php) :
 * chaque fiche est une séance, son auteur est l'intervenant. La formation et
 * le niveau se lisent dans l'arborescence des catégories du cours (espace ->
 * domaine -> programme -> niveau -> semestre -> UE).
 *
 * Un enseignant voit sa propre fiche et ajoute une séance dans un de ses
 * cahiers de texte (« Ajouter une séance »). L'administration (capacité
 * moodle/site:viewreports) choisit l'intervenant ; le responsable pédagogique
 * aussi, limité aux séances des cours de ses formations. « Télécharger en
 * PDF » : document A4 aux couleurs et au logo de l'URDFS.
 *
 *   /theme/urdfs/heures.php?userid=<id>&from=2026-10-01&to=2026-10-31
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');

require_login();
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

/** Direction émettrice, en tête de la fiche. */
const URDFS_HEURES_DIRECTION = 'Direction de l\'Ingénierie pédagogique et de la certification (DIC)';

$systemcontext = context_system::instance();
$canviewall = has_capability('moodle/site:viewreports', $systemcontext);
// Périmètre de catégories : null = tout le site ; sinon les formations du
// responsable pédagogique (et leurs sous-catégories).
$scope = null;
if (!$canviewall && theme_urdfs_is_responsable()) {
    $scope = theme_urdfs_get_responsable_category_ids();
    $canviewall = true;
}

// Enseignant(e) et tuteur(rice) : leur propre fiche, qu'ils remplissent par le
// cahier de texte. Administration, technopédagogue et responsable : consultation
// de la fiche de chaque intervenant(e). Les étudiants n'y ont pas accès (ils
// consultent seulement le cahier de texte).
$isteacher = (bool) theme_urdfs_get_teacher_courses();
if (!$canviewall && !$isteacher) {
    throw new required_capability_exception($systemcontext, 'moodle/site:viewreports', 'nopermissions', '');
}

// Filtres Formation et Niveau (consultation) : ils limitent les séances et la
// liste des intervenant(e)s.
$formationid = $canviewall ? optional_param('formation', 0, PARAM_INT) : 0;
$niveauid = $canviewall ? optional_param('niveau', 0, PARAM_INT) : 0;
$formationopts = $canviewall ? theme_urdfs_heures_categories(3, 0, $scope) : [];
if (!isset($formationopts[$formationid])) {
    $formationid = 0;
}
$niveauopts = $formationid ? theme_urdfs_heures_categories(4, $formationid, $scope) : [];
if (!isset($niveauopts[$niveauid])) {
    $niveauid = 0;
}
$filtercat = $niveauid ?: $formationid;
$catfilter = $filtercat ? theme_urdfs_heures_subtree($filtercat) : $scope;
if ($filtercat && $scope !== null) {
    $catfilter = array_values(array_intersect($catfilter, $scope));
}

// Intervenant(e)s proposé(e)s : enseignants et tuteurs des cours du filtre, et
// toute personne qui y a saisi des séances. Par défaut, le ou la premier(ère).
$intervenants = $canviewall ? theme_urdfs_heures_intervenants($catfilter) : [];
$userid = optional_param('userid', 0, PARAM_INT);
if (!$canviewall) {
    $userid = $USER->id;
} else if (!isset($intervenants[$userid]) && !($userid == $USER->id && $isteacher)) {
    $userid = $intervenants ? array_key_first($intervenants) : $USER->id;
}
$from = optional_param('from', date('Y-m-01'), PARAM_RAW);
$to = optional_param('to', date('Y-m-d'), PARAM_RAW);
$format = optional_param('format', '', PARAM_ALPHA);

// Dates du formulaire (AAAA-MM-JJ) ; une valeur invalide reprend le défaut.
$fromts = strtotime($from) ?: strtotime(date('Y-m-01'));
$tots = strtotime($to) ?: time();
$from = date('Y-m-d', $fromts);
$to = date('Y-m-d', $tots);
$totsend = $tots + DAYSECS - 1;

$teacher = core_user::get_user($userid, '*', MUST_EXIST);

/**
 * Catégories d'une profondeur donnée (3 = formation, 4 = niveau), sous un
 * parent éventuel, limitées au périmètre.
 *
 * @return array id => nom
 */
function theme_urdfs_heures_categories(int $depth, int $parent, ?array $scope): array {
    global $DB;
    $where = 'depth = :depth';
    $params = ['depth' => $depth];
    if ($parent) {
        $where .= ' AND parent = :parent';
        $params['parent'] = $parent;
    }
    $out = [];
    foreach ($DB->get_records_select_menu('course_categories', $where, $params, 'sortorder', 'id, name') as $id => $name) {
        if ($scope === null || in_array((int) $id, $scope)) {
            $out[(int) $id] = format_string($name);
        }
    }
    return $out;
}

/** Une catégorie et toutes ses sous-catégories. */
function theme_urdfs_heures_subtree(int $catid): array {
    global $DB;
    $ids = $DB->get_fieldset_select('course_categories', 'id', $DB->sql_like('path', ':p'), ['p' => '%/' . $catid . '/%']);
    return array_values(array_unique(array_map('intval', array_merge([$catid], $ids))));
}

/**
 * Intervenant(e)s des cours de ces catégories (null = toute la plateforme) :
 * enseignant(e)s et tuteur(rice)s, plus les auteurs de séances.
 *
 * @return array id => nom complet, triés par nom
 */
function theme_urdfs_heures_intervenants(?array $catids): array {
    global $DB;
    $catwhere = '';
    $params = ['level' => CONTEXT_COURSE];
    if ($catids !== null) {
        [$csql, $cparams] = $DB->get_in_or_equal($catids ?: [0], SQL_PARAMS_NAMED, 'k');
        $catwhere = "AND c.category $csql";
        $params += $cparams;
    }
    $roleids = $DB->get_fieldset_select('role', 'id', "shortname IN ('editingteacher', 'teacher', 'tuteur')");
    [$rsql, $rparams] = $DB->get_in_or_equal($roleids ?: [0], SQL_PARAMS_NAMED, 'r');
    $ids = $DB->get_fieldset_sql("SELECT DISTINCT ra.userid
                                    FROM {role_assignments} ra
                                    JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                                    JOIN {course} c ON c.id = ctx.instanceid
                                   WHERE ra.roleid $rsql $catwhere", $params + $rparams);
    $ids = array_merge($ids, $DB->get_fieldset_sql("SELECT DISTINCT r.userid
                                    FROM {data_records} r
                                    JOIN {data_fields} f ON f.dataid = r.dataid AND f.name = 'Seance'
                                    JOIN {data} d ON d.id = r.dataid
                                    JOIN {course} c ON c.id = d.course
                                   WHERE NOT EXISTS (SELECT 1 FROM {role_assignments} ras
                                                       JOIN {role} rs ON rs.id = ras.roleid
                                                      WHERE ras.userid = r.userid
                                                        AND rs.shortname IN ('student', 'responsableclasse'))
                                         $catwhere", $params));
    if (!$ids) {
        return [];
    }
    [$usql, $uparams] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED, 'u');
    $out = [];
    foreach ($DB->get_records_select('user', "id $usql AND deleted = 0", $uparams, 'lastname, firstname') as $u) {
        $out[(int) $u->id] = fullname($u);
    }
    return $out;
}

/**
 * Séances d'un intervenant dans les cahiers de texte, entre deux dates.
 *
 * Un cahier de texte se reconnaît à ses champs Date, Duree et Seance.
 *
 * @return array liste triée par date : course, category, date, debut, duree, type, seance
 */
function theme_urdfs_heures_seances(int $userid, int $fromts, int $tots, ?array $scope = null): array {
    global $DB;

    // Séances de l'intervenant(e) : celles qu'il ou elle a saisies, et celles
    // qu'un responsable de classe (étudiant(e) délégué(e)) a saisies dans un
    // cours où l'intervenant(e) enseigne. L'auteur d'une séance « déléguée » n'a
    // aucun rôle d'enseignement dans le cours ; elle compte pour chaque
    // enseignant(e) (éditeur ou non) du cours.
    [$teachsql, $teachparams] = $DB->get_in_or_equal(
        $DB->get_fieldset_select('role', 'id', "shortname IN ('editingteacher', 'teacher')") ?: [0], SQL_PARAMS_NAMED, 't');
    [$staffsql, $staffparams] = $DB->get_in_or_equal(
        $DB->get_fieldset_select('role', 'id', "shortname IN ('editingteacher', 'teacher', 'tuteur')") ?: [0],
        SQL_PARAMS_NAMED, 's');
    $sql = "SELECT ct.id, r.id AS recordid, r.userid AS author, c.id AS courseid, c.fullname AS course, c.category,
                   f.name AS field, ct.content
              FROM {data_records} r
              JOIN {data} d ON d.id = r.dataid
              JOIN {course} c ON c.id = d.course
              JOIN {data_fields} f ON f.dataid = d.id
              JOIN {data_content} ct ON ct.recordid = r.id AND ct.fieldid = f.id
             WHERE f.name IN ('Date', 'Debut', 'Duree', 'Type', 'Seance')
               AND (r.userid = :userid
                    OR (c.id IN (SELECT ctx.instanceid
                                   FROM {role_assignments} ra
                                   JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                                  WHERE ra.userid = :userid2 AND ra.roleid $teachsql)
                        AND NOT EXISTS (SELECT 1
                                          FROM {role_assignments} ra2
                                          JOIN {context} ctx2 ON ctx2.id = ra2.contextid
                                               AND ctx2.contextlevel = :lvl2 AND ctx2.instanceid = c.id
                                         WHERE ra2.userid = r.userid AND ra2.roleid $staffsql)))";
    $params = ['userid' => $userid, 'userid2' => $userid, 'lvl' => CONTEXT_COURSE, 'lvl2' => CONTEXT_COURSE]
        + $teachparams + $staffparams;
    $records = [];
    foreach ($DB->get_recordset_sql($sql, $params) as $row) {
        $records[$row->recordid] ??= (object) ['courseid' => (int) $row->courseid, 'course' => $row->course,
            'category' => $row->category, 'delegue' => (int) $row->author !== $userid];
        $records[$row->recordid]->{$row->field} = $row->content;
    }

    $seances = [];
    foreach ($records as $record) {
        if (!isset($record->Date, $record->Duree, $record->Seance)) {
            continue;
        }
        $date = (int) $record->Date;
        if ($date < $fromts || $date > $tots) {
            continue;
        }
        if ($scope !== null && !in_array((int) $record->category, $scope)) {
            continue;
        }
        // Séance saisie par le responsable de classe : elle compte pour
        // l'intervenant(e) du créneau correspondant de l'emploi du temps
        // (local_urdfs\emploi). Sans créneau, pour chaque enseignant(e) du cours.
        if ($record->delegue && class_exists('\\local_urdfs\\emploi')
                && ($creneau = \local_urdfs\emploi::creneau_pour($record->courseid, $date, (string) ($record->Debut ?? '')))
                && (int) $creneau->userid !== $userid) {
            continue;
        }
        $seances[] = (object) [
            'course' => $record->course,
            'category' => (int) $record->category,
            'date' => $date,
            'debut' => trim($record->Debut ?? ''),
            'duree' => (float) str_replace(',', '.', $record->Duree),
            'type' => trim($record->Type ?? '') ?: 'Autre',
            'seance' => $record->Seance,
            'delegue' => $record->delegue,
        ];
    }
    usort($seances, fn($a, $b) => [$a->date, $a->debut] <=> [$b->date, $b->debut]);
    return $seances;
}

/**
 * Formation (programme), niveau et UE d'une catégorie de cours, d'après
 * l'arborescence : espace / domaine / programme / niveau / semestre / UE.
 *
 * @return array [programme, niveau, UE] ; une valeur absente vaut ''
 */
function theme_urdfs_heures_parcours(int $categoryid): array {
    static $cache = [];
    if (!isset($cache[$categoryid])) {
        $category = core_course_category::get($categoryid, IGNORE_MISSING, true);
        $ids = $category ? array_values(array_filter(explode('/', $category->path))) : [];
        $name = function(int $depth) use ($ids): string {
            $cat = isset($ids[$depth]) ? core_course_category::get($ids[$depth], IGNORE_MISSING, true) : null;
            return $cat ? format_string($cat->name, true, ['escape' => false]) : '';
        };
        $cache[$categoryid] = [$name(2), $name(3), count($ids) >= 6 ? $name(count($ids) - 1) : ''];
    }
    return $cache[$categoryid];
}

$seances = theme_urdfs_heures_seances($teacher->id, $fromts, $totsend, $canviewall ? $catfilter : null);
$total = array_sum(array_column($seances, 'duree'));
$heures = fn(float $h) => str_replace('.', ',', (string) round($h, 2)) . ' h';
$periode = userdate($fromts, get_string('strftimedate')) . ' au ' . userdate($tots, get_string('strftimedate'));

// Année universitaire de la période : elle commence en septembre.
$year = (int) date('Y', $fromts) - ((int) date('n', $fromts) < 9 ? 1 : 0);
$annee = $year . ' - ' . ($year + 1);

// Formations et niveaux des cours où l'intervenant a fait des séances.
$formations = [];
$niveaux = [];
foreach ($seances as $seance) {
    [$programme, $niveau] = theme_urdfs_heures_parcours($seance->category);
    $formations[$programme] = $programme;
    $niveaux[$niveau] = $niveau;
}
$formation = implode(', ', array_filter($formations)) ?: '-';
$niveau = implode(', ', array_filter($niveaux)) ?: '-';

// Lignes du tableau, communes à la page et au PDF. Heure de fin = début + durée.
$rows = '';
foreach ($seances as $seance) {
    $horaire = $seance->debut;
    if (preg_match('/^(\d{1,2})[:hH](\d{2})?$/', $seance->debut, $m)) {
        $fin = ((int) $m[1] * 60 + (int) ($m[2] ?? 0)) + (int) round($seance->duree * 60);
        $horaire = sprintf('%02d:%02d - %02d:%02d', $m[1], $m[2] ?? 0, intdiv($fin, 60) % 24, $fin % 60);
    }
    [, , $ue] = theme_urdfs_heures_parcours($seance->category);
    // Intitulé du cours sans le niveau et l'année qui le suivent (« - L1 Data & IA - 2026 »).
    $ec = trim(preg_split('/ [-–-] /u', $seance->course)[0]);
    $rows .= '<tr>'
        . '<td>' . userdate($seance->date, '%d/%m/%Y', 99, false) . '</td>'
        . '<td>' . s($horaire) . '</td>'
        . '<td style="text-align:center">' . $heures($seance->duree) . '</td>'
        . '<td>' . ($ue ? s($ue) . ' / ' : '') . s($ec) . ' (' . s($seance->type) . ')'
        . ($seance->delegue ? '<br><small>' . s(theme_urdfs_str('hours_bydelegate')) . '</small>' : '') . '</td>'
        . '<td>%SIG%</td>'
        . '</tr>';
}

// PDF de la fiche. Avec une signature (PNG), elle figure dans chaque émargement
// et sous « L'intervenant.e » : c'est la fiche vérifiée et signée.
$makepdf = function (string $signature = '', int $signedat = 0) use ($CFG, $teacher, $periode, $formation, $niveau, $annee,
        $rows, $seances, $heures, $total): pdf {
    $sigcell = $signature !== '' ? '<img src="@' . base64_encode($signature) . '" height="18">' : '';
    require_once($CFG->libdir . '/pdflib.php');

    $pdf = new pdf('P', 'mm', 'A4', true, 'UTF-8');
    $pdf->SetTitle('Fiche de suivi des vacations - ' . fullname($teacher));
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->AddPage();

    // Bandeau : logo à gauche, titre à droite, filet vert.
    $pdf->Image($CFG->dirroot . '/theme/urdfs/pix/logo.png', 15, 14, 60);
    $pdf->SetFont('freesans', 'B', 16);
    $pdf->SetTextColor(20, 56, 118);
    $pdf->SetXY(85, 16);
    $pdf->Cell(110, 8, 'FICHE DE SUIVI DES VACATIONS', 0, 2, 'R');
    $pdf->SetFont('freesans', '', 10);
    $pdf->SetTextColor(91, 103, 121);
    $pdf->Cell(110, 6, 'Période du ' . $periode, 0, 2, 'R');
    $pdf->SetDrawColor(6, 132, 60);
    $pdf->SetLineWidth(0.8);
    $pdf->Line(15, 34, 195, 34);
    $pdf->SetY(39);

    $style = 'font-family:freesans;font-size:9pt;color:#172033';
    $label = 'color:#143876;font-weight:bold';
    $th = 'background-color:#143876;color:#ffffff;font-weight:bold';
    $html = '<table cellpadding="2" style="font-family:freesans;font-size:10pt;color:#172033">'
        . '<tr><td width="30%" style="' . $label . '">Nom de la direction :</td><td width="70%">'
        . s(URDFS_HEURES_DIRECTION) . '</td></tr>'
        . '<tr><td style="' . $label . '">Intitulé de la formation :</td><td>' . s($formation) . '</td></tr>'
        . '<tr><td style="' . $label . '">Niveau :</td><td>' . s($niveau) . '</td></tr>'
        . '<tr><td style="' . $label . '">Année universitaire :</td><td>' . s($annee) . '</td></tr>'
        . '<tr><td style="' . $label . '">Intervenant.e :</td><td><b>' . s(fullname($teacher)) . '</b></td></tr>'
        . '</table><br><br>'
        . '<table cellpadding="5" border="0.3" style="' . $style . '">'
        . '<tr style="' . $th . '"><td width="14%">Date</td><td width="18%">Heure de début / heure de fin</td>'
        . '<td width="12%" style="text-align:center">Nombre total d\'heures</td>'
        . '<td width="36%">Intitulé de l\'UE/EC</td><td width="20%">Émargements</td></tr>'
        . (str_replace('%SIG%', $sigcell, $rows) ?: '<tr><td colspan="5">Aucune séance sur la période.</td></tr>')
        . '<tr style="background-color:#eaf7ef;font-weight:bold"><td colspan="2">Total</td>'
        . '<td style="text-align:center">' . $heures($total) . '</td><td colspan="2">'
        . count($seances) . ' séance(s)</td></tr>'
        . '</table><br><br><br>'
        . '<table cellpadding="6" style="' . $style . '"><tr><td width="50%" style="text-align:center">'
        . ($signature !== '' ? '<b><u>L\'intervenant.e</u></b><br>Vérifié et signé le ' . userdate($signedat, '%d/%m/%Y à %H:%M')
            . '<br><img src="@' . base64_encode($signature) . '" width="150"><br>' . s(fullname($teacher)) : '') . '</td>'
        . '<td width="50%" style="text-align:center"><b><u>Validation du coordonnateur de programme</u></b>'
        . '<br>Date, signature et cachet<br><br><br><br></td></tr></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    // Pied de page sur la dernière page, sans déclencher de saut de page.
    $pdf->SetAutoPageBreak(false);
    $pdf->SetY(-14);
    $pdf->SetFont('freesans', '', 8);
    $pdf->SetTextColor(91, 103, 121);
    $pdf->Cell(0, 5, 'Université Rose Dieng France-Sénégal · Fiche générée le '
        . userdate(time(), get_string('strftimedatetime')) . ' depuis les cahiers de texte Moodle'
        . ($signature !== '' ? ' · signée électroniquement' : ''), 0, 0, 'C');
    return $pdf;

};
$pdfname = clean_filename('fiche-vacations-' . $teacher->lastname . '-' . $from . '-' . $to . '.pdf');

if ($format === 'pdf') {
    $makepdf()->Output($pdfname, 'D');
    exit;
}

// Vérifier et signer : l'intervenant(e) signe sa propre fiche ; elle est
// enregistrée en PDF signé et rejoint la liste des fiches signées.
$ownsheet = (int) $teacher->id === (int) $USER->id && $isteacher;
if ($ownsheet && optional_param('action', '', PARAM_ALPHA) === 'signer' && confirm_sesskey()) {
    $back = new moodle_url('/theme/urdfs/heures.php', ['from' => $from, 'to' => $to]);
    $png = \local_urdfs\fiche::signature(optional_param('signature', '', PARAM_RAW));
    if (!$seances) {
        redirect($back, theme_urdfs_str('hours_signempty'), null, \core\output\notification::NOTIFY_ERROR);
    }
    if (!$png || !optional_param('atteste', 0, PARAM_BOOL)) {
        redirect($back, theme_urdfs_str('hours_signerr'), null, \core\output\notification::NOTIFY_ERROR);
    }
    $now = time();
    \local_urdfs\fiche::enregistrer((int) $teacher->id, $fromts, $tots, (float) $total, count($seances), $formation,
        $makepdf($png, $now)->Output('', 'S'), str_replace('.pdf', '-signee.pdf', $pdfname),
        array_map(fn($x) => (int) $x->category, $seances));
    redirect($back, theme_urdfs_str('hours_signed'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Circuit des fiches signées : valider ou demander une correction (responsable
// de la formation, administration), puis mettre en paiement (administration).
$statutvue = optional_param('statut', '', PARAM_ALPHA);
$ficheaction = optional_param('ficheaction', '', PARAM_ALPHA);
if ($ficheaction !== '' && confirm_sesskey()) {
    $f = $DB->get_record('local_urdfs_fiche', ['id' => required_param('fid', PARAM_INT)], '*', MUST_EXIST);
    $err = \local_urdfs\fiche::decider($f, $ficheaction, optional_param('texte', '', PARAM_TEXT));
    $back = new moodle_url('/theme/urdfs/heures.php', array_filter(['statut' => $statutvue, 'userid' => $userid ?: null,
        'from' => $from, 'to' => $to]));
    $back->set_anchor('fiches');
    redirect($back, theme_urdfs_str($err ?? 'fiche_ok_' . $ficheaction), null,
        $err ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS);
}

$filterparams = array_filter(['formation' => $formationid, 'niveau' => $niveauid]);
$PAGE->set_url(new moodle_url('/theme/urdfs/heures.php', ['userid' => $teacher->id, 'from' => $from, 'to' => $to]
    + $filterparams));
$PAGE->set_context($systemcontext);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(theme_urdfs_str('hours_title') . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading(theme_urdfs_str('hours_title'));

echo $OUTPUT->header();

// Filtres (consultation seulement) : formation, niveau, intervenant(e) ; puis période.
// Changer de formation ou de niveau recharge la liste des intervenant(e)s.
$form = html_writer::start_tag('form', ['method' => 'get', 'class' => 'urdfs-vac-filters']);
if ($canviewall) {
    $submit = ['class' => 'form-select', 'onchange' => 'this.form.submit()'];
    $form .= html_writer::div(html_writer::label(theme_urdfs_str('hours_programme'), 'urdfs-formation')
        . html_writer::select($formationopts, 'formation', $formationid, [0 => theme_urdfs_str('hours_allprogrammes')],
            ['id' => 'urdfs-formation'] + $submit),
        'urdfs-vac-field urdfs-vac-field--wide');
    if ($niveauopts) {
        $form .= html_writer::div(html_writer::label(theme_urdfs_str('level_niveau'), 'urdfs-niveau')
            . html_writer::select($niveauopts, 'niveau', $niveauid, [0 => theme_urdfs_str('hours_alllevels')],
                ['id' => 'urdfs-niveau'] + $submit),
            'urdfs-vac-field');
    }
    $choices = $intervenants ?: [$USER->id => fullname($USER)];
    $form .= html_writer::div(html_writer::label(theme_urdfs_str('hours_teacher'), 'urdfs-teacher')
        . html_writer::select($choices, 'userid', $teacher->id, false, ['id' => 'urdfs-teacher'] + $submit),
        'urdfs-vac-field urdfs-vac-field--wide');
}
$form .= html_writer::div(html_writer::label(theme_urdfs_str('hours_from'), 'urdfs-from')
    . html_writer::empty_tag('input', ['type' => 'date', 'name' => 'from', 'id' => 'urdfs-from', 'value' => $from,
        'class' => 'form-control']), 'urdfs-vac-field');
$form .= html_writer::div(html_writer::label(theme_urdfs_str('hours_to'), 'urdfs-to')
    . html_writer::empty_tag('input', ['type' => 'date', 'name' => 'to', 'id' => 'urdfs-to', 'value' => $to,
        'class' => 'form-control']), 'urdfs-vac-field');
$form .= html_writer::div(
    html_writer::tag('button', '<i class="fa-solid fa-magnifying-glass me-2" aria-hidden="true"></i>' . theme_urdfs_str('hours_show'),
        ['type' => 'submit', 'class' => 'btn btn-primary'])
    . html_writer::link(
        new moodle_url('/theme/urdfs/heures.php', ['userid' => $teacher->id, 'from' => $from, 'to' => $to, 'format' => 'pdf']
            + $filterparams),
        '<i class="fa-solid fa-file-pdf me-2" aria-hidden="true"></i>' . theme_urdfs_str('hours_pdf'), ['class' => 'btn btn-outline-primary']),
    'urdfs-vac-actions');
$form .= html_writer::end_tag('form');
echo $form;

// En-tête de la fiche : les informations du document papier.
$info = [
    theme_urdfs_str('hours_direction') => URDFS_HEURES_DIRECTION,
    theme_urdfs_str('hours_teacher') => fullname($teacher),
    theme_urdfs_str('hours_programme') => $formation,
    theme_urdfs_str('level_niveau') => $niveau,
    theme_urdfs_str('hours_year') => $annee,
    theme_urdfs_str('hours_period') => theme_urdfs_str('hours_range', (object) ['from' => userdate($fromts, get_string('strftimedate')), 'to' => userdate($tots, get_string('strftimedate'))]),
];
$items = '';
foreach ($info as $label => $value) {
    $items .= html_writer::div(html_writer::div(s($label), 'urdfs-vac-label') . html_writer::div(s($value), 'urdfs-vac-value'),
        'urdfs-vac-info');
}
echo html_writer::div($items, 'urdfs-vac-sheet');

// Chiffres clés : total d'heures, nombre de séances, répartition par type.
$partype = [];
foreach ($seances as $seance) {
    $partype[$seance->type] = ($partype[$seance->type] ?? 0) + $seance->duree;
}
$chips = '';
foreach ($partype as $type => $h) {
    $chips .= html_writer::span(s($type) . ' · ' . $heures($h), 'urdfs-vac-chip');
}
$attribuees = class_exists('\\local_urdfs\\emploi')
    ? \local_urdfs\emploi::heures_attribuees((int) $teacher->id, $canviewall ? $catfilter : null) : 0;
echo html_writer::div(
    html_writer::div(html_writer::div($heures($total), 'urdfs-vac-number') . html_writer::div(theme_urdfs_str('hours_total'), 'urdfs-vac-label'),
        'urdfs-vac-stat urdfs-vac-stat--main')
    . html_writer::div(html_writer::div((string) count($seances), 'urdfs-vac-number') . html_writer::div(theme_urdfs_str('hours_sessions'), 'urdfs-vac-label'),
        'urdfs-vac-stat')
    // Heures attribuées par l'emploi du temps (affectations) et reste à faire.
    . ($attribuees > 0 ? html_writer::div(html_writer::div($heures($attribuees), 'urdfs-vac-number')
        . html_writer::div(theme_urdfs_str('hours_attribuees'), 'urdfs-vac-label'), 'urdfs-vac-stat')
        . html_writer::div(html_writer::div($heures(max(0, $attribuees - $total)), 'urdfs-vac-number')
        . html_writer::div(theme_urdfs_str('hours_reste'), 'urdfs-vac-label'), 'urdfs-vac-stat') : '')
    . html_writer::div(html_writer::div($chips ?: html_writer::span(theme_urdfs_str('hours_none'), 'urdfs-vac-muted'), 'urdfs-vac-chips')
        . html_writer::div(theme_urdfs_str('hours_bytype'), 'urdfs-vac-label'), 'urdfs-vac-stat'),
    'urdfs-vac-stats');

// « Ajouter une séance » : vers le formulaire d'un cahier de texte où
// l'utilisateur peut saisir (un bouton par cours s'il en a plusieurs).
$ajouts = [];
foreach (theme_urdfs_cahiers_de_texte(array_values(enrol_get_users_courses($USER->id, true,
        'id, fullname, shortname'))) as $cahier) {
    $dataid = (int) substr($cahier['url'], strrpos($cahier['url'], '=') + 1);
    $cm = get_coursemodule_from_instance('data', $dataid, 0, false, IGNORE_MISSING);
    // Seuls l'enseignant et le tuteur du cours saisissent : l'administration et
    // le responsable pédagogique consultent la fiche sans pouvoir ajouter.
    if ($cm && theme_urdfs_can_fill_cahier((int) $cm->course)
            && has_capability('mod/data:writeentry', context_module::instance($cm->id))) {
        $ajouts[] = html_writer::link(new moodle_url('/mod/data/edit.php', ['d' => $dataid]),
            '<i class="fa-solid fa-plus" aria-hidden="true"></i>' . $cahier['label'],
            ['class' => 'btn btn-outline-primary']);
    }
}
if ($ajouts) {
    // Les séances de l'emploi du temps arrivent seules ; ce bouton sert aux séances
    // faites hors emploi du temps (rattrapage, séance déplacée).
    echo html_writer::div(html_writer::span(theme_urdfs_str('hours_add_help'), 'urdfs-vac-addhelp')
        . html_writer::span(implode('', $ajouts), 'urdfs-vac-addbtns'), 'urdfs-vac-add');
}

// Tableau des séances, ou un état vide qui explique d'où viennent les séances.
if ($rows) {
    echo html_writer::div('<table class="urdfs-vac-table"><thead><tr><th>' . theme_urdfs_str('hours_date') . '</th>'
        . '<th>' . theme_urdfs_str('hours_time') . '</th><th class="text-center">'
        . theme_urdfs_str('hours_count') . '</th>'
        . '<th>' . theme_urdfs_str('hours_ue') . '</th><th>'
        . theme_urdfs_str('hours_sign') . '</th></tr></thead><tbody>' . str_replace('%SIG%', '', $rows)
        . '<tr class="urdfs-vac-total"><td colspan="2">' . theme_urdfs_str('hours_totalrow') . '</td><td class="text-center">' . $heures($total) . '</td>'
        . '<td colspan="2">' . theme_urdfs_str('hours_nsessions', count($seances)) . '</td></tr></tbody></table>', 'urdfs-vac-tablewrap');
} else {
    echo html_writer::div(
        html_writer::div('<i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i>', 'urdfs-vac-empty-icon')
        . html_writer::div(theme_urdfs_str('hours_empty_title'), 'urdfs-vac-empty-title')
        . html_writer::div(theme_urdfs_str('hours_empty_text'), 'urdfs-vac-muted'),
        'urdfs-vac-empty');
}

// Vérifier et signer (sa propre fiche, s'il y a des séances).
if ($ownsheet && $seances) {
    echo '<form method="post" class="urdfs-sign card" id="signer" data-urdfs-sign>'
        . '<input type="hidden" name="sesskey" value="' . sesskey() . '">'
        . '<input type="hidden" name="action" value="signer"><input type="hidden" name="from" value="' . s($from) . '">'
        . '<input type="hidden" name="to" value="' . s($to) . '"><input type="hidden" name="signature" value="">'
        . '<h3>' . theme_urdfs_str('hours_signtitle') . '</h3>'
        . '<p class="urdfs-vac-muted">' . theme_urdfs_str('hours_signhelp', (object) ['n' => count($seances), 'h' => $heures($total)]) . '</p>'
        . '<div class="urdfs-sign-pad"><canvas width="600" height="180" aria-label="' . s(theme_urdfs_str('hours_signpad')) . '"></canvas>'
        . '<span class="urdfs-sign-hint">' . theme_urdfs_str('hours_signpad') . '</span>'
        . '<button type="button" class="btn btn-link btn-sm" data-urdfs-clear>' . theme_urdfs_str('hours_signclear') . '</button></div>'
        . '<label class="urdfs-sign-attest"><input type="checkbox" name="atteste" value="1"> ' . theme_urdfs_str('hours_signattest') . '</label>'
        . '<div><button type="submit" class="btn btn-primary" disabled>' . theme_urdfs_str('hours_signsubmit') . '</button></div>'
        . '</form>';
    echo '<script>(function(){var f=document.querySelector("[data-urdfs-sign]");if(!f)return;'
        . 'var c=f.querySelector("canvas"),x=c.getContext("2d"),b=f.querySelector("[type=submit]"),a=f.querySelector("[name=atteste]"),'
        . 'h=f.querySelector(".urdfs-sign-hint"),drawn=false,down=false;'
        . 'function reset(){x.fillStyle="#fff";x.fillRect(0,0,c.width,c.height);x.lineWidth=2.4;x.lineCap="round";x.lineJoin="round";'
        . 'x.strokeStyle="#0f2b5c";drawn=false;h.hidden=false;upd();}'
        . 'function upd(){b.disabled=!(drawn&&a.checked);}'
        . 'function pt(e){var r=c.getBoundingClientRect();return[(e.clientX-r.left)*c.width/r.width,(e.clientY-r.top)*c.height/r.height];}'
        . 'c.addEventListener("pointerdown",function(e){down=true;c.setPointerCapture(e.pointerId);var p=pt(e);x.beginPath();x.moveTo(p[0],p[1]);});'
        . 'c.addEventListener("pointermove",function(e){if(!down)return;var p=pt(e);x.lineTo(p[0],p[1]);x.stroke();drawn=true;h.hidden=true;upd();});'
        . 'c.addEventListener("pointerup",function(){down=false;});c.addEventListener("pointercancel",function(){down=false;});'
        . 'f.querySelector("[data-urdfs-clear]").addEventListener("click",reset);a.addEventListener("change",upd);'
        . 'f.addEventListener("submit",function(e){if(!drawn||!a.checked){e.preventDefault();return;}'
        . 'f.querySelector("[name=signature]").value=c.toDataURL("image/png");});reset();})();</script>';
}

// Fiches signées : les siennes, ou celles qu'on peut voir pour ceux qui
// consultent, avec leur statut dans le circuit et les actions possibles.
$consult = $canviewall;
if ($consult && $statutvue === '') {
    $statutvue = 'signee';
}
$statutvue = in_array($statutvue, \local_urdfs\fiche::STATUTS, true) || $statutvue === 'toutes' ? $statutvue : '';
$signees = \local_urdfs\fiche::liste($consult ? null : (int) $teacher->id, 100, $statutvue === 'toutes' ? '' : $statutvue);
$sk = '<input type="hidden" name="sesskey" value="' . sesskey() . '"><input type="hidden" name="statut" value="' . s($statutvue) . '">'
    . ($userid ? '<input type="hidden" name="userid" value="' . (int) $userid . '">' : '')
    . '<input type="hidden" name="from" value="' . s($from) . '"><input type="hidden" name="to" value="' . s($to) . '">';
$acte = fn(stdClass $f, string $action, string $cls, string $champ = '') => '<form method="post" action="'
    . (new moodle_url('/theme/urdfs/heures.php'))->out() . '" class="urdfs-fiche-act">' . $sk
    . '<input type="hidden" name="fid" value="' . (int) $f->id . '"><input type="hidden" name="ficheaction" value="' . $action . '">'
    . $champ . '<button class="btn btn-sm ' . $cls . '">' . theme_urdfs_str('fiche_' . $action) . '</button></form>';
$lignes = '';
foreach ($signees as $f) {
    $statut = $f->statut ?? 'signee';
    $detail = '';
    if ($statut === 'corriger' && $f->motif) {
        $detail = '<small class="urdfs-fiche-motif">' . s($f->motif) . '</small>';
    } else if ($statut === 'validee' && $f->validepar) {
        $detail = '<small>' . theme_urdfs_str('fiche_par', (object) ['qui' => s(fullname(core_user::get_user($f->validepar))),
            'quand' => userdate($f->timevalide, '%d/%m/%Y')]) . '</small>';
    } else if ($statut === 'payee') {
        $detail = '<small>' . userdate($f->timepaye, '%d/%m/%Y') . ($f->refpaiement ? ' · ' . s($f->refpaiement) : '') . '</small>';
    }
    $actions = '';
    if (\local_urdfs\fiche::peut_valider($f)) {
        $actions .= $acte($f, 'valider', 'btn-primary')
            . '<details class="urdfs-fiche-more"><summary class="btn btn-sm btn-outline-secondary">' . theme_urdfs_str('fiche_corriger')
            . '</summary>' . $acte($f, 'corriger', 'btn-outline-danger', '<textarea name="texte" rows="2" class="form-control" required'
                . ' placeholder="' . s(theme_urdfs_str('fiche_motif_ph')) . '"></textarea>') . '</details>';
    }
    if (\local_urdfs\fiche::peut_payer($f)) {
        $actions .= '<details class="urdfs-fiche-more"><summary class="btn btn-sm btn-primary">' . theme_urdfs_str('fiche_payer')
            . '</summary>' . $acte($f, 'payer', 'btn-primary', '<input name="texte" class="form-control" maxlength="100" placeholder="'
                . s(theme_urdfs_str('fiche_ref_ph')) . '">') . '</details>';
    }
    $lignes .= '<tr>' . ($consult ? '<td>' . s($f->nom) . '</td>' : '')
        . '<td>' . userdate($f->datefrom, '%d/%m/%Y') . ' – ' . userdate($f->dateto, '%d/%m/%Y') . '</td>'
        . '<td class="text-center">' . $heures((float) $f->heures) . '</td><td class="text-center">' . (int) $f->seances . '</td>'
        . '<td>' . userdate($f->timecreated, '%d/%m/%Y %H:%M') . '</td>'
        . '<td><span class="urdfs-recl-st is-fiche-' . $statut . '">' . theme_urdfs_str('fiche_st_' . $statut) . '</span>' . $detail . '</td>'
        . '<td class="urdfs-sign-links">'
        . ($f->url ? '<a href="' . $f->url->out() . '" target="_blank" rel="noopener">' . theme_urdfs_str('hours_view') . '</a>'
            . '<a href="' . (new moodle_url($f->url, ['forcedownload' => 1]))->out() . '">' . theme_urdfs_str('hours_download') . '</a>' : '')
        . ($actions ? '<div class="urdfs-fiche-acts">' . $actions . '</div>' : '')
        . '</td></tr>';
}
$tabs = '';
if ($consult) {
    foreach (['signee', 'corriger', 'validee', 'payee', 'toutes'] as $st) {
        $u = new moodle_url('/theme/urdfs/heures.php', array_filter(['statut' => $st, 'userid' => $userid ?: null,
            'from' => $from, 'to' => $to]));
        $u->set_anchor('fiches');
        $tabs .= '<a class="' . ($st === $statutvue ? 'is-on' : '') . '" href="' . $u->out() . '">' . theme_urdfs_str('fiche_tab_' . $st) . '</a>';
    }
    $tabs = '<nav class="urdfs-abs-tabs urdfs-abs-tabs--top">' . $tabs . '</nav>';
}
echo '<section class="urdfs-signed" id="fiches"><h3>' . theme_urdfs_str('hours_signedlist') . '</h3>'
    . ($consult ? '' : '<p class="urdfs-vac-muted">' . theme_urdfs_str('fiche_circuit') . '</p>') . $tabs
    . ($lignes ? '<div class="urdfs-vac-tablewrap"><table class="urdfs-vac-table"><thead><tr>'
        . ($consult ? '<th>' . theme_urdfs_str('hours_teacher') . '</th>' : '')
        . '<th>' . theme_urdfs_str('hours_period') . '</th><th class="text-center">' . theme_urdfs_str('hours_count') . '</th>'
        . '<th class="text-center">' . theme_urdfs_str('hours_sessions') . '</th><th>' . theme_urdfs_str('hours_signedon') . '</th>'
        . '<th>' . theme_urdfs_str('fiche_statut') . '</th><th></th></tr></thead><tbody>' . $lignes . '</tbody></table></div>'
        : '<p class="urdfs-vac-muted">' . theme_urdfs_str($consult ? 'fiche_aucune' : 'hours_signednone') . '</p>')
    . '</section>';

echo $OUTPUT->footer();

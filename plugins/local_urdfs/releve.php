<?php
// This file is part of the URDFS local plugin for Moodle.

/**
 * Relevé de notes par UE et par semestre.
 *
 *   /local/urdfs/releve.php            mon relevé (étudiant)
 *   /local/urdfs/releve.php?userid=N   relevé d'un étudiant (personnel autorisé)
 *
 * Voir le relevé d'un autre : capacité moodle/grade:viewall au niveau de la
 * formation (administration, technopédagogue, responsable pédagogique).
 *
 * @package    local_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('Relevé de notes');
}

$userid = optional_param('userid', $USER->id, PARAM_INT);
$url = new moodle_url('/local/urdfs/releve.php', $userid != $USER->id ? ['userid' => $userid] : []);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Relevé de notes');
$PAGE->set_heading('Relevé de notes');

/**
 * Catégories de formation (depth 3) des cours de la maquette où le lecteur voit toutes les notes.
 *
 * @return int[] identifiants de catégories
 */
function local_urdfs_releve_formations_visibles(): array {
    global $DB;
    $ids = [];
    foreach ($DB->get_records_select('course_categories', 'depth = 3', null, 'sortorder', 'id') as $c) {
        if (has_capability('moodle/grade:viewall', context_coursecat::instance($c->id))) {
            $ids[] = (int) $c->id;
        }
    }
    return $ids;
}

/**
 * Catégorie de formation (depth 3) d'un cours.
 *
 * @param int $courseid
 * @return int
 */
function local_urdfs_releve_formation_du_cours(int $courseid): int {
    global $DB;
    $path = $DB->get_field_sql('SELECT cc.path FROM {course} co JOIN {course_categories} cc ON cc.id = co.category
        WHERE co.id = ?', [$courseid]);
    $parts = array_values(array_filter(explode('/', (string) $path)));
    return isset($parts[2]) ? (int) $parts[2] : 0;
}

$formations = local_urdfs_releve_formations_visibles();
$index = \local_urdfs\releve::index_ec();

// Droit de voir ce relevé : le sien, ou une formation de l'étudiant où l'on voit toutes les notes.
if ($userid != $USER->id) {
    $student = core_user::get_user($userid, '*', MUST_EXIST);
    $allowed = false;
    foreach (enrol_get_users_courses($userid, true, 'id, idnumber') as $c) {
        if (isset($index[$c->idnumber]) && in_array(local_urdfs_releve_formation_du_cours((int) $c->id), $formations, true)) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) {
        throw new required_capability_exception(context_system::instance(), 'moodle/grade:viewall', 'nopermissions', '');
    }
} else {
    $student = $USER;
}

$canseehidden = $userid != $USER->id;
// Relevé officiel (PDF, impression) : réservé au personnel habilité (administration,
// scolarité, responsable pédagogique), c'est-à-dire qui voit toutes les notes. Un
// étudiant ou un enseignant consulte le relevé à l'écran, sans le télécharger.
$canexport = ($userid != $USER->id) || has_capability('moodle/grade:viewall', context_system::instance());
if (!$canexport) {
    $PAGE->add_body_class('urdfs-rel-noprint');
}
$semestres = \local_urdfs\releve::etudiant((int) $student->id, $canseehidden);

// Relevé officiel en PDF (modèle de l'université) : une page par semestre.
// Seuls les semestres ayant au moins une note figurent sur le relevé officiel.
$notes = array_values(array_filter($semestres, fn($s) => $s['moyenne'] !== null));
if (optional_param('format', '', PARAM_ALPHA) === 'pdf' && $notes) {
    require_sesskey();
    if (!$canexport) {
        throw new required_capability_exception(context_system::instance(), 'moodle/grade:viewall', 'nopermissions', '');
    }
    $semestres = $notes;
    // Décisions de jury publiées : reprises sur le relevé officiel.
    $jurys = \local_urdfs\jury::publiees((int) $student->id);
    foreach ($semestres as &$sj) {
        $sj['jury'] = $jurys[\local_urdfs\jury::semestre_du_releve($sj)] ?? null;
        if ($sj['jury'] && in_array($sj['jury']->decision, \local_urdfs\jury::VALIDANTES, true)) {
            $sj['acquis'] = $sj['credits'];
        }
    }
    unset($sj);
    // Moyenne et effectif de la promotion : étudiants inscrits aux cours de chaque
    // semestre, notes visibles des étudiants seulement (rien de masqué ne transparaît).
    $promo = [];
    foreach ($semestres as $s) {
        $ids = [];
        foreach ($s['ues'] as $ue) {
            foreach ($ue['ecs'] as $ec) {
                if (!empty($ec['courseid'])) {
                    $ids[] = (int) $ec['courseid'];
                }
            }
        }
        $classmates = [];
        if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED);
            $classmates = $DB->get_fieldset_sql("SELECT DISTINCT ra.userid
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid AND r.archetype = 'student'
                  JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl
                  JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
                 WHERE ctx.instanceid $insql", $params + ['lvl' => CONTEXT_COURSE]);
        }
        $sum = 0.0;
        $n = 0;
        foreach ($classmates as $cid) {
            foreach (\local_urdfs\releve::etudiant((int) $cid, false) as $cs) {
                if ($cs['tri'] === $s['tri'] && $cs['moyenne'] !== null) {
                    $sum += $cs['moyenne'];
                    $n++;
                }
            }
        }
        $promo[$s['tri']] = [$n ? round($sum / $n, 2) : null, count($classmates)];
    }
    $filename = clean_filename('releve-notes-' . $student->lastname . '-' . $student->firstname . '.pdf');
    (new \local_urdfs\releve_pdf())->output($student, $semestres, $promo, $filename, 'D');
    exit;
}

// Semestres pas encore ouverts : masqués, pour ne pas allonger la page.
$fermes = array_filter($semestres, fn($s) => empty($s['ouvert']));
$semestres = array_values(array_filter($semestres, fn($s) => !empty($s['ouvert'])));

$fmt = fn(?float $n) => $n === null ? '–' : number_format($n, 2, ',', ' ');
$cls = fn(?float $n) => $n === null ? 'is-none' : ($n >= \local_urdfs\releve::SEUIL ? 'is-ok' : 'is-ko');

echo $OUTPUT->header();
echo html_writer::start_div('urdfs-rel');

// Choix de l'étudiant (personnel autorisé) : inscrits aux cours de ses formations.
if ($formations) {
    $codes = array_keys($index);
    [$insql, $params] = $DB->get_in_or_equal($codes, SQL_PARAMS_NAMED);
    $users = $DB->get_records_sql(
        "SELECT DISTINCT u.id, u.firstname, u.lastname, u.lastnamephonetic, u.firstnamephonetic, u.middlename,
                u.alternatename, cc.path
           FROM {user} u
           JOIN {user_enrolments} ue ON ue.userid = u.id AND ue.status = 0
           JOIN {enrol} e ON e.id = ue.enrolid
           JOIN {course} co ON co.id = e.courseid AND co.idnumber $insql
           JOIN {course_categories} cc ON cc.id = co.category
           JOIN {role_assignments} ra ON ra.userid = u.id
           JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :lvl AND ctx.instanceid = co.id
           JOIN {role} r ON r.id = ra.roleid AND r.archetype = 'student'
          WHERE u.deleted = 0
       ORDER BY u.lastname, u.firstname", $params + ['lvl' => CONTEXT_COURSE]);
    $options = [];
    foreach ($users as $u) {
        $parts = array_values(array_filter(explode('/', $u->path)));
        if (isset($parts[2]) && in_array((int) $parts[2], $formations, true)) {
            $options[$u->id] = fullname($u);
        }
    }
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out_omit_querystring(),
        'class' => 'urdfs-rel-pick']);
    echo html_writer::label('Étudiant', 'urdfs-rel-user');
    echo html_writer::select($options, 'userid', $userid != $USER->id ? $userid : '', ['' => 'Choisir un étudiant…'],
        ['id' => 'urdfs-rel-user', 'class' => 'form-select', 'onchange' => 'this.form.submit()']);
    echo html_writer::tag('noscript', html_writer::tag('button', 'Afficher', ['type' => 'submit', 'class' => 'btn btn-primary']));
    echo html_writer::end_tag('form');
    if (!$options) {
        echo html_writer::div('Aucun étudiant inscrit pour le moment dans les cours de vos formations.', 'urdfs-rel-empty');
    }
}

if ($userid != $USER->id || !$formations || $semestres) {
    echo html_writer::start_div('urdfs-rel-head');
    echo html_writer::tag('h2', fullname($student));
    echo html_writer::tag('p', 'Moyennes calculées à partir des notes finales des cours, sur 20. '
        . 'Une UE est validée à partir de 10/20 : ses crédits sont alors acquis.'
        . ($canexport ? '' : ' Le relevé officiel est délivré par le service de scolarité.'), ['class' => 'urdfs-rel-lead']);
    if ($canexport && $notes) {
        $pdfurl = new moodle_url($PAGE->url, ['format' => 'pdf', 'sesskey' => sesskey()]);
        echo html_writer::link($pdfurl, '<i class="fa-solid fa-file-pdf" aria-hidden="true"></i> Télécharger le PDF',
            ['class' => 'btn btn-primary urdfs-rel-print urdfs-rel-pdf']);
    }
    if ($canexport) {
        echo html_writer::tag('button', '<i class="fa-solid fa-print" aria-hidden="true"></i> Imprimer',
            ['type' => 'button', 'class' => 'btn btn-secondary urdfs-rel-print', 'onclick' => 'window.print()']);
    }
    echo html_writer::end_div();

    if (!$semestres) {
        echo html_writer::div('Aucun cours de la maquette ' . s(\local_urdfs\releve::maquettes()['annee'] ?? '')
            . ' pour cet étudiant.', 'urdfs-rel-empty');
    }
}

// Du plus récent au plus ancien : le semestre en cours est ouvert, les
// précédents restent consultables d'un clic (on garde tout son parcours).
// Réclamations de notes : colonne visible par l'étudiant·e sur son propre relevé,
// seulement pour les matières dont la période de réclamation est ouverte.
$reclam = function (?int $courseid) use ($userid, $USER): ?string {
    if (!$courseid || (int) $userid !== (int) $USER->id || !($cp = \local_urdfs\reclamation::campagne_ouverte($courseid))) {
        return null;
    }
    if ($r = \local_urdfs\reclamation::existante((int) $USER->id, $courseid, (int) $cp->id)) {
        return html_writer::link(new moodle_url('/theme/urdfs/reclamations.php', ['id' => $r->id]),
            get_string('recl_statut_' . $r->statut, 'theme_urdfs'), ['class' => 'urdfs-recl-st is-' . $r->statut]);
    }
    return html_writer::link(new moodle_url('/theme/urdfs/reclamations.php', ['new' => 'note', 'courseid' => $courseid]),
        '<i class="fa-solid fa-flag me-1" aria-hidden="true"></i>' . get_string('recl_reclamer', 'theme_urdfs'),
        ['class' => 'btn btn-sm btn-outline-primary urdfs-rel-reclam']);
};

// Bandeau : période de réclamation ouverte pour au moins une matière.
if ((int) $userid === (int) $USER->id) {
    $periodes = [];
    foreach ($semestres as $s) {
        foreach ($s['ues'] as $ue) {
            foreach ($ue['ecs'] as $ec) {
                if (!empty($ec['courseid']) && ($cp = \local_urdfs\reclamation::campagne_ouverte((int) $ec['courseid']))) {
                    $periodes[$cp->id] = $cp;
                }
            }
        }
    }
    foreach ($periodes as $cp) {
        echo html_writer::div('<i class="fa-solid fa-bullhorn" aria-hidden="true"></i><span>'
            . get_string('recl_releve_bandeau', 'theme_urdfs', (object) [
                'cat' => \local_urdfs\reclamation::libelle_categorie((int) $cp->categoryid),
                'fin' => userdate($cp->timeend, get_string('strftimedatefullshort')),
                'url' => (new moodle_url('/theme/urdfs/reclamations.php'))->out()]) . '</span>', 'urdfs-rel-reclambar');
    }
}

$jurys = \local_urdfs\jury::publiees((int) $student->id);
foreach (array_reverse($semestres) as $i => $s) {
    // Décision du jury publiée pour ce semestre : crédits de toutes les UE acquis si validé.
    $jd = $jurys[\local_urdfs\jury::semestre_du_releve($s)] ?? null;
    if ($jd && in_array($jd->decision, \local_urdfs\jury::VALIDANTES, true)) {
        $s['acquis'] = $s['credits'];
    }
    $cells = [];
    foreach ($s['ues'] as $ue) {
        foreach ($ue['ecs'] as $ec) {
            if (!empty($ec['courseid']) && !array_key_exists($ec['courseid'], $cells)) {
                $cells[$ec['courseid']] = $reclam((int) $ec['courseid']);
            }
        }
    }
    $withreclam = (bool) array_filter($cells);
    echo html_writer::start_tag('details', ['class' => 'urdfs-rel-sem'] + ($i === 0 ? ['open' => 'open'] : []));
    echo html_writer::start_tag('summary', ['class' => 'urdfs-rel-sem-head']);
    echo html_writer::div(html_writer::span(s($s['programme']), 'urdfs-rel-prog')
        . html_writer::tag('h3', s($s['niveau'] . ' · ' . $s['semestre'])), 'urdfs-rel-sem-title');
    echo html_writer::div(
        html_writer::div(html_writer::span('Moyenne', 'urdfs-rel-k') . html_writer::span($fmt($s['moyenne']),
            'urdfs-rel-v ' . $cls($s['moyenne'])), 'urdfs-rel-stat')
        . html_writer::div(html_writer::span('Crédits acquis', 'urdfs-rel-k')
            . html_writer::span(rtrim(rtrim(number_format($s['acquis'], 2, ',', ''), '0'), ',') . ' / '
            . rtrim(rtrim(number_format($s['credits'], 2, ',', ''), '0'), ','), 'urdfs-rel-v'), 'urdfs-rel-stat')
        . ($jd ? html_writer::div(html_writer::span(get_string('jury_decision', 'theme_urdfs'), 'urdfs-rel-k')
            . html_writer::span(get_string('jury_dec_' . $jd->decision, 'theme_urdfs'), 'urdfs-recl-st is-dec-' . $jd->decision),
            'urdfs-rel-stat') : '')
        . '<i class="fa-solid fa-chevron-down urdfs-rel-semchev" aria-hidden="true"></i>',
        'urdfs-rel-stats');
    echo html_writer::end_tag('summary');
    echo html_writer::start_div('urdfs-rel-sem-body');
    if ($jd) {
        echo html_writer::div('<i class="fa-solid fa-gavel me-2" aria-hidden="true"></i>'
            . get_string('jury_releve', 'theme_urdfs', (object) [
                'date' => userdate((int) $jd->timejury, get_string('strftimedatefullshort', 'langconfig')),
                'session' => get_string('exam_type_' . $jd->session, 'theme_urdfs'),
                'decision' => '<strong>' . get_string('jury_dec_' . $jd->decision, 'theme_urdfs') . '</strong>'])
            . ($jd->mention ? ' · ' . get_string('jury_mention', 'theme_urdfs') . ' <strong>'
                . get_string('jury_mention_' . $jd->mention, 'theme_urdfs') . '</strong>' : '')
            . ((float) $jd->points > 0 ? ' · ' . get_string('jury_points_releve', 'theme_urdfs',
                str_replace('.', ',', (string) (float) $jd->points)) : '')
            . ($jd->observation ? '<div class="small mt-1">' . s($jd->observation) . '</div>' : ''),
            'urdfs-rel-jury is-dec-' . $jd->decision);
    }

    foreach ($s['ues'] as $ue) {
        $etat = $ue['moyenne'] === null ? 'En attente' : ($ue['validee'] ? 'Validée' : 'Non validée');
        echo html_writer::start_tag('details', ['class' => 'urdfs-rel-ue ' . $cls($ue['moyenne'])]);
        echo html_writer::tag('summary',
            html_writer::span(s($ue['code']), 'urdfs-rel-code')
            . html_writer::span(s($ue['nom']), 'urdfs-rel-uename')
            . html_writer::span(($ue['credits'] !== null ? s((string) $ue['credits']) . ' ECTS' : ''), 'urdfs-rel-ects')
            . html_writer::span($etat, 'urdfs-rel-badge ' . $cls($ue['moyenne']))
            . html_writer::span($fmt($ue['moyenne']), 'urdfs-rel-note ' . $cls($ue['moyenne']))
            . '<i class="fa-solid fa-chevron-down urdfs-rel-chev" aria-hidden="true"></i>');
        echo html_writer::start_tag('table', ['class' => 'urdfs-rel-ecs']);
        echo html_writer::tag('thead', html_writer::tag('tr', html_writer::tag('th', 'Élément constitutif')
            . html_writer::tag('th', 'Coef.') . html_writer::tag('th', 'Note /20')
            . ($withreclam ? html_writer::tag('th', get_string('recl_col', 'theme_urdfs'), ['class' => 'urdfs-rel-reclamcol']) : '')));
        echo html_writer::start_tag('tbody');
        foreach ($ue['ecs'] as $ec) {
            $name = s($ec['nom']);
            if ($ec['courseid']) {
                $name = html_writer::link(new moodle_url('/course/view.php', ['id' => $ec['courseid']]), $name);
            }
            if ($ec['partage']) {
                $name .= ' ' . html_writer::span('partagée', 'urdfs-rel-shared',
                    ['title' => 'Ressource commune à plusieurs UE : sa note compte dans chacune']);
            }
            echo html_writer::tag('tr',
                html_writer::tag('td', html_writer::span(s($ec['code']), 'urdfs-rel-code') . ' ' . $name)
                . html_writer::tag('td', $ec['coef'] === null ? '–' : s((string) $ec['coef']))
                . html_writer::tag('td', $fmt($ec['note']), ['class' => 'urdfs-rel-note ' . $cls($ec['note'])])
                . ($withreclam ? html_writer::tag('td', $cells[$ec['courseid'] ?? 0] ?? '', ['class' => 'urdfs-rel-reclamcol']) : ''));
        }
        echo html_writer::end_tag('tbody') . html_writer::end_tag('table');
        echo html_writer::div($ue['notees'] . ' élément(s) noté(s) sur ' . $ue['total'], 'urdfs-rel-foot');
        echo html_writer::end_tag('details');
    }
    echo html_writer::end_div();
    echo html_writer::end_tag('details');
}

// Semestres à venir : en bas, après le parcours déjà ouvert.
if ($fermes) {
    echo html_writer::div('<i class="fa-solid fa-lock me-2" aria-hidden="true"></i>'
        . s(implode(', ', array_map(fn($s) => $s['niveau'] . ' ' . $s['semestre'], $fermes)))
        . ' : apparaîtra dès l’ouverture du semestre (premières notes ou début des cours).', 'urdfs-rel-later');
}
echo html_writer::end_div();
echo $OUTPUT->footer();

<?php
/**
 * URDFS - Mes documents : documents administratifs en PDF.
 *
 * - Étudiant·e : certificat d'inscription, relevé de notes.
 * - Intervenant·e : pour chaque cours confié, cahier de texte (pré-rempli) et,
 *   une fois le cours terminé (heures attribuées faites et émargées),
 *   attestation de service fait ; fiche de suivi des vacations.
 * - Administration, technopédagogues, responsables pédagogiques (sur leurs
 *   formations) : les mêmes documents pour n'importe quel compte.
 *
 *   /theme/urdfs/documents.php                         mes documents
 *   /theme/urdfs/documents.php?doc=certificat&userid=  téléchargement
 *   /theme/urdfs/documents.php?doc=attestation&userid=&courseid=
 *   /theme/urdfs/documents.php?doc=cahier&userid=&courseid=
 *
 * @package    theme_urdfs
 */
require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\delivrance;
use local_urdfs\documents;
use local_urdfs\emploi;

require_login(null, false);
$syscontext = context_system::instance();

// Gestion : tout le site (admin, technopédagogue, rapports) ou les formations du responsable.
$scope = false;
if (is_siteadmin() || theme_urdfs_is_technopedagogue() || has_capability('moodle/site:viewreports', $syscontext)) {
    $scope = null;
} else if (theme_urdfs_is_responsable()) {
    $scope = array_values(theme_urdfs_get_responsable_category_ids());
}
$manager = $scope !== false;

/** Le cours est-il dans le périmètre de gestion ? */
$incourse = function (int $courseid) use ($DB, $scope): bool {
    return $scope === null || ($scope && in_array((int) $DB->get_field('course', 'category', ['id' => $courseid]), $scope));
};
/** L'étudiant·e suit-il·elle un cours du périmètre ? */
$instudent = function (int $userid) use ($scope, $incourse): bool {
    if ($scope === null) {
        return true;
    }
    foreach (enrol_get_users_courses($userid, true, 'id') as $c) {
        if ($incourse((int) $c->id)) {
            return true;
        }
    }
    return false;
};

// --- Demande de duplicata ------------------------------------------------------
$pageurl = new moodle_url('/theme/urdfs/documents.php');
if (optional_param('action', '', PARAM_ALPHA) === 'duplicata' && confirm_sesskey()) {
    $res = delivrance::demander(optional_param('type', '', PARAM_ALPHA), optional_param('courseid', 0, PARAM_INT),
        optional_param('motif', '', PARAM_TEXT));
    redirect($pageurl, is_int($res) ? theme_urdfs_str('docs_dup_envoyee') : theme_urdfs_str($res), null,
        is_int($res) ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR);
}

// --- Téléchargements ---------------------------------------------------------
// Certificat et attestation : l'original une seule fois par son titulaire, puis
// un duplicata sur demande (voir local_urdfs\delivrance). La scolarité les édite à tout moment.
$deja = fn() => redirect($pageurl, theme_urdfs_str('docs_deja'), null, \core\output\notification::NOTIFY_WARNING);
$doc = optional_param('doc', '', PARAM_ALPHA);
if ($doc !== '') {
    $userid = optional_param('userid', $USER->id, PARAM_INT);
    $user = core_user::get_user($userid, '*', MUST_EXIST);
    $self = (int) $userid === (int) $USER->id;
    if ($doc === 'certificat') {
        if (!$self && !($manager && $instudent($userid))) {
            throw new required_capability_exception($syscontext, 'moodle/site:viewreports', 'nopermissions', '');
        }
        $ref = delivrance::delivrer((int) $userid, 'certificat', 0, !$self);
        if (!$ref) {
            $deja();
        }
        documents::certificat($user, 'D', $ref);
        exit;
    }
    $courseid = required_param('courseid', PARAM_INT);
    $service = documents::services($userid)[$courseid] ?? null;
    if (!$service || (!$self && !($manager && $incourse($courseid)))) {
        throw new required_capability_exception($syscontext, 'moodle/site:viewreports', 'nopermissions', '');
    }
    if ($doc === 'attestation') {
        if (!$service->termine) {
            throw new moodle_exception('docs_err_nontermine', 'theme_urdfs');
        }
        $ref = delivrance::delivrer((int) $userid, 'attestation', $courseid, !$self);
        if (!$ref) {
            $deja();
        }
        documents::attestation($user, $service, 'D', $ref);
    } else {
        documents::cahier($user, $service);
    }
    exit;
}

// --- Page --------------------------------------------------------------------
$PAGE->set_url(new moodle_url('/theme/urdfs/documents.php'));
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('standard');
$title = theme_urdfs_str('docs_title');
$PAGE->set_title($title . ' | ' . format_string($SITE->shortname));
$PAGE->set_heading($title);
$PAGE->add_body_class('urdfs-cls-page');

$url = fn(array $p) => (new moodle_url('/theme/urdfs/documents.php', $p))->out();
$card = fn(string $icon, string $titre, string $desc, string $actions, string $mod = '') =>
    '<div class="urdfs-doc ' . $mod . '"><span class="urdfs-doc-ico" aria-hidden="true"><i class="fa-solid fa-' . $icon . '"></i></span>'
    . '<div class="urdfs-doc-txt"><strong>' . $titre . '</strong><small>' . $desc . '</small></div>'
    . '<div class="urdfs-doc-act">' . $actions . '</div></div>';
$btn = fn(string $href, string $label, string $icon = 'download', bool $primary = true) =>
    '<a class="btn btn-sm ' . ($primary ? 'btn-primary' : 'btn-outline-secondary') . '" href="' . $href . '">'
    . '<i class="fa-solid fa-' . $icon . ' me-1" aria-hidden="true"></i>' . $label . '</a>';
// Bouton du titulaire selon l'état du document : original, duplicata prêt, demande en cours, ou demander un duplicata.
$titulaire = function (string $type, int $courseid, array $params, string $label) use ($url, $btn): string {
    global $USER;
    $etat = delivrance::etat((int) $USER->id, $type, $courseid);
    $dl = delivrance::delivrances((int) $USER->id, $type, $courseid);
    $info = $dl ? '<small class="urdfs-doc-deliv">' . theme_urdfs_str('docs_delivre_le', (object) [
        'date' => userdate((int) end($dl)->timecreated, get_string('strftimedatefullshort')), 'numero' => s(end($dl)->numero)])
        . '</small>' : '<small class="urdfs-doc-deliv">' . theme_urdfs_str('docs_une_fois') . '</small>';
    if ($etat === 'original') {
        return $btn($url($params), $label) . $info;
    }
    if ($etat === 'duplicata') {
        return $btn($url($params), theme_urdfs_str('docs_dup_telecharger')) . $info;
    }
    if ($etat === 'demandee') {
        return '<span class="urdfs-doc-wait"><i class="fa-solid fa-hourglass-half me-1" aria-hidden="true"></i>'
            . theme_urdfs_str('docs_dup_encours') . '</span>' . $info;
    }
    return '<form method="post" action="' . $url([]) . '" class="urdfs-doc-dup">'
        . '<input type="hidden" name="sesskey" value="' . sesskey() . '"><input type="hidden" name="action" value="duplicata">'
        . '<input type="hidden" name="type" value="' . $type . '"><input type="hidden" name="courseid" value="' . $courseid . '">'
        . '<input type="text" name="motif" class="form-control form-control-sm" maxlength="255" required aria-label="'
        . s(theme_urdfs_str('docs_dup_motif')) . '" placeholder="' . s(theme_urdfs_str('docs_dup_motif')) . '">'
        . '<button class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-copy me-1" aria-hidden="true"></i>'
        . theme_urdfs_str('docs_dup_demander') . '</button></form>' . $info;
};
$table = fn(array $head, array $rows) => '<div class="urdfs-stu-wrap"><table class="urdfs-stu-table"><thead><tr>'
    . implode('', array_map(fn($x) => '<th>' . $x . '</th>', $head)) . '</tr></thead><tbody>'
    . implode('', array_map(fn($r) => '<tr>' . implode('', array_map(fn($c) => '<td>' . $c . '</td>', $r)) . '</tr>', $rows))
    . '</tbody></table></div>';

echo $OUTPUT->header();
$out = '<div class="urdfs-cls urdfs-stu urdfs-docs">';

// Mes documents d'étudiant·e : dès qu'on suit un cours (hors équipe).
$services = documents::services((int) $USER->id);
$isteacher = $services || theme_urdfs_get_teacher_courses();
if (!$isteacher && enrol_get_users_courses($USER->id, true, 'id')) {
    $f = documents::filiere((int) $USER->id);
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('docs_scolarite') . '</h3>'
        . $card('id-card', theme_urdfs_str('docs_certificat'), s(trim($f['formation'] . ' – ' . $f['niveau'], ' –')
            . ' · ' . documents::annee()), $titulaire('certificat', 0, ['doc' => 'certificat'], theme_urdfs_str('docs_download')))
        . $card('file-lines', theme_urdfs_str('nav_transcript'), theme_urdfs_str('docs_releve_desc'),
            $btn((new moodle_url('/local/urdfs/releve.php'))->out(), theme_urdfs_str('docs_open'), 'arrow-right', false))
        . (documents::profil((int) $USER->id, 'ipe') === '' ? '<p class="urdfs-doc-note"><i class="fa-solid fa-circle-info me-1"'
            . ' aria-hidden="true"></i>' . theme_urdfs_str('docs_incomplet') . '</p>' : '')
        . '</section>';
}

// Mes documents d'intervenant·e.
if ($isteacher) {
    $rows = '';
    foreach ($services as $sv) {
        $pct = $sv->heures > 0 ? min(100, round($sv->faites / $sv->heures * 100)) : 0;
        $state = $sv->termine
            ? '<span class="urdfs-doc-ok"><i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>'
                . theme_urdfs_str('docs_termine') . '</span>'
            : '<span class="urdfs-doc-wait">' . theme_urdfs_str('docs_progress', (object) ['faites' => emploi::h($sv->faites),
                'heures' => emploi::h($sv->heures)]) . '</span>';
        $rows .= $card('chalkboard-user', s($sv->code . ' – ' . format_string($sv->fullname)),
            $state . '<span class="urdfs-doc-bar"><span style="width:' . $pct . '%"></span></span>',
            ($sv->termine ? $titulaire('attestation', (int) $sv->courseid, ['doc' => 'attestation', 'courseid' => $sv->courseid],
                    theme_urdfs_str('docs_attestation'))
                : '<span class="btn btn-sm btn-outline-secondary disabled" title="' . s(theme_urdfs_str('docs_attestation_wait')) . '">'
                    . '<i class="fa-solid fa-lock me-1" aria-hidden="true"></i>' . theme_urdfs_str('docs_attestation') . '</span>')
            . $btn($url(['doc' => 'cahier', 'courseid' => $sv->courseid]), theme_urdfs_str('docs_cahier'), 'book', false),
            $sv->termine ? 'is-done' : '');
    }
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('docs_enseignement') . '</h3>'
        . '<p class="urdfs-stu-muted">' . theme_urdfs_str('docs_enseignement_desc') . '</p>'
        . ($rows ?: '<p class="urdfs-stu-muted">' . theme_urdfs_str('docs_noservice') . '</p>')
        . $card('file-signature', theme_urdfs_str('nav_hoursheet'), theme_urdfs_str('docs_fiche_desc'),
            $btn((new moodle_url('/theme/urdfs/heures.php'))->out(), theme_urdfs_str('docs_open'), 'arrow-right', false))
        . '</section>';
}

// Gestion : attestations des intervenant·es, certificats des étudiant·es.
if ($manager) {
    $rows = [];
    $affs = $DB->get_records_sql("SELECT DISTINCT a.userid FROM {local_urdfs_affectation} a");
    foreach ($affs as $a) {
        $u = core_user::get_user($a->userid);
        if (!$u || $u->deleted) {
            continue;
        }
        foreach (documents::services((int) $a->userid) as $sv) {
            if (!$incourse((int) $sv->courseid)) {
                continue;
            }
            $rows[] = [s(fullname($u)), s($sv->code), emploi::h($sv->faites) . ' / ' . emploi::h($sv->heures),
                $sv->termine ? '<span class="urdfs-doc-ok">' . theme_urdfs_str('docs_termine') . '</span>'
                    : '<span class="urdfs-stu-muted">' . theme_urdfs_str('docs_encours') . '</span>',
                '<div class="urdfs-doc-act">' . ($sv->termine ? $btn($url(['doc' => 'attestation', 'userid' => $u->id,
                    'courseid' => $sv->courseid]), theme_urdfs_str('docs_attestation')) : '')
                . $btn($url(['doc' => 'cahier', 'userid' => $u->id, 'courseid' => $sv->courseid]), theme_urdfs_str('docs_cahier'),
                    'book', false) . '</div>'];
        }
    }
    usort($rows, fn($x, $y) => strcmp($x[0] . $x[1], $y[0] . $y[1]));
    $out .= '<section class="urdfs-edt-card"><h3>' . theme_urdfs_str('docs_gestion_att') . '</h3>'
        . ($rows ? $table([theme_urdfs_str('hours_teacher'), theme_urdfs_str('edt_course'), theme_urdfs_str('docs_heuresfaites'),
            theme_urdfs_str('docs_etat'), ''], $rows) : '<p class="urdfs-stu-muted">' . theme_urdfs_str('docs_noservice') . '</p>')
        . '</section>';

    // Certificat d'un·e étudiant·e : recherche par nom, identifiant ou IPE.
    $q = trim(optional_param('q', '', PARAM_TEXT));
    $found = '';
    if (core_text::strlen($q) >= 2) {
        $like = '%' . $DB->sql_like_escape($q) . '%';
        $ipeid = (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'ipe']);
        $users = $DB->get_records_sql("SELECT DISTINCT u.* FROM {user} u
                                     LEFT JOIN {user_info_data} d ON d.userid = u.id AND d.fieldid = :f
                                         WHERE u.deleted = 0 AND u.id > 2 AND (" . $DB->sql_like($DB->sql_fullname('u.firstname',
                'u.lastname'), ':q1', false) . ' OR ' . $DB->sql_like('u.username', ':q2', false) . ' OR '
                . $DB->sql_like('d.data', ':q3', false) . ") ORDER BY u.lastname, u.firstname",
            ['f' => $ipeid, 'q1' => $like, 'q2' => $like, 'q3' => $like], 0, 20);
        $rows = [];
        foreach ($users as $u) {
            if (!$instudent((int) $u->id) || !enrol_get_users_courses($u->id, true, 'id')) {
                continue;
            }
            $f = documents::filiere((int) $u->id);
            $rows[] = [s(fullname($u)), s($u->username), s(documents::profil((int) $u->id, 'ipe') ?: '–'),
                s(trim($f['formation'] . ' – ' . $f['niveau'], ' –')),
                $btn($url(['doc' => 'certificat', 'userid' => $u->id]), theme_urdfs_str('docs_certificat'))];
        }
        $found = $rows ? $table([get_string('fullname'), get_string('username'), 'IPE', theme_urdfs_str('salles_formation'), ''],
            $rows) : '<p class="urdfs-stu-muted">' . theme_urdfs_str('docs_nostudent') . '</p>';
    }
    $out .= '<section class="urdfs-edt-card" id="certificats"><h3>' . theme_urdfs_str('docs_gestion_cert') . '</h3>'
        . '<p class="urdfs-stu-muted">' . theme_urdfs_str('docs_gestion_cert_desc', (new moodle_url('/admin/tool/uploaduser/index.php'))->out())
        . '</p><form method="get" action="#certificats" class="urdfs-edt-form"><label class="flex-grow-1">'
        . theme_urdfs_str('docs_search') . '<input name="q" class="form-control" value="' . s($q) . '" minlength="2" required></label>'
        . '<button class="btn btn-primary">' . get_string('search') . '</button></form>' . $found . '</section>';
}

if (!$manager && !$isteacher && !enrol_get_users_courses($USER->id, true, 'id')) {
    $out .= '<div class="urdfs-cls-empty"><i class="fa-solid fa-folder-open" aria-hidden="true"></i><p>'
        . theme_urdfs_str('docs_none') . '</p></div>';
}

echo $out . '</div>';
echo $OUTPUT->footer();

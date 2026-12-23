<?php
/**
 * URDFS - MA SÉANCE : cahier de texte, appel et fiche de vacations d'un créneau,
 * en trois étapes qui s'enchaînent.
 *
 *  1. Cahier de texte : rubriques du modèle de la DIC (objectifs, compétences,
 *     contenu, supports, méthodes, évaluation). Date, heure, durée et type
 *     viennent du créneau.  « Enregistrer et passer à l'appel ».
 *  2. Appel : tout le monde présent par défaut.  « Enregistrer l'appel ».
 *  3. Terminé : récapitulatif ; la séance compte sur la fiche de vacations,
 *     que l'intervenant(e) vérifie et signe maintenant ou plus tard.
 *
 * Accès : l'intervenant(e) du créneau ou un(e) tuteur(rice) du cours, de
 * 15 minutes avant le début à 24 h après la fin (voir local_urdfs\seance).
 *
 *   /theme/urdfs/seance.php?id=<créneau>[&etape=cahier|appel|fin]
 *
 * @package    theme_urdfs
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/theme/urdfs/lib.php');

use local_urdfs\emploi;
use local_urdfs\seance;

// Depuis l'agenda (?event=) : la séance si l'événement vient de l'emploi du temps
// et concerne l'utilisateur, sinon l'activité de l'événement comme d'habitude.
if ($eventid = optional_param('event', 0, PARAM_INT)) {
    require_login();
    $event = $DB->get_record('event', ['id' => $eventid], '*', MUST_EXIST);
    $cr = $event->modulename === 'attendance' ? $DB->get_record_sql(
        "SELECT c.* FROM {local_urdfs_creneau} c JOIN {attendance_sessions} s ON s.id = c.sessionid
          WHERE s.caleventid = ?", [$eventid], IGNORE_MULTIPLE) : false;
    if ($cr && (is_siteadmin() || seance::concerne($cr, (int) $USER->id))) {
        redirect(new moodle_url('/theme/urdfs/seance.php', ['id' => $cr->id]));
    }
    $cm = $event->modulename ? get_coursemodule_from_instance($event->modulename, $event->instance) : false;
    redirect($cm ? new moodle_url('/mod/' . $event->modulename . '/view.php', ['id' => $cm->id])
        : new moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $event->timestart]));
}
// Sans créneau (menu « Ma séance ») : la séance qui attend l'appel ou le cahier,
// sinon l'emploi du temps de la semaine.
$id = optional_param('id', 0, PARAM_INT);
if (!$id) {
    require_login();
    if ($afaire = seance::a_completer((int) $USER->id)) {
        redirect(new moodle_url('/theme/urdfs/seance.php', ['id' => $afaire->id]));
    }
    redirect(new moodle_url('/theme/urdfs/semaine.php'), get_string('seance_rien', 'local_urdfs'), null,
        \core\output\notification::NOTIFY_INFO);
}
$cr = $DB->get_record('local_urdfs_creneau', ['id' => $id], '*', MUST_EXIST);
$course = get_course($cr->courseid);
require_login($course, false);
$context = context_course::instance($course->id);

$acces = seance::acces($cr);
if ($acces === 'refus') {
    throw new moodle_exception('seance_refus', 'local_urdfs');
}
$str = fn(string $k, $a = null) => get_string($k, 'local_urdfs', $a);
$tz = core_date::get_server_timezone();

[$users, $statuses, $log] = seance::liste($cr);
$fiche = seance::fiche($cr);
$appelfait = (bool) $DB->get_field('attendance_sessions', 'lasttaken', ['id' => (int) $cr->sessionid]);

// Étape : celle demandée, sinon la première qui reste à faire.
$etapes = ['cahier', 'appel', 'fin'];
$etape = optional_param('etape', '', PARAM_ALPHA);
if (!in_array($etape, $etapes, true)) {
    $etape = !$fiche ? 'cahier' : (!$appelfait && $users ? 'appel' : 'fin');
}
$url = new moodle_url('/theme/urdfs/seance.php', ['id' => $cr->id]);
$PAGE->set_url(new moodle_url($url, ['etape' => $etape]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($str('seance_titre') . ' · ' . format_string($course->shortname));
$PAGE->set_heading($str('seance_titre'));

// --- Enregistrement ---------------------------------------------------------
$erreur = '';
if ($acces === 'saisie' && data_submitted() && confirm_sesskey()) {
    if ($etape === 'cahier') {
        $saisie = ['Seance' => trim(optional_param('Seance', '', PARAM_TEXT)), 'Echeance' => 0];
        foreach (seance::RUBRIQUES as $r) {
            $saisie[$r] = trim(optional_param($r, '', PARAM_RAW_TRIMMED));
        }
        $ech = optional_param('Echeance', '', PARAM_RAW_TRIMMED);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ech, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $saisie['Echeance'] = make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, $tz);
        }
        if ($saisie['Seance'] === '') {
            $erreur = $str('seance_err_intitule');
            $fiche = (object) $saisie; // Garder la saisie à l'écran.
        } else {
            seance::enregistrer_cahier($cr, $saisie);
            $retirer = array_intersect(optional_param_array('retirer', [], PARAM_ALPHANUM), seance::DOCUMENTS);
            $docerr = seance::enregistrer_documents($cr, $_FILES['documents'] ?? [], $retirer);
            if ($docerr) {
                // Fiche enregistrée, mais un document refusé : rester sur l'étape pour le signaler.
                redirect(new moodle_url($url, ['etape' => 'cahier']),
                    implode(' ', array_map($str, array_unique($docerr))), null, \core\output\notification::NOTIFY_WARNING);
            }
            redirect(new moodle_url($url, ['etape' => $users && !$appelfait ? 'appel' : 'fin']),
                $str('seance_cahier_ok'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } else if ($etape === 'appel' && $users) {
        $choix = [];
        foreach ($users as $u) {
            $choix[$u->id] = optional_param('st' . $u->id, 0, PARAM_INT);
        }
        seance::enregistrer_appel($cr, $choix);
        redirect(new moodle_url($url, ['etape' => $fiche ? 'fin' : 'cahier']),
            $str('seance_appel_ok'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

// --- En-tête de la séance ---------------------------------------------------
$code = $course->idnumber ?: $course->shortname;
$prof = $DB->get_record('user', ['id' => $cr->userid]);
$quand = userdate($cr->timestart, '%A %d %B %Y', $tz) . ' · ' . userdate($cr->timestart, '%H:%M', $tz) . ' – '
    . userdate($cr->timestart + $cr->duree * MINSECS, '%H:%M', $tz);
$lieu = emploi::lieu_texte($cr);
$visio = emploi::url_visio($cr);
$ico = fn(string $n) => \theme_urdfs\output\lucide::svg($n, 'urdfs-seance-ico');
$ro = $acces !== 'saisie';
$dis = $ro ? ' disabled' : '';
[, $fin] = seance::fenetre($cr);

$out = '<div class="urdfs-seance">';
$out .= '<header class="urdfs-seance-head card"><div>'
    . '<span class="urdfs-seance-code">' . s($code) . ' · ' . s($cr->type) . '</span>'
    . '<h2>' . format_string($course->fullname) . '</h2>'
    . '<ul class="urdfs-seance-facts">'
    . '<li>' . $ico('calendar') . '<span>' . s($quand) . '</span></li>'
    . '<li>' . $ico('user') . '<span>' . s($prof ? fullname($prof) : '') . '</span></li>'
    . ($lieu !== '' ? '<li>' . $ico('map-pin') . '<span>' . s($lieu) . '</span></li>' : '')
    . '</ul></div>'
    . ($visio ? '<a class="btn btn-outline-primary" href="' . s($visio) . '" target="_blank" rel="noopener">'
        . $str('seance_rejoindre') . '</a>' : '')
    . '</header>';

if ($acces === 'tot') {
    $out .= '<p class="urdfs-seance-note">' . $str('seance_tot', userdate($cr->timestart - seance::AVANT, '%A %d %B à %H:%M', $tz)) . '</p>';
} else if ($acces === 'ferme') {
    $out .= '<p class="urdfs-seance-note">' . $str('seance_ferme') . '</p>';
}
if ($erreur) {
    $out .= $OUTPUT->notification($erreur, 'error');
}

// --- Étapes -----------------------------------------------------------------
$nb = [];
foreach ($log as $sid) {
    $acr = $statuses[$sid]->acronym ?? '';
    $nb[$acr] = ($nb[$acr] ?? 0) + 1;
}
$etat = [
    'cahier' => $fiche && !$erreur ? $str('seance_etat_fait') : $str('seance_etat_afaire'),
    'appel' => !$users ? '-' : ($appelfait ? $str('seance_etat_fait') : $str('seance_etat_afaire')),
    'fin' => $fiche && $appelfait ? $str('seance_etat_pret') : '',
];
$fait = ['cahier' => $fiche && !$erreur, 'appel' => $appelfait, 'fin' => $fiche && $appelfait];
$out .= '<nav class="urdfs-steps" aria-label="' . s($str('seance_titre')) . '">';
foreach ($etapes as $e) {
    $out .= '<a href="' . (new moodle_url($url, ['etape' => $e]))->out() . '" class="' . ($e === $etape ? 'is-active' : '')
        . ($fait[$e] ? ' is-done' : '') . '"' . ($e === $etape ? ' aria-current="step"' : '') . '>'
        . ($fait[$e] ? $ico('check') : '') . '<span><strong>' . $str('seance_etape_' . $e) . '</strong>'
        . ($etat[$e] !== '' ? '<small>' . s($etat[$e]) . '</small>' : '') . '</span></a>';
}
$out .= '</nav>';

$form = fn(string $inner) => '<form method="post" enctype="multipart/form-data" action="'
    . (new moodle_url($url, ['etape' => $etape]))->out() . '">'
    . '<input type="hidden" name="sesskey" value="' . sesskey() . '">' . $inner . '</form>';

if ($etape === 'cahier') {
    // Étape 1 : cahier de texte, rubriques du modèle de la DIC.
    $val = fn(string $k) => isset($fiche->$k) ? seance::texte((string) $fiche->$k) : '';
    $ta = fn(string $k, int $rows = 3) => '<label class="urdfs-seance-f"><span>' . $str('seance_r_' . strtolower($k)) . '</span>'
        . '<textarea name="' . $k . '" class="form-control" rows="' . $rows . '" placeholder="' . s($str('seance_ph_' . strtolower($k)))
        . '"' . $dis . '>' . s($val($k)) . '</textarea></label>';
    $ech = !empty($fiche->Echeance) && is_numeric($fiche->Echeance) ? userdate((int) $fiche->Echeance, '%Y-%m-%d', $tz) : '';
    // Documents de la séance : trois au plus (supports, énoncés, corrigés).
    $joints = !$erreur && $fiche ? seance::documents($cr) : [];
    $docs = '<h3>' . $str('seance_documents') . '</h3><div class="urdfs-seance-docs">';
    foreach ($joints as $champ => $f) {
        $docs .= '<div class="urdfs-seance-doc"><a href="' . seance::url_document($f)->out() . '">'
            . $ico('paperclip') . s($f->get_filename()) . '</a> <small>' . display_size($f->get_filesize()) . '</small>'
            . (!$ro ? '<label class="ms-auto small"><input type="checkbox" name="retirer[]" value="' . s($champ) . '"> '
                . $str('seance_doc_retirer') . '</label>' : '') . '</div>';
    }
    $reste = count(seance::DOCUMENTS) - count($joints);
    if (!$ro && $reste > 0) {
        $docs .= '<label class="urdfs-seance-f"><span>' . $str('seance_doc_ajouter', $reste) . '</span>'
            . '<input type="file" name="documents[]" class="form-control" multiple accept=".'
            . implode(',.', seance::DOC_EXT) . '"></label>'
            . '<p class="urdfs-seance-help small">' . $str('seance_doc_aide', display_size(seance::DOC_TAILLE)) . '</p>';
    } else if (!$joints) {
        $docs .= '<p class="urdfs-seance-help small">' . $str('seance_doc_aucun') . '</p>';
    }
    $docs .= '</div>';
    $out .= '<section class="urdfs-seance-panel card">' . $form(
        '<p class="urdfs-seance-help">' . $str('seance_aide_cahier', s(userdate($cr->timestart, '%d/%m', $tz) . ' · '
            . userdate($cr->timestart, '%H:%M', $tz) . ' · ' . emploi::h($cr->duree / 60) . ' · ' . $cr->type)) . '</p>'
        . '<label class="urdfs-seance-f"><span>' . $str('seance_intitule') . ' <i>*</i></span>'
        . '<input type="text" name="Seance" class="form-control" maxlength="255" value="' . s($val('Seance')) . '" placeholder="'
        . s($str('seance_intitule_ph')) . '"' . $dis . '></label>'
        . '<h3>' . $str('seance_deroulement') . '</h3>'
        . '<div class="urdfs-seance-grid">' . $ta('Objectifs') . $ta('Competences') . '</div>'
        . $ta('Contenu', 5)
        . '<div class="urdfs-seance-grid">' . $ta('Supports') . $ta('Methodes') . '</div>'
        . '<h3>' . $str('seance_evaluation') . '</h3>'
        . '<div class="urdfs-seance-grid urdfs-seance-grid--ech">' . $ta('Travail', 2)
        . '<label class="urdfs-seance-f"><span>' . $str('seance_echeance') . '</span><input type="date" name="Echeance"'
        . ' class="form-control" value="' . s($ech) . '"' . $dis . '></label></div>'
        . $docs
        . (!$ro ? '<div class="urdfs-seance-actions"><button type="submit" class="btn btn-primary">'
            . $str($users && !$appelfait ? 'seance_suivant_appel' : 'seance_enregistrer') . '</button></div>' : '')
    ) . '</section>';
} else if ($etape === 'appel') {
    // Étape 2 : appel, tout le monde présent par défaut.
    $inner = '';
    if (!$users) {
        $inner = '<p class="urdfs-seance-help">' . $str(empty($cr->sessionid) ? 'seance_sanspresence' : 'seance_sansetudiant') . '</p>';
    } else {
        $present = seance::statut($statuses, 'P');
        $inner .= '<div class="urdfs-seance-bar"><p class="urdfs-seance-help">'
            . $str($appelfait ? 'seance_appelfait' : 'seance_aide_appel') . '</p><p class="urdfs-seance-count" data-urdfs-count></p>'
            . (!$ro ? '<button type="button" class="btn btn-link btn-sm" data-urdfs-allp>' . $str('seance_touspresents') . '</button>' : '')
            . '</div><ul class="urdfs-appel">';
        foreach ($users as $u) {
            $cur = $log[$u->id] ?? $present;
            $radios = '';
            foreach ($statuses as $s) {
                $radios .= '<label class="is-' . s(strtolower($s->acronym)) . '" title="' . s($s->description) . '">'
                    . '<input type="radio" name="st' . $u->id . '" value="' . $s->id . '"' . ((int) $s->id === $cur ? ' checked' : '')
                    . $dis . ' data-acr="' . s($s->acronym) . '"><span>' . s($s->description) . '</span></label>';
            }
            $inner .= '<li><span class="urdfs-appel-who">' . $OUTPUT->user_picture($u, ['size' => 36, 'link' => false])
                . '<span>' . fullname($u) . '</span></span><span class="urdfs-appel-st">' . $radios . '</span></li>';
        }
        $inner .= '</ul>' . (!$ro ? '<div class="urdfs-seance-actions">'
            . '<a class="btn btn-outline-secondary" href="' . (new moodle_url($url, ['etape' => 'cahier']))->out() . '">'
            . $str('seance_precedent') . '</a><button type="submit" class="btn btn-primary">'
            . $str($fiche ? 'seance_suivant_fin' : 'seance_suivant_cahier') . '</button></div>' : '');
    }
    $out .= '<section class="urdfs-seance-panel card">' . $form($inner) . '</section>';
    $labels = [];
    foreach ($statuses as $s) {
        $labels[$s->acronym] = $s->description;
    }
    $out .= '<script>(function(){var f=document.querySelector(".urdfs-seance form"),c=f&&f.querySelector("[data-urdfs-count]");'
        . 'if(!c)return;var L=' . json_encode($labels) . ';'
        . 'function n(){var t={};f.querySelectorAll(".urdfs-appel input:checked").forEach(function(i){t[i.dataset.acr]=(t[i.dataset.acr]||0)+1;});'
        . 'c.textContent=Object.keys(L).filter(function(k){return t[k];}).map(function(k){return t[k]+" "+L[k].toLowerCase()+(t[k]>1?"s":"");}).join(" · ");}'
        . 'f.addEventListener("change",n);var b=f.querySelector("[data-urdfs-allp]");'
        . 'if(b)b.addEventListener("click",function(){f.querySelectorAll(".urdfs-appel input[data-acr=P]").forEach(function(i){i.checked=true;});n();});n();})();</script>';
} else {
    // Étape 3 : récapitulatif et fiche de vacations.
    $resume = [];
    foreach ($statuses as $s) {
        if (!empty($nb[$s->acronym])) {
            $resume[] = $nb[$s->acronym] . ' ' . core_text::strtolower($s->description) . ($nb[$s->acronym] > 1 ? 's' : '');
        }
    }
    $ligne = fn(bool $ok, string $titre, string $detail, string $etapeurl) => '<li class="' . ($ok ? 'is-ok' : 'is-todo') . '">'
        . $ico($ok ? 'circle-check' : 'circle-dashed') . '<span><strong>' . $titre . '</strong><small>' . $detail . '</small></span>'
        . '<a href="' . (new moodle_url($url, ['etape' => $etapeurl]))->out() . '">'
        . $str($ok ? 'seance_modifier' : 'seance_completer') . '</a></li>';
    $debutmois = make_timestamp((int) userdate(time(), '%Y', $tz), (int) userdate(time(), '%m', $tz), 1, 0, 0, 0, $tz);
    $ficheurl = new moodle_url('/theme/urdfs/heures.php', ['from' => userdate(min($debutmois, (int) $cr->timestart), '%Y-%m-%d', $tz),
        'to' => userdate(time(), '%Y-%m-%d', $tz)]);
    $out .= '<section class="urdfs-seance-panel card"><h3 class="urdfs-seance-donetitle">'
        . $str($fiche && $appelfait ? 'seance_fin_titre' : 'seance_fin_incomplet') . '</h3><ul class="urdfs-seance-recap">'
        . $ligne((bool) $fiche, $str('seance_etape_cahier'), $fiche ? s($fiche->Seance ?? '') : $str('seance_etat_afaire'), 'cahier')
        . ($users ? $ligne($appelfait, $str('seance_etape_appel'), $appelfait ? s(implode(' · ', $resume)) : $str('seance_etat_afaire'), 'appel') : '')
        . '</ul>'
        . '<div class="urdfs-seance-sign"><div><strong>' . $str('seance_etape_fin') . '</strong><p>'
        . $str('seance_fin_fiche', emploi::h($cr->duree / 60)) . '</p></div>'
        . ((int) $cr->userid === (int) $USER->id
            ? '<div class="urdfs-seance-actions"><a class="btn btn-outline-secondary" href="' . $CFG->wwwroot . '/my/">'
                . $str('seance_plustard') . '</a><a class="btn btn-primary" href="' . $ficheurl->out() . '#signer">'
                . $str('seance_signer') . '</a></div>'
            : '<a class="btn btn-outline-primary" href="' . (new moodle_url($ficheurl, ['userid' => $cr->userid]))->out() . '">'
                . $str('seance_voirfiche') . '</a>')
        . '</div></section>';
}
$out .= '</div>';

echo $OUTPUT->header();
echo $out;
echo $OUTPUT->footer();

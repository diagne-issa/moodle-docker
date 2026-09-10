<?php
/**
 * URDFS - Pilote d'architecture academique.
 *
 * Cree, pour UNE formation / UN niveau / UNE promotion :
 *   - l'arborescence de categories
 *     (Annee scolaire > Cycle > Niveau > Formation > UE)
 *   - la cohorte de classe
 *   - les cours (1 par matiere) dans la categorie de l'UE
 *   - la methode "Synchronisation des cohortes" sur chaque cours
 *     (la cohorte = tous les etudiants de la classe, role Etudiant)
 *
 * Idempotent : relançable sans doublon.
 *
 * Lancement (depuis moodle-docker/) :
 *   cat scripts/setup_pilote_dataia.php | docker compose exec -T -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/enrol/cohort/locallib.php');

// =====================================================================
// PARAMETRES DU PILOTE  (a adapter : cycle, formation, annee, niveau,
// nom de la classe, et la LISTE DES MATIERES/COURS de ce niveau)
//
// Les identifiants ci-dessous sont ceux du catalogue
// (scripts/setup_offre_formation.php). Les deux scripts pointent donc sur
// les MEMES categories : lancer l'un puis l'autre ne cree aucun doublon.
// =====================================================================
$annee     = '2026-2027';
$cycle     = 'LICENCE';
$niveau    = 'L1';
$formation = 'Licence Data & IA';

// L'UE qui portera les cours. A remplacer par l'intitule reel de la
// maquette pedagogique. Les cours vivent dans l'UE, jamais dans la
// formation.
$ue = 'UE1 Fondamentaux';

$classe_nom      = 'L1 Data & IA · 2026-2027';
$classe_idnumber = 'L1-DATA-2026';

// Les matieres de cette UE -> un cours chacune (modifie librement).
$matieres = [
    'Algorithmique',
    'Programmation',
    'Mathématiques pour l\'IA',
    'Introduction aux bases de données',
];

// idnumbers de categories (stables -> idempotence).
// Meme schema que le catalogue : AN-<annee>-<cycle>-<niveau>-<formation>-UE<n>
$cat_annee_idn = 'AN-2026';
$cat_cycle_idn = 'AN-2026-LIC';
$cat_niv_idn   = 'AN-2026-LIC-L1';
$cat_form_idn  = 'AN-2026-LIC-L1-DATA';
$cat_ue_idn    = 'AN-2026-LIC-L1-DATA-UE1';

// =====================================================================
// 1) ARBORESCENCE DE CATEGORIES
// =====================================================================
function urdfs_get_or_create_category(string $name, int $parentid, string $idnumber): int {
    global $DB;
    if ($rec = $DB->get_record('course_categories', ['idnumber' => $idnumber])) {
        return (int) $rec->id;
    }
    if ($rec = $DB->get_record('course_categories', ['name' => $name, 'parent' => $parentid])) {
        return (int) $rec->id;
    }
    $cat = core_course_category::create([
        'name'     => $name,
        'parent'   => $parentid,
        'idnumber' => $idnumber,
        'visible'  => 1,
    ]);
    return (int) $cat->id;
}

$anneeid = urdfs_get_or_create_category($annee, 0, $cat_annee_idn);
$cycleid = urdfs_get_or_create_category($cycle, $anneeid, $cat_cycle_idn);
$nivid   = urdfs_get_or_create_category($niveau, $cycleid, $cat_niv_idn);
$formid  = urdfs_get_or_create_category($formation, $nivid, $cat_form_idn);
$ueid    = urdfs_get_or_create_category($ue, $formid, $cat_ue_idn);
echo "Categories OK (UE id=$ueid)\n";

// =====================================================================
// 2) COHORTE DE CLASSE (contexte systeme)
// =====================================================================
$syscontext = context_system::instance();
$cohort = $DB->get_record('cohort', ['idnumber' => $classe_idnumber]);
if (!$cohort) {
    $cid = cohort_add_cohort((object) [
        'name'        => $classe_nom,
        'idnumber'    => $classe_idnumber,
        'contextid'   => $syscontext->id,
        'visible'     => 1,
        'description' => 'Classe / promotion ' . $classe_nom,
    ]);
    echo "Cohorte creee (id=$cid)\n";
} else {
    $cid = (int) $cohort->id;
    echo "Cohorte deja presente (id=$cid)\n";
}

// =====================================================================
// 3) ACTIVER LA METHODE D'INSCRIPTION PAR COHORTE
// =====================================================================
$enabled = array_filter(explode(',', $CFG->enrol_plugins_enabled));
if (!in_array('cohort', $enabled, true)) {
    $enabled[] = 'cohort';
    set_config('enrol_plugins_enabled', implode(',', $enabled));
    echo "Methode d'inscription 'cohorte' activee.\n";
}

// =====================================================================
// 4) COURS (1 par matiere) + SYNCHRONISATION DE LA COHORTE (role Etudiant)
// =====================================================================
$studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
$cohortplugin  = enrol_get_plugin('cohort');

foreach ($matieres as $i => $matiere) {
    $slug  = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $matiere), 0, 8));
    $short = 'DATAIA-L1-2026-' . $slug . '-' . ($i + 1);
    $full  = $matiere . ' — L1 Data & IA — 2026';

    $course = $DB->get_record('course', ['shortname' => $short]);
    if (!$course) {
        $course = create_course((object) [
            'fullname'  => $full,
            'shortname' => $short,
            'category'  => $ueid,
            'visible'   => 1,
        ]);
        echo "Cours cree : $full\n";
    } else {
        // Reprise : le cours existe mais vit encore dans l'ancienne
        // categorie. On le range dans l'UE, contenus et inscriptions
        // suivent.
        if ((int) $course->category !== $ueid) {
            move_courses([$course->id], $ueid);
            $course = $DB->get_record('course', ['id' => $course->id]);
            echo "Cours deplace vers l'UE : $full\n";
        } else {
            echo "Cours deja present : $full\n";
        }
    }

    // Instance de synchronisation de cohorte (cohorte -> role Etudiant).
    $exists = $DB->record_exists('enrol', [
        'courseid'   => $course->id,
        'enrol'      => 'cohort',
        'customint1' => $cid,
    ]);
    if (!$exists) {
        $cohortplugin->add_instance($course, [
            'customint1' => $cid,
            'roleid'     => $studentroleid,
            'name'       => 'Classe ' . $classe_idnumber,
        ]);
        echo "  -> synchronisation cohorte ajoutee\n";
    }
}

// Lancer la synchronisation (inscrit immediatement les membres de la cohorte).
enrol_cohort_sync(new null_progress_trace());
purge_all_caches();

echo "\nOK. Pilote en place.\n";
echo "Prochaines etapes :\n";
echo " - Ajouter les etudiants a la cohorte '$classe_idnumber' (ils seront inscrits automatiquement dans les " . count($matieres) . " cours).\n";
echo " - Affecter les enseignants (role Enseignant) dans les cours qu'ils assurent.\n";

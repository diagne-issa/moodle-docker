<?php
// This file is part of the URDFS theme for Moodle.

/**
 * URDFS - Import des maquettes pédagogiques (formation initiale).
 *
 * Lit presets/maquettes/<année>.json (construit depuis « Maquettes pédagogiques
 * 26-27.xlsx » et la maquette LDIA) et, pour chaque formation :
 *   - crée ou met à jour niveau › semestre › UE (catégorie, idnumber = code UE) ;
 *   - crée ou met à jour un cours visible par élément constitutif
 *     (nom abrégé et idnumber = code EC). Une ressource répétée dans plusieurs
 *     UE d'un même semestre n'est qu'un seul cours : sa fiche liste ses UE ;
 *   - supprime les cours de démonstration restés dans la formation (cours sans
 *     code de maquette) et les catégories de démonstration devenues vides ;
 *   - masque les niveaux et semestres sans cours.
 * Il masque aussi les domaines et formations sans maquette (rien n'est
 * supprimé hors des formations importées).
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_maquettes.php [--annee=2026-2027] [--apply]
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['apply' => false, 'annee' => '2026-2027', 'supprimer-demo' => false, 'help' => false],
    ['h' => 'help']);
if ($options['help']) {
    echo "Import des maquettes pédagogiques. --apply pour exécuter, --annee=2026-2027,\n"
        . "--supprimer-demo pour supprimer les cours de démonstration (cours que l'import n'a pas créés).\n";
    exit(0);
}
$apply = !empty($options['apply']);
$deletedemo = !empty($options['supprimer-demo']);
// Cours créés par cet import : jamais considérés comme des cours de démonstration.
$imported = array_filter(array_map('intval', explode(',', (string) get_config('theme_urdfs', 'maquette_courseids'))));
\core\session\manager::set_user(get_admin());

// Domaines et formations sans maquette 2026-2027 : masqués, pas supprimés.
const URDFS_HIDE_DOMAINS = ['Agroécologie & Agro-Transformation', 'Matériaux & Fabrication Numérique'];
const URDFS_HIDE_PROGRAMMES = [
    'BUT Génie biologique parcours Sciences de l’aliment et biotechnologie (GB-SAB)',
    'Licence professionnelle Gestion et valorisation des déchets',
    'Master en Développement Agricole et Souveraineté Alimentaire (MDASA)',
    'BUT Gestion administrative et commerciale des organisations (GACO)',
    'BUT Génie mécanique et productique (GMP)',
    'BUT Génie civil – construction durable (GC-CD)',
];

$file = __DIR__ . '/../presets/maquettes/' . clean_param($options['annee'], PARAM_FILE) . '.json';
if (!is_readable($file)) {
    cli_error("Fichier introuvable : $file");
}
$data = json_decode(file_get_contents($file), true);
if (!$data || empty($data['programmes'])) {
    cli_error("Fichier illisible : $file");
}

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";
echo "Source : {$data['source']} ({$data['annee']})\n";

$root = $DB->get_record('course_categories', ['idnumber' => 'FORMATION-INITIALE'], '*', MUST_EXIST);
$stats = ['cat+' => 0, 'cat~' => 0, 'cours+' => 0, 'cours~' => 0, 'cours-' => 0, 'cat-' => 0, 'masque' => 0];

/** Catégorie sous la formation initiale, par nom (ou ancien/nouveau nom). */
function urdfs_find_under_root(stdClass $root, array $names): ?stdClass {
    global $DB;
    foreach ($names as $name) {
        foreach ($DB->get_records('course_categories', ['name' => $name]) as $c) {
            if (strpos($c->path . '/', '/' . $root->id . '/') !== false) {
                return $c;
            }
        }
    }
    return null;
}

/** Enfant direct par nom, créé au besoin. */
function urdfs_child(int $parentid, string $name, bool $apply, array &$stats): ?int {
    global $DB;
    $c = $DB->get_record('course_categories', ['parent' => $parentid, 'name' => $name], 'id', IGNORE_MULTIPLE);
    if ($c) {
        return (int) $c->id;
    }
    $stats['cat+']++;
    if (!$apply) {
        return null;
    }
    return (int) core_course_category::create(['name' => $name, 'parent' => $parentid])->id;
}

/** Texte de présentation d'un cours : codes, UE, coefficient, volumes. */
function urdfs_course_summary(array $ec, array $uenames): string {
    $h = function (string $label, $v) {
        return $v === null || $v === '' ? '' : '<li><strong>' . s($label) . ' :</strong> ' . $v . '</li>';
    };
    $vol = [];
    foreach (['cm' => 'CM', 'td' => 'TD', 'tp' => 'TP', 'tpe' => 'TPE', 'sae' => 'Projet SAÉ', 'stage' => 'Stage'] as $k => $l) {
        if (!empty($ec[$k])) {
            $vol[] = $l . ' ' . $ec[$k] . ' h';
        }
    }
    $ues = array_map(fn($code) => s($code . (isset($uenames[$code]) ? ' – ' . $uenames[$code] : '')), $ec['ues']);
    $html = '<ul class="urdfs-ec-fiche">'
        . $h('Code', s(implode(', ', $ec['codes'] ?? [$ec['code']])))
        . $h(count($ues) > 1 ? 'Unités d’enseignement (note reportée dans chacune)' : 'Unité d’enseignement',
            implode('<br>', $ues))
        . $h('Coefficient', isset($ec['coef']) ? s((string) $ec['coef']) : null)
        . $h('Volume horaire', $vol ? s(implode(' · ', $vol)) : null)
        . $h('Volume total', !empty($ec['vht']) ? s($ec['vht'] . ' h') : null)
        . '</ul>';
    if (!empty($ec['parts'])) {
        $html .= '<p><strong>Contenu :</strong></p><ul>'
            . implode('', array_map(fn($p) => '<li>' . s($p) . '</li>', $ec['parts'])) . '</ul>';
    }
    return $html;
}

/** Nombre de cours d'une catégorie et de ses sous-catégories. */
function urdfs_count(int $catid): int {
    global $DB;
    $path = $DB->get_field('course_categories', 'path', ['id' => $catid]);
    return (int) $DB->count_records_sql(
        "SELECT COUNT(co.id) FROM {course} co JOIN {course_categories} cc ON cc.id = co.category
          WHERE cc.path = :p OR " . $DB->sql_like('cc.path', ':pl'), ['p' => $path, 'pl' => $path . '/%']);
}

foreach ($data['programmes'] as $p) {
    $prog = urdfs_find_under_root($root, array_filter([$p['name'], $p['rename'] ?? null]));
    if (!$prog) {
        echo "!! Formation introuvable : {$p['name']}\n";
        continue;
    }
    echo "\n### " . ($p['rename'] ?? $p['name']) . " (catégorie {$prog->id})\n";
    if (!empty($p['rename']) && $prog->name !== $p['rename']) {
        echo "  renommée « {$p['rename']} »\n";
        $stats['cat~']++;
        if ($apply) {
            core_course_category::get($prog->id)->update(['name' => $p['rename']]);
        }
    }
    if (!$prog->visible) {
        echo "  rendue visible\n";
        if ($apply) {
            core_course_category::get($prog->id)->show();
        }
    }

    $keepcourses = [];
    $keepcats = [];
    foreach ($p['levels'] as $lv) {
        $levelid = urdfs_child((int) $prog->id, $lv['name'], $apply, $stats);
        $keepcats[] = $levelid;
        foreach ($lv['semestres'] as $sem) {
            $semid = $levelid ? urdfs_child($levelid, $sem['name'], $apply, $stats) : null;
            $keepcats[] = $semid;
            $uenames = array_column($sem['ues'], 'name', 'code');
            $ncours = 0;
            foreach ($sem['ues'] as $ue) {
                $desc = ($ue['credits'] !== null ? '<p><strong>Crédits :</strong> ' . s((string) $ue['credits']) . ' ECTS</p>' : '')
                    . ($ue['description'] !== '' ? '<p>' . s($ue['description']) . '</p>' : '');
                $uename = $ue['code'] . ' – ' . $ue['name'];
                $uecat = $DB->get_record('course_categories', ['idnumber' => $ue['code']]);
                if ($uecat) {
                    if ($uecat->name !== $uename || $uecat->parent != $semid || $uecat->description !== $desc) {
                        $stats['cat~']++;
                        if ($apply) {
                            $cat = core_course_category::get($uecat->id);
                            $cat->update(['name' => $uename, 'description' => $desc, 'descriptionformat' => FORMAT_HTML]);
                            if ($uecat->parent != $semid) {
                                $cat->change_parent($semid);
                            }
                        }
                    }
                    $ueid = (int) $uecat->id;
                } else {
                    $stats['cat+']++;
                    $ueid = $apply && $semid ? (int) core_course_category::create(['name' => $uename, 'parent' => $semid,
                        'idnumber' => $ue['code'], 'description' => $desc, 'descriptionformat' => FORMAT_HTML])->id : null;
                }
                $keepcats[] = $ueid;

                foreach ($ue['ecs'] as $ec) {
                    $ncours++;
                    $summary = urdfs_course_summary($ec, $uenames);
                    $course = $DB->get_record('course', ['idnumber' => $ec['code']]);
                    if (!$course && $DB->record_exists('course', ['shortname' => $ec['code']])) {
                        $course = $DB->get_record('course', ['shortname' => $ec['code']]);
                    }
                    if ($course && $deletedemo && !in_array((int) $course->id, $imported, true)) {
                        // Cours de démonstration portant déjà le code : supprimé plus bas, recréé vide.
                        $course = null;
                    }
                    if ($course) {
                        $keepcourses[] = (int) $course->id;
                        if ($course->fullname !== $ec['name'] || $course->category != $ueid || $course->summary !== $summary
                                || $course->idnumber !== $ec['code'] || !$course->visible) {
                            $stats['cours~']++;
                            if ($apply) {
                                update_course((object) ['id' => $course->id, 'fullname' => $ec['name'], 'category' => $ueid,
                                    'idnumber' => $ec['code'], 'summary' => $summary, 'summaryformat' => FORMAT_HTML,
                                    'visible' => 1]);
                            }
                        }
                        continue;
                    }
                    $stats['cours+']++;
                    if ($apply && $ueid && $deletedemo) {
                        foreach ($DB->get_records_select('course', 'idnumber = ? OR shortname = ?', [$ec['code'], $ec['code']]) as $old) {
                            if (!in_array((int) $old->id, $imported, true)) {
                                echo "  - cours de démonstration supprimé : {$old->shortname} « {$old->fullname} »\n";
                                $stats['cours-']++;
                                delete_course($old->id, false);
                            }
                        }
                    }
                    if ($apply && $ueid) {
                        $new = create_course((object) [
                            'category' => $ueid, 'fullname' => $ec['name'], 'shortname' => $ec['code'],
                            'idnumber' => $ec['code'], 'summary' => $summary, 'summaryformat' => FORMAT_HTML,
                            'visible' => 1, 'format' => 'topics', 'numsections' => 4,
                        ]);
                        $keepcourses[] = (int) $new->id;
                        $imported[] = (int) $new->id;
                        set_config('maquette_courseids', implode(',', array_unique($imported)), 'theme_urdfs');
                    }
                }
            }
            echo "  {$lv['name']} › {$sem['name']} : " . count($sem['ues']) . " UE, $ncours cours\n";
        }
    }

    // Cours de démonstration : dans la formation, mais sans code de maquette.
    $path = $DB->get_field('course_categories', 'path', ['id' => $prog->id]);
    $demo = $DB->get_records_sql(
        "SELECT co.id, co.fullname, co.shortname FROM {course} co JOIN {course_categories} cc ON cc.id = co.category
          WHERE cc.path = :p OR " . $DB->sql_like('cc.path', ':pl'), ['p' => $path, 'pl' => $path . '/%']);
    foreach ($demo as $c) {
        if (in_array((int) $c->id, $keepcourses, true)) {
            continue;
        }
        if (!$deletedemo) {
            echo "  ? cours hors maquette (gardé ; --supprimer-demo pour le supprimer) : {$c->shortname} « {$c->fullname} »\n";
            continue;
        }
        echo "  - cours de démonstration supprimé : {$c->shortname} « {$c->fullname} »\n";
        $stats['cours-']++;
        if ($apply) {
            delete_course($c->id, false);
        }
    }

    // Catégories de démonstration (UE sans code de maquette) devenues vides.
    $keepcats = array_filter($keepcats);
    foreach ($DB->get_records_select('course_categories', $DB->sql_like('path', ':pl') . ' AND depth >= 6',
            ['pl' => $path . '/%'], 'depth DESC') as $cc) {
        if (in_array((int) $cc->id, $keepcats, true) || !empty($cc->idnumber)) {
            continue;
        }
        $left = $apply ? urdfs_count((int) $cc->id) : 0;
        if ($left === 0 && !$DB->record_exists('course_categories', ['parent' => $cc->id])) {
            echo "  - catégorie de démonstration supprimée : {$cc->name}\n";
            $stats['cat-']++;
            if ($apply) {
                $DB->delete_records('course_request', ['category' => $cc->id]);
                core_course_category::get($cc->id, MUST_EXIST, true)->delete_full(false);
            }
        }
    }

    // Niveaux et semestres sans cours : masqués.
    foreach ($DB->get_records_select('course_categories', $DB->sql_like('path', ':pl') . ' AND depth IN (4, 5)',
            ['pl' => $path . '/%'], 'path') as $cc) {
        $n = $apply ? urdfs_count((int) $cc->id) : (in_array((int) $cc->id, $keepcats, true) ? 1 : urdfs_count((int) $cc->id));
        if ($n === 0 && $cc->visible) {
            echo "  ~ masqué (vide) : {$cc->name}\n";
            $stats['masque']++;
            if ($apply) {
                core_course_category::get($cc->id, MUST_EXIST, true)->hide();
            }
        }
    }
}

// Domaines et formations sans maquette.
echo "\n### Sans maquette 2026-2027\n";
foreach (array_merge(URDFS_HIDE_DOMAINS, URDFS_HIDE_PROGRAMMES) as $name) {
    $c = urdfs_find_under_root($root, [$name]);
    if (!$c) {
        echo "  (introuvable) $name\n";
        continue;
    }
    if ($c->visible) {
        echo "  ~ masqué : $name\n";
        $stats['masque']++;
        if ($apply) {
            core_course_category::get($c->id, MUST_EXIST, true)->hide();
        }
    }
}

echo "\nBilan : " . $stats['cat+'] . " catégories créées, " . $stats['cat~'] . " mises à jour, "
    . $stats['cours+'] . " cours créés, " . $stats['cours~'] . " mis à jour, " . $stats['cours-']
    . " cours de démonstration supprimés, " . $stats['cat-'] . " catégories de démonstration supprimées, "
    . $stats['masque'] . " catégories masquées.\n";
echo $apply ? "Terminé.\n" : "Simulation terminée. Relancez avec --apply.\n";

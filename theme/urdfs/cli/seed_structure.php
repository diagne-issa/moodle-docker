<?php
/**
 * URDFS - cree la structure de categories (exemple) et y range les cours existants.
 *
 *   Espace > Cluster > Programme > Niveau > Semestre > UE > EC (= cours)
 *
 * Les clusters et les programmes reprennent l'offre publiee sur le site de
 * l'universite (main-website, API /clusters/<slug>/programs/), avec les memes
 * intitules. Un programme deja present ailleurs dans l'espace (ancien
 * cluster, ancien nom) est DEPLACE et renomme avec ses cours, jamais
 * duplique. Les anciens clusters devenus vides sont supprimes.
 *
 * Par defaut : SIMULATION (n'ecrit rien). Ajouter --apply pour executer.
 * Idempotent : relancer le script ne cree jamais de doublon.
 *
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/seed_structure.php
 *   docker compose exec -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/seed_structure.php --apply
 *
 * @package    theme_urdfs
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options, $unrecognized] = cli_get_params(['apply' => false, 'help' => false], ['a' => 'apply']);
$apply = !empty($options['apply']);

\core\session\manager::set_user(get_admin());

echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

// ---------------------------------------------------------------------
// Fonctions
// ---------------------------------------------------------------------

/** Cree (ou retrouve) une categorie. Retourne son id, ou null en simulation. */
function urdfs_ensure(string $name, ?int $parent, ?string $idn, bool $apply, int $depth): ?int {
    global $DB;
    $pad = str_repeat('  ', $depth);
    if ($parent !== null) {
        $rec = null;
        if ($idn) {
            $rec = $DB->get_record('course_categories', ['idnumber' => $idn], '*', IGNORE_MULTIPLE);
        }
        if (!$rec) {
            $rec = $DB->get_record('course_categories', ['name' => $name, 'parent' => $parent], '*', IGNORE_MULTIPLE);
        }
        if ($rec) {
            echo "{$pad}= {$name} (existe)\n";
            return (int)$rec->id;
        }
    }
    echo "{$pad}+ {$name} (a creer)\n";
    if (!$apply || $parent === null) {
        return null;
    }
    $data = ['name' => $name, 'parent' => $parent];
    if ($idn) {
        $data['idnumber'] = $idn;
    }
    return (int)\core_course_category::create($data)->id;
}

/** Cree recursivement un arbre name => enfants. */
function urdfs_build(array $tree, ?int $parent, bool $apply, int $depth): void {
    foreach ($tree as $name => $children) {
        $id = urdfs_ensure((string)$name, $parent, null, $apply, $depth);
        urdfs_build($children, $id, $apply, $depth + 1);
    }
}

/** Retrouve l'id d'une categorie a partir de son chemin de noms. */
function urdfs_find_path(array $names): ?int {
    global $DB;
    $parent = 0;
    foreach ($names as $n) {
        $id = $DB->get_field('course_categories', 'id', ['name' => $n, 'parent' => $parent], IGNORE_MULTIPLE);
        if (!$id) {
            return null;
        }
        $parent = (int)$id;
    }
    return $parent;
}

/** Toutes les categories sous $rootid (ids), racine exclue. */
function urdfs_subtree(int $rootid): array {
    global $DB;
    $path = $DB->get_field('course_categories', 'path', ['id' => $rootid]);
    return $path ? $DB->get_records_select('course_categories', $DB->sql_like('path', ':p'),
        ['p' => $path . '/%'], 'depth ASC', 'id, name, parent, description') : [];
}

/**
 * Cree, retrouve, deplace ou renomme un programme. Il est cherche par son nom
 * (ou un ancien nom) dans tout l'espace : s'il est rattache a un autre
 * cluster, il est deplace sous $parent avec ses niveaux et ses cours.
 */
function urdfs_programme(array $spec, ?int $parent, ?int $rootid, bool $apply): ?int {
    [$name, , $desc, $aliases] = $spec + [3 => []];
    $found = null;
    if ($rootid) {
        $names = array_merge([$name], $aliases);
        foreach (urdfs_subtree($rootid) as $c) {
            if (in_array($c->name, $names, true)) {
                $found = $c;
                break;
            }
        }
    }
    if (!$found) {
        if ($parent === null) {
            echo "    + {$name} (a creer)\n";
            return null;
        }
        $id = urdfs_ensure($name, $parent, null, $apply, 2);
        $found = $id ? (object)['id' => $id, 'name' => $name, 'parent' => $parent, 'description' => ''] : null;
        if (!$found) {
            return null;
        }
    } else {
        $what = [];
        if ($found->name !== $name) {
            $what[] = "renomme depuis « {$found->name} »";
        }
        if ($parent !== null && (int)$found->parent !== $parent) {
            $what[] = 'deplace sous ce cluster';
        }
        echo "    = {$name}" . ($what ? ' (' . implode(', ', $what) . ')' : ' (existe)') . "\n";
        if ($apply && $what) {
            $cat = \core_course_category::get((int)$found->id, MUST_EXIST, true);
            if ($found->name !== $name) {
                $cat->update(['name' => $name]);
            }
            if ($parent !== null && (int)$found->parent !== $parent) {
                $cat->change_parent($parent);
            }
        }
    }
    // Presentation reprise du site, seulement si la description est vide :
    // une description saisie a la main n'est jamais ecrasee.
    if ($apply && $desc !== '' && trim(strip_tags((string)$found->description)) === '') {
        \core_course_category::get((int)$found->id, MUST_EXIST, true)
            ->update(['description' => '<p>' . s($desc) . '</p>', 'descriptionformat' => FORMAT_HTML]);
    }
    return (int)$found->id;
}

// ---------------------------------------------------------------------
// Offre de formation (source : site de l'universite, octobre 2026)
//   [intitule, niveaux, presentation, anciens noms]
// ---------------------------------------------------------------------
$sem = fn(int $a): array => ['S' . $a => [], 'S' . ($a + 1) => []];
$but = fn(): array => ['BUT 1' => $sem(1), 'BUT 2' => $sem(3), 'BUT 3' => $sem(5)];
$lic = fn(): array => ['L1' => $sem(1), 'L2' => $sem(3), 'L3' => $sem(5)];
$mas = fn(): array => ['M1' => $sem(1), 'M2' => $sem(3)];
$cert = fn(): array => []; // Certificat : pas de niveau, les cours vont directement dedans.

$mlt = $but();
$mlt['BUT 1']['S1'] = ['UE1 Logistique et transport' => []];
$ldia = $lic();
$ldia['L1']['S1'] = ['UE1 Informatique' => [], 'UE2 Mathématiques' => []];

$IAD  = 'Intelligence Artificielle & Données';
$SGB  = 'Santé Globale & Biotechnologie';
$AGRO = 'Agroécologie & Agro-Transformation';
$MFN  = 'Matériaux & Fabrication Numérique';
$ISM  = 'Industrie & Systèmes Manufacturiers';
$EIT  = 'Écosystèmes Entrepreneuriaux & Innovation Territoriale';

// Presentation de chaque domaine, reprise du site (API /clusters/<slug>/).
$domaindesc = [
    $IAD  => 'Développement et usage de solutions d’IA et d’analyse de données pour améliorer la prise de décision, optimiser les processus et créer de nouveaux services dans l’industrie, l’agriculture, la santé et l’action publique.',
    $SGB  => 'Approches innovantes pour améliorer la prévention, le diagnostic et la prise en charge de la santé. Biotechnologies, santé numérique et solutions adaptées aux contextes locaux et à la souveraineté sanitaire.',
    $AGRO => 'Renforcement de la durabilité, productivité et résilience des systèmes agricoles. De la production à la transformation, en intégrant innovation technologique et création de valeur locale.',
    $MFN  => 'Conception, prototypage et fabrication de produits à l’aide de nouveaux matériaux et d’outils numériques, soutenant l’innovation industrielle, la construction et le développement de solutions locales.',
    $ISM  => 'Optimisation des systèmes de production, maintenance et logistique. Automatisation, robotique, industrialisation durable et modernisation des filières productives.',
    $EIT  => 'Stimulation de l’entrepreneuriat, de l’innovation et de la création d’emplois à l’échelle des territoires. Articulation entre recherche, formation, entreprises et acteurs publics pour le développement économique local.',
];

$initiales = [
    $IAD => [
        ['Licence professionnelle Data & IA', $ldia,
            'Formation pluridisciplinaire alliant mathématiques, informatique et IA pour les métiers de la donnée.'],
        ['BUT Réseaux et Télécommunications (R&T)', $but(),
            'Formation LP/BUT en réseaux et télécommunications, double diplôme France-Sénégal.'],
    ],
    $SGB => [
        ['BUT Génie biologique parcours Biologie médicale et biotechnologie', $but(),
            'BUT Génie Biologique parcours Biologie Médicale et Biotechnologie (BMB), formation de niveau licence (bac+3) avec double diplôme BUT (France) et licence professionnelle (Sénégal).',
            ['BUT Génie Biologique, parcours Biologie Médicale et Biotechnologie (GB-BMB)', 'BUT GB-BMB']],
    ],
    $AGRO => [
        ['BUT Génie biologique parcours Sciences de l’aliment et biotechnologie (GB-SAB)', $but(),
            'Parcours Sciences de l’aliment et biotechnologie du BUT Génie biologique, double diplôme France-Sénégal.'],
        ['Licence professionnelle Gestion et valorisation des déchets', $lic(),
            'Licence professionnelle dédiée à la gestion et à la valorisation des déchets.'],
        ['Master en Développement Agricole et Souveraineté Alimentaire (MDASA)', $mas(),
            'Master formant aux enjeux de développement agricole et de souveraineté alimentaire.'],
    ],
    $MFN => [
        ['BUT Génie civil – construction durable (GC-CD)', $but(),
            'Formation LP/BUT en génie civil orientée construction durable, double diplôme France-Sénégal.'],
    ],
    $ISM => [
        ['BUT Génie Industriel et Maintenance (GIM)', $but(),
            'Formation technologique de niveau licence (bac+3) en génie industriel et maintenance, avec double diplôme BUT (France) et licence professionnelle (Sénégal).',
            ['BUT GIM']],
        ['BUT Génie mécanique et productique (GMP)', $but(),
            'Formation LP/BUT en conception et production mécanique, avec double diplôme France-Sénégal.'],
    ],
    $EIT => [
        ['BUT Management de la Logistique et des Transports (MLT)', $mlt,
            'Formation technologique de niveau licence (bac+3) en logistique et transport, avec double diplôme BUT (France) et licence professionnelle (Sénégal).',
            ['BUT MLT']],
        ['BUT Gestion administrative et commerciale des organisations (GACO)', $but(),
            'Formation LP/BUT en gestion administrative et commerciale des organisations, double diplôme France-Sénégal.'],
    ],
];

$certificats = [
    $SGB => [
        ['Executive Certificate Techniques de Maintenance Médicale (ECT2M)', $cert(),
            'Certificat exécutif en maintenance biomédicale pour techniciens et ingénieurs en poste : gestion et maintenance des dispositifs médicaux (en partenariat avec l’UTC).'],
        ['Certificat en bioproduction', $cert(), 'Certificat professionnel en bioproduction.'],
    ],
];

// Formations continues : le Master Innovation en soin et Recherche clinique
// (M2RIS, MISRC) s'adresse aux professionnels de santé en poste.
$continues = [
    $SGB => [
        ['Master Innovation en soin et Recherche clinique', $mas(),
            'Master centré sur l’innovation en soin et la recherche clinique.'],
    ],
];

$roots = [
    ['Formations initiales', 'FORMATION-INITIALE', $initiales],
    ['Formations continues', 'FORMATION-CONTINUE', $continues],
    ['Certificats',          'CERTIFICATS',        $certificats],
];

echo "\n-- Structure --\n";
foreach ($roots as [$name, $idn, $clusters]) {
    $rootid = urdfs_ensure($name, 0, $idn, $apply, 0);
    foreach ($clusters as $cluster => $programmes) {
        $cid = $rootid ? urdfs_ensure($cluster, $rootid, null, $apply, 1) : null;
        if (!$rootid) {
            echo "  + {$cluster} (a creer)\n";
        }
        // Meme regle que pour les programmes : jamais d'ecrasement.
        if ($apply && $cid && isset($domaindesc[$cluster])) {
            $dc = \core_course_category::get($cid, MUST_EXIST, true);
            if (trim(strip_tags((string)$dc->description)) === '') {
                $dc->update(['description' => '<p>' . s($domaindesc[$cluster]) . '</p>',
                    'descriptionformat' => FORMAT_HTML]);
            }
        }
        foreach ($programmes as $spec) {
            $pid = urdfs_programme($spec, $cid, $rootid, $apply);
            urdfs_build($spec[1], $pid, $apply, 3);
        }
    }

    // Anciens clusters (absents de l'offre) : supprimes s'ils sont vides.
    if ($rootid) {
        foreach (\core_course_category::get($rootid, MUST_EXIST, true)->get_children() as $c) {
            if (array_key_exists($c->name, $clusters)) {
                continue;
            }
            $n = $c->get_courses_count(['recursive' => true]);
            if ($n > 0) {
                echo "  ! {$c->name} : ancien cluster, CONSERVE ({$n} cours dedans)\n";
            } else {
                echo "  - {$c->name} : ancien cluster vide -> suppression\n";
                if ($apply) {
                    $c->delete_full(false);
                }
            }
        }
    }
}

// ---------------------------------------------------------------------
// Rangement des cours existants (par debut de titre)
// ---------------------------------------------------------------------
$ldiapath = ['Formations initiales', $IAD, 'Licence professionnelle Data & IA', 'L1', 'S1'];
$mltpath  = ['Formations initiales', $EIT, 'BUT Management de la Logistique et des Transports (MLT)', 'BUT 1', 'S1'];

$moves = [
    [array_merge($ldiapath, ['UE1 Informatique']),
        ['Algorithmique%', 'Programmation%', 'Introduction aux bases de donn%']],
    [array_merge($ldiapath, ['UE2 Mathématiques']),
        ['Mathématiques pour l%']],
    [array_merge($mltpath, ['UE1 Logistique et transport']),
        ['Transport routier%', 'Géographie des échanges%', 'Étude de l%', 'Entrepôts et plateformes%', 'Logistique globale%']],
];

echo "\n-- Cours --\n";
foreach ($moves as [$path, $patterns]) {
    $target = urdfs_find_path($path);
    foreach ($patterns as $pattern) {
        $sql = $DB->sql_like('fullname', ':p', false, false) . ' AND id <> :site';
        $courses = $DB->get_records_select('course', $sql, ['p' => $pattern, 'site' => SITEID], '', 'id, fullname, category');
        foreach ($courses as $c) {
            echo "  {$c->fullname}  ->  " . implode(' > ', array_slice($path, 1)) . "\n";
            if ($apply && $target && (int)$c->category !== $target) {
                move_courses([$c->id], $target);
            }
        }
    }
}

// ---------------------------------------------------------------------
// Nettoyage de l'ancienne structure (2026-2027), seulement si vide de cours
// ---------------------------------------------------------------------
echo "\n-- Ancienne structure --\n";
$old = $DB->get_record('course_categories', ['name' => '2026-2027', 'parent' => 0], '*', IGNORE_MULTIPLE);
if (!$old) {
    echo "  (aucune categorie « 2026-2027 »)\n";
} else {
    $ids = $DB->get_fieldset_select('course_categories', 'id', 'path = ? OR path LIKE ?', [$old->path, $old->path . '/%']);
    [$insql, $inparams] = $DB->get_in_or_equal($ids);
    $left = $DB->count_records_select('course', "category $insql", $inparams);
    if ($left > 0) {
        echo "  CONSERVEE : il reste {$left} cours dedans (rangez-les a la main).\n";
    } else {
        echo "  « 2026-2027 » est vide -> suppression\n";
        if ($apply) {
            \core_course_category::get((int)$old->id, MUST_EXIST, true)->delete_full(false);
        }
    }
}

echo $apply ? "\nTermine. Videz le cache : php admin/cli/purge_caches.php\n"
            : "\nSimulation terminee. Relancez avec --apply.\n";
<?php
/**
 * URDFS - Mise en place de TOUTE l'offre de formation.
 *
 * Arborescence validee :
 *   Annee scolaire > Cycle > Niveau > Formation > UE > Cours
 *
 * Exemple :
 *   2026-2027
 *     └─ LICENCE
 *          ├─ L1
 *          │    ├─ Licence Data & IA        (cohorte L1-DATA-2026)
 *          │    │    └─ UE1 ...             (creees par le technopedagogue)
 *          │    └─ LP/BUT MLT               (cohorte L1-MLT-2026)
 *          ├─ L2
 *          └─ L3
 *     └─ MASTER      > M1, M2 > Formation
 *     └─ CERTIFICATIONS      > Formation    (pas de niveau)
 *
 * Le script s'arrete a la FORMATION. Les UE et les cours sont crees par les
 * technopedagogues, a partir de la maquette pedagogique : elles varient d'une
 * formation a l'autre et changent d'une annee sur l'autre.
 * Pour qu'une UE soit creee automatiquement, ajouter une cle 'ue' a la
 * formation concernee (voir l'exemple commente plus bas).
 *
 * Idempotent : relançable sans creer de doublon. Une categorie deja presente
 * sous un autre parent est DEPLACEE, avec ses cours, et non dupliquee.
 *
 * Lancement (depuis moodle-docker/) :
 *   cat scripts/setup_offre_formation.php | docker compose exec -T -u www-data moodle php
 *
 * Pour supprimer en plus les categories de l'ancienne arborescence devenues
 * vides :
 *   cat scripts/setup_offre_formation.php | \
 *     docker compose exec -T -e SUPPRIMER_ANCIENNES=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

// Les deplacements et suppressions de categories sont soumis a capability.
\core\session\manager::set_user(get_admin());

$annee     = '2026-2027';
$anneecode = '2026';

// =====================================================================
// OFFRE DE FORMATION (source : Presentation de l'offre de formation)
//   'code'    -> sert aux identifiants de categories et de cohortes
//   'niveaux' -> [] pour les certificats (session unique, pas de niveau)
//   'ue'      -> optionnel. Si absent, les UE sont creees a la main.
//                Exemple :
//                  'ue' => ['UE1 Fondamentaux', 'UE2 Outils numeriques'],
// =====================================================================
$offre = [
    'LICENCE' => [
        'code' => 'LIC',
        'formations' => [
            ['nom' => 'LP/BUT Génie industriel et maintenance (GIM)', 'code' => 'GIM', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Génie mécanique et productique (GMP)', 'code' => 'GMP', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Génie civil – construction durable (GC-CD)', 'code' => 'GCCD', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'Licence Data & IA', 'code' => 'DATA', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Réseaux et télécommunications (R&T)', 'code' => 'RT', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Génie Biologique – Biologie Médicale et Biotechnologie (GB-BMB)', 'code' => 'GBBMB', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Génie Biologique – Sciences de l\'Aliment et Biotechnologie (GB-SAB)', 'code' => 'GBSAB', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP Gestion et valorisation des déchets', 'code' => 'GVD', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Management de la logistique et des transports (MLT)', 'code' => 'MLT', 'niveaux' => ['L1', 'L2', 'L3']],
            ['nom' => 'LP/BUT Gestion administrative et commerciale des organisations (GACO)', 'code' => 'GACO', 'niveaux' => ['L1', 'L2', 'L3']],
        ],
    ],
    'MASTER' => [
        'code' => 'MAS',
        'formations' => [
            ['nom' => 'Master Innovation en soin et Recherche clinique', 'code' => 'MISRC', 'niveaux' => ['M1', 'M2']],
            ['nom' => 'Master Développement Agricole et Souveraineté Alimentaire (MDASA)', 'code' => 'MDASA', 'niveaux' => ['M1', 'M2']],
        ],
    ],
    'CERTIFICATIONS' => [
        'code' => 'CERT',
        'formations' => [
            ['nom' => 'Certificat Performance industrielle', 'code' => 'CPI', 'niveaux' => []],
            ['nom' => 'Certificat Maintenance', 'code' => 'CMA', 'niveaux' => []],
            ['nom' => 'Certificat Biais cognitifs et sécurité numérique', 'code' => 'CBCSN', 'niveaux' => []],
            ['nom' => 'Certificat IA as a Tool', 'code' => 'CIAT', 'niveaux' => []],
            ['nom' => 'Certificat IA as a culture', 'code' => 'CIAC', 'niveaux' => []],
            ['nom' => 'Certificat Référent IA générative', 'code' => 'CRIAG', 'niveaux' => []],
            ['nom' => 'Certificat Maintenance biomédicale', 'code' => 'CMB', 'niveaux' => []],
            ['nom' => 'Certificat Bioproduction', 'code' => 'CBP', 'niveaux' => []],
            ['nom' => 'Certificat Intelligence Technologique (CIT)', 'code' => 'CIT', 'niveaux' => []],
        ],
    ],
];

// =====================================================================
// REPRISE DE L'EXISTANT
//
// Le pilote Data & IA porte de vrais cours et de vrais etudiants. Sa
// categorie de niveau devient la categorie de formation de la nouvelle
// arborescence : les cours suivent le deplacement.
// La cle est l'ancien idnumber, la valeur le nouveau.
// =====================================================================
$reprise = [
    // Pilote cree par setup_pilote_dataia.php, dans l'une ou l'autre version.
    'NIV-DATA-IA-L1-2026' => 'AN-2026-LIC-L1-DATA',
    'NIV-DATA-L1-2026'    => 'AN-2026-LIC-L1-DATA',
];

// Prefixes des categories de l'ancienne arborescence, a retirer une fois
// vides. Motifs SQL LIKE.
$anciensmotifs = ['DOM-%', 'CYCLE-%', 'FORM-%', 'NIV-%', 'AN-%-' . $anneecode];

// =====================================================================
// FORMATIONS NON OUVERTES CETTE ANNEE
//
// Elles restent dans le catalogue mais sont MASQUEES : invisibles pour
// les etudiants et les enseignants, toujours la pour l'administration.
// On ne supprime pas, parce qu'une formation fermee une annee peut
// rouvrir la suivante, et parce qu'une suppression emporterait les
// cours et l'historique.
//
// Le masquage se propage aux sous-categories et aux cours.
// Retirer un code de cette liste et relancer le script rouvre la
// formation.
// =====================================================================
$masquees = [
    'GMP',    // LP/BUT Genie mecanique et productique
    'GCCD',   // LP/BUT Genie civil - construction durable
    'RT',     // LP/BUT Reseaux et telecommunications
    'GBSAB',  // LP/BUT Genie Biologique - Sciences de l'Aliment
    'GVD',    // LP Gestion et valorisation des dechets
    'GACO',   // LP/BUT Gestion administrative et commerciale
];

// Rempli pendant la construction : code de formation -> ids de categories.
$formids = [];

$nbcat = 0;
$nbcoh = 0;
$nbdep = 0;

/**
 * Cree une categorie si elle n'existe pas, la deplace si son parent a change,
 * la renomme si son intitule a change.
 * L'identite d'une categorie est son idnumber, jamais son nom.
 */
function urdfs_cat(string $name, int $parentid, string $idnumber): int {
    global $DB, $nbdep;

    if ($rec = $DB->get_record('course_categories', ['idnumber' => $idnumber])) {
        if ((int) $rec->parent !== $parentid) {
            core_course_category::get($rec->id, MUST_EXIST, true)->change_parent($parentid);
            $nbdep++;
            echo "        deplacee : $idnumber\n";
        }
        // Le catalogue est la source de verite pour les intitules.
        if ($rec->name !== $name) {
            core_course_category::get($rec->id, MUST_EXIST, true)->update(['name' => $name]);
            echo "        renommee : « $rec->name » -> « $name »\n";
        }
        return (int) $rec->id;
    }

    // Filet de securite : categorie creee a la main, sans idnumber.
    // get_records et non get_record : un doublon de nom ne doit pas faire
    // echouer le script, on adopte le plus ancien.
    $candidats = $DB->get_records('course_categories',
        ['name' => $name, 'parent' => $parentid], 'id ASC', 'id, idnumber', 0, 1);
    if ($candidats) {
        $rec = reset($candidats);
        if (empty($rec->idnumber)) {
            $DB->set_field('course_categories', 'idnumber', $idnumber, ['id' => $rec->id]);
        }
        return (int) $rec->id;
    }

    $cat = core_course_category::create([
        'name' => $name, 'parent' => $parentid, 'idnumber' => $idnumber, 'visible' => 1,
    ]);
    return (int) $cat->id;
}

/**
 * Cree une cohorte (classe) si elle n'existe pas.
 */
function urdfs_cohorte(string $name, string $idnumber): bool {
    global $DB;
    if ($DB->record_exists('cohort', ['idnumber' => $idnumber])) {
        return false;
    }
    cohort_add_cohort((object) [
        'name'        => $name,
        'idnumber'    => $idnumber,
        'contextid'   => context_system::instance()->id,
        'visible'     => 1,
        'description' => 'Classe / promotion ' . $name,
    ]);
    return true;
}

// =====================================================================
// 1. Reprise des identifiants de l'existant
// =====================================================================
foreach ($reprise as $ancien => $nouveau) {
    if (!($rec = $DB->get_record('course_categories', ['idnumber' => $ancien]))) {
        continue;
    }
    if ($DB->record_exists('course_categories', ['idnumber' => $nouveau])) {
        echo "! reprise impossible : $nouveau existe deja, $ancien laisse en l'etat.\n";
        continue;
    }
    $DB->set_field('course_categories', 'idnumber', $nouveau, ['id' => $rec->id]);
    echo "reprise : $ancien -> $nouveau\n";
}

// =====================================================================
// 2. Construction de l'arborescence
// =====================================================================
$anneeid = urdfs_cat($annee, 0, 'AN-' . $anneecode);
$nbcat++;
echo "\n# $annee\n";

foreach ($offre as $cycle => $c) {
    $prefixe = 'AN-' . $anneecode . '-' . $c['code'];
    $cycleid = urdfs_cat($cycle, $anneeid, $prefixe);
    $nbcat++;
    echo "\n== $cycle\n";

    foreach ($c['formations'] as $f) {

        // --- Certificat : pas de niveau, la formation est sous le cycle.
        if (empty($f['niveaux'])) {
            $formid = urdfs_cat($f['nom'], $cycleid, $prefixe . '-' . $f['code']);
            $formids[$f['code']][] = $formid;
            $nbcat++;
            echo "   - " . $f['nom'] . "\n";

            $cohidn = 'CERT-' . $f['code'] . '-' . $anneecode;
            if (urdfs_cohorte($f['nom'] . ' · ' . $annee, $cohidn)) {
                $nbcoh++;
                echo "        cohorte : $cohidn\n";
            }

            foreach (($f['ue'] ?? []) as $i => $ue) {
                urdfs_cat($ue, $formid, $prefixe . '-' . $f['code'] . '-UE' . ($i + 1));
                $nbcat++;
            }
            continue;
        }

        // --- Licence, master : le niveau porte la formation.
        foreach ($f['niveaux'] as $niv) {
            $nivid   = urdfs_cat($niv, $cycleid, $prefixe . '-' . $niv);
            $formid  = urdfs_cat($f['nom'], $nivid, $prefixe . '-' . $niv . '-' . $f['code']);
            $formids[$f['code']][] = $formid;
            $nbcat  += 2;
            echo "   - $niv / " . $f['nom'] . "\n";

            $cohidn = $niv . '-' . $f['code'] . '-' . $anneecode;
            if (urdfs_cohorte($niv . ' ' . $f['code'] . ' · ' . $annee, $cohidn)) {
                $nbcoh++;
                echo "        cohorte : $cohidn\n";
            }

            foreach (($f['ue'] ?? []) as $i => $ue) {
                urdfs_cat($ue, $formid, $prefixe . '-' . $niv . '-' . $f['code'] . '-UE' . ($i + 1));
                $nbcat++;
            }
        }
    }
}

// =====================================================================
// 2 bis. Visibilite des formations
//    Masquer une categorie masque aussi ses sous-categories et ses
//    cours. La rendre visible restaure l'etat anterieur, cours compris.
// =====================================================================
echo "\n== Visibilite des formations\n";
$nbmasq = 0;
$nbouv  = 0;

foreach ($formids as $code => $ids) {
    $doitmasquer = in_array($code, $masquees, true);

    foreach ($ids as $id) {
        $rec = $DB->get_record('course_categories', ['id' => $id], 'id, name, visible');
        if (!$rec) {
            continue;
        }
        $estvisible = ((int) $rec->visible === 1);

        if ($doitmasquer && $estvisible) {
            core_course_category::get($id, MUST_EXIST, true)->hide();
            $nbmasq++;
            echo "   masquee : $code (" . $rec->name . ")\n";
        } else if (!$doitmasquer && !$estvisible) {
            core_course_category::get($id, MUST_EXIST, true)->show();
            $nbouv++;
            echo "   rouverte : $code (" . $rec->name . ")\n";
        }
    }
}

if ($nbmasq === 0 && $nbouv === 0) {
    echo "   - rien a changer.\n";
}
echo "   " . count($masquees) . " formation(s) fermees cette annee, " .
     "modifiables via \$masquees en tete de ce script.\n";

// =====================================================================
// 3. Categories de l'ancienne arborescence
//    On ne supprime rien sans SUPPRIMER_ANCIENNES=1, et jamais une
//    categorie qui contient encore un cours ou une sous-categorie.
//    Les plus profondes d'abord, pour vider les branches par le bas.
// =====================================================================
$supprimer = getenv('SUPPRIMER_ANCIENNES') === '1';

echo "\n== Ancienne arborescence\n";
$restantes = 0;

$insql  = '';
$params = [];
foreach ($anciensmotifs as $i => $motif) {
    $insql .= ($i ? ' OR ' : '') . $DB->sql_like('idnumber', ':m' . $i);
    $params['m' . $i] = $motif;
}
$anciennes = $DB->get_records_sql(
    "SELECT id, name, idnumber, depth FROM {course_categories}
      WHERE ($insql) ORDER BY depth DESC, id DESC", $params);

foreach ($anciennes as $rec) {
    $nbenfants = $DB->count_records('course_categories', ['parent' => $rec->id]);
    $nbcours   = $DB->count_records('course', ['category' => $rec->id]);

    if ($nbenfants > 0 || $nbcours > 0) {
        echo "   ! $rec->idnumber ($rec->name) : $nbenfants sous-categorie(s), $nbcours cours. Conservee.\n";
        $restantes++;
        continue;
    }

    // Signaler les roles attribues ici : ils seront perdus.
    if ($ctx = context_coursecat::instance($rec->id, IGNORE_MISSING)) {
        $roles = $DB->get_records_sql(
            "SELECT ra.id, r.shortname, ra.userid
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.contextid = ?", [$ctx->id]);
        foreach ($roles as $ra) {
            echo "   ! role « $ra->shortname » attribue a l'utilisateur $ra->userid sur $rec->idnumber : a reattribuer.\n";
        }
    }

    if (!$supprimer) {
        echo "   - $rec->idnumber ($rec->name) : vide, prete a supprimer.\n";
        $restantes++;
        continue;
    }

    core_course_category::get($rec->id, MUST_EXIST, true)->delete_full(false);
    echo "   x $rec->idnumber ($rec->name) : supprimee.\n";
}

if ($restantes > 0 && !$supprimer) {
    echo "\n   Pour les supprimer, relancer avec -e SUPPRIMER_ANCIENNES=1\n";
    echo "   Les branches profondes se vident par le bas : deux passages\n";
    echo "   peuvent etre necessaires.\n";
}

purge_all_caches();

echo "\n=========================================\n";
// $nbcat compte les passages, pas les categories distinctes : une categorie
// de niveau est verifiee une fois par formation qu'elle contient.
echo "Termine. Verifications : $nbcat | Deplacements : $nbdep | Cohortes creees : $nbcoh\n";
echo "Arborescence attendue : 52 categories, 43 cohortes.\n";
echo "Etape suivante, pour les technopedagogues : creer les UE dans la\n";
echo "categorie de la formation, puis les cours dans la categorie de l'UE.\n";

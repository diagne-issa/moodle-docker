<?php
/**
 * URDFS - Diagnostic et reparation apres migration de l'arborescence.
 *
 * Cherche tout ce qui pointe encore sur une categorie supprimee :
 *   - reglages globaux (defaultrequestcategory ...)
 *   - preferences utilisateur de l'ecran « Gerer cours et categories »
 *   - attributions de roles et surcharges de permissions orphelines
 *   - contextes de categorie sans categorie
 *
 * Par defaut le script ne fait que LIRE et signaler.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/verifier_apres_migration.php | docker compose exec -T -u www-data moodle php
 *
 * Pour appliquer les corrections :
 *   cat scripts/verifier_apres_migration.php | \
 *     docker compose exec -T -e APPLIQUER=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;

\core\session\manager::set_user(get_admin());

$appliquer = getenv('APPLIQUER') === '1';
$problemes = 0;

echo $appliquer ? "MODE REPARATION\n\n" : "MODE LECTURE SEULE\n\n";

// =====================================================================
// 1. L'arborescence actuelle, racine par racine
// =====================================================================
echo "== Arborescence actuelle\n";
$racines = $DB->get_records('course_categories', ['parent' => 0], 'sortorder ASC');
foreach ($racines as $r) {
    $n = $DB->count_records('course_categories', ['parent' => $r->id]);
    echo "   [$r->id] $r->name  (idnumber: $r->idnumber, $n sous-categories)\n";
}
echo "   Total categories : " . $DB->count_records('course_categories') . "\n";
echo "   Total cours      : " . ($DB->count_records('course') - 1) . "\n\n";

// =====================================================================
// 2. Reglages globaux pointant sur une categorie disparue
// =====================================================================
echo "== Reglages globaux\n";
$reglages = ['defaultrequestcategory'];
foreach ($reglages as $nom) {
    $val = get_config('moodle', $nom);
    if ($val === false || $val === null || $val === '' || $val == 0) {
        echo "   - $nom : non defini.\n";
        continue;
    }
    if ($DB->record_exists('course_categories', ['id' => $val])) {
        echo "   - $nom = $val : categorie valide.\n";
        continue;
    }
    $problemes++;
    echo "   ! $nom = $val : CETTE CATEGORIE N'EXISTE PLUS.\n";
    if ($appliquer) {
        $premiere = $DB->get_field_sql(
            'SELECT MIN(id) FROM {course_categories} WHERE parent = 0');
        set_config($nom, (int) $premiere);
        echo "     -> remis sur la categorie $premiere.\n";
    }
}
echo "\n";

// =====================================================================
// 3. Preferences utilisateur de l'ecran de gestion des categories
//    C'est la cause la plus frequente du message
//    « Categorie inconnue d'ID de categorie ... ».
// =====================================================================
echo "== Preferences « Gerer cours et categories »\n";
$prefs = $DB->get_records_sql(
    "SELECT id, userid, name, value FROM {user_preferences}
      WHERE " . $DB->sql_like('name', ':p1') . "
         OR " . $DB->sql_like('name', ':p2'),
    ['p1' => 'coursecat%', 'p2' => '%categoryid%']);

if (!$prefs) {
    echo "   - aucune.\n";
}
foreach ($prefs as $p) {
    echo "   - utilisateur $p->userid : $p->name = $p->value\n";
    $problemes++;
}
if ($prefs && $appliquer) {
    $DB->delete_records_select('user_preferences',
        $DB->sql_like('name', ':p1') . ' OR ' . $DB->sql_like('name', ':p2'),
        ['p1' => 'coursecat%', 'p2' => '%categoryid%']);
    echo "   -> preferences effacees. Chaque ecran repartira de la racine.\n";
}
echo "\n";

// =====================================================================
// 4. Attributions de roles et surcharges orphelines
// =====================================================================
echo "== Roles et permissions orphelins\n";

$orphelins = $DB->get_records_sql(
    "SELECT ra.id, ra.userid, ra.contextid, r.shortname
       FROM {role_assignments} ra
       JOIN {role} r ON r.id = ra.roleid
  LEFT JOIN {context} ctx ON ctx.id = ra.contextid
      WHERE ctx.id IS NULL");
foreach ($orphelins as $o) {
    $problemes++;
    echo "   ! attribution « $o->shortname » utilisateur $o->userid sur un contexte disparu.\n";
}

// Attributions sur un contexte de categorie dont la categorie n'existe plus.
$perdus = $DB->get_records_sql(
    "SELECT ra.id, ra.userid, ra.contextid, r.shortname, ctx.instanceid
       FROM {role_assignments} ra
       JOIN {role} r ON r.id = ra.roleid
       JOIN {context} ctx ON ctx.id = ra.contextid
  LEFT JOIN {course_categories} cc ON cc.id = ctx.instanceid
      WHERE ctx.contextlevel = ? AND cc.id IS NULL", [CONTEXT_COURSECAT]);
foreach ($perdus as $o) {
    $problemes++;
    echo "   ! attribution « $o->shortname » utilisateur $o->userid sur la categorie $o->instanceid, disparue.\n";
    echo "     A refaire a la main sur la nouvelle arborescence.\n";
}

if (!$orphelins && !$perdus) {
    echo "   - aucune attribution perdue.\n";
}

// Qui porte quel role, pour verification a l'oeil.
echo "\n   Attributions en place :\n";
$actuelles = $DB->get_records_sql(
    "SELECT ra.id, u.username, r.shortname, ctx.contextlevel, ctx.instanceid
       FROM {role_assignments} ra
       JOIN {role} r ON r.id = ra.roleid
       JOIN {user} u ON u.id = ra.userid
       JOIN {context} ctx ON ctx.id = ra.contextid
      WHERE ctx.contextlevel IN (?, ?)
   ORDER BY r.shortname, u.username", [CONTEXT_SYSTEM, CONTEXT_COURSECAT]);
foreach ($actuelles as $a) {
    $ou = ($a->contextlevel == CONTEXT_SYSTEM)
        ? 'systeme'
        : 'categorie ' . $a->instanceid . ' ('
          . ($DB->get_field('course_categories', 'name', ['id' => $a->instanceid]) ?: '?') . ')';
    echo "     $a->shortname : $a->username, sur $ou\n";
}
echo "\n";

// =====================================================================
// 5. Capacite de voir la liste des cours
//    C'est elle qui produit « Vous n'avez pas les permissions requises
//    pour voir la liste des cours ».
// =====================================================================
echo "== Capacite « voir la liste des cours » au niveau systeme\n";
$syscontext = context_system::instance();
foreach ($DB->get_records('role', null, 'shortname ASC') as $role) {
    $cap = $DB->get_record('role_capabilities', [
        'roleid'       => $role->id,
        'capability'   => 'moodle/category:viewcourselist',
        'contextid'    => $syscontext->id,
    ]);
    $etat = $cap ? (int) $cap->permission : null;
    $libelle = ($etat === CAP_ALLOW) ? 'Autorise'
             : (($etat === CAP_PREVENT) ? 'Empeche'
             : (($etat === CAP_PROHIBIT) ? 'INTERDIT' : 'herite'));
    if ($etat === CAP_PROHIBIT || $etat === CAP_PREVENT) {
        $problemes++;
        echo "   ! $role->shortname : $libelle\n";
    } else {
        echo "   - $role->shortname : $libelle\n";
    }
}
echo "\n";

// =====================================================================
// 6. Contextes
// =====================================================================
echo "== Contextes\n";
$ctxorphelins = $DB->count_records_sql(
    "SELECT COUNT(ctx.id)
       FROM {context} ctx
  LEFT JOIN {course_categories} cc ON cc.id = ctx.instanceid
      WHERE ctx.contextlevel = ? AND cc.id IS NULL", [CONTEXT_COURSECAT]);
echo "   Contextes de categorie sans categorie : $ctxorphelins\n";
if ($ctxorphelins > 0) {
    $problemes++;
}

if ($appliquer) {
    context_helper::cleanup_instances();
    context_helper::build_all_paths(true);
    echo "   -> contextes nettoyes et chemins reconstruits.\n";
}
echo "\n";

// =====================================================================
// Fin
// =====================================================================
if ($appliquer) {
    purge_all_caches();
    echo "Caches purges.\n";
}

echo "=========================================\n";
if ($problemes === 0) {
    echo "Aucun probleme detecte.\n";
    echo "Si l'erreur persiste, elle vient du navigateur : vider le cache\n";
    echo "et ouvrir la plateforme dans une fenetre privee.\n";
} else if ($appliquer) {
    echo "$problemes point(s) traites. Se deconnecter, puis se reconnecter.\n";
} else {
    echo "$problemes point(s) a corriger. Relancer avec -e APPLIQUER=1\n";
}

<?php
/**
 * URDFS - exporte les comptes Moodle pour les recreer dans Keycloak (Hub).
 *
 * Ecrit sur la sortie standard un tableau JSON, un objet par compte actif :
 *   username, email, firstName, lastName, account_type, org_role
 * au format du profil utilisateur du Hub
 * (urdfs-hub/infrastructure/keycloak/user-profile.json).
 *
 * Aucun mot de passe n'est exporte : Moodle les chiffre dans un format que
 * Keycloak ne sait pas lire. L'import leur donne un mot de passe provisoire,
 * a changer a la premiere connexion.
 *
 * Correspondance des roles Moodle -> Hub :
 *   administrateur du site                            -> ADMIN / NONE
 *   technopedagogue, manager, responsable pedagogique -> STAFF / PATS
 *   enseignant, enseignant non editeur, tuteur        -> STAFF / PER
 *   autres (etudiants, sans role)                     -> LEARNER / NONE
 *
 * Utilise par urdfs-hub/infrastructure/keycloak/import-moodle-users.sh.
 *
 *   docker compose exec -T -u www-data moodle \
 *     php /var/www/html/public/theme/urdfs/cli/export_users_keycloak.php > comptes.json
 *
 * @package    theme_urdfs
 */
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');

$admins = array_map('intval', explode(',', (string)$CFG->siteadmins));
$pats = ['technopedagogue', 'manager', 'responsablepedagogique'];
$per = ['editingteacher', 'teacher', 'tuteur'];

// Roles de chaque compte, tous contextes confondus.
$roles = [];
foreach ($DB->get_recordset_sql("SELECT DISTINCT ra.userid, r.shortname
                                   FROM {role_assignments} ra
                                   JOIN {role} r ON r.id = ra.roleid") as $r) {
    $roles[(int)$r->userid][] = $r->shortname;
}

$out = [];
$users = $DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND id > 1 AND email <> :empty',
    ['empty' => ''], 'id', 'id, username, email, firstname, lastname');
foreach ($users as $u) {
    $mine = $roles[(int)$u->id] ?? [];
    if (in_array((int)$u->id, $admins, true)) {
        [$type, $org] = ['ADMIN', 'NONE'];
    } else if (array_intersect($mine, $pats)) {
        [$type, $org] = ['STAFF', 'PATS'];
    } else if (array_intersect($mine, $per)) {
        [$type, $org] = ['STAFF', 'PER'];
    } else {
        [$type, $org] = ['LEARNER', 'NONE'];
    }
    $out[] = [
        'username' => core_text::strtolower($u->username),
        'email' => core_text::strtolower(trim($u->email)),
        'firstName' => $u->firstname,
        'lastName' => $u->lastname,
        'account_type' => $type,
        'org_role' => $org,
    ];
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
fwrite(STDERR, count($out) . " compte(s) exporte(s).\n");

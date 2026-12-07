<?php
/**
 * URDFS - Cree un enseignant de test et l'inscrit dans un cours du pilote.
 *
 * Lancement (depuis integrations/moodle/) :
 *   cat scripts/create_teacher.php | docker compose exec -T -u www-data moodle php
 *
 * Aucun mot de passe n'est écrit dans ce fichier : à la création du compte, un
 * mot de passe aléatoire est généré et affiché une seule fois, à changer à la
 * première connexion. Pour imposer le sien : docker compose exec -e URDFS_PASSWORD='...'
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->dirroot . '/user/lib.php');

$username  = 'prof.diop';
$email     = 'prof.diop@urdfs.edu.sn';
// Jamais de mot de passe en clair dans le dépôt : variable d'environnement, sinon aléatoire.
$password  = getenv('URDFS_PASSWORD') ?: generate_password(14);
$firstname = 'Ousmane';
$lastname  = 'Diop';

// 1) Creer l'enseignant s'il n'existe pas.
$user = $DB->get_record('user', ['username' => $username]);
if (!$user) {
    $u = new stdClass();
    $u->auth        = 'manual';
    $u->confirmed   = 1;
    $u->mnethostid  = $CFG->mnet_localhost_id; // Site local (Moodle 5 n'a plus $CFG->mnethostid).
    $u->username    = $username;
    $u->email       = $email;
    $u->firstname   = $firstname;
    $u->lastname    = $lastname;
    $u->password    = $password;
    $uid = user_create_user($u, true, false);
    set_user_preference('auth_forcepasswordchange', 1, $uid);
    echo "Enseignant cree (id=$uid)\n";
    $created = true;
} else {
    $uid = (int) $user->id;
    echo "Enseignant deja present (id=$uid) : mot de passe inchange.\n";
    $created = false;
}

// 2) L'inscrire comme Enseignant (editingteacher) dans le cours Algorithmique.
$course = $DB->get_record_select('course', "fullname LIKE 'Algorithmique%'", null, '*', IGNORE_MULTIPLE);
if ($course) {
    $teacherroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
    $manual = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
    if (!$instance) {
        $manual->add_default_instance($course);
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
    }
    if ($instance) {
        $manual->enrol_user($instance, $uid, $teacherroleid);
        echo "Inscrit comme Enseignant dans : " . $course->fullname . "\n";
    }
} else {
    echo "Cours 'Algorithmique...' introuvable.\n";
}

purge_all_caches();

echo "\n=== Identifiants de l'enseignant de test ===\n";
echo "  Utilisateur : $username\n";
if ($created) {
    echo "  Mot de passe : $password\n";
    echo "(Affiche une seule fois ; changement demande a la premiere connexion.)\n";
}

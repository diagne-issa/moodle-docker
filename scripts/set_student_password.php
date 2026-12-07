<?php
/**
 * URDFS - Definit un mot de passe de test pour un etudiant.
 *
 * Usage (depuis integrations/moodle/) :
 *   cat scripts/set_student_password.php | docker compose exec -T -u www-data moodle php
 *
 * Aucun mot de passe n'est écrit dans ce fichier : par défaut, un mot de passe
 * aléatoire est généré et affiché une seule fois. Pour choisir le compte ou le
 * mot de passe, passer des variables d'environnement :
 *   cat scripts/set_student_password.php | docker compose exec -T \
 *     -e URDFS_EMAIL=prenom.nom@urdfs.edu.sn -e URDFS_PASSWORD='...' -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
global $DB, $CFG;
require_once($CFG->dirroot . '/user/lib.php');

$email    = getenv('URDFS_EMAIL') ?: 'mariama.ba5@urdfs.edu.sn';
// Jamais de mot de passe en clair dans le dépôt : variable d'environnement, sinon aléatoire.
$password = getenv('URDFS_PASSWORD') ?: generate_password(14);

$user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
if (!$user) {
    echo "Utilisateur introuvable : $email\n";
    exit(1);
}

// Definit le mot de passe (hash correctement par Moodle).
update_internal_user_password($user, $password);

// S'assurer que le compte est confirme et actif.
$DB->set_field('user', 'confirmed', 1, ['id' => $user->id]);
$DB->set_field('user', 'suspended', 0, ['id' => $user->id]);

echo "=== Identifiants de test (etudiant) ===\n";
echo "  Nom          : " . fullname($user) . "\n";
echo "  Utilisateur  : " . $user->username . "\n";
echo "  Mot de passe : $password\n";
echo "\nCours de cet etudiant :\n";
foreach (enrol_get_users_courses($user->id, true) as $c) {
    echo "  - " . format_string($c->fullname) . "\n";
}

<?php
// This file is part of the URDFS Moodle deployment.

/**
 * URDFS - Examens en ligne sécurisés (Safe Exam Browser).
 *
 * Moodle gère Safe Exam Browser (SEB) dans chaque test : l'enseignant(e)
 * choisit « Exiger l'utilisation de Safe Exam Browser » dans les réglages du
 * test. Ce script prépare la plateforme :
 *  - modèle SEB « Examen URDFS » : plein écran, sortie possible seulement à la
 *    fin du test (bouton de fin), pas de correcteur orthographique, son coupé,
 *    rechargement autorisé (coupure réseau) ;
 *  - réglages du module : lien de téléchargement officiel de SEB, liens
 *    « Lancer Safe Exam Browser » et « Télécharger la configuration » affichés.
 *
 * Idempotent : le modèle est mis à jour s'il existe déjà.
 *
 *   cat scripts/setup_examens_en_ligne.php | docker compose exec -T -u www-data moodle php
 *
 * @package    urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

\core\session\manager::set_user(get_admin());

set_config('downloadlink', 'https://safeexambrowser.org/download_en.html', 'quizaccess_seb');
set_config('showseblinks', 'seb,http', 'quizaccess_seb');
set_config('autoreconfigureseb', 1, 'quizaccess_seb');
// Les blocs (calendrier, messages) restent masqués pendant l'examen.
set_config('displayblocksbeforestart', 0, 'quizaccess_seb');

$cle = fn(string $k, string $type, $v) => "    <key>$k</key>\n    " . match ($type) {
    'bool' => $v ? '<true/>' : '<false/>',
    'int' => "<integer>$v</integer>",
    default => '<string>' . htmlspecialchars((string) $v, ENT_XML1) . '</string>',
} . "\n";

// Réglages Safe Exam Browser (mêmes clés que les réglages manuels du test).
$plist = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">' . "\n"
    . "<plist version=\"1.0\">\n  <dict>\n"
    . $cle('showTaskBar', 'bool', true)
    . $cle('showTime', 'bool', true)
    . $cle('showReloadButton', 'bool', true)
    . $cle('browserWindowAllowReload', 'bool', true)
    . $cle('showInputLanguage', 'bool', false)
    . $cle('allowWlan', 'bool', false)
    . $cle('allowSpellCheck', 'bool', false)
    . $cle('audioControlEnabled', 'bool', false)
    . $cle('audioMute', 'bool', true)
    . $cle('allowQuit', 'bool', false)
    . $cle('quitURLConfirm', 'bool', true)
    . $cle('browserViewMode', 'int', 1)
    . $cle('URLFilterEnable', 'bool', false)
    . "  </dict>\n</plist>\n";

$nom = 'Examen URDFS';
$description = 'Plein écran, sortie seulement en fin de test, sans correcteur orthographique, son coupé. '
    . 'À choisir dans les réglages du test : Safe Exam Browser › Exiger SEB › Utiliser un modèle.';

$template = \quizaccess_seb\template::get_record(['name' => $nom]);
if ($template) {
    $template->set('description', $description);
    $template->set('content', $plist);
    $template->set('enabled', 1);
    $template->update();
    echo "Modèle SEB « $nom » mis à jour.\n";
} else {
    $template = new \quizaccess_seb\template(0, (object) ['name' => $nom, 'description' => $description,
        'content' => $plist, 'enabled' => 1]);
    $template->create();
    echo "Modèle SEB « $nom » créé.\n";
}
echo "Safe Exam Browser prêt : à exiger test par test.\n";

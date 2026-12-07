<?php
// This file is part of the URDFS theme for Moodle.

/**
 * URDFS - Réglages de la plateforme (lot 1).
 *
 * Fuseau horaire et pays, recherche globale, analyse prédictive, sauvegardes
 * automatiques des cours, cache applicatif dans Redis, CodeRunner relié au
 * serveur Jobe local, antivirus ClamAV préparé (activé seulement si le
 * conteneur répond).
 *
 * Par défaut : SIMULATION. Ajouter --apply pour exécuter. Idempotent.
 *
 *   php /var/www/html/public/theme/urdfs/cli/setup_plateforme.php [--apply]
 *
 * @package    theme_urdfs
 * @copyright  2026 URDFS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['apply' => false, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "Réglages de la plateforme URDFS. --apply pour exécuter.\n";
    exit(0);
}
$apply = !empty($options['apply']);
echo $apply ? "== MODE APPLY ==\n" : "== SIMULATION (ajoutez --apply pour executer) ==\n";

$redishost = getenv('MOODLE_REDIS_HOST') ?: '';
$jobehost = getenv('MOODLE_JOBE_HOST') ?: 'lms-jobe';
$clamavhost = getenv('MOODLE_CLAMAV_HOST') ?: 'lms-clamav';

/** Pose un réglage s'il diffère, et le dit. */
function urdfs_set(string $name, $value, ?string $plugin, bool $apply, string $why): void {
    $current = get_config($plugin ?? 'core', $name);
    if ((string) $current === (string) $value) {
        return;
    }
    echo '  ' . ($plugin ? "$plugin/" : '') . "$name : " . var_export($current, true) . ' -> ' . var_export($value, true)
        . "  ($why)\n";
    if ($apply) {
        set_config($name, $value, $plugin);
    }
}

/** Un hôte répond-il sur ce port (2 s max) ? */
function urdfs_reachable(string $host, int $port): bool {
    $fp = @fsockopen($host, $port, $errno, $errstr, 2);
    if ($fp) {
        fclose($fp);
        return true;
    }
    return false;
}

echo "\n# Région\n";
urdfs_set('timezone', 'Africa/Dakar', null, $apply, 'échéances et séances à l’heure de Dakar');
urdfs_set('country', 'SN', null, $apply, 'pays par défaut des comptes');

echo "\n# Recherche globale (moteur intégré à la base)\n";
urdfs_set('searchengine', 'simpledb', null, $apply, 'aucun serveur supplémentaire');
urdfs_set('enableglobalsearch', 1, null, $apply, 'barre de recherche dans tout Moodle');

echo "\n# Analyse prédictive (étudiants à risque de décrochage)\n";
urdfs_set('enableanalytics', 1, null, $apply, 'modèles de prédiction');
urdfs_set('onlycli', 1, 'analytics', $apply, 'calculs par la tâche planifiée, pas pendant la navigation');

echo "\n# Sauvegardes automatiques des cours (chaque nuit à 2 h)\n";
urdfs_set('backup_auto_active', 1, 'backup', $apply, 'activées');
urdfs_set('backup_auto_weekdays', '1111111', 'backup', $apply, 'tous les jours');
urdfs_set('backup_auto_hour', 2, 'backup', $apply, '2 h du matin');
urdfs_set('backup_auto_storage', 0, 'backup', $apply, 'dans la zone de sauvegarde du cours');
urdfs_set('backup_auto_max_kept', 2, 'backup', $apply, 'deux versions gardées');
urdfs_set('backup_auto_skip_modif_days', 1, 'backup', $apply, 'seulement les cours modifiés');

echo "\n# CodeRunner : code des étudiants exécuté par le serveur Jobe local\n";
urdfs_set('jobe_host', $jobehost, 'qtype_coderunner', $apply,
    'au lieu du serveur public de test de l’université de Canterbury');
urdfs_set('jobesandbox_enabled', 1, 'qtype_coderunner', $apply, 'bac à sable Jobe');
$jobeok = urdfs_reachable($jobehost, 80);
echo '  Jobe ' . ($jobeok ? "joignable sur $jobehost:80" : "INJOIGNABLE sur $jobehost:80") . "\n";

echo "\n# Cache applicatif dans Redis\n";
if ($redishost === '') {
    echo "  MOODLE_REDIS_HOST absent : cache laissé en fichiers.\n";
} else if (!urdfs_reachable($redishost, 6379)) {
    echo "  Redis injoignable sur $redishost:6379 : cache laissé en fichiers.\n";
} else {
    $config = \core_cache\config::instance();
    $stores = $config->get_all_stores();
    if (empty($stores['urdfs_redis'])) {
        echo "  instance de cache « urdfs_redis » créée ($redishost)\n";
        if ($apply) {
            $writer = \core_cache\config_writer::instance();
            $writer->add_store_instance('urdfs_redis', 'redis', [
                'server' => $redishost, 'prefix' => 'mdl_', 'password' => '',
                'serializer' => 1, 'compressor' => 0,
            ]);
        }
    }
    $mappings = $config->get_mode_mappings();
    $app = array_values(array_filter($mappings, fn($m) => (int) $m['mode'] === \core_cache\store::MODE_APPLICATION));
    usort($app, fn($a, $b) => (int) $a['sort'] <=> (int) $b['sort']);
    if (!$app || $app[0]['store'] !== 'urdfs_redis') {
        echo "  cache applicatif par défaut : urdfs_redis (repli sur les fichiers)\n";
        if ($apply) {
            \core_cache\config_writer::instance()->set_mode_mappings([
                \core_cache\store::MODE_APPLICATION => ['urdfs_redis', 'default_application'],
                \core_cache\store::MODE_SESSION => ['default_session'],
                \core_cache\store::MODE_REQUEST => ['default_request'],
            ]);
        }
    }
}

echo "\n# Antivirus ClamAV\n";
urdfs_set('runningmethod', 'tcpsocket', 'antivirus_clamav', $apply, 'service clamav du compose');
urdfs_set('tcpsockethost', $clamavhost, 'antivirus_clamav', $apply, 'hôte');
urdfs_set('tcpsocketport', 3310, 'antivirus_clamav', $apply, 'port');
urdfs_set('clamfailureonupload', 'tryagain', 'antivirus_clamav', $apply, 'refuser le dépôt si l’antivirus ne répond pas');
if (urdfs_reachable($clamavhost, 3310)) {
    urdfs_set('antiviruses', 'clamav', null, $apply, 'ClamAV répond : analyse des fichiers déposés');
} else {
    echo "  ClamAV ne tourne pas (profil « antivirus » non démarré) : analyse laissée désactivée.\n";
    urdfs_set('antiviruses', '', null, $apply, 'pas d’antivirus joignable');
}

echo $apply ? "\nTerminé. Pensez à purger les caches.\n" : "\nSimulation terminée. Relancez avec --apply.\n";

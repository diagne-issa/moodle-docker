<?php
/**
 * URDFS - Cache Redis et réglage des tâches planifiées.
 *
 * 1. Cache applicatif de Moodle (MUC) : sur fichiers par défaut. Mesuré sur un
 *    seul serveur (décembre 2026), Redis n'était pas plus rapide (0,59 s contre
 *    0,59 s pour le tableau de bord, 0,28 s contre 0,20 s pour un cours).
 *    Avec CACHE_REDIS=1 (et le profil compose « cache-redis »), les caches
 *    « application » et « session » passent dans le service redis-cache :
 *    utile avec plusieurs serveurs Moodle. Les sessions des utilisateurs sont
 *    toujours dans Redis (config.php), quel que soit ce choix.
 * 2. Tâches planifiées : la revue des badges (jusqu'à 4 minutes par passage)
 *    passe de toutes les 5 minutes à une fois par heure.
 * 3. Cron relancé chaque minute (cron_keepalive 55 s) ; tâches ad hoc : jusqu'à
 *    3 en parallèle (service cron-adhoc du compose).
 *
 * Idempotent.
 *
 * Lancement :
 *   cat scripts/setup_performance.php | docker compose exec -T -u www-data moodle php
 *
 * Cache applicatif dans Redis (après « docker compose --profile cache-redis up -d ») :
 *   cat scripts/setup_performance.php | docker compose exec -T -e CACHE_REDIS=1 -u www-data moodle php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

use core_cache\config_writer;
use core_cache\store;

$nom = 'redis-urdfs';
$hote = getenv('MOODLE_REDIS_CACHE_HOST') ?: '';
$writer = config_writer::instance();
$instances = $writer->get_all_stores();

// ---------------------------------------------------------------------------
// 1. Cache applicatif dans Redis
// ---------------------------------------------------------------------------
$defaut = [store::MODE_APPLICATION => ['default_application'], store::MODE_SESSION => ['default_session'],
    store::MODE_REQUEST => ['default_request']];

if (!getenv('CACHE_REDIS')) {
    $writer->set_mode_mappings($defaut);
    echo "Cache applicatif sur fichiers.\n";
} else if ($hote === '') {
    echo "MOODLE_REDIS_CACHE_HOST absent : cache sur fichiers conservé.\n";
} else {
    $conf = ['server' => $hote . ':6379', 'prefix' => 'mdl_', 'password' => '', 'serializer' => 1, 'compressor' => 0,
        'connectiontimeout' => 3];
    // Vérifie que Redis répond avant de lui confier le cache.
    try {
        $r = new Redis();
        if (!$r->connect($hote, 6379, 3) || !$r->ping()) {
            throw new Exception('pas de réponse');
        }
    } catch (Throwable $e) {
        echo "Redis $hote injoignable ({$e->getMessage()}) : cache sur fichiers conservé.\n";
        exit(1);
    }
    if (isset($instances[$nom])) {
        $writer->edit_store_instance($nom, 'redis', $conf);
    } else {
        $writer->add_store_instance($nom, 'redis', $conf);
        echo "Magasin de cache « $nom » créé ($hote).\n";
    }
    $writer->set_mode_mappings([store::MODE_APPLICATION => [$nom], store::MODE_SESSION => [$nom],
        store::MODE_REQUEST => ['default_request']]);
    echo "Caches application et session dans Redis ($hote).\n";
}
\core_cache\helper::purge_all();

// ---------------------------------------------------------------------------
// 2. Tâches planifiées
// ---------------------------------------------------------------------------
$horaires = [
    // Revue des critères de badges : coûteuse, une fois par heure suffit.
    '\core\task\badges_cron_task' => ['minute' => '7', 'hour' => '*'],
];
foreach ($horaires as $classe => $h) {
    $t = \core\task\manager::get_scheduled_task($classe);
    if (!$t) {
        continue;
    }
    if ($t->get_minute() !== $h['minute'] || $t->get_hour() !== $h['hour']) {
        $t->set_minute($h['minute']);
        $t->set_hour($h['hour']);
        $t->set_customised(true);
        \core\task\manager::configure_scheduled_task($t);
        echo "Tâche $classe : {$h['minute']} {$h['hour']} * * *\n";
    }
}

// Le service cron relance cron.php dès qu'il se termine : 55 s de maintien en
// vie donnent un lancement par minute, le rythme attendu par Moodle (contrôle
// « Lancement du cron »). Une tâche longue va quand même jusqu'au bout.
set_config('cron_keepalive', 55);
echo "Cron : relancé chaque minute (cron_keepalive 55 s).\n";

// E-mails : une seule connexion SMTP pour plusieurs messages d'une même page ou
// tâche. Le relais Google met parfois ~40 s à ouvrir une connexion (mesuré en
// décembre 2026) : un avis envoyé à 12 étudiant(e)s ne paie ce délai qu'une fois.
set_config('smtpmaxbulk', 50);
echo "E-mails : jusqu'à 50 messages par connexion SMTP.\n";

// ---------------------------------------------------------------------------
// 3. Tâches ad hoc
// ---------------------------------------------------------------------------
set_config('task_adhoc_concurrency_limit', 3);
echo "Tâches ad hoc : 3 en parallèle au plus.\n";

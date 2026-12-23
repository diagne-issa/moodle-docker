<?php
/**
 * URDFS - État de Moodle, vu de l'intérieur (appelé par supervision.sh).
 *
 * Contrôles : dernier passage du cron, vérifications « status » de Moodle,
 * tâches planifiées et ad hoc en échec, file d'attente des tâches ad hoc,
 * place libre pour moodledata.
 *
 * Une ligne par contrôle : « OK », « ALERTE » ou « INFO ». Code de sortie 1
 * s'il y a au moins une alerte.
 *
 *   docker compose exec -T -u www-data moodle php /opt/urdfs-scripts/etat_plateforme.php
 *
 * @package   local_urdfs
 * @copyright 2026 URDFS
 */

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$alertes = 0;
$ligne = function(bool $ok, string $texte, bool $info = false) use (&$alertes) {
    echo ($info ? 'INFO   ' : ($ok ? 'OK     ' : 'ALERTE ')) . $texte . "\n";
    if (!$ok && !$info) {
        $alertes++;
    }
};

// Cron : dernier passage d'une tâche planifiée.
$dernier = (int) $DB->get_field_sql('SELECT MAX(timeend) FROM {task_log} WHERE type = 0');
$age = $dernier ? time() - $dernier : null;
$ligne($age !== null && $age < 600, 'Cron : dernier passage ' . ($age === null ? 'jamais' : 'il y a ' . round($age / 60) . ' min'));

// Vérifications intégrées de Moodle (type « status »).
$ko = [];
foreach (\core\check\manager::get_checks('status') as $check) {
    $r = $check->get_result();
    if (in_array($r->get_status(), [\core\check\result::ERROR, \core\check\result::CRITICAL, \core\check\result::WARNING], true)) {
        $ko[] = $check->get_name() . ' (' . $r->get_status() . ')';
    }
}
$ligne(!$ko, 'Vérifications Moodle : ' . ($ko ? implode(', ', $ko) : 'toutes OK'));

// Tâches planifiées en échec.
$echecs = $DB->get_fieldset_select('task_scheduled', 'classname', 'faildelay > 0');
$ligne(!$echecs, 'Tâches planifiées en échec : ' . ($echecs ? implode(', ', $echecs) : 'aucune'));

// Tâches ad hoc en échec, et file d'attente.
$adhocko = $DB->count_records_select('task_adhoc', 'faildelay > 0');
$ligne(!$adhocko, "Tâches ad hoc en échec : $adhocko");
$enretard = $DB->count_records_select('task_adhoc', 'nextruntime < :t AND faildelay = 0', ['t' => time() - 1800]);
$attente = $DB->count_records('task_adhoc');
$ligne($enretard < 50, "Tâches ad hoc en attente : $attente (dont $enretard depuis plus de 30 min)");

// Place libre pour moodledata.
$libre = @disk_free_space($CFG->dataroot);
$total = @disk_total_space($CFG->dataroot);
if ($libre && $total) {
    $pct = round($libre / $total * 100);
    $ligne($pct >= 10, "Espace libre (moodledata) : $pct % (" . round($libre / 1073741824, 1) . ' Go)');
}

// Messages et utilisateurs actifs (information).
$actifs = $DB->count_records_select('user', 'lastaccess > :t AND deleted = 0', ['t' => time() - 3600]);
$ligne(true, "Utilisateurs actifs dans la dernière heure : $actifs", true);

exit($alertes ? 1 : 0);

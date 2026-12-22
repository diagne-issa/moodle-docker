<?php
namespace local_urdfs\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Avertissements et alertes d'absences (voir \local_urdfs\assiduite).
 *
 * @package    local_urdfs
 */
class alertes_absences extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('task_alertes_absences', 'local_urdfs');
    }

    public function execute() {
        mtrace('Alertes d\'absences envoyées : ' . \local_urdfs\assiduite::envoyer_alertes());
    }
}

<?php
namespace local_urdfs\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Applique les règles de conservation (voir \local_urdfs\conservation).
 *
 * @package    local_urdfs
 */
class purge_conservation extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('task_purge_conservation', 'local_urdfs');
    }

    public function execute() {
        foreach (\local_urdfs\conservation::purger() as $type => $n) {
            mtrace('Conservation : ' . $type . ' : ' . $n . ' supprimé(s)');
        }
    }
}

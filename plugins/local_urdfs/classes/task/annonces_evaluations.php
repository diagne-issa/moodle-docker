<?php
namespace local_urdfs\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Annonce aux étudiant(e)s les campagnes d'évaluation des enseignements qui
 * viennent de s'ouvrir (voir \local_urdfs\evaluation).
 *
 * @package    local_urdfs
 */
class annonces_evaluations extends \core\task\scheduled_task {

    public function get_name() {
        return get_string('task_annonces_evaluations', 'local_urdfs');
    }

    public function execute() {
        global $DB;
        $now = time();
        foreach ($DB->get_records_select('local_urdfs_eval_campagne', 'annoncee = 0 AND timestart <= ? AND timeend >= ?',
                [$now, $now]) as $c) {
            mtrace('Campagne ' . $c->id . ' : ' . \local_urdfs\evaluation::annoncer($c) . ' étudiant(e)s prévenu(e)s');
        }
    }
}

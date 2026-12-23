<?php
/**
 * Tâches planifiées du plugin.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => '\local_urdfs\task\rappel_seances',
        'blocking' => 0,
        'minute' => '*/10',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        'classname' => '\local_urdfs\task\alertes_absences',
        'blocking' => 0,
        'minute' => '17',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        'classname' => '\local_urdfs\task\annonces_evaluations',
        'blocking' => 0,
        'minute' => '7',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        'classname' => '\\local_urdfs\\task\\purge_conservation',
        'blocking' => 0,
        'minute' => '30',
        'hour' => '3',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '0',
    ],
];

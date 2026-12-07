<?php
// This file is part of Moodle - http://moodle.org/

namespace local_urdfs\privacy;

/**
 * Le plugin ne stocke aucune donnée personnelle.
 *
 * @package    local_urdfs
 */
class provider implements \core_privacy\local\metadata\null_provider {

    /**
     * Raison affichée dans le registre des données.
     *
     * @return string
     */
    public static function get_reason(): string {
        return 'privacy:metadata';
    }
}

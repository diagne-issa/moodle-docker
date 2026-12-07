<?php
/**
 * Privacy provider for auth_urdfs.
 *
 * @package    auth_urdfs
 */

namespace auth_urdfs\privacy;

/**
 * Aucune donnee personnelle stockee.
 */
class provider implements \core_privacy\local\metadata\null_provider {

    /**
     * Raison.
     *
     * @return string
     */
    public static function get_reason(): string {
        return 'privacy:metadata';
    }
}

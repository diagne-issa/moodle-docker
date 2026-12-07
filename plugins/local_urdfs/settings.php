<?php
/**
 * Réglages : Administration du site > Plugins > Plugins locaux > Outils URDFS.
 *
 * @package    local_urdfs
 */
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_urdfs', get_string('pluginname', 'local_urdfs'));
    $settings->add(new admin_setting_configtext('local_urdfs/rappel_delais',
        get_string('rappel_delais', 'local_urdfs'), get_string('rappel_delais_desc', 'local_urdfs'),
        '24,1', PARAM_SEQUENCE));
    $settings->add(new admin_setting_configtext('local_urdfs/releve_signataire',
        get_string('releve_signataire', 'local_urdfs'), get_string('releve_signataire_desc', 'local_urdfs'),
        'Le Directeur de l’ingénierie pédagogique et de la Certification', PARAM_TEXT));
    $settings->add(new admin_setting_configtextarea('local_urdfs/releve_adresse',
        get_string('releve_adresse', 'local_urdfs'), get_string('releve_adresse_desc', 'local_urdfs'),
        "7, rue Jean Mermoz x Maréchal Foch - Dakar, Sénégal\nTél. : 33 920 20 40 - www.urdfs.sn", PARAM_TEXT));
    $ADMIN->add('localplugins', $settings);
}

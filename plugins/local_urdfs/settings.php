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
    $settings->add(new admin_setting_configtext('local_urdfs/justif_delai',
        get_string('justif_delai', 'local_urdfs'), get_string('justif_delai_desc', 'local_urdfs'), 48, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/abs_seuil_avert',
        get_string('abs_seuil_avert', 'local_urdfs'), get_string('abs_seuil_avert_desc', 'local_urdfs'), 3, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/abs_seuil_alerte',
        get_string('abs_seuil_alerte', 'local_urdfs'), get_string('abs_seuil_alerte_desc', 'local_urdfs'), 5, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/eval_min',
        get_string('eval_min', 'local_urdfs'), get_string('eval_min_desc', 'local_urdfs'), 5, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/abs_retards',
        get_string('abs_retards', 'local_urdfs'), get_string('abs_retards_desc', 'local_urdfs'), 3, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/conserv_ans',
        get_string('conserv_ans', 'local_urdfs'), get_string('conserv_ans_desc', 'local_urdfs'), 3, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/poids_cc',
        get_string('poids_cc', 'local_urdfs'), get_string('poids_desc', 'local_urdfs'), 40, PARAM_INT));
    $settings->add(new admin_setting_configtext('local_urdfs/poids_examen',
        get_string('poids_examen', 'local_urdfs'), get_string('poids_desc', 'local_urdfs'), 60, PARAM_INT));
    $settings->add(new admin_setting_configcheckbox('local_urdfs/jury_compensation',
        get_string('jury_compensation', 'local_urdfs'), get_string('jury_compensation_desc', 'local_urdfs'), 1));

    // Google Agenda : voir classes/google_agenda.php et cli/google_agenda.php.
    // Signature du DIC : certificat d'inscription et attestation de service fait.
    $settings->add(new admin_setting_heading('local_urdfs/dic', get_string('dic_titre', 'local_urdfs'),
        get_string('dic_titre_desc', 'local_urdfs')));
    $settings->add(new admin_setting_configtext('local_urdfs/dic_nom',
        get_string('dic_nom', 'local_urdfs'), get_string('dic_nom_desc', 'local_urdfs'), '', PARAM_TEXT));
    $settings->add(new admin_setting_configstoredfile('local_urdfs/dic_signature',
        get_string('dic_signature', 'local_urdfs'), get_string('dic_signature_desc', 'local_urdfs'), 'dicsignature', 0,
        ['maxfiles' => 1, 'accepted_types' => ['.png', '.jpg', '.jpeg']]));
    $settings->add(new admin_setting_configstoredfile('local_urdfs/dic_cachet',
        get_string('dic_cachet', 'local_urdfs'), get_string('dic_cachet_desc', 'local_urdfs'), 'diccachet', 0,
        ['maxfiles' => 1, 'accepted_types' => ['.png', '.jpg', '.jpeg']]));
    $settings->add(new admin_setting_configcheckbox('local_urdfs/dic_actif',
        get_string('dic_actif', 'local_urdfs'), get_string('dic_actif_desc', 'local_urdfs'), 0));

    $settings->add(new admin_setting_heading('local_urdfs/gcal', get_string('gcal_titre', 'local_urdfs'),
        get_string('gcal_titre_desc', 'local_urdfs')));
    $settings->add(new admin_setting_configcheckbox('local_urdfs/gcal_actif',
        get_string('gcal_actif', 'local_urdfs'), get_string('gcal_actif_desc', 'local_urdfs'), 0));
    $settings->add(new admin_setting_configtext('local_urdfs/gcal_sujet',
        get_string('gcal_sujet', 'local_urdfs'), get_string('gcal_sujet_desc', 'local_urdfs'), '', PARAM_EMAIL));
    $settings->add(new admin_setting_configtext('local_urdfs/gcal_cle',
        get_string('gcal_cle', 'local_urdfs'), get_string('gcal_cle_desc', 'local_urdfs'),
        \local_urdfs\google_agenda::CLE_DEFAUT, PARAM_PATH));
    $settings->add(new admin_setting_configcheckbox('local_urdfs/gcal_test',
        get_string('gcal_test', 'local_urdfs'), get_string('gcal_test_desc', 'local_urdfs'), 1));
    $settings->add(new admin_setting_configtext('local_urdfs/gcal_test_email',
        get_string('gcal_test_email', 'local_urdfs'), get_string('gcal_test_email_desc', 'local_urdfs'), '', PARAM_EMAIL));
    $ADMIN->add('localplugins', $settings);
}

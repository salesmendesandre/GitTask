<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings->add(new admin_setting_heading(
        'mod_gittask/githubapp',
        get_string('settings_githubapp_title', 'mod_gittask'),
        get_string('settings_githubapp_desc', 'mod_gittask')
    ));

    $settings->add(new admin_setting_configtext(
        'mod_gittask/githubapp_id',
        get_string('githubapp_id', 'mod_gittask'),
        get_string('githubapp_id_desc', 'mod_gittask'),
        '', PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'mod_gittask/githubapp_slug',
        get_string('githubapp_slug', 'mod_gittask'),
        get_string('githubapp_slug_desc', 'mod_gittask'),
        '', PARAM_ALPHANUMEXT
    ));

    // Guardaremos el PEM completo en la config (simple para dev). En prod, mejor fichero en moodledata.
    $settings->add(new admin_setting_configtextarea(
        'mod_gittask/githubapp_privatekey',
        get_string('githubapp_privatekey', 'mod_gittask'),
        get_string('githubapp_privatekey_desc', 'mod_gittask'),
        ''
    ));
}

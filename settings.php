<?php
/**
 * Admin settings.
 *
 * @package    report_coursedash
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext(
        'report_coursedash/inactivitydays',
        get_string('inactivitydays', 'report_coursedash'),
        get_string('inactivitydays_desc', 'report_coursedash'),
        7,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'report_coursedash/completionthreshold',
        get_string('completionthreshold', 'report_coursedash'),
        get_string('completionthreshold_desc', 'report_coursedash'),
        30,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configcheckbox(
        'report_coursedash/studentranking',
        get_string('studentranking', 'report_coursedash'),
        get_string('studentranking_desc', 'report_coursedash'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'report_coursedash/rankingdefault',
        get_string('rankingdefault', 'report_coursedash'),
        get_string('rankingdefault_desc', 'report_coursedash'),
        0
    ));

    $fields = ['' => get_string('genderfield_none', 'report_coursedash')];
    foreach ($DB->get_records('user_info_field', null, 'sortorder', 'id, shortname, name') as $field) {
        $fields[$field->shortname] = format_string($field->name) . ' (' . $field->shortname . ')';
    }
    $settings->add(new admin_setting_heading('report_coursedash/genderheading',
        get_string('genderheading', 'report_coursedash'), get_string('genderheading_desc', 'report_coursedash')));
    $settings->add(new admin_setting_configselect(
        'report_coursedash/genderfield',
        get_string('genderfield', 'report_coursedash'),
        get_string('genderfield_desc', 'report_coursedash'),
        '',
        $fields
    ));
    $settings->add(new admin_setting_configcheckbox(
        'report_coursedash/genderguess',
        get_string('genderguess', 'report_coursedash'),
        get_string('genderguess_desc', 'report_coursedash'),
        1
    ));
    $settings->add(new admin_setting_configtextarea(
        'report_coursedash/girlnames',
        get_string('girlnames', 'report_coursedash'),
        get_string('extranames_desc', 'report_coursedash'),
        '',
        PARAM_TEXT
    ));
    $settings->add(new admin_setting_configtextarea(
        'report_coursedash/boynames',
        get_string('boynames', 'report_coursedash'),
        get_string('extranames_desc', 'report_coursedash'),
        '',
        PARAM_TEXT
    ));
}

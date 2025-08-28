<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License, version 3 or later.

/**
 * Library of interface functions and constants for mod_gittask.
 *
 * @package     mod_gittask
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Return if the plugin supports $feature.
 *
 * @param string $feature Constant representing the feature.
 * @return bool|null True if the feature is supported, null otherwise.
 */
function gittask_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:               return true;  // Has intro + introformat.
        case FEATURE_COMPLETION_TRACKS_VIEWS: return true;  // Completion on view.
        case FEATURE_GRADE_HAS_GRADE:         return true;  // Has grade item (needs column 'grade' in gittask).
        case FEATURE_BACKUP_MOODLE2:          return true;  // Backup/restore support.
        default:                               return null;
    }
}

/**
 * Create a new instance.
 *
 * @param stdClass $moduleinstance
 * @param mod_gittask_mod_form|null $mform
 * @return int new id
 */
function gittask_add_instance($moduleinstance, $mform = null) {
    global $DB;

    $now = time();
    $moduleinstance->timecreated  = $now;
    $moduleinstance->timemodified = $now;

    // Asegúrate de que tu tabla principal es 'gittask'.
    return $DB->insert_record('gittask', $moduleinstance);
}

/**
 * Update an existing instance.
 *
 * @param stdClass $moduleinstance
 * @param mod_gittask_mod_form|null $mform
 * @return bool
 */
function gittask_update_instance($moduleinstance, $mform = null) {
    global $DB;

    $moduleinstance->id           = $moduleinstance->instance; // Moodle supplies instance id here.
    $moduleinstance->timemodified = time();

    return $DB->update_record('gittask', $moduleinstance);
}

/**
 * Delete an instance (and related records).
 *
 * @param int $id
 * @return bool
 */
function gittask_delete_instance($id) {
    global $DB;

    if (!$DB->record_exists('gittask', ['id' => $id])) {
        return false;
    }

    // Delete related user solutions first.
    if ($DB->record_exists('gittask_solution', ['gittaskid' => $id])) {
        $DB->delete_records('gittask_solution', ['gittaskid' => $id]);
    }

    // Finally, delete the activity row.
    $DB->delete_records('gittask', ['id' => $id]);

    // If you store files in fileareas, also remove them here (none for now).
    return true;
}

/**
 * Is a given scale used by the instance?
 *
 * Requires a 'grade' column in gittask:
 *  - grade > 0 => numeric max
 *  - grade = 0 => no grade
 *  - grade < 0 => scale id = -grade
 *
 * @param int $moduleinstanceid
 * @param int $scaleid
 * @return bool
 */
function gittask_scale_used($moduleinstanceid, $scaleid) {
    global $DB;
    return $scaleid && $DB->record_exists('gittask', ['id' => $moduleinstanceid, 'grade' => -$scaleid]);
}

/**
 * Is a given scale used anywhere?
 *
 * @param int $scaleid
 * @return bool
 */
function gittask_scale_used_anywhere($scaleid) {
    global $DB;
    return $scaleid && $DB->record_exists('gittask', ['grade' => -$scaleid]);
}

/**
 * Create/update grade item definition.
 *
 * @param stdClass $moduleinstance
 * @param bool $reset
 * @return void
 */
function gittask_grade_item_update($moduleinstance, $reset = false) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $item = [
        'itemname' => clean_param($moduleinstance->name, PARAM_NOTAGS),
    ];

    if (!empty($moduleinstance->grade) && $moduleinstance->grade > 0) {
        $item['gradetype'] = GRADE_TYPE_VALUE;
        $item['grademax']  = (float)$moduleinstance->grade;
        $item['grademin']  = 0.0;
    } else if (!empty($moduleinstance->grade) && $moduleinstance->grade < 0) {
        $item['gradetype'] = GRADE_TYPE_SCALE;
        $item['scaleid']   = -((int)$moduleinstance->grade);
    } else {
        $item['gradetype'] = GRADE_TYPE_NONE;
    }

    if ($reset) {
        $item['reset'] = true;
    }

    // component = 'mod/gittask', itemtype = 'mod', itemmodule = 'gittask'.
    grade_update('mod/gittask', $moduleinstance->course, 'mod', 'gittask',
        $moduleinstance->id, 0, null, $item);
}

/**
 * Delete grade item.
 *
 * @param stdClass $moduleinstance
 * @return int grade_update return code
 */
function gittask_grade_item_delete($moduleinstance) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    return grade_update('mod/gittask', $moduleinstance->course, 'mod', 'gittask',
        $moduleinstance->id, 0, null, ['deleted' => 1]);
}

/**
 * Push user grades to gradebook.
 *
 * @param stdClass $moduleinstance
 * @param int $userid 0 = all users
 * @return void
 */
function gittask_update_grades($moduleinstance, $userid = 0) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    // TODO: Construye $grades = [userid => (object) ['userid'=>..., 'rawgrade'=>...], ...]
    // Puedes basarte en la nota profesor/IA de gittask_solution o en tu lógica.
    $grades = null; // null significa “solo actualizar definición del ítem”.

    grade_update('mod/gittask', $moduleinstance->course, 'mod', 'gittask',
        $moduleinstance->id, 0, $grades);
}

/**
 * File areas: none besides 'intro'.
 *
 * @return string[]
 */
function gittask_get_file_areas($course, $cm, $context) {
    return [];
}

/**
 * File browser: not used.
 */
function gittask_get_file_info($browser, $areas, $course, $cm, $context, $filearea, $itemid, $filepath, $filename) {
    return null;
}

/**
 * Serve files in plugin fileareas (none supported now).
 */
function gittask_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, $options = []) {
    if ($context->contextlevel != CONTEXT_MODULE) {
        send_file_not_found();
    }
    require_login($course, true, $cm);
    send_file_not_found();
}

/**
 * Navigation hooks (optional).
 */
function gittask_extend_navigation($gittasknode, $course, $module, $cm) {}
function gittask_extend_settings_navigation($settingsnav, $gittasknode = null) {}

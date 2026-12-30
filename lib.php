<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Callbacks of the hotspot activity.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_hotspot\local\activity;
use mod_hotspot\local\layers;
use mod_hotspot\local\media;

/**
 * What the activity supports.
 *
 * @param string $feature
 * @return bool|int|string|null Null if it is unknown
 */
function hotspot_supports(string $feature): bool|int|string|null {
    return match ($feature) {
        FEATURE_MOD_ARCHETYPE => MOD_ARCHETYPE_RESOURCE,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_CONTENT,
        FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GRADE_HAS_GRADE, FEATURE_GRADE_OUTCOMES => false,
        default => null,
    };
}

/**
 * Adds an activity with a first layer.
 *
 * @param \stdClass $data
 * @param \mod_hotspot_mod_form|null $mform
 * @return int Id
 */
function hotspot_add_instance(\stdClass $data, $mform = null): int {
    global $DB;
    $data->timecreated = activity::now();
    $data->timemodified = $data->timecreated;
    $data->seminarrevealed = 0;
    $data->id = $DB->insert_record('hotspot', $data);
    layers::save($data->id, 0, get_string('layer_default', 'mod_hotspot'), layers::COLORS[0], true);
    hotspot_save_files($data);
    hotspot_update_completion_date($data);
    return $data->id;
}

/**
 * Changes an activity.
 *
 * @param \stdClass $data
 * @param \mod_hotspot_mod_form|null $mform
 * @return bool
 */
function hotspot_update_instance(\stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = activity::now();
    $DB->update_record('hotspot', $data);
    hotspot_save_files($data);
    hotspot_update_completion_date($data);
    return true;
}

/**
 * Stores the files of the form.
 *
 * @param \stdClass $data
 */
function hotspot_save_files(\stdClass $data): void {
    global $DB;
    // The course module must know its instance before its context is used.
    $cmid = (int) $data->coursemodule;
    $DB->set_field('course_modules', 'instance', $data->id, ['id' => $cmid]);
    $context = \core\context\module::instance($cmid);
    foreach (['media', 'media2', 'captions'] as $area) {
        if (!empty($data->$area)) {
            file_save_draft_area_files($data->$area, $context->id, 'mod_hotspot', $area, 0, ['subdirs' => 0, 'maxfiles' => 1]);
        }
    }
    media::refresh((int) $data->id, $context->id);
}

/**
 * Stores the expected date of completion in the calendar.
 *
 * @param \stdClass $data
 */
function hotspot_update_completion_date(\stdClass $data): void {
    $date = !empty($data->completionexpected) ? $data->completionexpected : null;
    \core_completion\api::update_completion_date_event($data->coursemodule, 'hotspot', $data->id, $date);
}

/**
 * Deletes an activity with everything that belongs to it. Moodle deletes the files.
 *
 * @param int $id
 * @return bool
 */
function hotspot_delete_instance(int $id): bool {
    global $DB;
    if (!$DB->record_exists('hotspot', ['id' => $id])) {
        return false;
    }
    foreach (['hotspot_telemetry', 'hotspot_pins', 'hotspot_layers'] as $table) {
        $DB->delete_records($table, ['hotspotid' => $id]);
    }
    $DB->delete_records('event', ['modulename' => 'hotspot', 'instance' => $id]);
    $DB->delete_records('hotspot', ['id' => $id]);
    return true;
}

/**
 * Data for the course page and for completion.
 *
 * @param \stdClass $coursemodule
 * @return \cached_cm_info|false
 */
function hotspot_get_coursemodule_info(\stdClass $coursemodule): \cached_cm_info|false {
    global $DB;
    $activity = $DB->get_record('hotspot', ['id' => $coursemodule->instance]);
    if (!$activity) {
        return false;
    }
    $info = new \cached_cm_info();
    $info->name = $activity->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('hotspot', $activity, $coursemodule->id, false);
    }
    if ((int) $coursemodule->completion === COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionpins'] = $activity->completionpins;
    }
    return $info;
}

/**
 * Names of the file areas.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \context $context
 * @return string[]
 */
function hotspot_get_file_areas($course, $cm, $context): array {
    return [
        'media' => get_string('media', 'mod_hotspot'),
        'media2' => get_string('media2', 'mod_hotspot'),
        'captions' => get_string('captions', 'mod_hotspot'),
        'content' => get_string('pintext', 'mod_hotspot'),
    ];
}

/**
 * Sends a file.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool False if there is no such file
 */
function hotspot_pluginfile($course, $cm, $context, string $filearea, array $args, bool $forcedownload, array $options = []): bool {
    global $USER;
    if ($context->contextlevel != CONTEXT_MODULE || !in_array($filearea, ['media', 'media2', 'captions', 'content'], true)) {
        return false;
    }
    require_login($course, true, $cm);
    require_capability('mod/hotspot:view', $context);
    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_hotspot', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    $activity = activity::from_cmid((int) $cm->id);
    if ($filearea === 'content' && !hotspot_can_see_pin($activity, $itemid, (int) $USER->id)) {
        return false;
    }
    // Pages and drawings with scripts are only offered for saving. An image element shows them all the same.
    $safe = preg_match('~^(image/(?!svg)|video/|audio/|application/pdf$)~', (string) $file->get_mimetype());
    send_stored_file($file, null, 0, $forcedownload || !$safe, $options);
    return true;
}

/**
 * Whether the files of a pin are open to a person. Guests have no stored answers, so they see them only without a question.
 *
 * @param activity $activity
 * @param int $pinid
 * @param int $userid
 * @return bool
 */
function hotspot_can_see_pin(activity $activity, int $pinid, int $userid): bool {
    global $DB;
    if ($activity->can('managepins')) {
        return true;
    }
    $pin = $DB->get_record('hotspot_pins', ['id' => $pinid, 'hotspotid' => $activity->id, 'userid' => 0]);
    return $pin && $activity->shows_pins() && (new \mod_hotspot\local\progress($activity, $userid))->has_unlocked($pin);
}

/**
 * Links in the menu of the activity.
 *
 * @param \settings_navigation $settings
 * @param \navigation_node $node
 */
function hotspot_extend_settings_navigation(\settings_navigation $settings, \navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if (!$cm) {
        return;
    }
    $pages = [
        'workspace' => 'mod/hotspot:managepins',
        'report' => 'mod/hotspot:viewanalytics',
        'questions' => 'mod/hotspot:managepins',
    ];
    foreach ($pages as $page => $capability) {
        if (has_capability($capability, $cm->context)) {
            $url = new \core\url("/mod/hotspot/$page.php", ['id' => $cm->id]);
            $name = get_string('page_' . $page, 'mod_hotspot');
            $node->add($name, $url, \navigation_node::TYPE_SETTING, null, 'mod_hotspot_' . $page);
        }
    }
}

/**
 * Link to the import in the menu of the course.
 *
 * @param \navigation_node $navigation
 * @param \stdClass $course
 * @param \context $context
 */
function mod_hotspot_extend_navigation_course(\navigation_node $navigation, \stdClass $course, \context $context): void {
    if (has_all_capabilities(['mod/hotspot:addinstance', 'moodle/course:manageactivities'], $context)) {
        $url = new \core\url('/mod/hotspot/importer.php', ['course' => $course->id]);
        $name = get_string('page_importer', 'mod_hotspot');
        $navigation->add($name, $url, \navigation_node::TYPE_SETTING, null, 'mod_hotspot_importer', new \pix_icon('i/import', ''));
    }
}

/**
 * Fields for the course reset.
 *
 * @param \MoodleQuickForm $mform
 */
function hotspot_reset_course_form_definition(\MoodleQuickForm $mform): void {
    $mform->addElement('header', 'hotspotheader', get_string('modulenameplural', 'mod_hotspot'));
    $mform->addElement('advcheckbox', 'reset_hotspot', get_string('reset_data', 'mod_hotspot'));
}

/**
 * Defaults for the course reset.
 *
 * @param \stdClass $course
 * @return array
 */
function hotspot_reset_course_form_defaults(\stdClass $course): array {
    return ['reset_hotspot' => 1];
}

/**
 * Deletes what learners have left.
 *
 * @param \stdClass $data
 * @return array
 */
function hotspot_reset_userdata(\stdClass $data): array {
    global $DB;
    if (empty($data->reset_hotspot)) {
        return [];
    }
    foreach ($DB->get_fieldset('hotspot', 'id', ['course' => $data->courseid]) as $id) {
        activity::delete_user_data((int) $id);
    }
    $DB->set_field('hotspot', 'seminarrevealed', 0, ['course' => $data->courseid]);
    return [[
        'component' => get_string('modulenameplural', 'mod_hotspot'),
        'item' => get_string('reset_data', 'mod_hotspot'),
        'error' => false,
    ]];
}

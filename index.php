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
 * All hotspot activities of a course.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_hotspot\event\course_module_instance_list_viewed;

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
$PAGE->set_url('/mod/hotspot/index.php', ['id' => $id]);
require_course_login($course, true);
$PAGE->set_pagelayout('incourse');

$context = \core\context\course::instance($course->id);
$event = course_module_instance_list_viewed::create(['context' => $context]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$title = get_string('modulenameplural', 'mod_hotspot');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));
echo $OUTPUT->header();
echo $OUTPUT->heading($title);

$table = new html_table();
$table->head = [get_string('name'), get_string('media', 'mod_hotspot')];
foreach (get_all_instances_in_course('hotspot', $course) as $activity) {
    $url = new \core\url('/mod/hotspot/view.php', ['id' => $activity->coursemodule]);
    $link = html_writer::link($url, format_string($activity->name), $activity->visible ? [] : ['class' => 'dimmed']);
    $table->data[] = [$link, $activity->mediatype ? get_string('media_' . $activity->mediatype, 'mod_hotspot') : '-'];
}
echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('noinstances', 'mod_hotspot'), 'info', false);
echo $OUTPUT->footer();

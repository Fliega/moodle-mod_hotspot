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
 * Studio, in which teachers place and edit pins.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_hotspot\local\activity;
use mod_hotspot\output\pages;

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'hotspot');
$PAGE->set_url('/mod/hotspot/workspace.php', ['id' => $cm->id]);
require_login($course, true, $cm);
$activity = activity::from_cmid((int) $cm->id);
require_capability('mod/hotspot:managepins', $activity->context);

$PAGE->set_pagelayout('incourse');
$PAGE->set_title(format_string($course->shortname) . ': ' . format_string($activity->record->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->requires->js_call_amd('mod_hotspot/editor_studio', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_hotspot/editor', pages::workspace($activity));
echo $OUTPUT->footer();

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
 * Turns H5P packages into activities.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_hotspot\form\import_form;
use mod_hotspot\local\h5p_migrator;

require_once(__DIR__ . '/../../config.php');

$course = get_course(required_param('course', PARAM_INT));
$PAGE->set_url('/mod/hotspot/importer.php', ['course' => $course->id]);
require_login($course);
$context = \core\context\course::instance($course->id);
require_all_capabilities(['mod/hotspot:addinstance', 'moodle/course:manageactivities'], $context);

$title = get_string('page_importer', 'mod_hotspot');
$courseurl = new \core\url('/course/view.php', ['id' => $course->id]);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));

$candidates = h5p_migrator::candidates($course);
$form = new import_form($PAGE->url, ['course' => $course, 'candidates' => $candidates]);
if ($form->is_cancelled()) {
    redirect($courseurl);
}
$results = [];
$data = $form->get_data();
if ($data) {
    core_php_time_limit::raise();
    raise_memory_limit(MEMORY_EXTRA);
    $files = array_intersect_key($candidates, array_filter($data->activities ?? []));
    $usercontext = \core\context\user::instance($USER->id);
    $uploads = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $data->packages, 'id', false);
    foreach ([...array_values($files), ...array_values($uploads)] as $file) {
        // One damaged package must not stop the others.
        try {
            $activity = (new h5p_migrator($file))->create($course, (int) $data->section);
            $results[] = ['name' => $file->get_filename(), 'url' => $activity->url()->out(false)];
        } catch (\Throwable $e) {
            $known = $e instanceof moodle_exception && $e->module === 'mod_hotspot';
            if (!$known) {
                debugging('H5P import: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
            $error = $known ? $e->getMessage() : get_string('error_h5p', 'mod_hotspot');
            $results[] = ['name' => $file->get_filename(), 'error' => $error];
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title, 2);
if ($results) {
    $list = ['results' => $results, 'courseurl' => $courseurl->out(false), 'againurl' => $PAGE->url->out(false)];
    echo $OUTPUT->render_from_template('mod_hotspot/import_result', $list);
} else {
    echo html_writer::tag('p', get_string('import_intro', 'mod_hotspot'));
    $form->display();
}
echo $OUTPUT->footer();

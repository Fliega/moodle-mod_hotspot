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
 * Makes questions for the question bank from pins.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_hotspot\form\questions_form;
use mod_hotspot\local\activity;
use mod_hotspot\local\pins;
use mod_hotspot\local\quiz_exporter;
use mod_hotspot\local\text;

require_once(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'hotspot');
$PAGE->set_url('/mod/hotspot/questions.php', ['id' => $cm->id]);
require_login($course, true, $cm);
$activity = activity::from_cmid((int) $cm->id);
require_capability('mod/hotspot:managepins', $activity->context);

$PAGE->set_pagelayout('incourse');
$PAGE->set_title(format_string($course->shortname) . ': ' . format_string($activity->record->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

$message = '';
if (!(new pins($activity))->all()) {
    $message = 'error_nopins';
} else if (!quiz_exporter::targets($activity)) {
    $message = 'error_notarget';
}
$form = $message ? null : new questions_form($PAGE->url, ['activity' => $activity]);
if ($form && $form->is_cancelled()) {
    redirect($activity->url());
}
$data = $form ? $form->get_data() : null;
if ($data) {
    raise_memory_limit(MEMORY_EXTRA);
    $images = empty($data->drags) ? [] : array_filter(text::decode($data->images), 'is_string');
    $exporter = new quiz_exporter($activity, array_keys(array_filter($data->pins)));
    try {
        $count = $exporter->export($data->target, !empty($data->choices), $images);
        $done = get_string('export_done', 'mod_hotspot', $count);
        redirect($activity->url(), $done, null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        if ($e->module !== 'mod_hotspot') {
            throw $e;
        }
        \core\notification::error($e->getMessage());
    }
}
$PAGE->requires->js_call_amd('mod_hotspot/questions', 'init');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('page_questions', 'mod_hotspot'), 2);
if ($form) {
    echo html_writer::tag('p', get_string('export_intro', 'mod_hotspot'));
    echo html_writer::start_div('', [
        'data-region' => 'mhs-questions',
        'data-cmid' => $cm->id,
        'data-pdfjs' => (new \core\url('/mod/hotspot/thirdparty/pdfjs/'))->out(false),
    ]);
    $form->display();
    echo html_writer::end_div();
} else {
    echo $OUTPUT->notification(get_string($message, 'mod_hotspot'), 'info', false);
}
echo $OUTPUT->footer();

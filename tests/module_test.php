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

namespace mod_hotspot;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_hotspot\local\pins;
use mod_hotspot\local\progress;
use mod_hotspot\privacy\provider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/base_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Life of an activity: completion, reset, deletion, backup, privacy and search.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::hotspot_add_instance
 * @covers     ::hotspot_delete_instance
 * @covers     ::hotspot_reset_userdata
 * @covers     \mod_hotspot\completion\custom_completion
 * @covers     \mod_hotspot\privacy\provider
 * @covers     \mod_hotspot\search\pin
 * @covers     \backup_hotspot_activity_structure_step
 * @covers     \restore_hotspot_activity_structure_step
 */
final class module_test extends base_testcase {
    /**
     * An activity in which somebody has left data.
     *
     * @param \stdClass ...$people
     * @return local\activity
     */
    private function used(\stdClass ...$people): local\activity {
        $activity = $this->activity(['media2' => 'cycle_after.svg']);
        $layer = $this->generator->create_layer(['hotspotid' => $activity->id, 'name' => 'Machines']);
        $first = $this->pin($activity, 'Boiler', ['layerid' => $layer, 'viewport' => ['zoom' => 2, 'x' => 0.5, 'y' => 0.5]]);
        $second = $this->pin($activity, 'Pump', ['side' => 'secondary', 'linkedpinid' => $first->id]);
        $this->pin($activity, 'Start', ['branches' => [['label' => 'Look', 'target' => $second->id]]]);
        get_file_storage()->create_file_from_string([
            'contextid' => $activity->context->id, 'component' => 'mod_hotspot', 'filearea' => 'content',
            'itemid' => $first->id, 'filepath' => '/', 'filename' => 'detail.txt',
        ], 'Detail');
        foreach ($people as $person) {
            $this->generator->create_note(['hotspotid' => $activity->id, 'userid' => $person->id, 'title' => 'My mark']);
            $this->setUser($person);
            (new progress($activity, (int) $person->id))->record($first, progress::VIEWED);
        }
        $this->setAdminUser();
        return $activity;
    }

    /**
     * Completion after a share of the pins.
     */
    public function test_completion(): void {
        $activity = $this->activity(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionpins' => 60]);
        $pins = [$this->pin($activity, 'One'), $this->pin($activity, 'Two'), $this->pin($activity, 'Three')];
        $student = $this->person();
        $this->setUser($student);
        $states = [];
        foreach ($pins as $pin) {
            $this->call('view_pin', [(int) $activity->cm->id, (int) $pin->id]);
            $completion = new \completion_info($this->course);
            $states[] = (int) $completion->get_data($activity->cm, false, $student->id)->completionstate;
        }
        $this->assertSame([COMPLETION_INCOMPLETE, COMPLETION_COMPLETE, COMPLETION_COMPLETE], $states);
    }

    /**
     * Backup and restore with and without data of people.
     */
    public function test_backup(): void {
        global $DB, $USER;
        $student = $this->person();
        $activity = $this->used($student);
        $controller = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $controller->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $controller->get_plan()->get_setting('users')->set_value(true);
        $id = $controller->get_backupid();
        $controller->execute_plan();
        $controller->destroy();
        $target = $this->getDataGenerator()->create_course();
        $controller = new \restore_controller(
            $id,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $controller->execute_precheck();
        $controller->execute_plan();
        $controller->destroy();
        $cms = get_fast_modinfo($target)->get_instances_of('hotspot');
        $copy = local\activity::from_cmid((int) reset($cms)->id);
        $this->check_copy($copy, $activity);
        $this->assertSame(1, $DB->count_records('hotspot_telemetry', ['hotspotid' => $copy->id, 'userid' => $student->id]));
        $this->assertSame(1, $DB->count_records('hotspot_pins', ['hotspotid' => $copy->id, 'userid' => $student->id]));

        $actions = \core_courseformat\formatactions::cm($this->course);
        $duplicate = method_exists($actions, 'duplicate')
            ? $actions->duplicate($activity->cm->id)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($activity->cm->id));
        $copy = local\activity::from_cmid((int) $duplicate->id);
        $this->check_copy($copy, $activity);
        $this->assertSame(0, $DB->count_records('hotspot_telemetry', ['hotspotid' => $copy->id]));
        $this->assertSame(0, $DB->count_records_select('hotspot_pins', 'hotspotid = ? AND userid > 0', [$copy->id]));
    }

    /**
     * Checks that a copy points to its own pins and files.
     *
     * @param local\activity $copy
     * @param local\activity $original
     */
    private function check_copy(local\activity $copy, local\activity $original): void {
        $this->assertNotEquals($original->id, $copy->id);
        $pins = array_column((new pins($copy))->all(), null, 'title');
        $this->assertCount(3, $pins);
        $this->assertEquals($pins['Boiler']->id, $pins['Pump']->linkedpinid);
        $this->assertEquals($pins['Pump']->id, $pins['Boiler']->linkedpinid);
        $this->assertEquals($pins['Pump']->id, json_decode($pins['Start']->branchrules)[0]->target);
        $layer = local\layers::get($copy->id, (int) $pins['Boiler']->layerid);
        $this->assertSame('Machines', $layer->name);
        $fs = get_file_storage();
        foreach (['media' => 0, 'media2' => 0, 'content' => $pins['Boiler']->id] as $area => $itemid) {
            $this->assertCount(1, $fs->get_area_files($copy->context->id, 'mod_hotspot', $area, $itemid, 'id', false), $area);
        }
    }

    /**
     * The course reset keeps the pins of the teacher.
     */
    public function test_reset(): void {
        global $DB;
        $activity = $this->used($this->person(), $this->person());
        $status = hotspot_reset_userdata((object) ['reset_hotspot' => 1, 'courseid' => $this->course->id]);
        $this->assertFalse($status[0]['error']);
        $this->assertSame(0, $DB->count_records('hotspot_telemetry'));
        $this->assertSame(3, $DB->count_records('hotspot_pins', ['hotspotid' => $activity->id]));
    }

    /**
     * Deleting leaves nothing behind.
     */
    public function test_delete(): void {
        global $DB;
        $activity = $this->used($this->person());
        $actions = \core_courseformat\formatactions::cm($this->course);
        method_exists($actions, 'delete') ? $actions->delete($activity->cm->id) : course_delete_module($activity->cm->id);
        foreach (['hotspot', 'hotspot_layers', 'hotspot_pins', 'hotspot_telemetry'] as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
        $this->assertFalse($DB->record_exists('files', ['component' => 'mod_hotspot']));
    }

    /**
     * Export and deletion of personal data.
     */
    public function test_privacy(): void {
        global $DB;
        [$ann, $bob, $cem] = [$this->person(), $this->person(), $this->person()];
        $activity = $this->used($ann, $bob, $cem);
        $context = $activity->context;
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int) $ann->id)->get_contextids());
        $list = new userlist($context, 'mod_hotspot');
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing([$ann->id, $bob->id, $cem->id], $list->get_userids());

        provider::export_user_data(new approved_contextlist($ann, 'mod_hotspot', [$context->id]));
        $this->assertTrue(writer::with_context($context)->has_any_data());

        provider::delete_data_for_user(new approved_contextlist($ann, 'mod_hotspot', [$context->id]));
        $this->assertSame(0, $DB->count_records('hotspot_pins', ['userid' => $ann->id]));
        $this->assertSame(1, $DB->count_records('hotspot_pins', ['userid' => $bob->id]));
        provider::delete_data_for_users(new approved_userlist($context, 'mod_hotspot', [$bob->id]));
        $this->assertSame([(string) $cem->id], array_map('strval', $DB->get_fieldset('hotspot_telemetry', 'userid', [])));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('hotspot_telemetry'));
        $this->assertSame(3, $DB->count_records('hotspot_pins'));
    }

    /**
     * The search finds pins, but gives away nothing that is still closed.
     */
    public function test_search(): void {
        set_config('enableglobalsearch', 1);
        $activity = $this->activity();
        $open = $this->pin($activity, 'Open');
        $closed = $this->pin($activity, 'Closed', ['content' => 'Behind the question', 'microcheck' => [
            'type' => 'keyword', 'question' => 'Word?', 'keywords' => ['x'],
        ]]);
        $this->generator->create_note(['hotspotid' => $activity->id, 'userid' => $this->person()->id, 'title' => 'Private']);
        $area = \core_search\manager::get_search_area('mod_hotspot-pin');
        $documents = [];
        foreach ($area->get_document_recordset() as $row) {
            $document = $area->get_document($row);
            if ($document) {
                $documents[$document->get('title')] = json_encode($document->export_for_engine());
            }
        }
        $this->assertArrayHasKey('Open', $documents);
        $this->assertArrayNotHasKey('Private', $documents);
        $this->assertStringNotContainsString('Behind the question', implode($documents));
        $this->setUser($this->person());
        $this->assertSame(\core_search\manager::ACCESS_GRANTED, $area->check_access($open->id));
        $this->assertSame(\core_search\manager::ACCESS_DELETED, $area->check_access($closed->id + 1000));
    }

    /**
     * Every event has a name, a text and a link.
     */
    public function test_events(): void {
        $sink = $this->redirectEvents();
        $student = $this->person();
        $activity = $this->used($student);
        $this->setUser($student);
        $pin = array_key_first((new pins($activity))->all());
        $this->call('check_location', [(int) $activity->cm->id, $pin, 'primary', 1, 0, 0, 0.5, 0.5, 1]);
        $events = array_filter($sink->get_events(), fn($event): bool => $event->component === 'mod_hotspot');
        $this->assertGreaterThan(4, count($events));
        foreach ($events as $event) {
            $this->assertNotEmpty($event::get_name());
            $this->assertStringContainsString((string) $activity->cm->id, $event->get_description() . $event->get_url());
        }
    }
}

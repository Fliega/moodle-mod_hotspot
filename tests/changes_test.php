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

use mod_hotspot\local\media;
use mod_hotspot\local\notes;
use mod_hotspot\local\pins;
use mod_hotspot\local\text;
use mod_hotspot\output\pages;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/base_testcase.php');

/**
 * What changes around a pin: its file, its neighbours, lost answers and unusual names.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hotspot\local\pins
 * @covers     \mod_hotspot\local\notes
 * @covers     \mod_hotspot\local\progress
 * @covers     \mod_hotspot\local\selftest
 * @covers     \mod_hotspot\local\text
 * @covers     \mod_hotspot\output\pages
 */
final class changes_test extends base_testcase {
    /**
     * Replaces the file of an activity, as the settings page does.
     *
     * @param local\activity $activity
     * @param string $name Fixture
     * @return local\activity
     */
    private function replace(local\activity $activity, string $name): local\activity {
        $fs = get_file_storage();
        $fs->delete_area_files($activity->context->id, 'mod_hotspot', 'media');
        $fs->create_file_from_pathname([
            'contextid' => $activity->context->id, 'component' => 'mod_hotspot', 'filearea' => 'media',
            'itemid' => 0, 'filepath' => '/', 'filename' => $name,
        ], __DIR__ . '/fixtures/' . $name);
        media::refresh($activity->id, $activity->context->id);
        return $this->reload($activity);
    }

    /**
     * Files of another kind.
     *
     * @return array[]
     */
    public static function replacements(): array {
        return [
            'picture to source file' => ['cycle.svg', ['place' => '0.1 0.2 0.3 0.4'], 'buffer.py', 'line_range'],
            'source file to picture' => ['buffer.py', ['place' => 'lines 3 5'], 'cycle.svg', 'point'],
            'area to recording' => ['cycle.svg', ['place' => '0.1 0.2 0.3 0.4'], 'heart.wav', 'point'],
            'page 2 of a PDF file to picture' => ['contract.pdf', ['place' => '0.1 0.2', 'pagenum' => 2], 'cycle.svg', 'point'],
            'recording to picture' => ['heart.wav', ['place' => '0.1 0.2', 'timestart' => 2, 'timeend' => 3], 'cycle.svg', 'point'],
        ];
    }

    /**
     * After the file was replaced by another kind, each pin can be read, found, printed, exported and moved.
     *
     * @param string $before
     * @param array $place
     * @param string $after
     * @param string $shape
     * @dataProvider replacements
     */
    public function test_other_kind_of_file(string $before, array $place, string $after, string $shape): void {
        $activity = $this->activity(['media' => $before]);
        $pin = $this->pin($activity, 'Boiler', $place);
        $student = $this->person();
        $this->setUser($student);
        $this->generator->create_note(['hotspotid' => $activity->id, 'userid' => $student->id, 'title' => 'Mine'] + $place);
        $activity = $this->replace($activity, $after);
        $cmid = (int) $activity->cm->id;

        $state = $this->call('get_state', [$cmid]);
        foreach ([$state['pins'][0], $state['notes'][0]] as $item) {
            $this->assertSame([$shape, 1], [$item['shape'], $item['pagenum']]);
            $this->assertEquals([0, 0], [$item['timestart'], $item['timeend']]);
        }
        $sheet = pages::sheet($activity, (int) $student->id);
        $this->assertSame('Text of Boiler', $sheet['pins'][0]['content']);
        $this->assertCount(1, $sheet['notes']);
        $answer = $this->call('check_location', [$cmid, (int) $pin->id, 'primary', 1, 0, 1, 0.5, 0.5, 1]);
        $this->assertIsBool($answer['hit']);

        $this->setAdminUser();
        $geometry = $shape === 'line_range' ? '{"start":8,"end":9}' : '{"x":0.3,"y":0.4}';
        $this->call('move_pin', [$cmid, (int) $pin->id, $geometry, 1, 0, 0]);
        $this->assertSame($geometry, (new pins($activity))->get((int) $pin->id)->geometry);
    }

    /**
     * Somebody who has opened all pins but one completes the activity when a teacher deletes this one.
     */
    public function test_completion_after_delete(): void {
        $activity = $this->activity(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionpins' => 100]);
        $pins = [$this->pin($activity, 'One'), $this->pin($activity, 'Two'), $this->pin($activity, 'Three')];
        [$almost, $half] = [$this->person(), $this->person()];
        foreach ([[$almost, 2], [$half, 1]] as [$person, $count]) {
            $this->setUser($person);
            foreach (array_slice($pins, 0, $count) as $pin) {
                $this->call('view_pin', [(int) $activity->cm->id, (int) $pin->id]);
            }
        }
        $state = fn(\stdClass $person): int => (int) (new \completion_info($this->course))
            ->get_data($activity->cm, false, $person->id)->completionstate;
        $this->assertSame([COMPLETION_INCOMPLETE, COMPLETION_INCOMPLETE], [$state($almost), $state($half)]);
        $this->setAdminUser();
        $this->call('delete_pin', [(int) $activity->cm->id, (int) $pins[2]->id]);
        $this->assertSame([COMPLETION_COMPLETE, COMPLETION_INCOMPLETE], [$state($almost), $state($half)]);
        // Without any pin there is nothing to complete.
        $this->call('delete_pin', [(int) $activity->cm->id, (int) $pins[1]->id]);
        $this->call('delete_pin', [(int) $activity->cm->id, (int) $pins[0]->id]);
        $this->assertSame([COMPLETION_COMPLETE, COMPLETION_COMPLETE], [$state($almost), $state($half)]);
    }

    /**
     * A new private pin that is sent twice, because the answer to the first request was lost, is there once.
     */
    public function test_note_sent_twice(): void {
        $activity = $this->activity();
        $student = $this->person();
        $this->setUser($student);
        $send = fn(array $change = []): int => $this->call('save_note', array_values($change + [
            'cmid' => (int) $activity->cm->id, 'noteid' => 0, 'title' => 'Ask about p<0.05', 'note' => "Line 1\nLine 2",
            'confidence' => 'review', 'shape' => 'point', 'geometry' => '{"x":0.123456789,"y":0.5}',
        ]))['id'];
        $first = $send();
        $this->assertSame($first, $send());
        $this->assertCount(1, (new notes($activity, (int) $student->id))->all());
        // Somebody else, and another text at the same place.
        $this->setUser($this->person());
        $this->assertNotSame($first, $send());
        $this->setUser($student);
        $send(['cmid' => (int) $activity->cm->id, 'noteid' => 0, 'title' => 'Ask about p<0.05', 'note' => 'Other']);
        $this->assertCount(2, (new notes($activity, (int) $student->id))->all());
    }

    /**
     * The form of the editor finds the pin that it has made a moment ago, and no older or other one.
     */
    public function test_pin_sent_twice(): void {
        $clock = $this->mock_clock_with_frozen(1800000000);
        $activity = $this->activity(['media' => 'heart.wav']);
        $place = ['shape' => 'point', 'geometry' => '{"x":0.5,"y":0.5}', 'side' => 'primary', 'timestart' => 2.5, 'timeend' => 4];
        $pin = $this->pin($activity, 'Beat', ['geometry' => ['x' => 0.5, 'y' => 0.5]] + $place);
        $pins = new pins($activity);
        $this->assertSame((int) $pin->id, $pins->find_recent($place + ['title' => ' Beat ']));
        $this->assertSame(0, $pins->find_recent($place + ['title' => 'Beat 2']));
        $this->assertSame(0, $pins->find_recent(['timestart' => 3] + $place + ['title' => 'Beat']));
        $clock->bump(DAYSECS);
        $this->assertSame(0, $pins->find_recent($place + ['title' => 'Beat']));
    }

    /**
     * The browser cannot claim that a picture is a recording to hit every pin.
     */
    public function test_self_test_cannot_be_tricked(): void {
        $activity = $this->activity();
        $pin = $this->pin($activity, 'Boiler', ['place' => '0.1 0.1']);
        $this->setUser($this->person());
        $ask = fn(...$place): bool => $this->call('check_location', [(int) $activity->cm->id, (int) $pin->id, ...$place])['hit'];
        $this->assertFalse($ask('primary', 1, 0, -1, 0.9, 0.9, 1));
        $this->assertFalse($ask('primary', 2, 0, 0, 0.1, 0.1, 1));
        $this->assertTrue($ask('primary', 1, 0, 0, 0.1, 0.1, 1));
    }

    /**
     * Names and what is shown of them.
     *
     * @return array[]
     */
    public static function names(): array {
        return [
            ['If p<0.05 & n>3', 'If p<0.05 & n>3'],
            ['for (i=0; i<n; i++)', 'for (i=0; i<n; i++)'],
            ['List<String> names', 'List<String> names'],
            ['The <script> element', 'The <script> element'],
            ['a < b', 'a < b'],
            ['A &amp; B', 'A & B'],
            ['<b>Bold</b> <span lang="en" class="multilang">word</span>', 'Bold word'],
            ['x</span >y', 'xy'],
            ['100 % <', '100 % <'],
        ];
    }

    /**
     * Signs of a name stay, tags of HTML go.
     *
     * @param string $name
     * @param string $shown
     * @dataProvider names
     */
    public function test_names(string $name, string $shown): void {
        $this->assertSame($shown, text::plain($name, \core\context\system::instance()));
    }

    /**
     * The study sheet shows such a name escaped.
     */
    public function test_sheet_escapes_names(): void {
        global $OUTPUT, $PAGE;
        $activity = $this->activity();
        $this->pin($activity, 'The <script>alert(1)</script> element');
        $student = $this->person();
        $this->setUser($student);
        $this->generator->create_note([
            'hotspotid' => $activity->id, 'userid' => $student->id, 'title' => '<img src=x onerror=alert(1)>', 'note' => 'i<n',
        ]);
        $PAGE->set_url('/');
        $html = $OUTPUT->render_from_template('mod_hotspot/study_sheet', pages::sheet($activity, (int) $student->id));
        $this->assertStringContainsString('The &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('i&lt;n', $html);
    }

    /**
     * The sheet of a learner has the question of a locked pin nowhere near its text.
     */
    public function test_sheet_keeps_locked_text(): void {
        $activity = $this->activity();
        $check = ['type' => 'keyword', 'question' => 'Which?', 'keywords' => ['turbine']];
        $this->pin($activity, 'Turbine', ['microcheck' => $check, 'content' => 'Secret steam']);
        $student = $this->person();
        $this->setUser($student);
        $this->assertStringNotContainsString('Secret', json_encode(pages::sheet($activity, (int) $student->id)));
    }

    /**
     * Files in the text of a pin are as closed as the text itself.
     */
    public function test_files_of_closed_pins(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/hotspot/lib.php');
        $activity = $this->activity();
        $other = $this->activity(['defaultmode' => 'seminar', 'seminarprompt' => 'Where?']);
        $check = ['type' => 'keyword', 'question' => 'Which?', 'keywords' => ['turbine']];
        $locked = (int) $this->pin($activity, 'Turbine', ['microcheck' => $check])->id;
        $open = (int) $this->pin($activity, 'Boiler')->id;
        $solution = (int) $this->pin($other, 'Solution')->id;
        $student = $this->person();
        $this->setUser($student);
        $note = (int) $this->generator->create_note(['hotspotid' => $activity->id, 'userid' => $student->id, 'title' => 'Mine']);
        $may = fn(local\activity $place, int $pin): bool => hotspot_can_see_pin($place, $pin, (int) $student->id);
        $this->assertSame([true, false, false], [$may($activity, $open), $may($activity, $locked), $may($activity, $note)]);
        $this->assertSame([false, false], [$may($other, $solution), $may($other, $open)]);
        $this->call('answer_check', [(int) $activity->cm->id, $locked, 'turbine']);
        $this->assertTrue($may($activity, $locked));
    }

    /**
     * A layer that is sent again, because the answer to the first request was lost, is there once.
     */
    public function test_layer_sent_twice(): void {
        $activity = $this->activity();
        $this->setUser($this->person('editingteacher'));
        $save = fn(string $name, string $color, int $id = 0): int => (int) $this->call(
            'save_layer',
            [(int) $activity->cm->id, $id, $name, $color, true]
        )['id'];
        $before = count(local\layers::all((int) $activity->id));
        $first = $save('Machines', '#15803d');
        $this->assertSame($first, $save('Machines', '#15803d'));
        $this->assertNotSame($first, $save('Machines', '#b91c1c'));
        $this->assertCount($before + 2, local\layers::all((int) $activity->id));
    }
}

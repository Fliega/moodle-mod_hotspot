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

use mod_hotspot\local\analytics;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/base_testcase.php');

/**
 * Web services as each role uses them.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hotspot\external\answer_check
 * @covers     \mod_hotspot\external\check_location
 * @covers     \mod_hotspot\external\delete_layer
 * @covers     \mod_hotspot\external\delete_note
 * @covers     \mod_hotspot\external\delete_pin
 * @covers     \mod_hotspot\external\get_state
 * @covers     \mod_hotspot\external\move_pin
 * @covers     \mod_hotspot\external\order_tour
 * @covers     \mod_hotspot\external\save_layer
 * @covers     \mod_hotspot\external\save_note
 * @covers     \mod_hotspot\external\set_seminar
 * @covers     \mod_hotspot\external\submit_seminar
 * @covers     \mod_hotspot\external\view_pin
 * @covers     \mod_hotspot\local\analytics
 * @covers     \mod_hotspot\local\groups
 * @covers     \mod_hotspot\local\progress
 * @covers     \mod_hotspot\local\selftest
 * @covers     \mod_hotspot\local\seminar
 * @covers     \mod_hotspot\local\state
 */
final class services_test extends base_testcase {
    /** @var string */
    private const PLACE = '{"x":0.5,"y":0.5}';

    /**
     * A pin with a question stays closed until the answer is right.
     */
    public function test_locked_pin(): void {
        $activity = $this->activity();
        $check = ['type' => 'keyword', 'question' => 'Which part?', 'keywords' => ['Blade'], 'hint' => 'It turns'];
        $pin = $this->pin($activity, 'Turbine', ['microcheck' => $check, 'content' => 'Hidden text <script>x</script>']);
        $cmid = (int) $activity->cm->id;
        $this->setUser($this->person());

        $state = $this->call('get_state', [$cmid]);
        $this->assertTrue($state['pins'][0]['locked']);
        $this->assertDoesNotMatchRegularExpression('/Hidden text|Blade|It turns/', json_encode($state));
        $this->assertFalse(hotspot_can_see_pin($activity, (int) $pin->id, (int) $GLOBALS['USER']->id));
        $this->assertSame(['viewed' => 0, 'total' => 1], $this->call('view_pin', [$cmid, (int) $pin->id]));

        $answer = $this->call('answer_check', [$cmid, (int) $pin->id, 'Shaft']);
        $this->assertSame([false, '', 'It turns'], [$answer['correct'], $answer['content'], $answer['hint']]);
        $answer = $this->call('answer_check', [$cmid, (int) $pin->id, ' blade']);
        $this->assertTrue($answer['correct']);
        $this->assertStringContainsString('Hidden text', $answer['content']);
        $this->assertStringNotContainsString('<script', $answer['content']);

        $state = $this->call('get_state', [$cmid]);
        $this->assertSame([false, true], [$state['pins'][0]['locked'], $state['pins'][0]['viewed']]);
        $this->assertTrue(hotspot_can_see_pin($activity, (int) $pin->id, (int) $GLOBALS['USER']->id));
    }

    /**
     * The self-test accepts the shape and tells how close a place was.
     */
    public function test_self_test(): void {
        global $DB;
        $activity = $this->activity();
        $boiler = $this->pin($activity, 'Boiler', ['place' => '0.1 0.1 0.2 0.2']);
        $this->pin($activity, 'Pump', ['place' => '0.8 0.8 0.1 0.1']);
        $student = $this->person();
        $this->setUser($student);
        $aim = fn(float $x, float $y): array => $this->call('check_location', [
            (int) $activity->cm->id, (int) $boiler->id, 'primary', 1, 0, 0, $x, $y, 1.6,
        ]);
        $this->assertSame(['hit' => true, 'near' => false, 'landed' => ''], $aim(0.2, 0.2));
        $this->assertSame(['hit' => false, 'near' => true, 'landed' => ''], $aim(0.33, 0.2));
        $this->assertSame(['hit' => false, 'near' => false, 'landed' => 'Pump'], $aim(0.85, 0.85));
        $rows = $DB->get_records_menu('hotspot_telemetry', ['userid' => $student->id], '', 'status, attempts');
        $this->assertEquals(['selftest_hit' => 1, 'selftest_miss' => 2], $rows);
        $activity->update(['allowselftest' => 0]);
        $this->assert_refused('error_selftestoff', fn() => $aim(0.2, 0.2));
    }

    /**
     * Lines and moments in the self-test.
     */
    public function test_self_test_lines_and_time(): void {
        $code = $this->activity(['media' => 'buffer.py']);
        $pin = $this->pin($code, 'Race', ['place' => 'lines 8 10']);
        $sound = $this->activity(['media' => 'heart.wav']);
        $beat = $this->pin($sound, 'Beat', ['timestart' => 4, 'timeend' => 5]);
        $line = fn(int $line): array => $this->call('check_location', [
            (int) $code->cm->id, (int) $pin->id, 'primary', 1, 0, $line,
        ]);
        $this->assertTrue($line(9)['hit']);
        $this->assertTrue($line(11)['near']);
        $this->assertFalse($line(14)['near']);
        $time = fn(float $time): bool => $this->call('check_location', [
            (int) $sound->cm->id, (int) $beat->id, 'primary', 1, $time, -1,
        ])['hit'];
        $this->assertSame([true, true, false], [$time(4.5), $time(6.9), $time(8)]);
    }

    /**
     * In a seminar nobody sees anything before the results are shown.
     */
    public function test_seminar(): void {
        $activity = $this->activity(['defaultmode' => 'seminar', 'seminarprompt' => 'Where?']);
        $solution = $this->pin($activity, 'Solution', ['content' => 'Expert view']);
        $cmid = (int) $activity->cm->id;
        [$ann, $bob, $teacher] = [$this->person(), $this->person(), $this->person('editingteacher')];

        $this->setUser($ann);
        $this->call('submit_seminar', [$cmid, 'point', self::PLACE]);
        $this->call('submit_seminar', [$cmid, 'point', '{"x":0.25,"y":0.75}']);
        $this->setUser($bob);
        $state = $this->call('get_state', [$cmid]);
        $this->assertSame([[], [], 0, null], [
            $state['pins'], $state['seminar']['points'], $state['seminar']['count'], $state['seminar']['own'],
        ]);
        $this->assertStringNotContainsString('Expert view', json_encode($state));
        $this->assert_refused('error_seminarhidden', fn() => $this->call('view_pin', [$cmid, (int) $solution->id]));
        $this->assert_refused('error_selftestoff', fn() => $this->call('check_location', [$cmid, (int) $solution->id]));
        $this->assert_refused('nopermissions', fn() => $this->call('set_seminar', [$cmid, true]));

        $this->setUser($teacher);
        $this->assertSame(1, $this->call('get_state', [$cmid])['seminar']['count']);
        $this->assert_refused('nopermissions', fn() => $this->call('submit_seminar', [$cmid, 'point', self::PLACE]));
        $this->call('set_seminar', [$cmid, true]);

        $this->setUser($bob);
        $state = $this->call('get_state', [$cmid]);
        $this->assertCount(1, $state['pins']);
        $this->assertSame([0.25, 0.75], [$state['seminar']['points'][0]['x'], $state['seminar']['points'][0]['y']]);
        $this->assertArrayNotHasKey('userid', $state['seminar']['points'][0]);
        $this->assert_refused('error_seminarclosed', fn() => $this->call('submit_seminar', [$cmid, 'point', self::PLACE]));

        $this->setUser($teacher);
        $this->call('set_seminar', [$cmid, false, true]);
        $this->assertSame(0, $this->call('get_state', [$cmid])['seminar']['count']);
    }

    /**
     * Separate groups in the results of a seminar and in the report.
     */
    public function test_separate_groups(): void {
        $activity = $this->separate($this->activity(['defaultmode' => 'seminar']));
        $pin = $this->pin($activity, 'Boiler');
        $cmid = (int) $activity->cm->id;
        [$ann, $bob, $cem, $tutor] = [$this->person(), $this->person(), $this->person(), $this->person('teacher')];
        $this->group($ann, $tutor);
        $second = $this->group($bob);
        foreach ([$ann, $bob, $cem] as $student) {
            $this->setUser($student);
            $this->call('submit_seminar', [$cmid, 'point', self::PLACE]);
        }
        $this->setAdminUser();
        $this->call('set_seminar', [$cmid, true]);
        foreach ([$ann, $bob, $cem] as $student) {
            $this->setUser($student);
            $this->call('view_pin', [$cmid, (int) $pin->id]);
        }
        $points = function (\stdClass $person) use ($cmid): int {
            $this->setUser($person);
            return count($this->call('get_state', [$cmid])['seminar']['points']);
        };
        $this->assertSame([1, 0], [$points($ann), $points($cem)]);

        $activity = $this->reload($activity);
        $figures = fn(int $viewer, int $group = 0): array => [
            (new analytics($activity, $viewer, $group))->learners(),
            (new analytics($activity, $viewer, $group))->rows()[0]['viewed'],
        ];
        $this->assertSame([1, 1], $figures((int) $tutor->id));
        $this->assertSame([0, 0], $figures((int) $tutor->id, $second));
        $this->assertSame([3, 3], $figures((int) get_admin()->id));
        $this->assertSame([1, 1], $figures((int) get_admin()->id, $second));
    }

    /**
     * A guest reads the pins where the course allows it, and leaves no traces.
     */
    public function test_guest(): void {
        global $DB;
        $activity = $this->activity();
        $pin = $this->pin($activity, 'Boiler');
        $cmid = (int) $activity->cm->id;
        $enrol = $DB->get_record('enrol', ['courseid' => $activity->cm->course, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($enrol, ENROL_INSTANCE_ENABLED);
        $this->setGuestUser();
        $this->assertCount(1, $this->call('get_state', [$cmid])['pins']);
        $this->call('view_pin', [$cmid, (int) $pin->id]);
        $this->assertSame(0, $DB->count_records('hotspot_telemetry'));
        $note = [$cmid, 0, 'Mine', 'Text', 'review', 'point', self::PLACE];
        $this->assert_refused('nopermissions', fn() => $this->call('save_note', $note));
        $this->assertSame(1, $DB->count_records('hotspot_pins'));
    }

    /**
     * Services for teachers refuse learners, and nobody else is recorded.
     */
    public function test_roles(): void {
        global $DB;
        $activity = $this->activity();
        $pin = $this->pin($activity, 'Boiler');
        $cmid = (int) $activity->cm->id;
        $id = (int) $pin->id;
        $calls = [
            'move_pin' => [$cmid, $id, self::PLACE],
            'delete_pin' => [$cmid, $id],
            'order_tour' => [$cmid, [$id]],
            'save_layer' => [$cmid, 0, 'x', '#000000', true],
            'delete_layer' => [$cmid, 1],
            'get_state' => [$cmid, true],
        ];
        foreach (['student', 'teacher'] as $role) {
            $this->setUser($this->person($role));
            foreach ($calls as $name => $args) {
                $this->assert_refused('nopermissions', fn() => $this->call($name, $args));
            }
        }
        $this->setUser($this->person('editingteacher'));
        $this->call('view_pin', [$cmid, $id]);
        $this->assertSame(0, $DB->count_records('hotspot_telemetry'));
        $this->call('move_pin', [$cmid, $id, '{"x":0.1,"y":0.2}']);
        $this->assertSame('{"x":0.1,"y":0.2}', $DB->get_field('hotspot_pins', 'geometry', ['id' => $id]));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        $this->call('get_state', [$cmid]);
    }

    /**
     * Private pins through the services.
     */
    public function test_private_pins(): void {
        $cmid = (int) $this->activity()->cm->id;
        [$ann, $bob] = [$this->person(), $this->person()];
        $this->setUser($ann);
        $note = $this->call('save_note', [$cmid, 0, '<b>Ann</b> & I', 'p<0.05', 'review', 'point', self::PLACE])['id'];
        $state = $this->call('get_state', [$cmid]);
        $this->assertSame(['<b>Ann</b> & I', 'p<0.05'], [$state['notes'][0]['title'], $state['notes'][0]['note']]);
        $this->setUser($bob);
        $this->assertSame([], $this->call('get_state', [$cmid])['notes']);
        try {
            $this->call('delete_note', [$cmid, $note]);
            $this->fail('Bob deleted the pin of Ann');
        } catch (\dml_missing_record_exception) {
            $this->setUser($ann);
            $this->call('delete_note', [$cmid, $note]);
        }
        $this->assertSame([], $this->call('get_state', [$cmid])['notes']);
    }
}

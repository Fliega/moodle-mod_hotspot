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

use mod_hotspot\local\pins;
use mod_hotspot\local\progress;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/base_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Restore of a backup file that somebody has edited.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \restore_hotspot_activity_structure_step
 */
final class restore_test extends base_testcase {
    /**
     * Copies the course through a backup whose file is changed on the way.
     *
     * @param callable $edit Gets the description of the activity as a document and its path finder
     * @return local\activity The copy
     */
    private function copy_edited(callable $edit): local\activity {
        global $CFG, $USER;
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
        [$path] = glob("$CFG->tempdir/backup/$id/activities/hotspot_*/hotspot.xml");
        $document = new \DOMDocument();
        $document->load($path);
        $edit($document, new \DOMXPath($document));
        $document->save($path);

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
        return local\activity::from_cmid((int) reset($cms)->id);
    }

    /**
     * Sets fields of all elements with a name.
     *
     * @param \DOMXPath $finder
     * @param string $element
     * @param array $values
     */
    private static function set(\DOMXPath $finder, string $element, array $values): void {
        foreach ($values as $name => $value) {
            foreach ($finder->query("//$element/$name") as $node) {
                $node->textContent = $value;
            }
        }
    }

    /**
     * Words where numbers belong do not stop the restore, and the values stay in their limits.
     */
    public function test_words_instead_of_numbers(): void {
        $activity = $this->activity();
        $layer = $this->generator->create_layer(['hotspotid' => $activity->id, 'name' => 'Machines']);
        $this->pin($activity, 'Boiler', ['layerid' => $layer]);
        $copy = $this->copy_edited(function (\DOMDocument $document, \DOMXPath $finder): void {
            self::set($finder, 'hotspot', ['completionpins' => 'all', 'introformat' => 'x', 'timemodified' => 'today']);
            self::set($finder, 'layer', ['sortorder' => 'first', 'color' => 'red;}', 'visibledefault' => 'yes']);
            self::set($finder, 'pin', [
                'pagenum' => 'seven', 'timestart' => 'now', 'timeend' => '-4', 'tourorder' => 'last', 'linkedpinid' => 'next',
                'layerid' => 'Machines', 'contentformat' => '77', 'timecreated' => '1e30', 'timemodified' => 'x',
            ]);
        });
        $pins = (new pins($copy))->all();
        $this->assertCount(1, $pins);
        $pin = reset($pins);
        $this->assertSame('Boiler', $pin->title);
        $this->assertEquals([1, 0, null, null, FORMAT_HTML], [
            $pin->pagenum, $pin->tourorder, $pin->linkedpinid, $pin->layerid, $pin->contentformat,
        ]);
        $this->assertEquals(0, $copy->record->completionpins);
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($copy->cm->course), 'student'));
        $state = $this->call('get_state', [(int) $copy->cm->id]);
        $this->assertStringContainsString('Text of Boiler', $state['pins'][0]['content']);
        $colors = array_column($state['layers'], 'color');
        $this->assertCount(count($colors), preg_grep('/^#[0-9a-f]{6}$/', $colors));
    }

    /**
     * A pin of a teacher cannot come back as an answer in a seminar, and a learner has one answer there.
     */
    public function test_seminar_pins(): void {
        global $DB;
        $activity = $this->activity(['defaultmode' => 'seminar', 'seminarprompt' => 'Where?']);
        $this->pin($activity, 'Solution');
        $student = $this->person();
        $this->setUser($student);
        $this->call('submit_seminar', [(int) $activity->cm->id, 'point', '{"x":0.1,"y":0.1}']);
        $this->setAdminUser();
        $copy = $this->copy_edited(function (\DOMDocument $document, \DOMXPath $finder): void {
            self::set($finder, 'pin[userid=0]', ['seminar' => '1']);
            $own = $finder->query('//pin[userid>0]')->item(0);
            $second = $own->cloneNode(true);
            $second->setAttribute('id', '999999');
            $own->parentNode->appendChild($second);
        });
        $this->assertSame(1, $DB->count_records('hotspot_pins', ['hotspotid' => $copy->id, 'seminar' => 1]));
        $this->assertSame(['Solution'], array_values(array_column((new pins($copy))->all(), 'title')));
        $this->getDataGenerator()->enrol_user($student->id, $copy->cm->course, 'student');
        $this->setUser($student);
        $this->assertNotNull($this->call('get_state', [(int) $copy->cm->id])['seminar']['own']);
    }

    /**
     * The same action twice, an unknown status and a huge number of attempts.
     */
    public function test_actions(): void {
        global $DB;
        $activity = $this->activity();
        $pin = $this->pin($activity, 'Boiler');
        $student = $this->person();
        $this->setUser($student);
        (new progress($activity, (int) $student->id))->record($pin, progress::VIEWED);
        $this->setAdminUser();
        $copy = $this->copy_edited(function (\DOMDocument $document, \DOMXPath $finder): void {
            $action = $finder->query('//action')->item(0);
            self::set($finder, 'action', ['attempts' => '99999999999999']);
            foreach (['viewed', 'hacked'] as $index => $status) {
                $more = $action->cloneNode(true);
                $more->setAttribute('id', (string) (999990 + $index));
                $action->parentNode->appendChild($more);
                $finder->query('status', $more)->item(0)->textContent = $status;
            }
        });
        $rows = $DB->get_records('hotspot_telemetry', ['hotspotid' => $copy->id]);
        $this->assertCount(1, $rows);
        $this->assertEquals(1000000, reset($rows)->attempts);
    }

    /**
     * Limits of pins and layers hold, and a place that is no place is left out.
     */
    public function test_limits(): void {
        global $DB;
        $activity = $this->activity();
        $this->pin($activity, 'Boiler');
        $this->pin($activity, 'Damaged');
        $DB->set_field('hotspot_pins', 'contentformat', FORMAT_PLAIN, ['hotspotid' => $activity->id]);
        $copy = $this->copy_edited(function (\DOMDocument $document, \DOMXPath $finder): void {
            $finder->query('//pin[title="Damaged"]/geometry')->item(0)->textContent = '{"x":"<script>","y":0.5}';
            foreach (['pin' => pins::MAX + 5, 'layer' => local\layers::MAX + 5] as $name => $count) {
                $first = $finder->query("//$name")->item(0);
                for ($i = 0; $i < $count; $i++) {
                    $more = $first->cloneNode(true);
                    $more->setAttribute('id', (string) (900000 + $i));
                    $first->parentNode->appendChild($more);
                }
            }
        });
        $this->assertSame(pins::MAX - 1, $DB->count_records('hotspot_pins', ['hotspotid' => $copy->id]));
        $this->assertSame(0, $DB->count_records('hotspot_pins', ['hotspotid' => $copy->id, 'title' => 'Damaged']));
        $this->assertEquals([FORMAT_PLAIN], array_values(array_unique(array_column((new pins($copy))->all(), 'contentformat'))));
        $this->assertSame(local\layers::MAX, $DB->count_records('hotspot_layers', ['hotspotid' => $copy->id]));
    }
}

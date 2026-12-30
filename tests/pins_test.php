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

use mod_hotspot\local\layers;
use mod_hotspot\local\media;
use mod_hotspot\local\notes;
use mod_hotspot\local\pins;
use mod_hotspot\local\progress;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/base_testcase.php');

/**
 * Pins, layers, files and private pins.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hotspot\local\pins
 * @covers     \mod_hotspot\local\layers
 * @covers     \mod_hotspot\local\media
 * @covers     \mod_hotspot\local\notes
 */
final class pins_test extends base_testcase {
    /**
     * Names of files and what they are.
     *
     * @return array[]
     */
    public static function file_provider(): array {
        return [
            ['cycle.svg', 'image'], ['contract.pdf', 'pdf'], ['buffer.py', 'code'], ['heart.wav', 'audio'],
            ['talk.vtt', null], ['other.h5p', null],
        ];
    }

    /**
     * The kind of a file is found.
     *
     * @dataProvider file_provider
     * @param string $name
     * @param string|null $type
     */
    public function test_media_type(string $name, ?string $type): void {
        $activity = $this->activity(['media' => $name]);
        $this->assertSame($type, $activity->record->mediatype);
    }

    /**
     * Which files can be shown together.
     */
    public function test_media_pairs(): void {
        $this->assertTrue(media::fits('image', 'image'));
        $this->assertTrue(media::fits('video', 'code'));
        $this->assertFalse(media::fits('image', 'pdf'));
        $this->assertFalse(media::fits('video', 'video'));
        $this->assertSame('1', (string) $this->activity(['media2' => 'cycle_after.svg'])->record->diffenabled);
        $this->assertSame('0', (string) $this->activity(['media2' => 'contract.pdf'])->record->diffenabled);
    }

    /**
     * Lines of a source file with Windows line ends, a byte order mark and an old encoding.
     */
    public function test_source_lines(): void {
        $file = fn(string $name, string $text): \stored_file => get_file_storage()->create_file_from_string([
            'contextid' => \core\context\system::instance()->id, 'component' => 'mod_hotspot', 'filearea' => 'media',
            'itemid' => 0, 'filepath' => '/', 'filename' => $name,
        ], $text);
        $this->assertSame(['a', '', 'b'], media::lines($file('a.py', "\u{FEFF}a\r\n\r\nb\r\n\r\n")));
        $this->assertSame(['Müller'], media::lines($file('b.py', "M\xFCller")));
        $this->assertCount(media::MAX_LINES, media::lines($file('c.py', str_repeat("x\n", 6000))));
        $this->assertNull(media::detect($file('d.py', str_repeat('x', media::MAX_CODE + 1))));
    }

    /**
     * Only shapes that fit the file can be saved.
     */
    public function test_shape_fits_file(): void {
        $image = $this->activity();
        $this->assert_refused('error_geometry', fn() => $this->pin($image, 'Lines', ['place' => 'lines 1 2']));
        $code = $this->activity(['media' => 'buffer.py']);
        $this->assert_refused('error_geometry', fn() => $this->pin($code, 'Point'));
        $this->assertSame('{"start":2,"end":4}', $this->pin($code, 'Lines', ['place' => 'lines 2 4'])->geometry);
        $this->assert_refused('error_name', fn() => $this->pin($image, '   '));
    }

    /**
     * Tour order, choices and links stay in order when a pin is deleted.
     */
    public function test_delete_cleans_up(): void {
        global $DB;
        $activity = $this->activity(['media2' => 'cycle_after.svg']);
        $first = $this->pin($activity, 'First');
        $second = $this->pin($activity, 'Second', ['side' => 'secondary', 'linkedpinid' => $first->id]);
        $third = $this->pin($activity, 'Third', ['branches' => [['label' => 'Go', 'target' => $second->id]]]);
        $this->assertEquals($second->id, $DB->get_field('hotspot_pins', 'linkedpinid', ['id' => $first->id]));

        $pins = new pins($activity);
        $pins->order_tour([$third->id, $first->id, $second->id]);
        $order = array_column($pins->all(), 'tourorder', 'title');
        $this->assertEquals(['Third' => 1, 'First' => 2, 'Second' => 3], $order);

        $student = $this->person();
        $this->setUser($student);
        (new progress($activity, (int) $student->id))->record($second, progress::VIEWED);
        $pins->delete((int) $second->id);
        $this->assertFalse($DB->record_exists('hotspot_telemetry', ['pinid' => $second->id]));
        $this->assertNull($DB->get_field('hotspot_pins', 'linkedpinid', ['id' => $first->id]));
        $this->assertSame([], (new local\state($activity, 0))->branches($pins->get((int) $third->id)));
        $this->assertEquals(['Third' => 1, 'First' => 2], array_column($pins->all(), 'tourorder', 'title'));
    }

    /**
     * A pin of another activity cannot be read or used as a target.
     */
    public function test_other_activity(): void {
        $mine = $this->activity();
        $foreign = $this->pin($this->activity(), 'Foreign');
        $layer = $this->generator->create_layer(['hotspotid' => $foreign->hotspotid, 'name' => 'Foreign']);
        $this->expectException(\dml_missing_record_exception::class);
        try {
            (new pins($mine))->get((int) $foreign->id);
        } catch (\dml_missing_record_exception) {
            $pin = $this->pin($mine, 'Mine', ['branches' => [['label' => 'x', 'target' => $foreign->id]]]);
            $this->assertNull($pin->branchrules);
            $this->pin($mine, 'Mine', ['layerid' => $layer]);
        }
    }

    /**
     * Layers have a safe colour, and deleting one keeps its pins.
     */
    public function test_layers(): void {
        global $DB;
        $activity = $this->activity();
        $this->assertSame('#1d4ed8', layers::color('red;background:url(x)'));
        $id = $this->generator->create_layer(['hotspotid' => $activity->id, 'name' => 'Pumps', 'color' => '#ABCDEF']);
        $pin = $this->pin($activity, 'Pump', ['layerid' => $id]);
        layers::delete($activity->id, $id);
        $this->assertNull($DB->get_field('hotspot_pins', 'layerid', ['id' => $pin->id]));
    }

    /**
     * Private pins belong to one person and are limited.
     */
    public function test_notes(): void {
        global $DB;
        [$ann, $bob] = [$this->person(), $this->person()];
        $activity = $this->activity();
        $id = $this->generator->create_note(['hotspotid' => $activity->id, 'userid' => $ann->id, 'title' => 'Mine']);
        $this->assertCount(1, (new notes($activity, (int) $ann->id))->all());
        $this->assertCount(0, (new notes($activity, (int) $bob->id))->all());
        $place = ['shape' => 'point', 'geometry' => ['x' => 0, 'y' => 0], 'title' => 'x', 'note' => '', 'confidence' => 'none'];
        try {
            (new notes($activity, (int) $bob->id))->save($id, $place);
            $this->fail('Bob changed the pin of Ann');
        } catch (\dml_missing_record_exception) {
            $this->assertSame('Mine', $DB->get_field('hotspot_pins', 'title', ['id' => $id]));
        }
        $rows = array_fill(0, notes::MAX - 1, ['hotspotid' => $activity->id, 'userid' => $ann->id, 'title' => 'x',
            'geometry' => '{}', 'shape' => 'point', 'timecreated' => 1, 'timemodified' => 1]);
        $DB->insert_records('hotspot_pins', $rows);
        $this->assert_refused('error_limit', fn() => (new notes($activity, (int) $ann->id))->save(0, $place));
        $activity->update(['allowstudentpins' => 0]);
        $this->assert_refused('error_notesoff', fn() => (new notes($activity, (int) $bob->id))->save(0, $place));
    }
}

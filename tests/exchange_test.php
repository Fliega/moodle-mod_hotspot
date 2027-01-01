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

use mod_hotspot\local\h5p_migrator;
use mod_hotspot\local\pins;
use mod_hotspot\local\quiz_exporter;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/base_testcase.php');

/**
 * Export to the question bank and import from H5P.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hotspot\local\quiz_exporter
 * @covers     \mod_hotspot\local\h5p_migrator
 */
final class exchange_test extends base_testcase {
    /**
     * Picture of a page as the browser sends it.
     *
     * @param int $width
     * @param int $height
     * @return string
     */
    private static function picture(int $width, int $height): string {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));
        return base64_encode(ob_get_clean());
    }

    /**
     * Each kind of pin becomes the right question.
     */
    public function test_questions(): void {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $activity = $this->activity();
        $check = fn(array $data): array => ['microcheck' => $data + ['question' => 'If p<0.05 & n>3?']];
        $this->pin($activity, 'Boiler', ['place' => '0.25 0.5', 'content' => '<p>Makes steam ]]> here</p>']);
        $this->pin($activity, 'Pump & <b>', ['place' => '0.99 0.99', 'content' => '<p>Moves water</p>']);
        $this->pin($activity, 'Empty', ['content' => '']);
        $this->pin($activity, 'Number', $check(['type' => 'numeric', 'answer' => 0.42, 'tol' => 0.01]));
        $this->pin($activity, 'Word', $check(['type' => 'keyword', 'keywords' => ['a*b', 'c']]));
        $this->pin($activity, 'Many', $check(['type' => 'multi', 'options' => ['A', 'B', 'C'], 'correct' => [0, 2]]));
        $ids = array_keys((new pins($activity))->all());

        $target = array_key_first(quiz_exporter::targets($activity));
        $images = ['primary-1' => self::picture(600, 400)];
        $sink = $this->redirectEvents();
        $this->assertSame(6, (new quiz_exporter($activity, $ids))->export($target, true, $images));
        $events = array_filter($sink->get_events(), fn($event): bool => $event instanceof event\questions_exported);
        $this->assertCount(1, $events);

        $questions = [];
        foreach ($this->questions() as $question) {
            $questions[$question->qtype . ':' . $question->name] = $question;
        }
        $this->assertEqualsCanonicalizing([
            'multichoice:Boiler', 'multichoice:Pump &', 'numerical:Number', 'shortanswer:Word', 'multichoice:Many',
            'ddimageortext:' . $activity->record->name,
        ], array_keys($questions));
        $this->assertStringContainsString('Makes steam ]]> here', $questions['multichoice:Boiler']->questiontext);
        $this->assertStringContainsString('p&lt;0.05 &amp; n&gt;3', $questions['numerical:Number']->questiontext);
        $this->assertContains('a\*b', array_column($questions['shortanswer:Word']->options->answers, 'answer'));
        $fractions = array_column($questions['multichoice:Many']->options->answers, 'fraction');
        $this->assertEqualsWithDelta([0.5, -1.0, 0.5], array_map('floatval', $fractions), 0.0001);
        $drops = array_values($questions['ddimageortext:' . $activity->record->name]->options->drops);
        $this->assertEquals([110, 188], [$drops[0]->xleft, $drops[0]->ytop]);
        $this->assertLessThanOrEqual(520, $drops[1]->xleft);
    }

    /**
     * All questions of the site.
     *
     * @return \stdClass[]
     */
    private function questions(): array {
        global $DB;
        return array_map(
            fn($id): \stdClass => \question_bank::load_question_data((int) $id),
            $DB->get_fieldset_select('question', 'id', "qtype <> 'random'")
        );
    }

    /**
     * What cannot be exported is refused.
     */
    public function test_export_refuses(): void {
        $activity = $this->activity();
        $pin = $this->pin($activity, 'Alone');
        $exporter = new quiz_exporter($activity, [$pin->id]);
        $target = array_key_first(quiz_exporter::targets($activity));
        $this->assert_refused('error_noquestions', fn() => $exporter->export($target, true, []));
        $other = $this->pin($activity, 'Second');
        $exporter = new quiz_exporter($activity, [$pin->id, $other->id]);
        $this->assert_refused('error_target', fn() => $exporter->export('c999999', true, []));
        $large = ['primary-1' => self::picture(1500, 10)];
        $this->assert_refused('error_image', fn() => $exporter->export($target, true, $large));
        $this->assert_refused('error_image', fn() => $exporter->export($target, true, ['primary-1' => base64_encode('<?php')]));
        $this->setUser($this->person());
        $this->assertSame([], quiz_exporter::targets($activity));
    }

    /**
     * Package from the fixtures.
     *
     * @param string $name
     * @return \stored_file
     */
    private function package(string $name): \stored_file {
        return get_file_storage()->create_file_from_pathname([
            'contextid' => \core\context\system::instance()->id, 'component' => 'mod_hotspot', 'filearea' => 'test',
            'itemid' => 0, 'filepath' => '/', 'filename' => $name,
        ], __DIR__ . '/fixtures/' . $name);
    }

    /**
     * A package becomes an activity with its pins, texts and pictures.
     */
    public function test_h5p(): void {
        $activity = (new h5p_migrator($this->package('hotspots.h5p')))->create($this->course, 0);
        $this->assertSame('Steam & power', $activity->cm->name);
        $this->assertSame('image', $activity->record->mediatype);
        $pins = array_values((new pins($activity))->all());
        $this->assertSame(['Boiler', 'Condenser', 'Pin 3'], array_column($pins, 'title'));
        $this->assertEquals(['x' => 0.175, 'y' => 0.54], json_decode($pins[0]->geometry, true));
        $this->assertStringContainsString('Water becomes steam.', $pins[0]->content);
        $this->assertStringNotContainsString('<script', $pins[0]->content);
        $this->assertStringContainsString('@@PLUGINFILE@@/file-2.svg', $pins[0]->content);
        $this->assertStringContainsString('alt="Detail &amp; more"', $pins[0]->content);
        $this->assertStringContainsString('https://example.com/talk.mp4', $pins[1]->content);
        // The second picture points out of the content folder.
        $this->assertStringNotContainsString('<img', $pins[1]->content);
        $layers = local\layers::all($activity->id);
        $this->assertSame('#981d99', reset($layers)->color);
    }

    /**
     * Writes a package whose description is changed.
     *
     * @param callable $edit Gets the content and returns the new one
     * @param string[] $files More files by name
     * @return \stored_file
     */
    private function edited_package(callable $edit, array $files = []): \stored_file {
        $path = make_request_directory() . '/edited.h5p';
        copy(__DIR__ . '/fixtures/hotspots.h5p', $path);
        $zip = new \ZipArchive();
        $zip->open($path);
        $content = json_decode($zip->getFromName('content/content.json'), true);
        $zip->addFromString('content/content.json', json_encode($edit($content)));
        foreach ($files as $name => $text) {
            $zip->addFromString($name, $text);
        }
        $zip->close();
        return get_file_storage()->create_file_from_pathname([
            'contextid' => \core\context\system::instance()->id, 'component' => 'mod_hotspot', 'filearea' => 'test',
            'itemid' => 1, 'filepath' => '/', 'filename' => 'edited.h5p',
        ], $path);
    }

    /**
     * A package that fails half way leaves no activity behind.
     */
    public function test_h5p_leaves_nothing_half_made(): void {
        global $DB;
        $package = $this->edited_package(function (array $content): array {
            $content['hotspots'][1]['position']['x'] = '1e999';
            return $content;
        });
        $migrator = new h5p_migrator($package);
        $this->assert_refused('error_geometry', fn() => $migrator->create($this->course, 0));
        $this->assertSame(0, $DB->count_records('hotspot'));
        $this->assertSame(0, $DB->count_records('hotspot_pins'));
        $this->assertSame([], get_fast_modinfo($this->course)->get_instances_of('hotspot'));
    }

    /**
     * An image that no browser shows is refused before an activity is made.
     */
    public function test_h5p_image_kind(): void {
        global $DB;
        $bitmap = 'BM' . pack('VvvVVVVvvVVVVVV', 58, 0, 0, 54, 40, 1, 1, 1, 24, 0, 4, 0, 0, 0, 0) . "\0\0\0\0";
        $package = $this->edited_package(function (array $content): array {
            $content['image']['path'] = 'images/old.bmp';
            return $content;
        }, ['content/images/old.bmp' => $bitmap]);
        $migrator = new h5p_migrator($package);
        $this->assert_refused('error_h5pimage', fn() => $migrator->create($this->course, 0));
        $this->assertSame(0, $DB->count_records('hotspot'));
    }

    /**
     * Texts from the plain text area keep their signs and lines, and a name keeps what follows after "p<".
     */
    public function test_plain_texts_in_questions(): void {
        global $DB;
        $activity = $this->activity();
        $first = $this->pin($activity, 'If p<0.05', ['content' => "Reject p<0.05\nsecond line"]);
        $this->pin($activity, 'Other');
        $DB->set_field('hotspot_pins', 'contentformat', FORMAT_PLAIN, ['id' => $first->id]);
        $target = array_key_first(quiz_exporter::targets($activity));
        (new quiz_exporter($activity, array_keys((new pins($activity))->all())))->export($target, true, []);
        $question = array_column($this->questions(), null, 'name')['If p< 0.05'];
        $this->assertStringContainsString('Reject p&lt;0.05', $question->questiontext);
        $this->assertMatchesRegularExpression('~<br ?/?>\s*second line~', $question->questiontext);
        $this->assertContains('If p&lt;0.05', array_column($question->options->answers, 'answer'));
    }

    /**
     * Packages of another kind and damaged ones are refused.
     */
    public function test_h5p_refuses(): void {
        $this->assert_refused('error_h5ptype', fn() => new h5p_migrator($this->package('other.h5p')));
        $this->assert_refused('error_h5p', fn() => new h5p_migrator($this->package('cycle.svg')));
        $this->assertDebuggingCalled();
    }

    /**
     * Only activities with image hotspots are offered.
     */
    public function test_h5p_candidates(): void {
        foreach (['hotspots.h5p', 'other.h5p'] as $name) {
            $this->getDataGenerator()->create_module('h5pactivity', [
                'course' => $this->course->id, 'name' => $name, 'packagefilepath' => __DIR__ . '/fixtures/' . $name,
            ]);
        }
        $candidates = h5p_migrator::candidates($this->course);
        $this->assertSame(['hotspots.h5p'], array_values(array_map(fn($file): string => $file->get_filename(), $candidates)));
    }
}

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

use mod_hotspot\local\microcheck;

/**
 * Questions before the text of a pin.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hotspot\local\microcheck
 */
final class microcheck_test extends \advanced_testcase {
    /**
     * Answers.
     *
     * @return array[]
     */
    public static function answer_provider(): array {
        $single = ['type' => 'single', 'options' => ['A', 'B'], 'correct' => [1]];
        $multi = ['type' => 'multi', 'options' => ['A', 'B', 'C'], 'correct' => [2, 0]];
        $number = ['type' => 'numeric', 'answer' => 0.42, 'tol' => 0.01];
        $word = ['type' => 'keyword', 'keywords' => ['Mitral valve', 'Übergang']];
        $pattern = ['type' => 'regex', 'pattern' => 'colou?r|a/b'];
        return [
            [$single, '1', true],
            [$single, '0', false],
            [$single, '0,1', false],
            [$single, '', false],
            [$multi, '0,2', true],
            [$multi, '2,0', true],
            [$multi, '0', false],
            [$multi, '0,1,2', false],
            [$number, '0.43', true],
            [$number, '0,43', true],
            [$number, ' 0.41 ', true],
            [$number, '0.44', false],
            [$number, 'about 0.42', false],
            [$word, 'mitral  VALVE ', true],
            [$word, 'übergang', true],
            [$word, 'mitral', false],
            [$pattern, 'Color', true],
            [$pattern, 'a/b', true],
            [$pattern, 'colours', false],
        ];
    }

    /**
     * Right and wrong answers.
     *
     * @dataProvider answer_provider
     * @param array $check
     * @param string $answer
     * @param bool $expected
     */
    public function test_evaluate(array $check, string $answer, bool $expected): void {
        $stored = microcheck::normalise($check + ['question' => 'Which?']);
        $this->assertNull(microcheck::diagnose($check + ['question' => 'Which?']));
        $this->assertSame($expected, microcheck::evaluate($stored, $answer));
    }

    /**
     * Questions with a mistake.
     *
     * @return array[]
     */
    public static function mistake_provider(): array {
        return [
            ['error_checkquestion', ['type' => 'numeric', 'answer' => 1]],
            ['error_checkoptions_single', ['type' => 'single', 'question' => 'x', 'options' => ['A', 'B'], 'correct' => [0, 1]]],
            ['error_checkoptions_multi', ['type' => 'multi', 'question' => 'x', 'options' => ['A', 'B'], 'correct' => []]],
            ['error_checknumber', ['type' => 'numeric', 'question' => 'x', 'answer' => 'ten']],
            ['error_checkkeywords', ['type' => 'keyword', 'question' => 'x', 'keywords' => [' ']]],
            ['error_checkpattern', ['type' => 'regex', 'question' => 'x', 'pattern' => '(open']],
        ];
    }

    /**
     * A mistake is named.
     *
     * @dataProvider mistake_provider
     * @param string $error
     * @param array $data
     */
    public function test_diagnose(string $error, array $data): void {
        $this->assertSame($error, microcheck::diagnose($data));
        $this->assertTrue(get_string_manager()->string_exists($error, 'mod_hotspot'));
    }

    /**
     * A pattern that takes for ever counts as wrong and does not stop the server.
     */
    public function test_slow_pattern(): void {
        $check = microcheck::normalise(['type' => 'regex', 'question' => 'x', 'pattern' => '(a+)+b']);
        $start = microtime(true);
        $this->assertFalse(microcheck::evaluate($check, str_repeat('a', 400)));
        $this->assertLessThan(5, microtime(true) - $start);
    }

    /**
     * What is sent to the browser holds no answer.
     */
    public function test_export_has_no_answer(): void {
        $context = \core\context\system::instance();
        $check = ['question' => 'p<0.05?', 'hint' => 'Secret hint'];
        $checks = [
            ['type' => 'keyword', 'keywords' => ['Solution']],
            ['type' => 'regex', 'pattern' => 'Solution'],
            ['type' => 'numeric', 'answer' => 7777],
            ['type' => 'single', 'options' => ['Yes', 'No'], 'correct' => [0]],
        ];
        foreach ($checks as $data) {
            $export = microcheck::export(microcheck::normalise($data + $check), $context);
            $this->assertEqualsCanonicalizing(['type', 'question', 'options'], array_keys($export));
            $this->assertDoesNotMatchRegularExpression('/Solution|7777|correct|Secret/', json_encode($export));
            $this->assertStringContainsString('p&lt;0.05?', $export['question']);
        }
    }
}

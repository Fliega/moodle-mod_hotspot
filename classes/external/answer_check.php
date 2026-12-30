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

namespace mod_hotspot\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_hotspot\local\activity;
use mod_hotspot\local\microcheck;
use mod_hotspot\local\pins;
use mod_hotspot\local\progress;
use mod_hotspot\local\state;
use mod_hotspot\local\text;

/**
 * Checks the answer to the question of a pin.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_check extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'pinid' => new external_value(PARAM_INT, 'Pin'),
            'answer' => new external_value(PARAM_RAW, 'Text, number, or chosen options with commas'),
        ]);
    }

    /**
     * Checks an answer, and returns the text of the pin if it is right.
     *
     * @param int $cmid Course module
     * @param int $pinid Pin
     * @param string $answer Text, number, or chosen options with commas
     * @return array
     */
    public static function execute(
        int $cmid,
        int $pinid,
        string $answer
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'pinid' => $pinid,
            'answer' => $answer,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:view', $activity->context);

        $pin = (new pins($activity))->get($params['pinid']);
        if (!$activity->shows_pins() || !$pin->microcheck) {
            throw new \moodle_exception('error_seminarhidden', 'mod_hotspot');
        }
        $check = text::decode($pin->microcheck);
        $correct = microcheck::evaluate($check, $params['answer']);
        if ($activity->is_learner()) {
            $progress = new progress($activity, (int) $USER->id);
            $progress->record($pin, $correct ? progress::PASSED : progress::FAILED);
            if ($correct) {
                $progress->record($pin, progress::VIEWED);
            }
        }
        return [
            'correct' => $correct,
            'content' => $correct ? pins::content($pin, $activity) : '',
            'hint' => $correct ? '' : text::plain((string) ($check['hint'] ?? ''), $activity->context),
            'branches' => $correct ? (new state($activity, (int) $USER->id))->branches($pin) : [],
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'correct' => new external_value(PARAM_BOOL, 'Whether the answer is right'),
            'content' => new external_value(PARAM_RAW, 'Text of the pin as HTML, once it is open'),
            'hint' => new external_value(PARAM_RAW, 'Hint after a wrong answer, plain text'),
            'branches' => new external_multiple_structure(new external_single_structure([
                'label' => new external_value(PARAM_RAW, 'Text of the choice'),
                'target' => new external_value(PARAM_INT, 'Pin'),
            ])),
        ]);
    }
}

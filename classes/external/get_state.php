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
use mod_hotspot\local\state;

/**
 * Reads media, layers and pins.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_state extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'studio' => new external_value(PARAM_BOOL, 'Whether the studio asks', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Returns everything the page shows to the current person.
     *
     * @param int $cmid Course module
     * @param bool $studio Whether the studio asks
     * @return array
     */
    public static function execute(
        int $cmid,
        bool $studio = false
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'studio' => $studio,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:view', $activity->context);

        if ($params['studio']) {
            require_capability('mod/hotspot:managepins', $activity->context);
        }
        return (new state($activity, (int) $USER->id, $params['studio']))->export();
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $text = fn(string $what): external_value => new external_value(PARAM_RAW, $what);
        $number = fn(string $what): external_value => new external_value(PARAM_INT, $what);
        $flag = fn(string $what): external_value => new external_value(PARAM_BOOL, $what);
        $list = fn(array $fields): external_multiple_structure =>
            new external_multiple_structure(new external_single_structure($fields));
        return new external_single_structure([
            'mode' => $text('Mode at the start'),
            'selftest' => $flag('Whether the self-test is on'),
            'learner' => $flag('Whether actions of this person are recorded'),
            'notesallowed' => $flag('Whether this person can add private pins'),
            'media' => $list([
                'type' => $text('Kind of file'),
                'side' => $text('Side'),
                'name' => $text('File name'),
                'url' => $text('Address of the file'),
                'captions' => $text('Address of the captions'),
                'language' => $text('Kind of highlighting'),
                'lines' => new external_multiple_structure($text('Line of a source file')),
            ]),
            'layers' => $list([
                'id' => $number('Id'),
                'name' => $text('Name, plain text'),
                'color' => $text('Colour'),
                'visible' => $flag('Whether it is on at the start'),
            ]),
            'pins' => $list(self::place() + [
                'layerid' => $number('Layer or 0'),
                'linkedpinid' => $number('Pin on the other side or 0'),
                'title' => $text('Title, plain text'),
                'badge' => $text('Category'),
                'hint' => $text('Hint for the self-test, plain text'),
                'viewport' => $text('Saved view as JSON'),
                'tourorder' => $number('Position in the tour or 0'),
                'viewed' => $flag('Whether this person has opened it'),
                'locked' => $flag('Whether a question has to be answered first'),
                'hascheck' => $flag('Whether it has a question'),
                'content' => $text('Text as HTML, empty if locked'),
                'check' => new external_single_structure([
                    'type' => $text('Kind of question'),
                    'question' => $text('Question as HTML'),
                    'options' => $list(['index' => $number('Number'), 'text' => $text('Text as HTML')]),
                ], 'Question', VALUE_REQUIRED, null, NULL_ALLOWED),
                'branches' => $list(['label' => $text('Choice'), 'target' => $number('Pin')]),
            ]),
            'notes' => $list(self::place() + [
                'title' => $text('Title, plain text'),
                'note' => $text('Text, plain text'),
                'confidence' => $text('Mark'),
            ]),
            'seminar' => new external_single_structure([
                'prompt' => $text('Task as HTML'),
                'revealed' => $flag('Whether the results are shown'),
                'count' => $number('Number of pins so far, for teachers'),
                'points' => $list([
                    'side' => $text('Side'),
                    'pagenum' => $number('Page'),
                    'time' => new external_value(PARAM_FLOAT, 'Time in seconds'),
                    'line' => $number('Line of a source file'),
                    'x' => new external_value(PARAM_FLOAT, 'Share of the width'),
                    'y' => new external_value(PARAM_FLOAT, 'Share of the height'),
                ]),
                'own' => new external_single_structure(self::place(), 'Own pin', VALUE_REQUIRED, null, NULL_ALLOWED),
            ], 'Seminar', VALUE_REQUIRED, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Fields for the place of a pin.
     *
     * @return external_value[]
     */
    private static function place(): array {
        return [
            'id' => new external_value(PARAM_INT, 'Id'),
            'side' => new external_value(PARAM_ALPHA, 'Side'),
            'shape' => new external_value(PARAM_ALPHAEXT, 'Shape'),
            'geometry' => new external_value(PARAM_RAW, 'Place as JSON'),
            'pagenum' => new external_value(PARAM_INT, 'Page'),
            'timestart' => new external_value(PARAM_FLOAT, 'Start in seconds'),
            'timeend' => new external_value(PARAM_FLOAT, 'End in seconds'),
        ];
    }
}

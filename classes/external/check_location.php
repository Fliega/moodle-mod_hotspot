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
use core_external\external_single_structure;
use core_external\external_value;
use mod_hotspot\local\activity;
use mod_hotspot\local\pins;
use mod_hotspot\local\progress;
use mod_hotspot\local\selftest;

/**
 * Checks a place found in the self-test.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_location extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'pinid' => new external_value(PARAM_INT, 'Pin'),
            'side' => new external_value(PARAM_ALPHA, 'Side', VALUE_DEFAULT, 'primary'),
            'pagenum' => new external_value(PARAM_INT, 'Page', VALUE_DEFAULT, 1),
            'time' => new external_value(PARAM_FLOAT, 'Time in seconds', VALUE_DEFAULT, 0),
            'line' => new external_value(PARAM_INT, 'Line of a source file, -1 without a picture', VALUE_DEFAULT, 0),
            'x' => new external_value(PARAM_FLOAT, 'Share of the width', VALUE_DEFAULT, 0),
            'y' => new external_value(PARAM_FLOAT, 'Share of the height', VALUE_DEFAULT, 0),
            'ratio' => new external_value(PARAM_FLOAT, 'Width divided by height', VALUE_DEFAULT, 1),
        ]);
    }

    /**
     * Compares a place with the pin that was asked for.
     *
     * @param int $cmid Course module
     * @param int $pinid Pin
     * @param string $side Side
     * @param int $pagenum Page
     * @param float $time Time in seconds
     * @param int $line Line of a source file, -1 without a picture
     * @param float $x Share of the width
     * @param float $y Share of the height
     * @param float $ratio Width divided by height
     * @return array
     */
    public static function execute(
        int $cmid,
        int $pinid,
        string $side = 'primary',
        int $pagenum = 1,
        float $time = 0,
        int $line = 0,
        float $x = 0,
        float $y = 0,
        float $ratio = 1
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'pinid' => $pinid,
            'side' => $side,
            'pagenum' => $pagenum,
            'time' => $time,
            'line' => $line,
            'x' => $x,
            'y' => $y,
            'ratio' => $ratio,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:view', $activity->context);

        if (!$activity->has_selftest()) {
            throw new \moodle_exception('error_selftestoff', 'mod_hotspot');
        }
        $pin = (new pins($activity))->get($params['pinid']);
        $params['ratio'] = min(50, max(0.02, $params['ratio']));
        $result = selftest::check($activity, $pin, $params);
        if ($activity->is_learner()) {
            (new progress($activity, (int) $USER->id))->record($pin, $result['hit'] ? progress::HIT : progress::MISS);
        }
        return $result;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'hit' => new external_value(PARAM_BOOL, 'Whether the place is right'),
            'near' => new external_value(PARAM_BOOL, 'Whether it is close'),
            'landed' => new external_value(PARAM_RAW, 'Title of another pin at this place, plain text'),
        ]);
    }
}

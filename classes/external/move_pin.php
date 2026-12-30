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

/**
 * Changes the place of a pin.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class move_pin extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'pinid' => new external_value(PARAM_INT, 'Pin'),
            'geometry' => new external_value(PARAM_RAW, 'Place as JSON'),
            'pagenum' => new external_value(PARAM_INT, 'Page', VALUE_DEFAULT, 1),
            'timestart' => new external_value(PARAM_FLOAT, 'Start in seconds', VALUE_DEFAULT, 0),
            'timeend' => new external_value(PARAM_FLOAT, 'End in seconds', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Moves a pin.
     *
     * @param int $cmid Course module
     * @param int $pinid Pin
     * @param string $geometry Place as JSON
     * @param int $pagenum Page
     * @param float $timestart Start in seconds
     * @param float $timeend End in seconds
     * @return array
     */
    public static function execute(
        int $cmid,
        int $pinid,
        string $geometry,
        int $pagenum = 1,
        float $timestart = 0,
        float $timeend = 0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'pinid' => $pinid,
            'geometry' => $geometry,
            'pagenum' => $pagenum,
            'timestart' => $timestart,
            'timeend' => $timeend,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:managepins', $activity->context);

        (new pins($activity))->move($params['pinid'], $params);
        return ['done' => true];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'done' => new external_value(PARAM_BOOL, 'Always true'),
        ]);
    }
}

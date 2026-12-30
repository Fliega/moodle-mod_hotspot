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
use mod_hotspot\local\seminar;

/**
 * Shows or closes the results of a seminar.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_seminar extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'revealed' => new external_value(PARAM_BOOL, 'Whether the results are shown'),
            'clear' => new external_value(PARAM_BOOL, 'Whether the pins of the last round are deleted', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Changes the state of the seminar.
     *
     * @param int $cmid Course module
     * @param bool $revealed Whether the results are shown
     * @param bool $clear Whether the pins of the last round are deleted
     * @return array
     */
    public static function execute(
        int $cmid,
        bool $revealed,
        bool $clear = false
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'revealed' => $revealed,
            'clear' => $clear,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:managepins', $activity->context);

        if (!$activity->is_seminar()) {
            throw new \moodle_exception('error_seminarclosed', 'mod_hotspot');
        }
        (new seminar($activity))->set_state($params['revealed'], $params['clear']);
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

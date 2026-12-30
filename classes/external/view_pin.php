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

/**
 * Records that a pin was opened.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_pin extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'pinid' => new external_value(PARAM_INT, 'Pin'),
        ]);
    }

    /**
     * Counts the visit of a learner.
     *
     * @param int $cmid Course module
     * @param int $pinid Pin
     * @return array
     */
    public static function execute(
        int $cmid,
        int $pinid
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'pinid' => $pinid,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:view', $activity->context);

        $pin = (new pins($activity))->get($params['pinid']);
        if (!$activity->shows_pins()) {
            throw new \moodle_exception('error_seminarhidden', 'mod_hotspot');
        }
        // A pin counts as opened once its text could be read.
        $progress = new progress($activity, (int) $USER->id);
        $learner = $activity->is_learner();
        if ($learner && $progress->has_unlocked($pin)) {
            $progress->record($pin, progress::VIEWED);
        }
        [$viewed, $total] = $progress->counts();
        return ['viewed' => $viewed, 'total' => $total];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'viewed' => new external_value(PARAM_INT, 'Pins this person has opened'),
            'total' => new external_value(PARAM_INT, 'All pins'),
        ]);
    }
}

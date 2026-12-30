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
use mod_hotspot\local\layers;

/**
 * Saves a layer.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_layer extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'layerid' => new external_value(PARAM_INT, 'Layer, 0 for a new one'),
            'name' => new external_value(PARAM_RAW, 'Name'),
            'color' => new external_value(PARAM_RAW, 'Colour such as #1d4ed8'),
            'visible' => new external_value(PARAM_BOOL, 'Whether it is on when the page opens'),
        ]);
    }

    /**
     * Adds or changes a layer.
     *
     * @param int $cmid Course module
     * @param int $layerid Layer, 0 for a new one
     * @param string $name Name
     * @param string $color Colour such as #1d4ed8
     * @param bool $visible Whether it is on when the page opens
     * @return array
     */
    public static function execute(
        int $cmid,
        int $layerid,
        string $name,
        string $color,
        bool $visible
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'layerid' => $layerid,
            'name' => $name,
            'color' => $color,
            'visible' => $visible,
        ]);
        $activity = activity::from_cmid($params['cmid']);
        self::validate_context($activity->context);
        require_capability('mod/hotspot:managepins', $activity->context);

        $id = layers::save($activity->id, $params['layerid'], $params['name'], $params['color'], $params['visible']);
        return ['id' => $id];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Layer'),
        ]);
    }
}

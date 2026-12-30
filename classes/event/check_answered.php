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

namespace mod_hotspot\event;

/**
 * A learner has answered the question of a pin.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_answered extends \core\event\base {
    /**
     * Sets the kind of event.
     */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'hotspot_pins';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_check_answered', 'mod_hotspot');
    }

    /**
     * What happened.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' answered the question of the pin with id '$this->objectid'" .
            " in the hotspot activity with course module id '$this->contextinstanceid'.";
    }

    /**
     * Address of the page.
     *
     * @return \core\url
     */
    public function get_url(): \core\url {
        return new \core\url('/mod/hotspot/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Table of the object for restored logs.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'hotspot_pins', 'restore' => 'hotspot_pin'];
    }

    /**
     * There are no ids in the other data.
     *
     * @return bool
     */
    public static function get_other_mapping(): bool {
        return false;
    }
}

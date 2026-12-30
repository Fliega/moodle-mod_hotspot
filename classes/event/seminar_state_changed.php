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
 * A teacher has shown or closed the results of a seminar.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seminar_state_changed extends \core\event\base {
    /**
     * Sets the kind of event.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'hotspot';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('event_seminar_state_changed', 'mod_hotspot');
    }

    /**
     * What happened.
     *
     * @return string
     */
    public function get_description(): string {
        return "The user with id '$this->userid' changed the state of the seminar" .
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
        return ['db' => 'hotspot', 'restore' => 'hotspot'];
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

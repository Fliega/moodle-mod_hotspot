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

/**
 * Data for Behat scenarios.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_hotspot_generator extends behat_generator_base {
    /**
     * What can be created.
     *
     * @return array[]
     */
    protected function get_creatable_entities(): array {
        return [
            'layers' => [
                'singular' => 'layer',
                'datagenerator' => 'layer',
                'required' => ['activity', 'name'],
                'switchids' => ['activity' => 'hotspotid'],
            ],
            'pins' => [
                'singular' => 'pin',
                'datagenerator' => 'pin',
                'required' => ['activity', 'title'],
                'switchids' => ['activity' => 'hotspotid'],
            ],
            'notes' => [
                'singular' => 'note',
                'datagenerator' => 'note',
                'required' => ['activity', 'user', 'title'],
                'switchids' => ['activity' => 'hotspotid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Changes names of other pins to their ids. Choices are written as "Text > Title of the pin; Text > Title".
     *
     * @param array $data
     * @return array
     */
    protected function preprocess_pin(array $data): array {
        global $DB;
        $find = fn(string $title): int => (int) $DB->get_field(
            'hotspot_pins',
            'id',
            ['hotspotid' => $data['hotspotid'], 'title' => trim($title)],
            MUST_EXIST
        );
        if (!empty($data['linked'])) {
            $data['linkedpinid'] = $find($data['linked']);
        }
        if (!empty($data['choices'])) {
            foreach (explode(';', $data['choices']) as $choice) {
                [$label, $title] = explode('>', $choice);
                $data['branches'][] = ['label' => trim($label), 'target' => $find($title)];
            }
        }
        unset($data['linked'], $data['choices']);
        return $data;
    }

    /**
     * Id of an activity.
     *
     * @param string $name
     * @return int
     */
    protected function get_activity_id(string $name): int {
        return (int) $this->get_cm_by_activity_name('hotspot', $name)->instance;
    }
}

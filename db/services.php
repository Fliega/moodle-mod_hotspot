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
 * Web services.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_hotspot_get_state' => [
        'classname' => \mod_hotspot\external\get_state::class,
        'description' => 'Reads media, layers and pins',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:view',
    ],
    'mod_hotspot_view_pin' => [
        'classname' => \mod_hotspot\external\view_pin::class,
        'description' => 'Records that a pin was opened',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:view',
    ],
    'mod_hotspot_answer_check' => [
        'classname' => \mod_hotspot\external\answer_check::class,
        'description' => 'Checks the answer to the question of a pin',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:view',
    ],
    'mod_hotspot_check_location' => [
        'classname' => \mod_hotspot\external\check_location::class,
        'description' => 'Checks a place found in the self-test',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:view',
    ],
    'mod_hotspot_save_note' => [
        'classname' => \mod_hotspot\external\save_note::class,
        'description' => 'Saves a private pin',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:participate',
    ],
    'mod_hotspot_delete_note' => [
        'classname' => \mod_hotspot\external\delete_note::class,
        'description' => 'Deletes a private pin',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:participate',
    ],
    'mod_hotspot_submit_seminar' => [
        'classname' => \mod_hotspot\external\submit_seminar::class,
        'description' => 'Saves the pin of a learner in a seminar',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:participate',
    ],
    'mod_hotspot_set_seminar' => [
        'classname' => \mod_hotspot\external\set_seminar::class,
        'description' => 'Reveals or closes the results of a seminar',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:managepins',
    ],
    'mod_hotspot_move_pin' => [
        'classname' => \mod_hotspot\external\move_pin::class,
        'description' => 'Changes the place of a pin',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:managepins',
    ],
    'mod_hotspot_delete_pin' => [
        'classname' => \mod_hotspot\external\delete_pin::class,
        'description' => 'Deletes a pin',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:managepins',
    ],
    'mod_hotspot_order_tour' => [
        'classname' => \mod_hotspot\external\order_tour::class,
        'description' => 'Changes the order of the guided tour',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:managepins',
    ],
    'mod_hotspot_save_layer' => [
        'classname' => \mod_hotspot\external\save_layer::class,
        'description' => 'Saves a layer',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:managepins',
    ],
    'mod_hotspot_delete_layer' => [
        'classname' => \mod_hotspot\external\delete_layer::class,
        'description' => 'Deletes a layer',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/hotspot:managepins',
    ],
];

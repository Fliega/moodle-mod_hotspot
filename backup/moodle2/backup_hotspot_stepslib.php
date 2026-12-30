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
 * Structure of the backup of a hotspot activity.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_hotspot_activity_structure_step extends backup_activity_structure_step {
    /**
     * The activity with layers and pins and, with user data, what learners have left.
     *
     * @return backup_nested_element
     */
    protected function define_structure(): backup_nested_element {
        $activity = new backup_nested_element('hotspot', ['id'], [
            'name', 'intro', 'introformat', 'mediatype', 'mediatype2', 'diffenabled', 'defaultmode', 'allowstudentpins',
            'allowselftest', 'completionpins', 'seminarprompt', 'seminarrevealed', 'timecreated', 'timemodified',
        ]);
        $layers = new backup_nested_element('layers');
        $layer = new backup_nested_element('layer', ['id'], ['name', 'color', 'visibledefault', 'sortorder']);
        $pins = new backup_nested_element('pins');
        $pin = new backup_nested_element('pin', ['id'], [
            'layerid', 'userid', 'seminar', 'side', 'linkedpinid', 'shape', 'pagenum', 'timestart', 'timeend', 'geometry',
            'viewport', 'title', 'content', 'contentformat', 'hint', 'badge', 'confidence', 'tourorder', 'branchrules',
            'microcheck', 'timecreated', 'timemodified',
        ]);
        $actions = new backup_nested_element('actions');
        $action = new backup_nested_element('action', ['id'], ['pinid', 'userid', 'status', 'attempts', 'timemodified']);
        // The order matters for the restore: pins refer to layers, and actions to pins.
        $activity->add_child($layers);
        $layers->add_child($layer);
        $activity->add_child($pins);
        $pins->add_child($pin);
        $activity->add_child($actions);
        $actions->add_child($action);

        $activity->set_source_table('hotspot', ['id' => backup::VAR_ACTIVITYID]);
        $layer->set_source_table('hotspot_layers', ['hotspotid' => backup::VAR_PARENTID], 'sortorder, id');
        $conditions = ['hotspotid' => backup::VAR_PARENTID];
        if ($this->get_setting_value('userinfo')) {
            $action->set_source_table('hotspot_telemetry', $conditions, 'id');
        } else {
            $conditions['userid'] = backup_helper::is_sqlparam(0);
        }
        $pin->set_source_table('hotspot_pins', $conditions, 'id');

        $pin->annotate_ids('user', 'userid');
        $action->annotate_ids('user', 'userid');
        foreach (['intro', 'media', 'media2', 'captions'] as $area) {
            $activity->annotate_files('mod_hotspot', $area, null);
        }
        $pin->annotate_files('mod_hotspot', 'content', 'id');
        return $this->prepare_activity_structure($activity);
    }
}

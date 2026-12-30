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

namespace mod_hotspot\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Choice of the H5P packages that become activities.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $course = $this->_customdata['course'];
        $mform->addElement('hidden', 'course', $course->id);
        $mform->setType('course', PARAM_INT);
        $modinfo = get_fast_modinfo($course);
        $boxes = [];
        foreach ($this->_customdata['candidates'] as $cmid => $file) {
            $boxes[] = $mform->createElement('advcheckbox', "activities[$cmid]", '', $modinfo->get_cm($cmid)->get_formatted_name());
        }
        if ($boxes) {
            $mform->addGroup($boxes, 'activitiesgroup', get_string('import_activities', 'mod_hotspot'), '<br>', false);
            $mform->addHelpButton('activitiesgroup', 'import_activities', 'mod_hotspot');
        }
        $options = ['subdirs' => 0, 'maxfiles' => 20, 'accepted_types' => ['.h5p']];
        $mform->addElement('filemanager', 'packages', get_string('import_packages', 'mod_hotspot'), null, $options);
        $sections = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if (!$section->component && $section->uservisible) {
                $sections[$section->section] = get_section_name($course, $section);
            }
        }
        $mform->addElement('select', 'section', get_string('import_section', 'mod_hotspot'), $sections);
        $this->add_action_buttons(true, get_string('import_start', 'mod_hotspot'));
    }

    /**
     * At least one package is needed.
     *
     * @param array $data
     * @param array $files
     * @return string[]
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_filter($data['activities'] ?? []) && !file_get_draft_area_info($data['packages'])['filecount']) {
            $errors['packages'] = get_string('import_nothing', 'mod_hotspot');
        }
        return $errors;
    }
}

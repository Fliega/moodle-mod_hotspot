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

use mod_hotspot\local\activity;
use mod_hotspot\local\pins;
use mod_hotspot\local\quiz_exporter;
use mod_hotspot\local\text;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Choice of the pins that become questions.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questions_form extends \moodleform {
    /**
     * Fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $activity = $this->_customdata['activity'];
        $mform->addElement('hidden', 'id', $activity->cm->id);
        $mform->setType('id', PARAM_INT);
        // The script of the page puts the drawn pages here.
        $mform->addElement('hidden', 'images', '', ['data-region' => 'mhs-images']);
        $mform->setType('images', PARAM_RAW);
        $targets = array_map('s', quiz_exporter::targets($activity));
        $mform->addElement('select', 'target', get_string('export_target', 'mod_hotspot'), $targets);
        $mform->addRule('target', null, 'required', null, 'client');
        $label = get_string('export_kinds', 'mod_hotspot');
        $mform->addElement('advcheckbox', 'choices', $label, get_string('export_choices', 'mod_hotspot'));
        $mform->setDefault('choices', 1);
        if (self::has_pages($activity)) {
            $mform->addElement('advcheckbox', 'drags', '', get_string('export_drags', 'mod_hotspot'));
            $mform->setDefault('drags', 1);
        }
        $boxes = [];
        foreach ((new pins($activity))->all() as $id => $pin) {
            $title = s(shorten_text(text::plain($pin->title, $activity->context), 100));
            $attributes = ['group' => 1, 'data-page' => $pin->side . '-' . $pin->pagenum];
            $boxes[] = $mform->createElement('advcheckbox', "pins[$id]", '', $title, $attributes);
            $mform->setDefault("pins[$id]", 1);
        }
        $mform->addGroup($boxes, 'pinsgroup', get_string('pins', 'mod_hotspot'), '<br>', false);
        $this->add_checkbox_controller(1);
        $this->add_action_buttons(true, get_string('export_start', 'mod_hotspot'));
    }

    /**
     * Whether the activity has pages that can become a background.
     *
     * @param activity $activity
     * @return bool
     */
    public static function has_pages(activity $activity): bool {
        return in_array($activity->record->mediatype, ['image', 'pdf'], true);
    }

    /**
     * Something has to be chosen.
     *
     * @param array $data
     * @param array $files
     * @return string[]
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_filter($data['pins'] ?? [])) {
            $errors['pinsgroup'] = get_string('error_nopins', 'mod_hotspot');
        }
        if (empty($data['choices']) && empty($data['drags'])) {
            $errors['choices'] = get_string('error_nokind', 'mod_hotspot');
        }
        return $errors;
    }
}

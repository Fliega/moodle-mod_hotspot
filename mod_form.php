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
 * Settings of an activity.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_hotspot\local\activity;
use mod_hotspot\local\media;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings of an activity.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_hotspot_mod_form extends moodleform_mod {
    /**
     * Fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        // The file comes before the description, because nothing works without it.
        $mform->addElement('filemanager', 'media', get_string('media', 'mod_hotspot'), null, self::file_options());
        $mform->addHelpButton('media', 'media', 'mod_hotspot');
        $mform->addRule('media', null, 'required', null, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'viewheader', get_string('form_view', 'mod_hotspot'));
        $mform->setExpanded('viewheader');
        $modes = [];
        foreach (activity::MODES as $mode) {
            $modes[$mode] = get_string('mode_' . $mode, 'mod_hotspot');
        }
        $mform->addElement('select', 'defaultmode', get_string('defaultmode', 'mod_hotspot'), $modes);
        $mform->addHelpButton('defaultmode', 'defaultmode', 'mod_hotspot');
        $mform->addElement('textarea', 'seminarprompt', get_string('seminarprompt', 'mod_hotspot'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('seminarprompt', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('seminarprompt', 'seminarprompt', 'mod_hotspot');
        $mform->hideIf('seminarprompt', 'defaultmode', 'neq', 'seminar');
        $mform->addElement('selectyesno', 'allowselftest', get_string('allowselftest', 'mod_hotspot'));
        $mform->addHelpButton('allowselftest', 'allowselftest', 'mod_hotspot');
        $mform->setDefault('allowselftest', 1);
        $mform->addElement('selectyesno', 'allowstudentpins', get_string('allowstudentpins', 'mod_hotspot'));
        $mform->addHelpButton('allowstudentpins', 'allowstudentpins', 'mod_hotspot');
        $mform->setDefault('allowstudentpins', 1);

        $mform->addElement('header', 'mediaheader', get_string('form_more', 'mod_hotspot'));
        $mform->addElement('filemanager', 'media2', get_string('media2', 'mod_hotspot'), null, self::file_options());
        $mform->addHelpButton('media2', 'media2', 'mod_hotspot');
        $options = ['accepted_types' => ['.vtt']] + self::file_options();
        $mform->addElement('filemanager', 'captions', get_string('captions', 'mod_hotspot'), null, $options);
        $mform->addHelpButton('captions', 'captions', 'mod_hotspot');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Limits of the file fields.
     *
     * @return array
     */
    private static function file_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => '*'];
    }

    /**
     * Loads the files.
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues): void {
        foreach (['media', 'media2', 'captions'] as $area) {
            $draftid = file_get_submitted_draft_itemid($area);
            $contextid = $this->current->instance ? $this->context->id : null;
            file_prepare_draft_area($draftid, $contextid, 'mod_hotspot', $area, 0, self::file_options());
            $defaultvalues[$area] = $draftid;
        }
        $suffix = $this->get_suffix();
        $percent = (int) ($defaultvalues['completionpins' . $suffix] ?? $defaultvalues['completionpins'] ?? 0);
        $defaultvalues['completionpinsenabled' . $suffix] = $percent > 0 ? 1 : 0;
        $defaultvalues['completionpins' . $suffix] = $percent ?: 80;
    }

    /**
     * Condition for the completion.
     *
     * @return string[]
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $group = 'completionpinsgroup' . $suffix;
        $enabled = 'completionpinsenabled' . $suffix;
        $percent = 'completionpins' . $suffix;
        $mform->addGroup([
            $mform->createElement('checkbox', $enabled, '', get_string('completionpins', 'mod_hotspot')),
            $mform->createElement('text', $percent, get_string('completionpins_percent', 'mod_hotspot'), ['size' => 3]),
            $mform->createElement('static', $percent . 'unit', '', '%'),
        ], $group, '', ' ', false);
        $mform->setType($percent, PARAM_INT);
        $mform->hideIf($percent, $enabled, 'notchecked');
        return [$group];
    }

    /**
     * Whether the condition is chosen.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        return !empty($data['completionpinsenabled' . $suffix]) && !empty($data['completionpins' . $suffix]);
    }

    /**
     * Switches the condition off when its box is empty.
     *
     * @param \stdClass $data
     */
    public function data_postprocessing($data): void {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $automatic = ($data->{'completion' . $suffix} ?? 0) == COMPLETION_TRACKING_AUTOMATIC;
            if (!$automatic || empty($data->{'completionpinsenabled' . $suffix})) {
                $data->{'completionpins' . $suffix} = 0;
            }
        }
    }

    /**
     * Checks the files and the percentage.
     *
     * @param array $data
     * @param array $files
     * @return string[]
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $first = self::draft_type($data['media']);
        if ($first === null) {
            $errors['media'] = get_string('error_media', 'mod_hotspot');
        }
        $second = self::draft_type($data['media2']);
        if ($second !== '' && !media::fits($first, $second)) {
            $errors['media2'] = get_string('error_media2', 'mod_hotspot');
        }
        if ($data['defaultmode'] === 'seminar' && trim($data['seminarprompt'] ?? '') === '') {
            $errors['seminarprompt'] = get_string('required');
        }
        $suffix = $this->get_suffix();
        $percent = (int) ($data['completionpins' . $suffix] ?? 1);
        if (!empty($data['completionpinsenabled' . $suffix]) && ($percent < 1 || $percent > 100)) {
            $errors['completionpinsgroup' . $suffix] = get_string('error_percent', 'mod_hotspot');
        }
        return $errors;
    }

    /**
     * Kind of a file that was just uploaded.
     *
     * @param int $draftid
     * @return string|null Empty without a file, null if it cannot be used
     */
    private static function draft_type(int $draftid): ?string {
        global $USER;
        $context = \core\context\user::instance($USER->id);
        $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $draftid, 'id', false);
        return $files ? media::detect(reset($files)) : '';
    }
}

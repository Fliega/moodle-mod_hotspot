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
use mod_hotspot\local\geometry_engine;
use mod_hotspot\local\layers;
use mod_hotspot\local\microcheck;
use mod_hotspot\local\pins;
use mod_hotspot\local\text;

/**
 * Properties of a pin, shown beside the canvas in the studio.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pin_form extends \core_form\dynamic_form {
    /** @var activity|null */
    private ?activity $activity = null;

    /**
     * Activity of the pin.
     *
     * @return activity
     */
    private function activity(): activity {
        return $this->activity ??= activity::from_cmid($this->optional_param('cmid', 0, PARAM_INT));
    }

    /**
     * Pin that is edited.
     *
     * @return \stdClass|null Null for a new one
     */
    private function pin(): ?\stdClass {
        $id = $this->optional_param('pinid', 0, PARAM_INT);
        return $id ? (new pins($this->activity()))->get($id) : null;
    }

    /**
     * Context for the rights.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return $this->activity()->context;
    }

    /**
     * Checks the rights.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability('mod/hotspot:managepins', $this->activity()->context);
    }

    /**
     * Address of the studio.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return $this->activity()->url('workspace');
    }

    /**
     * Options of the editor.
     *
     * @return array
     */
    private function editor_options(): array {
        global $CFG;
        return [
            'context' => $this->activity()->context,
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'maxbytes' => $CFG->maxbytes,
            'subdirs' => false,
            'trusttext' => false,
        ];
    }

    /**
     * Fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $hidden = ['cmid' => PARAM_INT, 'pinid' => PARAM_INT, 'shape' => PARAM_ALPHAEXT, 'geometry' => PARAM_RAW,
            'side' => PARAM_ALPHA, 'camera' => PARAM_RAW];
        foreach ($hidden as $name => $type) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $type);
        }
        $mform->addElement('text', 'title', get_string('pintitle', 'mod_hotspot'), ['maxlength' => 255]);
        $mform->setType('title', PARAM_RAW_TRIMMED);
        $mform->addRule('title', null, 'required', null, 'client');
        $context = $this->activity()->context;
        $names = [0 => get_string('none')];
        foreach (layers::all($this->activity()->id) as $id => $layer) {
            $names[$id] = s(text::plain($layer->name, $context));
        }
        $mform->addElement('select', 'layerid', get_string('layer', 'mod_hotspot'), $names);
        $label = get_string('pintext', 'mod_hotspot');
        $mform->addElement('editor', 'content_editor', $label, ['rows' => 8], $this->editor_options());
        $mform->setType('content_editor', PARAM_RAW);
        $badges = ['' => get_string('none')];
        foreach (pins::BADGES as $badge) {
            $badges[$badge] = get_string('badge_' . $badge, 'mod_hotspot');
        }
        $mform->addElement('select', 'badge', get_string('badge', 'mod_hotspot'), $badges);
        $this->define_check();
        $this->define_navigation();
        $this->define_place();
        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Fields of the question.
     */
    private function define_check(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'checkheader', get_string('check', 'mod_hotspot'));
        $types = ['' => get_string('none')];
        foreach (microcheck::TYPES as $type) {
            $types[$type] = get_string('check_' . $type, 'mod_hotspot');
        }
        $mform->addElement('select', 'checktype', get_string('checktype', 'mod_hotspot'), $types);
        $mform->addHelpButton('checktype', 'checktype', 'mod_hotspot');
        $areas = ['checkquestion' => [''], 'checkoptions' => ['', 'numeric', 'keyword', 'regex'],
            'checkkeywords' => ['', 'numeric', 'single', 'multi', 'regex']];
        foreach ($areas as $name => $without) {
            $mform->addElement('textarea', $name, get_string($name, 'mod_hotspot'), ['rows' => 3]);
            $mform->setType($name, PARAM_RAW_TRIMMED);
            foreach ($without as $type) {
                $mform->hideIf($name, 'checktype', 'eq', $type);
            }
        }
        $mform->addHelpButton('checkoptions', 'checkoptions', 'mod_hotspot');
        $fields = ['checkanswer' => 'numeric', 'checktol' => 'numeric', 'checkpattern' => 'regex'];
        foreach ($fields as $name => $type) {
            $mform->addElement('text', $name, get_string($name, 'mod_hotspot'), ['maxlength' => 500]);
            $mform->setType($name, PARAM_RAW_TRIMMED);
            $mform->hideIf($name, 'checktype', 'neq', $type);
        }
        $mform->addHelpButton('checkpattern', 'checkpattern', 'mod_hotspot');
        $mform->addElement('text', 'checkhint', get_string('checkhint', 'mod_hotspot'), ['maxlength' => 1000]);
        $mform->setType('checkhint', PARAM_RAW_TRIMMED);
        $mform->hideIf('checkhint', 'checktype', 'eq', '');
        $mform->addElement('text', 'hint', get_string('hint', 'mod_hotspot'), ['maxlength' => 1000]);
        $mform->setType('hint', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('hint', 'hint', 'mod_hotspot');
    }

    /**
     * Fields of the tour, of the choices and of the pin on the other side.
     */
    private function define_navigation(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'tourheader', get_string('form_navigation', 'mod_hotspot'));
        $mform->addElement('advcheckbox', 'intour', get_string('intour', 'mod_hotspot'));
        $cameras = ['fit' => get_string('camera_fit', 'mod_hotspot'), 'current' => get_string('camera_current', 'mod_hotspot')];
        if ($this->pin()?->viewport) {
            $cameras = ['keep' => get_string('camera_keep', 'mod_hotspot')] + $cameras;
        }
        $mform->addElement('select', 'cameramode', get_string('camera', 'mod_hotspot'), $cameras);
        $mform->addHelpButton('cameramode', 'camera', 'mod_hotspot');

        $own = $this->pin();
        $side = $own ? $own->side : $this->optional_param('side', 'primary', PARAM_ALPHA);
        $targets = [0 => get_string('none')];
        $others = $targets;
        foreach ((new pins($this->activity()))->all() as $id => $pin) {
            $title = s(shorten_text(text::plain($pin->title, $this->activity()->context), 60));
            if (!$own || (int) $own->id !== $id) {
                $targets[$id] = $title;
            }
            if ($pin->side !== $side) {
                $others[$id] = $title;
            }
        }
        if ($this->activity()->record->diffenabled) {
            $mform->addElement('select', 'linkedpinid', get_string('linkedpin', 'mod_hotspot'), $others);
            $mform->addHelpButton('linkedpinid', 'linkedpin', 'mod_hotspot');
        }
        for ($i = 0; $i < pins::MAX_BRANCHES; $i++) {
            $label = get_string('branch', 'mod_hotspot', $i + 1);
            $mform->addGroup([
                $mform->createElement('text', "branchlabel[$i]", $label, ['maxlength' => 200]),
                $mform->createElement('select', "branchtarget[$i]", get_string('branchtarget', 'mod_hotspot', $i + 1), $targets),
            ], "branchgroup$i", $label, ' ', false);
            $mform->setType("branchlabel[$i]", PARAM_RAW_TRIMMED);
        }
        $mform->addHelpButton('branchgroup0', 'branch', 'mod_hotspot');
    }

    /**
     * Fields for the place, so that everything can be set without a mouse.
     */
    private function define_place(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'placeheader', get_string('form_place', 'mod_hotspot'));
        $shape = $this->optional_param('shape', '', PARAM_ALPHAEXT) ?: $this->pin()?->shape;
        $fields = match ($shape) {
            'point' => ['x', 'y'],
            'rect' => ['x', 'y', 'w', 'h'],
            'line_range' => ['start', 'end'],
            default => [],
        };
        foreach ($fields as $field) {
            $mform->addElement('text', 'place_' . $field, get_string('place_' . $field, 'mod_hotspot'), ['size' => 6]);
            $mform->setType('place_' . $field, PARAM_RAW_TRIMMED);
        }
        $record = $this->activity()->record;
        $primary = $this->optional_param('side', 'primary', PARAM_ALPHA) !== 'secondary';
        $type = $primary ? $record->mediatype : $record->mediatype2;
        if ($type === 'pdf') {
            $mform->addElement('text', 'pagenum', get_string('page', 'mod_hotspot'), ['size' => 6]);
            $mform->setType('pagenum', PARAM_INT);
        }
        if (in_array($type, ['video', 'audio'], true)) {
            foreach (['timestart', 'timeend'] as $field) {
                $mform->addElement('text', $field, get_string($field, 'mod_hotspot'), ['size' => 8]);
                $mform->setType($field, PARAM_RAW_TRIMMED);
            }
        }
    }

    /**
     * Fills the form.
     */
    public function set_data_for_dynamic_submission(): void {
        $pin = $this->pin();
        $data = $pin ? $this->stored($pin) : (object) [
            'shape' => $this->optional_param('shape', '', PARAM_ALPHAEXT),
            'geometry' => $this->optional_param('geometry', '', PARAM_RAW),
            'side' => $this->optional_param('side', 'primary', PARAM_ALPHA),
            'pagenum' => $this->optional_param('pagenum', 1, PARAM_INT),
            'timestart' => $this->optional_param('timestart', 0, PARAM_FLOAT),
            'timeend' => $this->optional_param('timeend', 0, PARAM_FLOAT),
            'layerid' => $this->optional_param('layerid', 0, PARAM_INT),
            'intour' => 1,
            'content' => '',
            'contentformat' => FORMAT_HTML,
        ];
        $data->cmid = $this->activity()->cm->id;
        $data->pinid = $pin ? $pin->id : 0;
        $factor = $data->shape === 'line_range' ? 1 : 100;
        foreach (text::decode($data->geometry) as $name => $value) {
            if (is_numeric($value)) {
                $data->{'place_' . $name} = format_float($value * $factor, $factor === 1 ? 0 : 2);
            }
        }
        $data = file_prepare_standard_editor(
            $data,
            'content',
            $this->editor_options(),
            $this->activity()->context,
            'mod_hotspot',
            'content',
            $pin ? (int) $pin->id : null
        );
        $this->set_data($data);
    }

    /**
     * Values of a stored pin.
     *
     * @param \stdClass $pin
     * @return \stdClass
     */
    private function stored(\stdClass $pin): \stdClass {
        $data = clone $pin;
        $data->intour = $pin->tourorder ? 1 : 0;
        $data->timestart = format_float((float) $pin->timestart, 2);
        $data->timeend = format_float((float) $pin->timeend, 2);
        $check = text::decode($pin->microcheck);
        foreach (['type', 'question', 'hint', 'pattern'] as $name) {
            $data->{'check' . $name} = $check[$name] ?? '';
        }
        if (isset($check['answer'])) {
            $data->checkanswer = format_float($check['answer'], -1);
            $data->checktol = format_float($check['tol'], -1);
        }
        $data->checkkeywords = implode("\n", $check['keywords'] ?? []);
        $options = [];
        foreach ($check['options'] ?? [] as $index => $option) {
            $options[] = (in_array($index, $check['correct'], true) ? '*' : '') . $option;
        }
        $data->checkoptions = implode("\n", $options);
        foreach (text::decode($pin->branchrules) as $index => $rule) {
            $data->branchlabel[$index] = $rule['label'];
            $data->branchtarget[$index] = $rule['target'];
        }
        return $data;
    }

    /**
     * Question in the form of the service class.
     *
     * @param array $data
     * @return array
     */
    private static function check_data(array $data): array {
        $type = $data['checktype'] ?? '';
        $lines = fn(string $name): array => array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $data[$name] ?? '')),
            fn(string $line): bool => $line !== '' && $line !== '*'
        ));
        $options = $lines('checkoptions');
        $correct = array_keys(array_filter($options, fn(string $option): bool => str_starts_with($option, '*')));
        return [
            'type' => $type,
            'question' => $data['checkquestion'] ?? '',
            'hint' => $data['checkhint'] ?? '',
            'options' => array_map(fn(string $option): string => trim(preg_replace('/^\*/', '', $option)), $options),
            'correct' => $correct,
            'answer' => microcheck::read_number((string) ($data['checkanswer'] ?? '')),
            'tol' => microcheck::read_number(($data['checktol'] ?? '') === '' ? '0' : (string) $data['checktol']),
            'keywords' => $lines('checkkeywords'),
            'pattern' => $data['checkpattern'] ?? '',
        ];
    }

    /**
     * Place in the form of the service class.
     *
     * @param array $data
     * @return array
     */
    private static function place_data(array $data): array {
        $geometry = text::decode($data['geometry'] ?? '');
        $factor = $data['shape'] === 'line_range' ? 1 : 100;
        foreach (['x', 'y', 'w', 'h', 'start', 'end'] as $name) {
            if (isset($data['place_' . $name])) {
                $value = unformat_float($data['place_' . $name], true);
                $geometry[$name] = is_numeric($value) ? $value / $factor : null;
            }
        }
        return [
            'shape' => $data['shape'],
            'side' => $data['side'],
            'geometry' => $geometry,
            'pagenum' => $data['pagenum'] ?? 1,
            'timestart' => unformat_float((string) ($data['timestart'] ?? '0'), true),
            'timeend' => unformat_float((string) ($data['timeend'] ?? '0'), true),
        ];
    }

    /**
     * Checks question, place and choices.
     *
     * @param array $data
     * @param array $files
     * @return string[]
     */
    public function validation($data, $files): array {
        $errors = [];
        if (!empty($data['checktype'])) {
            $check = self::check_data($data);
            $problem = microcheck::diagnose($check);
            if ($problem) {
                $field = ['single' => 'checkoptions', 'multi' => 'checkoptions', 'numeric' => 'checkanswer',
                    'keyword' => 'checkkeywords', 'regex' => 'checkpattern'][$data['checktype']];
                $errors[$problem === 'error_checkquestion' ? 'checkquestion' : $field] = get_string($problem, 'mod_hotspot');
            }
        }
        try {
            pins::place(self::place_data($data), $this->activity());
        } catch (\moodle_exception $e) {
            $errors[isset($data['place_x']) ? 'place_x' : 'title'] = $e->getMessage();
        }
        foreach ($data['branchlabel'] ?? [] as $index => $label) {
            if (($label !== '') !== !empty($data['branchtarget'][$index])) {
                $errors["branchgroup$index"] = get_string('error_branch', 'mod_hotspot');
            }
        }
        return $errors;
    }

    /**
     * Saves the pin.
     *
     * @return array Id of the pin
     */
    public function process_dynamic_submission(): array {
        global $DB;
        $data = $this->get_data();
        $values = (array) $data;
        $old = $this->pin();
        $viewport = match ($values['cameramode']) {
            'current' => text::decode($values['camera']),
            'keep' => text::decode($old?->viewport),
            default => [],
        };
        $branches = [];
        foreach ($values['branchlabel'] ?? [] as $index => $label) {
            $branches[] = ['label' => $label, 'target' => $values['branchtarget'][$index] ?? 0];
        }
        $pins = new pins($this->activity());
        $place = self::place_data($values) + ['title' => $values['title']];
        $id = (int) $values['pinid'] ?: $pins->find_recent($place);
        $pin = $pins->save($id, $place + [
            'layerid' => $values['layerid'],
            'badge' => $values['badge'],
            'hint' => $values['hint'],
            'microcheck' => self::check_data($values),
            'branches' => $branches,
            'viewport' => geometry_engine::viewport($viewport) ?? [],
            'intour' => $values['intour'],
            'linkedpinid' => $values['linkedpinid'] ?? 0,
        ]);
        $context = $this->activity()->context;
        $data->content = '';
        $data = file_postupdate_standard_editor(
            $data,
            'content',
            $this->editor_options(),
            $context,
            'mod_hotspot',
            'content',
            (int) $pin->id
        );
        $DB->update_record('hotspot_pins', [
            'id' => $pin->id,
            'content' => $data->content,
            'contentformat' => $data->contentformat,
        ]);
        return ['id' => (int) $pin->id];
    }
}

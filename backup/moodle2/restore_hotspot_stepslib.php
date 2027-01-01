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

use mod_hotspot\local\activity;
use mod_hotspot\local\geometry_engine;
use mod_hotspot\local\layers;
use mod_hotspot\local\media;
use mod_hotspot\local\microcheck;
use mod_hotspot\local\notes;
use mod_hotspot\local\pins;
use mod_hotspot\local\progress;
use mod_hotspot\local\text;

/**
 * Restore of a hotspot activity. A backup file can be edited, so all values are checked as in the forms.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_hotspot_activity_structure_step extends restore_activity_structure_step {
    /** @var int[] Rows by kind and person, for the limits that also count outside of a restore */
    private array $counts = [];

    /**
     * Whole number of a value from the file, which can hold any text.
     *
     * @param mixed $value
     * @param int $low
     * @param int $high
     * @return int
     */
    private static function number(mixed $value, int $low = 0, int $high = 9999999999): int {
        return is_numeric($value) ? (int) min($high, max($low, (float) $value)) : $low;
    }

    /**
     * Text format of a value from the file.
     *
     * @param mixed $value
     * @return int
     */
    private static function format(mixed $value): int {
        $known = [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN];
        return is_numeric($value) && in_array((int) $value, array_map('intval', $known), true) ? (int) $value : (int) FORMAT_HTML;
    }

    /**
     * Counts a row.
     *
     * @param string $key Kind and person
     * @param int $limit
     * @return bool Whether the row is still allowed
     */
    private function is_allowed(string $key, int $limit): bool {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
        return $this->counts[$key] <= $limit;
    }

    /**
     * What is read.
     *
     * @return restore_path_element[]
     */
    protected function define_structure(): array {
        $paths = [
            new restore_path_element('hotspot', '/activity/hotspot'),
            new restore_path_element('hotspot_layer', '/activity/hotspot/layers/layer'),
            new restore_path_element('hotspot_pin', '/activity/hotspot/pins/pin'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('hotspot_action', '/activity/hotspot/actions/action');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Adds the activity.
     *
     * @param array $data
     */
    protected function process_hotspot($data): void {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->name = text::limit((string) $data->name, 255);
        $data->defaultmode = in_array($data->defaultmode, activity::MODES, true) ? $data->defaultmode : 'explore';
        $data->completionpins = self::number($data->completionpins, 0, 100);
        $data->introformat = self::format($data->introformat);
        $data->timecreated = self::number($data->timecreated);
        $data->timemodified = self::number($data->timemodified);
        foreach (['allowstudentpins', 'allowselftest', 'diffenabled', 'seminarrevealed'] as $name) {
            $data->$name = (int) (bool) $data->$name;
        }
        if (!$this->get_setting_value('userinfo')) {
            $data->seminarrevealed = 0;
        }
        $this->apply_activity_instance($DB->insert_record('hotspot', $data));
    }

    /**
     * Adds a layer.
     *
     * @param array $data
     */
    protected function process_hotspot_layer($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        if (!$this->is_allowed('layers', layers::MAX)) {
            return;
        }
        $data->hotspotid = $this->get_new_parentid('hotspot');
        $data->name = text::limit((string) $data->name, 100);
        $data->color = layers::color((string) $data->color);
        $data->visibledefault = (int) (bool) $data->visibledefault;
        $data->sortorder = self::number($data->sortorder, 0, 99999);
        $this->set_mapping('hotspot_layer', $oldid, $DB->insert_record('hotspot_layers', $data));
    }

    /**
     * Adds a pin of a teacher or a learner.
     *
     * @param array $data
     */
    protected function process_hotspot_pin($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->hotspotid = $this->get_new_parentid('hotspot');
        if ($data->userid) {
            $userid = self::number($data->userid);
            $data->userid = $this->get_setting_value('userinfo') && $userid ? (int) $this->get_mappingid('user', $userid) : 0;
            if (!$data->userid) {
                return;
            }
        }
        // The pin of a seminar belongs to a learner, and each learner has one.
        $data->seminar = (int) ($data->userid && $data->seminar);
        $limit = $data->userid ? ($data->seminar ? 1 : notes::MAX) : pins::MAX;
        if (!$this->is_allowed("pins $data->userid $data->seminar", $limit)) {
            $this->log('pin above the limit left out', backup::LOG_WARNING, $oldid);
            return;
        }
        try {
            $geometry = geometry_engine::normalise((string) $data->shape, text::decode($data->geometry));
        } catch (moodle_exception $e) {
            $this->log('pin without a valid place left out', backup::LOG_WARNING, $oldid);
            return;
        }
        $data->geometry = json_encode($geometry, JSON_THROW_ON_ERROR);
        $data->side = $data->side === 'secondary' ? 'secondary' : 'primary';
        $data->title = text::limit((string) $data->title, 255);
        $data->hint = text::limit((string) $data->hint, 1000);
        $data->badge = in_array($data->badge, pins::BADGES, true) ? $data->badge : null;
        $data->confidence = in_array($data->confidence, notes::CONFIDENCE, true) ? $data->confidence : null;
        $data->content = $data->userid ? text::limit((string) $data->content, notes::MAX_LENGTH) : $data->content;
        $data->contentformat = $data->userid ? FORMAT_PLAIN : self::format($data->contentformat);
        $data->pagenum = self::number($data->pagenum, 1, 10000);
        foreach (['timestart', 'timeend'] as $name) {
            $data->$name = is_numeric($data->$name) ? round(min(360000, max(0, (float) $data->$name)), 2) : null;
        }
        $data->tourorder = $data->userid ? 0 : self::number($data->tourorder, 0, 99999);
        $data->linkedpinid = self::number($data->linkedpinid) ?: null;
        $data->timecreated = self::number($data->timecreated);
        $data->timemodified = self::number($data->timemodified);
        $data->layerid = self::number($data->layerid);
        $data->layerid = $data->layerid ? ($this->get_mappingid('hotspot_layer', $data->layerid) ?: null) : null;
        $check = microcheck::normalise(text::decode($data->microcheck));
        $data->microcheck = $check ? json_encode($check, JSON_UNESCAPED_UNICODE) : null;
        $viewport = geometry_engine::viewport(text::decode($data->viewport));
        $data->viewport = $viewport ? json_encode($viewport) : null;
        $this->set_mapping('hotspot_pin', $oldid, $DB->insert_record('hotspot_pins', $data), true);
    }

    /**
     * Adds what a learner did with a pin.
     *
     * @param array $data
     */
    protected function process_hotspot_action($data): void {
        global $DB;
        $data = (object) $data;
        $data->hotspotid = $this->get_new_parentid('hotspot');
        $data->userid = $this->get_mappingid('user', self::number($data->userid));
        $data->pinid = $this->get_mappingid('hotspot_pin', self::number($data->pinid));
        $data->attempts = self::number($data->attempts, 1, 1000000);
        $data->timemodified = self::number($data->timemodified);
        $valid = $data->userid && $data->pinid && in_array($data->status, progress::STATUSES, true);
        // The table has one row for each person, pin and status.
        if ($valid && $this->is_allowed("action $data->pinid $data->userid $data->status", 1)) {
            $DB->insert_record('hotspot_telemetry', $data);
        }
    }

    /**
     * Restores the files, and changes links between pins to the new ids.
     */
    protected function after_execute(): void {
        global $DB;
        foreach (['intro', 'media', 'media2', 'captions'] as $area) {
            $this->add_related_files('mod_hotspot', $area, null);
        }
        $this->add_related_files('mod_hotspot', 'content', 'hotspot_pin');
        $id = (int) $this->task->get_activityid();
        media::refresh($id, $this->task->get_contextid());
        foreach ($DB->get_records('hotspot_pins', ['hotspotid' => $id]) as $pin) {
            $rules = [];
            foreach (array_slice(text::decode($pin->branchrules), 0, pins::MAX_BRANCHES) as $rule) {
                $target = is_array($rule) ? (int) $this->get_mappingid('hotspot_pin', (int) ($rule['target'] ?? 0)) : 0;
                if ($target && is_string($rule['label'] ?? null)) {
                    $rules[] = ['label' => text::limit($rule['label'], 200), 'target' => $target];
                }
            }
            $DB->update_record('hotspot_pins', [
                'id' => $pin->id,
                'linkedpinid' => $pin->linkedpinid ? ($this->get_mappingid('hotspot_pin', $pin->linkedpinid) ?: null) : null,
                'branchrules' => $rules ? json_encode($rules, JSON_UNESCAPED_UNICODE) : null,
            ]);
        }
    }
}

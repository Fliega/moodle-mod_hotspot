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

namespace mod_hotspot\local;

/**
 * One activity with its settings and rights.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity {
    /** @var string[] Modes a teacher can choose as the start */
    public const MODES = ['explore', 'tour', 'branching', 'seminar'];

    /** @var int */
    public readonly int $id;

    /** @var \core\context\module */
    public readonly \core\context\module $context;

    /**
     * Use the function below to create one.
     *
     * @param \stdClass $record Row of the activity
     * @param \cm_info $cm
     */
    public function __construct(
        /** @var \stdClass Row of the activity */
        public readonly \stdClass $record,
        /** @var \cm_info */
        public readonly \cm_info $cm
    ) {
        $this->id = (int) $record->id;
        $this->context = \core\context\module::instance($cm->id);
    }

    /**
     * Loads an activity by its course module.
     *
     * @param int $cmid
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        global $DB;
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'hotspot');
        return new self($DB->get_record('hotspot', ['id' => $cm->instance], '*', MUST_EXIST), $cm);
    }

    /**
     * Current time.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Whether the current person has a right of this plugin here.
     *
     * @param string $name Name without the prefix
     * @param int|null $userid Null for the current person
     * @return bool
     */
    public function can(string $name, ?int $userid = null): bool {
        return has_capability('mod/hotspot:' . $name, $this->context, $userid);
    }

    /**
     * Whether actions of the current person are recorded. Administrators do not count as learners.
     *
     * @return bool
     */
    public function is_learner(): bool {
        global $USER;
        return !isguestuser() && isloggedin()
            && has_capability('mod/hotspot:participate', $this->context, $USER->id, false)
            && is_enrolled($this->context, $USER->id, '', true);
    }

    /**
     * Whether this is a seminar, in which learners place their pins before they see others.
     *
     * @return bool
     */
    public function is_seminar(): bool {
        return $this->record->defaultmode === 'seminar';
    }

    /**
     * Whether the results of the seminar are open.
     *
     * @return bool
     */
    public function is_revealed(): bool {
        return (bool) $this->record->seminarrevealed;
    }

    /**
     * Whether a person may see the pins of the teacher now. In a seminar they would give the answer away.
     *
     * @param int|null $userid Null for the current person
     * @return bool
     */
    public function shows_pins(?int $userid = null): bool {
        return !$this->is_seminar() || $this->is_revealed() || $this->can('managepins', $userid);
    }

    /**
     * Whether learners can test themselves.
     *
     * @return bool
     */
    public function has_selftest(): bool {
        return $this->record->allowselftest && $this->shows_pins();
    }

    /**
     * Address of a page of the activity.
     *
     * @param string $page File without extension
     * @param array $params
     * @return \core\url
     */
    public function url(string $page = 'view', array $params = []): \core\url {
        return new \core\url("/mod/hotspot/$page.php", ['id' => $this->cm->id] + $params);
    }

    /**
     * Lock for one person or for the whole activity.
     *
     * @param string $name
     * @return \core\lock\lock
     */
    public function lock(string $name): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_hotspot')->get_lock($this->id . '_' . $name, 10);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'mod_hotspot');
        }
        return $lock;
    }

    /**
     * Changes settings and keeps the loaded row up to date.
     *
     * @param array $values
     */
    public function update(array $values): void {
        global $DB;
        $values['timemodified'] = self::now();
        $DB->update_record('hotspot', ['id' => $this->id] + $values);
        foreach ($values as $name => $value) {
            $this->record->$name = $value;
        }
    }

    /**
     * Deletes everything learners have left in an activity.
     *
     * @param int $id Activity
     * @param int $userid 0 for everybody
     */
    public static function delete_user_data(int $id, int $userid = 0): void {
        global $DB;
        $conditions = ['hotspotid' => $id] + ($userid ? ['userid' => $userid] : []);
        $DB->delete_records('hotspot_telemetry', $conditions);
        $DB->delete_records_select(
            'hotspot_pins',
            'hotspotid = :hotspotid AND ' . ($userid ? 'userid = :userid' : 'userid > 0'),
            $conditions
        );
    }
}

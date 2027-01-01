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

use mod_hotspot\event\check_answered;
use mod_hotspot\event\pin_viewed;
use mod_hotspot\event\selftest_answered;

/**
 * What one learner has done.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var string */
    public const VIEWED = 'viewed';

    /** @var string */
    public const PASSED = 'check_passed';

    /** @var string */
    public const FAILED = 'check_failed';

    /** @var string */
    public const HIT = 'selftest_hit';

    /** @var string */
    public const MISS = 'selftest_miss';

    /** @var string[] */
    public const STATUSES = [self::VIEWED, self::PASSED, self::FAILED, self::HIT, self::MISS];

    /**
     * Works on one learner in one activity.
     *
     * @param activity $activity
     * @param int $userid
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $userid
    ) {
    }

    /**
     * Pins with a status.
     *
     * @param string $status
     * @return bool[] By pin
     */
    public function pins(string $status): array {
        global $DB;
        $conditions = ['hotspotid' => $this->activity->id, 'userid' => $this->userid, 'status' => $status];
        return array_fill_keys($DB->get_fieldset('hotspot_telemetry', 'pinid', $conditions), true);
    }

    /**
     * Whether the text of a pin is open to this learner.
     *
     * @param \stdClass $pin
     * @return bool
     */
    public function has_unlocked(\stdClass $pin): bool {
        global $DB;
        return !$pin->microcheck || $DB->record_exists('hotspot_telemetry', [
            'pinid' => $pin->id,
            'userid' => $this->userid,
            'status' => self::PASSED,
        ]);
    }

    /**
     * Counts one action.
     *
     * @param \stdClass $pin
     * @param string $status
     */
    public function record(\stdClass $pin, string $status): void {
        global $DB;
        $keys = ['pinid' => $pin->id, 'userid' => $this->userid, 'status' => $status];
        $lock = $this->activity->lock('user' . $this->userid);
        try {
            $row = $DB->get_record('hotspot_telemetry', $keys);
            if ($row) {
                $row->attempts++;
                $row->timemodified = activity::now();
                $DB->update_record('hotspot_telemetry', $row);
            } else {
                $values = ['hotspotid' => $this->activity->id, 'attempts' => 1, 'timemodified' => activity::now()];
                $DB->insert_record('hotspot_telemetry', $keys + $values);
            }
        } finally {
            $lock->release();
        }
        $this->trigger($pin, $status);
        if ($status === self::VIEWED && !$row) {
            $this->update_completion();
        }
    }

    /**
     * Reports an action to Moodle.
     *
     * @param \stdClass $pin
     * @param string $status
     */
    private function trigger(\stdClass $pin, string $status): void {
        $class = match ($status) {
            self::VIEWED => pin_viewed::class,
            self::PASSED, self::FAILED => check_answered::class,
            default => selftest_answered::class,
        };
        $data = ['context' => $this->activity->context, 'objectid' => $pin->id, 'userid' => $this->userid];
        if ($status !== self::VIEWED) {
            $data['other'] = ['correct' => in_array($status, [self::PASSED, self::HIT], true)];
        }
        $class::create($data)->trigger();
    }

    /**
     * Asks Moodle to look at the completion again.
     */
    private function update_completion(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($this->activity->cm->get_course());
        if ($this->activity->record->completionpins && $completion->is_enabled($this->activity->cm)) {
            $completion->update_state($this->activity->cm, COMPLETION_UNKNOWN, $this->userid);
        }
    }

    /**
     * Completes the activity for learners who have opened enough of the pins that are left after one was deleted.
     *
     * Their pins are all marked as opened, so none of their clicks would ask for the completion again.
     *
     * @param activity $activity
     */
    public static function complete_waiting(activity $activity): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($activity->cm->get_course());
        $percent = min(100, (int) $activity->record->completionpins);
        $total = $DB->count_records('hotspot_pins', ['hotspotid' => $activity->id, 'userid' => 0]);
        if (!$percent || !$total || !$completion->is_enabled($activity->cm)) {
            return;
        }
        $sql = 'SELECT t.userid
                  FROM {hotspot_telemetry} t
             LEFT JOIN {course_modules_completion} c ON c.userid = t.userid AND c.coursemoduleid = :cmid
                       AND c.completionstate <> :incomplete
                 WHERE t.hotspotid = :hotspotid AND t.status = :status AND c.id IS NULL
              GROUP BY t.userid
                HAVING COUNT(t.id) >= :needed';
        $users = $DB->get_fieldset_sql($sql, [
            'cmid' => $activity->cm->id,
            'incomplete' => COMPLETION_INCOMPLETE,
            'hotspotid' => $activity->id,
            'status' => self::VIEWED,
            'needed' => (int) ceil($total * $percent / 100),
        ]);
        foreach ($users as $userid) {
            $completion->update_state($activity->cm, COMPLETION_COMPLETE, $userid);
        }
    }

    /**
     * How many pins there are, and how many this learner has opened.
     *
     * @return int[] Opened and all
     */
    public function counts(): array {
        global $DB;
        $sql = 'SELECT COUNT(p.id) AS total, COUNT(t.id) AS viewed
                  FROM {hotspot_pins} p
             LEFT JOIN {hotspot_telemetry} t ON t.pinid = p.id AND t.userid = :userid AND t.status = :status
                 WHERE p.hotspotid = :id AND p.userid = 0';
        $params = ['userid' => $this->userid, 'status' => self::VIEWED, 'id' => $this->activity->id];
        $row = $DB->get_record_sql($sql, $params);
        return [(int) $row->viewed, (int) $row->total];
    }

    /**
     * Whether enough pins were opened for the completion.
     *
     * @return bool
     */
    public function has_seen_enough(): bool {
        [$viewed, $total] = $this->counts();
        return $total > 0 && $viewed >= (int) ceil($total * min(100, (int) $this->activity->record->completionpins) / 100);
    }
}

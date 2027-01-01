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

use mod_hotspot\event\seminar_state_changed;
use mod_hotspot\event\seminar_submitted;

/**
 * Seminar: everybody places one pin without seeing others, then the teacher shows all of them together.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seminar {
    /**
     * Works on one activity.
     *
     * @param activity $activity
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity
    ) {
    }

    /**
     * Pin of a learner.
     *
     * @param int $userid
     * @return \stdClass|null
     */
    public function own(int $userid): ?\stdClass {
        global $DB;
        $conditions = ['hotspotid' => $this->activity->id, 'userid' => $userid, 'seminar' => 1];
        $row = $DB->get_record('hotspot_pins', $conditions, '*', IGNORE_MULTIPLE);
        return $row ? pins::fitted($row, $this->activity) : null;
    }

    /**
     * Saves the pin of a learner. Until the results are shown it can be placed again.
     *
     * @param int $userid
     * @param array $data Place
     */
    public function submit(int $userid, array $data): void {
        global $DB;
        // The same lock as for showing the results, so no pin arrives after them.
        $lock = $this->activity->lock('seminar');
        try {
            $revealed = $DB->get_field('hotspot', 'seminarrevealed', ['id' => $this->activity->id], MUST_EXIST);
            if (!$this->activity->is_seminar() || $revealed) {
                throw new \moodle_exception('error_seminarclosed', 'mod_hotspot');
            }
            $row = (object) (pins::place($data, $this->activity) + ['timemodified' => activity::now()]);
            $own = $this->own($userid);
            if ($own) {
                $row->id = $own->id;
                $DB->update_record('hotspot_pins', $row);
            } else {
                $row->hotspotid = $this->activity->id;
                $row->userid = $userid;
                $row->seminar = 1;
                $row->title = '';
                $row->timecreated = $row->timemodified;
                $row->id = $DB->insert_record('hotspot_pins', $row);
            }
        } finally {
            $lock->release();
        }
        seminar_submitted::create(['context' => $this->activity->context, 'objectid' => $row->id])->trigger();
    }

    /**
     * Shows the results, or closes them again for another round.
     *
     * @param bool $revealed
     * @param bool $clear Whether the pins of the last round are deleted
     */
    public function set_state(bool $revealed, bool $clear): void {
        global $DB;
        $lock = $this->activity->lock('seminar');
        try {
            $this->activity->update(['seminarrevealed' => (int) $revealed]);
            if ($clear && !$revealed) {
                $DB->delete_records('hotspot_pins', ['hotspotid' => $this->activity->id, 'seminar' => 1]);
            }
        } finally {
            $lock->release();
        }
        seminar_state_changed::create([
            'context' => $this->activity->context,
            'objectid' => $this->activity->id,
            'other' => ['revealed' => $revealed],
        ])->trigger();
    }

    /**
     * Pins a person may see together. They come without names and in random order.
     *
     * @param int $viewerid
     * @return array[]
     */
    public function points(int $viewerid): array {
        global $DB;
        $from = 'FROM {hotspot_pins} p WHERE p.hotspotid = :hotspotid AND p.seminar = 1';
        $params = ['hotspotid' => $this->activity->id];
        if (groups::allowed($this->activity, $viewerid) !== null) {
            [$sql, $more] = groups::learners_sql($this->activity, $viewerid);
            $from .= " AND p.userid IN ($sql)";
            $params += $more;
        }
        $points = [];
        foreach ($DB->get_records_sql("SELECT p.* $from ORDER BY p.id", $params) as $row) {
            $row = pins::fitted($row, $this->activity);
            $geometry = text::decode($row->geometry);
            [$x, $y] = geometry_engine::centre($row->shape, $geometry);
            $points[] = [
                'side' => $row->side,
                'pagenum' => (int) $row->pagenum,
                'time' => (float) $row->timestart,
                'line' => (int) ($geometry['start'] ?? 0),
                'x' => $x,
                'y' => $y,
            ];
        }
        shuffle($points);
        return $points;
    }
}

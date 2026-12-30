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
 * Figures for the report, for all learners a person may see.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analytics {
    /**
     * Works on one activity.
     *
     * @param activity $activity
     * @param int $viewerid
     * @param int $groupid 0 for all groups the person may see
     */
    public function __construct(
        /** @var activity */
        private readonly activity $activity,
        /** @var int */
        private readonly int $viewerid,
        /** @var int */
        private readonly int $groupid = 0
    ) {
    }

    /**
     * Number of learners.
     *
     * @return int
     */
    public function learners(): int {
        global $DB;
        [$sql, $params] = groups::learners_sql($this->activity, $this->viewerid, $this->groupid);
        return $DB->count_records_sql("SELECT COUNT(1) FROM ($sql) learners", $params);
    }

    /**
     * People and attempts for each pin and status.
     *
     * @return array[] By pin, then by status: people and attempts
     */
    public function figures(): array {
        global $DB;
        [$sql, $params] = groups::learners_sql($this->activity, $this->viewerid, $this->groupid);
        $rows = $DB->get_recordset_sql(
            "SELECT t.pinid, t.status, COUNT(t.id) AS people, SUM(t.attempts) AS attempts
               FROM {hotspot_telemetry} t
              WHERE t.hotspotid = :hotspotid AND t.userid IN ($sql)
           GROUP BY t.pinid, t.status",
            ['hotspotid' => $this->activity->id] + $params
        );
        $figures = [];
        foreach ($rows as $row) {
            $figures[(int) $row->pinid][$row->status] = ['people' => (int) $row->people, 'attempts' => (int) $row->attempts];
        }
        $rows->close();
        return $figures;
    }

    /**
     * Rows of the report.
     *
     * @return array[] In the order of the pins
     */
    public function rows(): array {
        $learners = $this->learners();
        $figures = $this->figures();
        $rows = [];
        foreach ((new pins($this->activity))->all() as $id => $pin) {
            $people = fn(string $status): int => $figures[$id][$status]['people'] ?? 0;
            $attempts = fn(string $status): int => $figures[$id][$status]['attempts'] ?? 0;
            $viewed = $people(progress::VIEWED);
            $rows[] = [
                'id' => (int) $id,
                'title' => text::plain($pin->title, $this->activity->context),
                'pagenum' => (int) $pin->pagenum,
                'viewed' => $viewed,
                'skipped' => max(0, $learners - $viewed),
                'percent' => $learners ? (int) round(100 * min(1, $viewed / $learners)) : 0,
                'hascheck' => (bool) $pin->microcheck,
                'passed' => $people(progress::PASSED),
                'failed' => $attempts(progress::FAILED),
                'hits' => $attempts(progress::HIT),
                'misses' => $attempts(progress::MISS),
            ];
        }
        return $rows;
    }
}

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
 * Private pins of one learner.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notes {
    /** @var string[] */
    public const CONFIDENCE = ['review', 'mastered', 'examkey'];

    /** @var int */
    public const MAX = 200;

    /** @var int */
    public const MAX_LENGTH = 5000;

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
     * Conditions for the notes of this learner.
     *
     * @return array
     */
    private function conditions(): array {
        return ['hotspotid' => $this->activity->id, 'userid' => $this->userid, 'seminar' => 0];
    }

    /**
     * Notes in reading order.
     *
     * @return \stdClass[] By id
     */
    public function all(): array {
        global $DB;
        $rows = $DB->get_records('hotspot_pins', $this->conditions(), 'pagenum, timestart, id');
        return array_map(fn(\stdClass $row): \stdClass => pins::fitted($row, $this->activity), $rows);
    }

    /**
     * Saves a note.
     *
     * @param int $id 0 for a new one
     * @param array $data Place, title, note, confidence
     * @return int Id
     */
    public function save(int $id, array $data): int {
        global $DB;
        if (!$this->activity->record->allowstudentpins) {
            throw new \moodle_exception('error_notesoff', 'mod_hotspot');
        }
        $title = text::limit((string) $data['title'], 255);
        if ($title === '') {
            throw new \moodle_exception('error_name', 'mod_hotspot');
        }
        $row = (object) (pins::place($data, $this->activity) + [
            'title' => $title,
            'content' => text::limit((string) $data['note'], self::MAX_LENGTH),
            'contentformat' => FORMAT_PLAIN,
            'confidence' => in_array($data['confidence'], self::CONFIDENCE, true) ? $data['confidence'] : null,
            'timemodified' => activity::now(),
        ]);
        if ($id) {
            $row->id = $DB->get_field('hotspot_pins', 'id', ['id' => $id] + $this->conditions(), MUST_EXIST);
            $DB->update_record('hotspot_pins', $row);
            return $id;
        }
        $lock = $this->activity->lock('user' . $this->userid);
        try {
            if ($DB->count_records('hotspot_pins', $this->conditions()) >= self::MAX) {
                throw new \moodle_exception('error_limit', 'mod_hotspot', '', self::MAX);
            }
            $same = $this->find_same($row);
            if ($same) {
                return $same;
            }
            foreach ($this->conditions() + ['timecreated' => $row->timemodified] as $name => $value) {
                $row->$name = $value;
            }
            return $DB->insert_record('hotspot_pins', $row);
        } finally {
            $lock->release();
        }
    }

    /**
     * Finds the same note, with the same text at the same place. The browser sends a note again when the answer to the first
     * request was lost on its way, and then it must not be there twice.
     *
     * @param \stdClass $row
     * @return int|null Id
     */
    private function find_same(\stdClass $row): ?int {
        foreach ($this->all() as $id => $note) {
            $same = true;
            foreach (['title', 'content', 'confidence', 'side', 'shape', 'geometry'] as $name) {
                $same = $same && (string) $note->$name === (string) $row->$name;
            }
            foreach (['pagenum', 'timestart', 'timeend'] as $name) {
                $same = $same && abs((float) $note->$name - (float) $row->$name) < 0.005;
            }
            if ($same) {
                return (int) $id;
            }
        }
        return null;
    }

    /**
     * Deletes a note.
     *
     * @param int $id
     */
    public function delete(int $id): void {
        global $DB;
        $DB->get_field('hotspot_pins', 'id', ['id' => $id] + $this->conditions(), MUST_EXIST);
        $DB->delete_records('hotspot_pins', ['id' => $id]);
    }
}

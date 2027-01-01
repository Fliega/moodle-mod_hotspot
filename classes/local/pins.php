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

use mod_hotspot\event\pin_created;
use mod_hotspot\event\pin_deleted;
use mod_hotspot\event\pin_updated;

/**
 * Pins of the teacher.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pins {
    /** @var string[] */
    public const BADGES = ['examkey', 'pitfall', 'prerequisite', 'definition', 'example'];

    /** @var int */
    public const MAX = 500;

    /** @var int */
    public const MAX_BRANCHES = 4;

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
     * Pins in reading order: page, time, then the order in which they were made.
     *
     * @return \stdClass[] By id
     */
    public function all(): array {
        global $DB;
        $conditions = ['hotspotid' => $this->activity->id, 'userid' => 0];
        $rows = $DB->get_records('hotspot_pins', $conditions, 'pagenum, timestart, id');
        return array_map(fn(\stdClass $row): \stdClass => self::fitted($row, $this->activity), $rows);
    }

    /**
     * A pin with a place that fits the present file.
     *
     * The file can be replaced by one of another kind, and a backup can be edited. An area of a picture has no lines, and page 7
     * of a PDF file is out of reach in an image. Such a pin stands at the start until somebody moves it.
     *
     * @param \stdClass $row Row of the table
     * @param activity $activity
     * @return \stdClass
     */
    public static function fitted(\stdClass $row, activity $activity): \stdClass {
        $type = $row->side === 'secondary' ? $activity->record->mediatype2 : $activity->record->mediatype;
        if (!$type) {
            return $row;
        }
        $shapes = geometry_engine::shapes($type);
        if (!in_array($row->shape, $shapes, true)) {
            $row->shape = $shapes[0];
            $row->geometry = $row->shape === 'line_range' ? '{"start":1,"end":1}' : '{"x":0.5,"y":0.5}';
        }
        if ($type !== 'pdf') {
            $row->pagenum = 1;
        }
        if (!in_array($type, ['video', 'audio'], true)) {
            $row->timestart = null;
            $row->timeend = null;
        }
        return $row;
    }

    /**
     * One pin of this activity.
     *
     * @param int $id
     * @return \stdClass
     */
    public function get(int $id): \stdClass {
        global $DB;
        $conditions = ['id' => $id, 'hotspotid' => $this->activity->id, 'userid' => 0];
        return self::fitted($DB->get_record('hotspot_pins', $conditions, '*', MUST_EXIST), $this->activity);
    }

    /**
     * Checks the place of a pin.
     *
     * @param array $data With shape, geometry, side, pagenum, timestart, timeend
     * @param activity $activity
     * @return array Columns of the table
     */
    public static function place(array $data, activity $activity): array {
        $secondary = $activity->record->diffenabled && ($data['side'] ?? '') === 'secondary';
        $type = $secondary ? $activity->record->mediatype2 : $activity->record->mediatype;
        $shape = (string) ($data['shape'] ?? '');
        if (!in_array($shape, geometry_engine::shapes($type), true)) {
            throw new \moodle_exception('error_geometry', 'mod_hotspot');
        }
        $geometry = is_array($data['geometry'] ?? null) ? $data['geometry'] : text::decode($data['geometry'] ?? '');
        $timed = in_array($type, ['video', 'audio'], true);
        $start = $timed ? self::time($data['timestart'] ?? 0) : null;
        return [
            'shape' => $shape,
            'geometry' => json_encode(geometry_engine::normalise($shape, $geometry), JSON_THROW_ON_ERROR),
            'side' => $secondary ? 'secondary' : 'primary',
            'pagenum' => $type === 'pdf' ? min(10000, max(1, (int) ($data['pagenum'] ?? 1))) : 1,
            'timestart' => $start,
            'timeend' => $timed ? max($start, self::time($data['timeend'] ?? $start)) : null,
        ];
    }

    /**
     * Time in seconds.
     *
     * @param mixed $value
     * @return float
     */
    private static function time(mixed $value): float {
        return is_numeric($value) ? round(min(360000, max(0, (float) $value)), 2) : 0.0;
    }

    /**
     * Finds a pin with the same title at the same place that was made a moment ago.
     *
     * When the answer to a new pin is lost on its way, the form stays open and is sent again. That must change the pin and not
     * add another one.
     *
     * @param array $data Place and title
     * @return int Id, 0 if there is none
     */
    public function find_recent(array $data): int {
        $place = self::place($data, $this->activity);
        $title = text::limit((string) ($data['title'] ?? ''), 255);
        foreach ($this->all() as $id => $pin) {
            $same = $pin->title === $title && $pin->timecreated > activity::now() - HOURSECS;
            foreach (['side', 'shape', 'geometry'] as $name) {
                $same = $same && $pin->$name === $place[$name];
            }
            foreach (['pagenum', 'timestart', 'timeend'] as $name) {
                $same = $same && abs((float) $pin->$name - (float) $place[$name]) < 0.005;
            }
            if ($same) {
                return (int) $id;
            }
        }
        return 0;
    }

    /**
     * Saves a pin with the values of the form.
     *
     * @param int $id 0 for a new one
     * @param array $data Place, title, layerid, badge, hint, linkedpinid, microcheck, branches, viewport, intour
     * @return \stdClass Row
     */
    public function save(int $id, array $data): \stdClass {
        global $DB;
        $old = $id ? $this->get($id) : null;
        $title = text::limit((string) ($data['title'] ?? ''), 255);
        if ($title === '') {
            throw new \moodle_exception('error_name', 'mod_hotspot');
        }
        $layerid = (int) ($data['layerid'] ?? 0);
        $badge = $data['badge'] ?? '';
        $row = (object) (self::place($data, $this->activity) + [
            'title' => $title,
            'layerid' => $layerid ? (int) layers::get($this->activity->id, $layerid)->id : null,
            'hint' => text::limit((string) ($data['hint'] ?? ''), 1000),
            'badge' => in_array($badge, self::BADGES, true) ? $badge : null,
            'microcheck' => self::encode(microcheck::normalise((array) ($data['microcheck'] ?? []))),
            'branchrules' => self::encode($this->branches((array) ($data['branches'] ?? []))),
            'viewport' => self::encode(geometry_engine::viewport((array) ($data['viewport'] ?? []))),
            'tourorder' => $this->tour_position($old, !empty($data['intour'])),
            'timemodified' => activity::now(),
        ]);
        if ($old) {
            $row->id = (int) $old->id;
            $DB->update_record('hotspot_pins', $row);
        } else {
            $row = $this->insert($row);
        }
        $this->link((int) $row->id, (int) ($data['linkedpinid'] ?? 0), $row->side);
        $row = $this->get((int) $row->id);
        ($old ? pin_updated::class : pin_created::class)::create([
            'context' => $this->activity->context,
            'objectid' => $row->id,
        ])->trigger();
        return $row;
    }

    /**
     * Adds a new pin.
     *
     * @param \stdClass $row
     * @return \stdClass Row with its id
     */
    private function insert(\stdClass $row): \stdClass {
        global $DB;
        if ($DB->count_records('hotspot_pins', ['hotspotid' => $this->activity->id, 'userid' => 0]) >= self::MAX) {
            throw new \moodle_exception('error_limit', 'mod_hotspot', '', self::MAX);
        }
        $row->hotspotid = $this->activity->id;
        $row->userid = 0;
        $row->content = '';
        $row->contentformat = FORMAT_HTML;
        $row->timecreated = $row->timemodified;
        $row->id = $DB->insert_record('hotspot_pins', $row);
        return $row;
    }

    /**
     * Text of an optional value.
     *
     * @param array|null $value
     * @return string|null
     */
    private static function encode(?array $value): ?string {
        return $value ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null;
    }

    /**
     * Place in the tour: kept for a pin that is in it already, else at the end.
     *
     * @param \stdClass|null $old
     * @param bool $intour
     * @return int
     */
    private function tour_position(?\stdClass $old, bool $intour): int {
        global $DB;
        if (!$intour) {
            return 0;
        }
        if ($old && $old->tourorder) {
            return (int) $old->tourorder;
        }
        $sql = 'SELECT MAX(tourorder) FROM {hotspot_pins} WHERE hotspotid = ? AND userid = 0';
        return 1 + (int) $DB->get_field_sql($sql, [$this->activity->id]);
    }

    /**
     * Choices that lead to other pins of this activity.
     *
     * @param array $branches
     * @return array
     */
    private function branches(array $branches): array {
        $pins = $this->all();
        $result = [];
        foreach (array_slice($branches, 0, self::MAX_BRANCHES) as $branch) {
            $target = is_array($branch) ? (int) ($branch['target'] ?? 0) : 0;
            $label = is_array($branch) ? text::limit((string) ($branch['label'] ?? ''), 200) : '';
            if ($label !== '' && isset($pins[$target])) {
                $result[] = ['label' => $label, 'target' => $target];
            }
        }
        return $result;
    }

    /**
     * Links a pin with one on the other side. The link goes both ways, and each pin has at most one.
     *
     * @param int $id
     * @param int $otherid 0 for none
     * @param string $side
     */
    private function link(int $id, int $otherid, string $side): void {
        global $DB;
        $DB->set_field('hotspot_pins', 'linkedpinid', null, ['hotspotid' => $this->activity->id, 'linkedpinid' => $id]);
        $DB->set_field('hotspot_pins', 'linkedpinid', null, ['id' => $id]);
        if (!$otherid) {
            return;
        }
        $other = $this->get($otherid);
        if ($other->side !== $side) {
            $DB->set_field('hotspot_pins', 'linkedpinid', null, ['hotspotid' => $this->activity->id, 'linkedpinid' => $otherid]);
            $DB->set_field('hotspot_pins', 'linkedpinid', $otherid, ['id' => $id]);
            $DB->set_field('hotspot_pins', 'linkedpinid', $id, ['id' => $otherid]);
        }
    }

    /**
     * Moves a pin.
     *
     * @param int $id
     * @param array $data With geometry, pagenum, timestart, timeend
     */
    public function move(int $id, array $data): void {
        global $DB;
        $pin = $this->get($id);
        $data += ['shape' => $pin->shape, 'side' => $pin->side];
        $DB->update_record('hotspot_pins', ['id' => $id, 'timemodified' => activity::now()]
            + self::place($data, $this->activity));
        pin_updated::create(['context' => $this->activity->context, 'objectid' => $id])->trigger();
    }

    /**
     * Deletes a pin, its files, what learners did with it, and choices that lead to it.
     *
     * @param int $id
     */
    public function delete(int $id): void {
        global $DB;
        $pin = $this->get($id);
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('hotspot_telemetry', ['pinid' => $id]);
        $DB->delete_records('hotspot_pins', ['id' => $id]);
        $DB->set_field('hotspot_pins', 'linkedpinid', null, ['hotspotid' => $this->activity->id, 'linkedpinid' => $id]);
        foreach ($this->all() as $other) {
            $rules = text::decode($other->branchrules);
            $kept = array_values(array_filter($rules, fn(array $rule): bool => (int) $rule['target'] !== $id));
            if (count($kept) < count($rules)) {
                $DB->set_field('hotspot_pins', 'branchrules', self::encode($kept), ['id' => $other->id]);
            }
        }
        $transaction->allow_commit();
        get_file_storage()->delete_area_files($this->activity->context->id, 'mod_hotspot', 'content', $id);
        $event = pin_deleted::create(['context' => $this->activity->context, 'objectid' => $id]);
        $event->add_record_snapshot('hotspot_pins', $pin);
        $event->trigger();
        progress::complete_waiting($this->activity);
    }

    /**
     * Sets the order of the guided tour. Pins that are not in the list leave it.
     *
     * @param int[] $ids
     */
    public function order_tour(array $ids): void {
        global $DB;
        $order = array_flip(array_values(array_unique($ids)));
        $transaction = $DB->start_delegated_transaction();
        foreach ($this->all() as $id => $pin) {
            $position = isset($order[$id]) ? $order[$id] + 1 : 0;
            if ((int) $pin->tourorder !== $position) {
                $DB->set_field('hotspot_pins', 'tourorder', $position, ['id' => $id]);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Text of a pin as HTML.
     *
     * @param \stdClass $pin
     * @param activity $activity
     * @return string
     */
    public static function content(\stdClass $pin, activity $activity): string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $text = file_rewrite_pluginfile_urls(
            (string) $pin->content,
            'pluginfile.php',
            $activity->context->id,
            'mod_hotspot',
            'content',
            $pin->id
        );
        return format_text($text, (int) $pin->contentformat, ['context' => $activity->context]);
    }
}

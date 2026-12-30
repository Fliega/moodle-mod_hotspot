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
use mod_hotspot\local\layers;
use mod_hotspot\local\media;
use mod_hotspot\local\notes;
use mod_hotspot\local\pins;

/**
 * Creates activities, layers and pins for tests.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_hotspot_generator extends testing_module_generator {
    #[\Override]
    public function create_instance($record = null, ?array $options = null) {
        $record = (array) $record + [
            'media' => 'cycle.svg',
            'media2' => '',
            'captions' => '',
            'defaultmode' => 'explore',
            'seminarprompt' => '',
            'allowselftest' => 1,
            'allowstudentpins' => 1,
            'completionpins' => 0,
        ];
        $files = array_intersect_key($record, ['media' => 1, 'media2' => 1, 'captions' => 1]);
        $instance = parent::create_instance(array_diff_key($record, $files), $options);
        $context = \core\context\module::instance($instance->cmid);
        foreach (array_filter($files) as $area => $name) {
            $path = $name[0] === '/' ? $name : __DIR__ . '/../fixtures/' . $name;
            get_file_storage()->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_hotspot',
                'filearea' => $area,
                'itemid' => 0,
                'filepath' => '/',
                'filename' => basename($path),
            ], $path);
        }
        media::refresh((int) $instance->id, $context->id);
        rebuild_course_cache((int) $instance->course, true);
        return $instance;
    }

    /**
     * Activity of an instance.
     *
     * @param int $id
     * @return activity
     */
    private static function activity(int $id): activity {
        return activity::from_cmid((int) get_coursemodule_from_instance('hotspot', $id, 0, false, MUST_EXIST)->id);
    }

    /**
     * Creates a layer.
     *
     * @param array $data hotspotid and name, and color and visible
     * @return int Id
     */
    public function create_layer(array $data): int {
        $color = $data['color'] ?? '#15803d';
        return layers::save((int) $data['hotspotid'], 0, $data['name'], $color, (bool) ($data['visible'] ?? true));
    }

    /**
     * Shape and geometry from a short form: two numbers for a point, four for a rectangle, "lines 3 5" for lines.
     *
     * @param array $data
     * @return array
     */
    private static function place(array $data): array {
        if (isset($data['geometry'])) {
            return $data + ['shape' => 'point'];
        }
        $parts = explode(' ', $data['place'] ?? '0.5 0.5');
        $names = ['x', 'y', 'w', 'h'];
        $shape = count($parts) > 2 ? 'rect' : 'point';
        if ($parts[0] === 'lines') {
            array_shift($parts);
            $names = ['start', 'end'];
            $shape = 'line_range';
        }
        return $data + ['shape' => $shape, 'geometry' => array_combine(array_slice($names, 0, count($parts)), $parts)];
    }

    /**
     * Creates a pin of the teacher.
     *
     * @param array $data hotspotid and title, place or geometry, and any other property
     * @return \stdClass
     */
    public function create_pin(array $data): \stdClass {
        global $DB;
        $data = self::place($data);
        $hotspotid = (int) $data['hotspotid'];
        if (isset($data['layer'])) {
            $data['layerid'] = $DB->get_field('hotspot_layers', 'id', ['hotspotid' => $hotspotid, 'name' => $data['layer']]);
        }
        foreach (['microcheck', 'viewport', 'branches'] as $name) {
            if (is_string($data[$name] ?? null)) {
                $data[$name] = json_decode($data[$name], true);
            }
        }
        $pin = (new pins(self::activity($hotspotid)))->save(0, $data + ['intour' => 1]);
        $DB->update_record('hotspot_pins', [
            'id' => $pin->id,
            'content' => $data['content'] ?? 'Text of ' . $data['title'],
            'contentformat' => FORMAT_HTML,
        ]);
        return $DB->get_record('hotspot_pins', ['id' => $pin->id]);
    }

    /**
     * Creates a private pin.
     *
     * @param array $data hotspotid, userid and title, place or geometry, and any other property
     * @return int Id
     */
    public function create_note(array $data): int {
        $data = self::place($data) + ['note' => '', 'confidence' => 'review'];
        return (new notes(self::activity((int) $data['hotspotid']), (int) $data['userid']))->save(0, $data);
    }
}

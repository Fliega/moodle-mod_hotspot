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
 * Named groups of pins that can be switched on and off.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class layers {
    /** @var int */
    public const MAX = 30;

    /** @var string[] Colours for new layers. White text can be read on each of them */
    public const COLORS = ['#1d4ed8', '#b91c1c', '#15803d', '#7e22ce', '#b45309', '#0e7490', '#be185d', '#4d7c0f'];

    /**
     * Layers in their order.
     *
     * @param int $hotspotid
     * @return \stdClass[] By id
     */
    public static function all(int $hotspotid): array {
        global $DB;
        return $DB->get_records('hotspot_layers', ['hotspotid' => $hotspotid], 'sortorder, id');
    }

    /**
     * One layer of an activity.
     *
     * @param int $hotspotid
     * @param int $id
     * @return \stdClass
     */
    public static function get(int $hotspotid, int $id): \stdClass {
        global $DB;
        return $DB->get_record('hotspot_layers', ['id' => $id, 'hotspotid' => $hotspotid], '*', MUST_EXIST);
    }

    /**
     * Colour in its stored form.
     *
     * @param string $color
     * @return string
     */
    public static function color(string $color): string {
        return preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : self::COLORS[0];
    }

    /**
     * Adds or changes a layer.
     *
     * @param int $hotspotid
     * @param int $id 0 for a new one
     * @param string $name
     * @param string $color
     * @param bool $visible Whether it is on when the page opens
     * @return int Id
     */
    public static function save(int $hotspotid, int $id, string $name, string $color, bool $visible): int {
        global $DB;
        $name = text::limit($name, 100);
        if ($name === '') {
            throw new \moodle_exception('error_name', 'mod_hotspot');
        }
        $row = (object) ['name' => $name, 'color' => self::color($color), 'visibledefault' => (int) $visible];
        if ($id) {
            $row->id = self::get($hotspotid, $id)->id;
            $DB->update_record('hotspot_layers', $row);
            return $id;
        }
        $layers = self::all($hotspotid);
        foreach ($layers as $layer) {
            // Sent again, because the answer to the first request was lost on its way.
            if ($layer->name === $row->name && $layer->color === $row->color) {
                return (int) $layer->id;
            }
        }
        if (count($layers) >= self::MAX) {
            throw new \moodle_exception('error_limit', 'mod_hotspot', '', self::MAX);
        }
        $row->hotspotid = $hotspotid;
        $row->sortorder = $layers ? (int) end($layers)->sortorder + 1 : 1;
        return $DB->insert_record('hotspot_layers', $row);
    }

    /**
     * Deletes a layer. Its pins stay, without a layer.
     *
     * @param int $hotspotid
     * @param int $id
     */
    public static function delete(int $hotspotid, int $id): void {
        global $DB;
        $layer = self::get($hotspotid, $id);
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('hotspot_pins', 'layerid', null, ['layerid' => $layer->id]);
        $DB->delete_records('hotspot_layers', ['id' => $layer->id]);
        $transaction->allow_commit();
    }
}

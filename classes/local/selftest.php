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
 * Self-test: a learner looks for the place of a pin while all pins are hidden.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class selftest {
    /** @var float A click closer than this share of the width is a near miss */
    public const NEAR = 0.05;

    /** @var float Seconds around the time of a pin that still count */
    public const TIME_TOLERANCE = 2.0;

    /**
     * Checks a place.
     *
     * @param activity $activity
     * @param \stdClass $target Pin to be found
     * @param array $place With side, pagenum, time, line, x, y, ratio
     * @return array With hit, near, and the title of another pin that was hit instead
     */
    public static function check(activity $activity, \stdClass $target, array $place): array {
        $near = false;
        $landed = '';
        foreach ((new pins($activity))->all() as $pin) {
            $distance = self::distance($pin, $place, $activity);
            // Two pins with the same title cannot be told apart, so each of them is right.
            $wanted = $pin->title === $target->title;
            if ($wanted && $distance === 0.0) {
                return ['hit' => true, 'near' => false, 'landed' => ''];
            }
            if ($wanted) {
                $near = $near || ($distance !== null && $distance <= self::NEAR);
            } else if ($distance === 0.0) {
                $landed = text::plain($pin->title, $activity->context);
            }
        }
        return ['hit' => false, 'near' => $near, 'landed' => $landed];
    }

    /**
     * Distance from a place to a pin.
     *
     * @param \stdClass $pin
     * @param array $place
     * @param activity $activity
     * @return float|null Null if it is on another page, side or moment
     */
    private static function distance(\stdClass $pin, array $place, activity $activity): ?float {
        if ($pin->side !== $place['side'] || (int) $pin->pagenum !== $place['pagenum']) {
            return null;
        }
        $geometry = text::decode($pin->geometry);
        if ($pin->shape === 'line_range') {
            $outside = max($geometry['start'] - $place['line'], 0, $place['line'] - $geometry['end']);
            // One or two lines beside the right ones are a near miss.
            return $outside > 2 ? null : (float) $outside * self::NEAR / 2;
        }
        if ($pin->timestart !== null && !self::is_moment($pin, $place['time'])) {
            return null;
        }
        $type = $pin->side === 'secondary' ? $activity->record->mediatype2 : $activity->record->mediatype;
        if ($type === 'audio') {
            // A recording without a picture has only a time. The kind of file decides, not what the browser says.
            return 0.0;
        }
        return geometry_engine::distance($pin->shape, $geometry, $place['x'], $place['y'], $place['ratio']);
    }

    /**
     * Whether a time belongs to a pin.
     *
     * @param \stdClass $pin
     * @param float $time
     * @return bool
     */
    private static function is_moment(\stdClass $pin, float $time): bool {
        return $time >= (float) $pin->timestart - self::TIME_TOLERANCE && $time <= (float) $pin->timeend + self::TIME_TOLERANCE;
    }
}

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
 * Places on a page, an image or a file. All numbers are shares of the width and height between 0 and 1.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geometry_engine {
    /** @var float How far a click may be from a point, as a share of the width */
    public const TOLERANCE = 0.04;

    /** @var int */
    public const MAX_POINTS = 200;

    /** @var int */
    public const MAX_LINE = 20000;

    /**
     * Shapes that fit a kind of file.
     *
     * @param string|null $mediatype
     * @return string[]
     */
    public static function shapes(?string $mediatype): array {
        return match ($mediatype) {
            'code' => ['line_range'],
            'audio' => ['point'],
            default => ['point', 'rect', 'polygon'],
        };
    }

    /**
     * Checks a shape and brings it into its stored form.
     *
     * @param string $shape
     * @param array $data
     * @return array
     */
    public static function normalise(string $shape, array $data): array {
        return match ($shape) {
            'point' => ['x' => self::share($data['x'] ?? null), 'y' => self::share($data['y'] ?? null)],
            'rect' => self::rectangle($data),
            'polygon' => ['points' => self::polygon($data['points'] ?? null)],
            'line_range' => self::lines($data),
            default => throw new \moodle_exception('error_geometry', 'mod_hotspot'),
        };
    }

    /**
     * One coordinate.
     *
     * @param mixed $value
     * @return float
     */
    private static function share(mixed $value): float {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            throw new \moodle_exception('error_geometry', 'mod_hotspot');
        }
        $value = (float) $value;
        if (!is_finite($value)) {
            throw new \moodle_exception('error_geometry', 'mod_hotspot');
        }
        return round(min(1, max(0, $value)), 5);
    }

    /**
     * A rectangle that lies inside of the page.
     *
     * @param array $data
     * @return array
     */
    private static function rectangle(array $data): array {
        $x = self::share($data['x'] ?? null);
        $y = self::share($data['y'] ?? null);
        $w = round(min(self::share($data['w'] ?? null), 1 - $x), 5);
        $h = round(min(self::share($data['h'] ?? null), 1 - $y), 5);
        if ($w <= 0 || $h <= 0) {
            throw new \moodle_exception('error_geometry', 'mod_hotspot');
        }
        return ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    /**
     * Corners of a polygon.
     *
     * @param mixed $points
     * @return array
     */
    private static function polygon(mixed $points): array {
        if (!is_array($points) || count($points) < 3 || count($points) > self::MAX_POINTS) {
            throw new \moodle_exception('error_geometry', 'mod_hotspot');
        }
        $result = [];
        foreach ($points as $point) {
            if (!is_array($point)) {
                throw new \moodle_exception('error_geometry', 'mod_hotspot');
            }
            $result[] = [self::share($point[0] ?? null), self::share($point[1] ?? null)];
        }
        return $result;
    }

    /**
     * Lines of a file, in the right order.
     *
     * @param array $data
     * @return array
     */
    private static function lines(array $data): array {
        $start = $data['start'] ?? null;
        $end = $data['end'] ?? $start;
        if (!is_numeric($start) || !is_numeric($end)) {
            throw new \moodle_exception('error_geometry', 'mod_hotspot');
        }
        $start = min(self::MAX_LINE, max(1, (int) $start));
        $end = min(self::MAX_LINE, max(1, (int) $end));
        return ['start' => min($start, $end), 'end' => max($start, $end)];
    }

    /**
     * Whether a click hits a shape.
     *
     * @param string $shape
     * @param array $geometry Stored form
     * @param float $cx
     * @param float $cy
     * @param float $ratio Width of the page divided by its height
     * @return bool
     */
    public static function contains(string $shape, array $geometry, float $cx, float $cy, float $ratio = 1.0): bool {
        return match ($shape) {
            'point' => hypot($cx - $geometry['x'], ($cy - $geometry['y']) / $ratio) <= self::TOLERANCE,
            'rect' => $cx >= $geometry['x'] && $cx <= $geometry['x'] + $geometry['w']
                && $cy >= $geometry['y'] && $cy <= $geometry['y'] + $geometry['h'],
            'polygon' => self::is_point_in_polygon($cx, $cy, $geometry['points']),
            default => false,
        };
    }

    /**
     * How far a click is from a shape, as a share of the width. 0 is a hit.
     *
     * @param string $shape
     * @param array $geometry Stored form
     * @param float $cx
     * @param float $cy
     * @param float $ratio Width of the page divided by its height
     * @return float
     */
    public static function distance(string $shape, array $geometry, float $cx, float $cy, float $ratio = 1.0): float {
        if (self::contains($shape, $geometry, $cx, $cy, $ratio)) {
            return 0.0;
        }
        if ($shape === 'point') {
            return hypot($cx - $geometry['x'], ($cy - $geometry['y']) / $ratio) - self::TOLERANCE;
        }
        if ($shape === 'rect') {
            $dx = max($geometry['x'] - $cx, 0, $cx - $geometry['x'] - $geometry['w']);
            $dy = max($geometry['y'] - $cy, 0, $cy - $geometry['y'] - $geometry['h']);
            return hypot($dx, $dy / $ratio);
        }
        $points = $geometry['points'] ?? [];
        $distance = 1.0;
        foreach ($points as $index => $point) {
            $next = $points[($index + 1) % count($points)];
            $distance = min($distance, self::edge_distance($cx, $cy / $ratio, $point, $next, $ratio));
        }
        return $distance;
    }

    /**
     * Distance from a click to one edge.
     *
     * @param float $cx
     * @param float $cy Already divided by the ratio
     * @param array $from
     * @param array $to
     * @param float $ratio
     * @return float
     */
    private static function edge_distance(float $cx, float $cy, array $from, array $to, float $ratio): float {
        [$ax, $ay] = [$from[0], $from[1] / $ratio];
        [$dx, $dy] = [$to[0] - $ax, $to[1] / $ratio - $ay];
        $length = $dx * $dx + $dy * $dy;
        $share = $length > 0 ? min(1, max(0, (($cx - $ax) * $dx + ($cy - $ay) * $dy) / $length)) : 0;
        return hypot($cx - $ax - $share * $dx, $cy - $ay - $share * $dy);
    }

    /**
     * Ray casting: a ray from a point inside crosses the outline an odd number of times.
     *
     * @param float $cx
     * @param float $cy
     * @param array $polygon
     * @return bool
     */
    public static function is_point_in_polygon(float $cx, float $cy, array $polygon): bool {
        $inside = false;
        $count = count($polygon);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $polygon[$i];
            [$xj, $yj] = $polygon[$j];
            // The first test leaves out horizontal edges, so the division is safe.
            if (($yi > $cy) !== ($yj > $cy) && $cx < ($xj - $xi) * ($cy - $yi) / ($yj - $yi) + $xi) {
                $inside = !$inside;
            }
        }
        return $inside;
    }

    /**
     * Middle of a shape, for labels and drop zones.
     *
     * @param string $shape
     * @param array $geometry
     * @return float[] x and y
     */
    public static function centre(string $shape, array $geometry): array {
        if ($shape === 'rect') {
            return [$geometry['x'] + $geometry['w'] / 2, $geometry['y'] + $geometry['h'] / 2];
        }
        if ($shape === 'polygon') {
            $xs = array_column($geometry['points'], 0);
            $ys = array_column($geometry['points'], 1);
            return [(min($xs) + max($xs)) / 2, (min($ys) + max($ys)) / 2];
        }
        return [$geometry['x'] ?? 0.5, $geometry['y'] ?? 0.5];
    }

    /**
     * Saved view of a page: zoom and the middle of the visible part.
     *
     * @param array $data
     * @return array|null Null if there is none
     */
    public static function viewport(array $data): ?array {
        if (!isset($data['zoom'], $data['x'], $data['y'])) {
            return null;
        }
        $zoom = is_numeric($data['zoom']) ? (float) $data['zoom'] : 1.0;
        return ['zoom' => round(min(8, max(1, $zoom)), 2), 'x' => self::share($data['x']), 'y' => self::share($data['y'])];
    }
}

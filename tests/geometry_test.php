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

namespace mod_hotspot;

use mod_hotspot\local\geometry_engine;

/**
 * Places on a file.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hotspot\local\geometry_engine
 */
final class geometry_test extends \basic_testcase {
    /** @var array Letter L, open at the upper right */
    private const L_SHAPE = [[0.1, 0.1], [0.3, 0.1], [0.3, 0.7], [0.9, 0.7], [0.9, 0.9], [0.1, 0.9]];

    /**
     * Points and shapes.
     *
     * @return array[]
     */
    public static function place_provider(): array {
        $rect = ['x' => 0.2, 'y' => 0.2, 'w' => 0.3, 'h' => 0.2];
        $shape = ['points' => self::L_SHAPE];
        return [
            'inside a rectangle' => ['rect', $rect, 0.3, 0.3, 1.0, true],
            'on its corner' => ['rect', $rect, 0.5, 0.4, 1.0, true],
            'beside it' => ['rect', $rect, 0.51, 0.3, 1.0, false],
            'foot of the L' => ['polygon', $shape, 0.8, 0.8, 1.0, true],
            'notch of the L' => ['polygon', $shape, 0.6, 0.4, 1.0, false],
            'close to a point' => ['point', ['x' => 0.5, 'y' => 0.5], 0.52, 0.52, 1.0, true],
            'away from a point' => ['point', ['x' => 0.5, 'y' => 0.5], 0.56, 0.5, 1.0, false],
            'height counts less on a wide file' => ['point', ['x' => 0.5, 'y' => 0.5], 0.5, 0.56, 4.0, true],
            'height counts more on a high file' => ['point', ['x' => 0.5, 'y' => 0.5], 0.5, 0.52, 0.25, false],
        ];
    }

    /**
     * Whether a place belongs to a shape.
     *
     * @dataProvider place_provider
     * @param string $shape
     * @param array $geometry
     * @param float $x
     * @param float $y
     * @param float $ratio
     * @param bool $expected
     */
    public function test_contains(string $shape, array $geometry, float $x, float $y, float $ratio, bool $expected): void {
        $geometry = geometry_engine::normalise($shape, $geometry);
        $this->assertSame($expected, geometry_engine::contains($shape, $geometry, $x, $y, $ratio));
        $this->assertSame($expected, geometry_engine::distance($shape, $geometry, $x, $y, $ratio) === 0.0);
    }

    /**
     * Values from outside of the file are moved to its edge.
     */
    public function test_normalise_limits(): void {
        $this->assertEquals(['x' => 0, 'y' => 1], geometry_engine::normalise('point', ['x' => -3, 'y' => 7]));
        $rect = geometry_engine::normalise('rect', ['x' => 0.9, 'y' => 0.5, 'w' => 0.5, 'h' => 0.1]);
        $this->assertLessThanOrEqual(1.0, $rect['x'] + $rect['w']);
        $lines = geometry_engine::normalise('line_range', ['start' => 9, 'end' => 4]);
        $this->assertLessThanOrEqual($lines['end'], $lines['start']);
    }

    /**
     * Damaged places.
     *
     * @return array[]
     */
    public static function broken_provider(): array {
        return [
            ['point', []],
            ['point', ['x' => 'left', 'y' => 0.5]],
            ['point', ['x' => [1], 'y' => 0.5]],
            ['rect', ['x' => 0.5, 'y' => 0.5, 'w' => 0, 'h' => 0.2]],
            ['polygon', ['points' => [[0.1, 0.1], [0.2, 0.2]]]],
            ['polygon', ['points' => 'all']],
            ['polygon', ['points' => array_fill(0, 201, [0.1, 0.2])]],
            ['line_range', ['start' => 'a']],
        ];
    }

    /**
     * A damaged place is refused.
     *
     * @dataProvider broken_provider
     * @param string $shape
     * @param array $data
     */
    public function test_normalise_refuses(string $shape, array $data): void {
        $this->expectException(\moodle_exception::class);
        geometry_engine::normalise($shape, $data);
    }

    /**
     * Saved views.
     */
    public function test_viewport(): void {
        $this->assertNull(geometry_engine::viewport([]));
        $view = geometry_engine::viewport(['zoom' => 99, 'x' => 0.4, 'y' => 2]);
        $this->assertEquals(['zoom' => 8, 'x' => 0.4, 'y' => 1], $view);
    }
}

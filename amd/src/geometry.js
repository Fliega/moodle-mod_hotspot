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

/**
 * Shapes on a page. All numbers are shares of the width and height between 0 and 1.
 *
 * @module     mod_hotspot/geometry
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {clamp} from 'mod_hotspot/util';

/**
 * Rounds a share as the server does.
 *
 * @param {Number} value
 * @returns {Number}
 */
export const share = (value) => Math.round(clamp(value, 0, 1) * 100000) / 100000;

/**
 * Smallest rectangle around a shape.
 *
 * @param {String} shape
 * @param {Object} geometry
 * @returns {{x: Number, y: Number, w: Number, h: Number}}
 */
export const bounds = (shape, geometry) => {
    if (shape === 'rect') {
        return geometry;
    }
    if (shape === 'polygon') {
        const xs = geometry.points.map((point) => point[0]);
        const ys = geometry.points.map((point) => point[1]);
        const x = Math.min(...xs);
        const y = Math.min(...ys);
        return {x, y, w: Math.max(...xs) - x, h: Math.max(...ys) - y};
    }
    return {x: geometry.x || 0, y: geometry.y || 0, w: 0, h: 0};
};

/**
 * Middle of a shape, where its button sits.
 *
 * @param {String} shape
 * @param {Object} geometry
 * @returns {{x: Number, y: Number}}
 */
export const centre = (shape, geometry) => {
    const box = bounds(shape, geometry);
    return {x: box.x + box.w / 2, y: box.y + box.h / 2};
};

/**
 * Outline of a shape as SVG path in a field of 1000 by 1000.
 *
 * @param {String} shape
 * @param {Object} geometry
 * @returns {String} Empty for a point
 */
export const outline = (shape, geometry) => {
    let points = [];
    if (shape === 'rect') {
        const {x, y, w, h} = geometry;
        points = [[x, y], [x + w, y], [x + w, y + h], [x, y + h]];
    } else if (shape === 'polygon') {
        points = geometry.points;
    }
    return points.length ? `M${points.map(([x, y]) => `${x * 1000} ${y * 1000}`).join('L')}Z` : '';
};

/**
 * Moves a shape.
 *
 * @param {String} shape
 * @param {Object} geometry
 * @param {Number} dx
 * @param {Number} dy
 * @returns {Object}
 */
export const shift = (shape, geometry, dx, dy) => {
    const box = bounds(shape, geometry);
    const x = clamp(dx, -box.x, 1 - box.x - box.w);
    const y = clamp(dy, -box.y, 1 - box.y - box.h);
    if (shape === 'polygon') {
        return {points: geometry.points.map((point) => [share(point[0] + x), share(point[1] + y)])};
    }
    return {...geometry, x: share(geometry.x + x), y: share(geometry.y + y)};
};

/**
 * Rectangle between two corners.
 *
 * @param {{x: Number, y: Number}} from
 * @param {{x: Number, y: Number}} to
 * @returns {Object}
 */
export const rectangle = (from, to) => ({
    x: share(Math.min(from.x, to.x)),
    y: share(Math.min(from.y, to.y)),
    w: share(Math.abs(from.x - to.x)),
    h: share(Math.abs(from.y - to.y)),
});

/**
 * Corners that can be dragged.
 *
 * @param {String} shape
 * @param {Object} geometry
 * @returns {Array<Number[]>}
 */
export const corners = (shape, geometry) => {
    if (shape === 'rect') {
        const {x, y, w, h} = geometry;
        return [[x, y], [x + w, y], [x + w, y + h], [x, y + h]];
    }
    return shape === 'polygon' ? geometry.points : [];
};

/**
 * Shape after one of its corners was moved.
 *
 * @param {String} shape
 * @param {Object} geometry
 * @param {Number} index
 * @param {{x: Number, y: Number}} to
 * @returns {Object}
 */
export const moveCorner = (shape, geometry, index, to) => {
    if (shape === 'rect') {
        const opposite = corners(shape, geometry)[(index + 2) % 4];
        const box = rectangle({x: opposite[0], y: opposite[1]}, to);
        return {...box, w: Math.max(box.w, 0.002), h: Math.max(box.h, 0.002)};
    }
    return {points: geometry.points.map((point, at) => (at === index ? [share(to.x), share(to.y)] : point))};
};

/**
 * Groups points that lie close together.
 *
 * @param {Array<{x: Number, y: Number}>} points
 * @param {Number} reach
 * @returns {Array<{x: Number, y: Number, count: Number}>} Largest first
 */
export const clusters = (points, reach = 0.08) => {
    const groups = [];
    points.forEach((point) => {
        const group = groups.find((other) => Math.hypot(other.x - point.x, other.y - point.y) <= reach);
        if (group) {
            group.x = (group.x * group.count + point.x) / (group.count + 1);
            group.y = (group.y * group.count + point.y) / (group.count + 1);
            group.count++;
        } else {
            groups.push({x: point.x, y: point.y, count: 1});
        }
    });
    return groups.sort((a, b) => b.count - a.count);
};

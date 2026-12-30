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
 * Turns the answer of the server into pins that can be drawn, for the viewer and the studio.
 *
 * @module     mod_hotspot/model
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {clock, inkOn, NEUTRAL} from 'mod_hotspot/util';

/**
 * Place in words.
 *
 * @param {Object} item
 * @param {String} type Kind of file
 * @param {Object} words
 * @returns {String}
 */
const describe = (item, type, words) => {
    if (type === 'pdf') {
        return `${words.page} ${item.pagenum}`;
    }
    if (type === 'code') {
        const {start, end} = item.geometry;
        return start === end ? `${words.line} ${start}` : `${words.lines} ${start}-${end}`;
    }
    return ['video', 'audio'].includes(type) ? clock(item.timestart) : '';
};

/**
 * Words that are used in many places.
 *
 * @returns {Promise<Object>}
 */
export const loadWords = async() => {
    const keys = ['page', 'line', 'lines', 'badge_examkey', 'badge_pitfall', 'badge_prerequisite', 'badge_definition',
        'badge_example', 'confidence_review', 'confidence_mastered', 'confidence_examkey', 'tour_steps', 'pins_other', 'pins',
        'notes', 'seminar_own'];
    const texts = await getStrings(keys.map((key) => ({key, component: 'mod_hotspot'})));
    return Object.fromEntries(keys.map((key, index) => [key, texts[index]]));
};

/**
 * Prepares pins and private pins.
 *
 * @param {Object} state Answer of the server
 * @param {Object} words
 * @returns {{pins: Object[], notes: Object[]}} Pins in the order of the outline: tour first, then the others
 */
export const build = (state, words) => {
    const types = Object.fromEntries(state.media.map((media) => [media.side, media.type]));
    const layers = Object.fromEntries(state.layers.map((layer) => [layer.id, layer]));
    const place = (item) => {
        const geometry = JSON.parse(item.geometry);
        return {...item, geometry, where: describe({...item, geometry}, types[item.side], words)};
    };
    const known = state.pins.filter((pin) => types[pin.side]);
    const ordered = [
        ...known.filter((pin) => pin.tourorder).sort((a, b) => a.tourorder - b.tourorder),
        ...known.filter((pin) => !pin.tourorder),
    ];
    const pins = ordered.map((pin, index) => {
        const layer = layers[pin.layerid];
        const color = layer ? layer.color : NEUTRAL;
        return {
            ...place(pin),
            key: `p${pin.id}`,
            kind: 'pin',
            label: String(index + 1),
            color,
            ink: inkOn(color),
            layer: layer ? layer.name : '',
            badgename: pin.badge ? words[`badge_${pin.badge}`] : '',
            viewport: pin.viewport ? JSON.parse(pin.viewport) : null,
            hasbranches: pin.branches.length > 0,
        };
    });
    const notes = state.notes.filter((note) => types[note.side]).map((note, index) => ({
        ...place(note),
        key: `n${note.id}`,
        kind: 'note',
        label: `N${index + 1}`,
        color: NEUTRAL,
        ink: inkOn(NEUTRAL),
        own: true,
        layer: words.notes,
        badgename: note.confidence ? words[`confidence_${note.confidence}`] : '',
        branches: [],
    }));
    return {pins, notes};
};

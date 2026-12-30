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
 * Handles in the studio: move a pin or its corners with mouse, finger or arrow keys.
 *
 * @module     mod_hotspot/handles
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {centre, corners, moveCorner, share, shift} from 'mod_hotspot/geometry';
import {debounce, make} from 'mod_hotspot/util';

const ARROWS = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};

/**
 * Shows handles for a pin until the pane is drawn again.
 *
 * @param {Pane} pane
 * @param {Object} item
 * @param {{move: String, corner: String}} words
 * @param {Function} save Called with the new and the old geometry
 */
export const showHandles = (pane, item, words, save) => {
    pane.stage.querySelectorAll('.mhs-handles').forEach((old) => old.remove());
    if (!item || !pane.isPicture || !pane.visible().some((other) => other.key === item.key)) {
        return;
    }
    const box = make('div', 'mhs-handles');
    const {shape} = item;
    let geometry = item.geometry;
    let saved = geometry;
    const buttons = [];
    const draw = () => {
        const places = [centre(shape, geometry), ...corners(shape, geometry).map(([x, y]) => ({x, y}))];
        buttons.forEach((button, index) => {
            button.style.left = `${places[index].x * 100}%`;
            button.style.top = `${places[index].y * 100}%`;
        });
        pane.items.forEach((other) => {
            if (other.key === item.key) {
                other.geometry = geometry;
            }
        });
        const pin = pane.pins.querySelector(`[data-key="${item.key}"]`);
        if (pin) {
            pin.style.left = `${places[0].x * 100}%`;
            pin.style.top = `${places[0].y * 100}%`;
        }
        const area = pane.shapes.querySelector(`[data-key="${item.key}"]`);
        if (area) {
            area.replaceWith(...pane.shape({...item, geometry}));
        }
    };
    const change = (index, dx, dy) => {
        if (index === 0) {
            geometry = shift(shape, geometry, dx, dy);
        } else {
            const [x, y] = corners(shape, geometry)[index - 1];
            geometry = moveCorner(shape, geometry, index - 1, {x: share(x + dx), y: share(y + dy)});
        }
        draw();
    };
    const saveNow = () => {
        const old = saved;
        saved = geometry;
        save(geometry, old);
    };
    const saveSoon = debounce(saveNow, 700);
    const count = 1 + corners(shape, geometry).length;
    Array.from({length: count}, (unused, index) => index).forEach((index) => {
        const button = make('button', index ? 'mhs-handle' : 'mhs-handle mhs-handle-move');
        button.type = 'button';
        button.setAttribute('aria-label', index ? `${words.corner} ${index}` : words.move);
        let from = null;
        button.addEventListener('pointerdown', (event) => {
            from = {x: event.clientX, y: event.clientY, isMoved: false};
            button.setPointerCapture(event.pointerId);
            event.stopPropagation();
        });
        button.addEventListener('pointermove', (event) => {
            if (from) {
                const dx = (event.clientX - from.x) / pane.width;
                const dy = (event.clientY - from.y) / pane.height;
                if (dx || dy) {
                    change(index, dx, dy);
                    from = {x: event.clientX, y: event.clientY, isMoved: true};
                }
            }
        });
        button.addEventListener('pointerup', () => {
            if (from && from.isMoved) {
                saveNow();
            }
            from = null;
        });
        button.addEventListener('keydown', (event) => {
            const arrow = ARROWS[event.key];
            if (arrow) {
                const step = event.shiftKey ? 0.02 : 0.002;
                event.preventDefault();
                change(index, arrow[0] * step, arrow[1] * step);
                saveSoon();
            }
        });
        buttons.push(button);
        box.append(button);
    });
    pane.stage.append(box);
    draw();
};

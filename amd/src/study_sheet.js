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
 * Cuts out the part of the file that belongs to each pin of the study sheet.
 *
 * @module     mod_hotspot/study_sheet
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {adapterFor} from 'mod_hotspot/canvas_engine';
import {bounds, outline} from 'mod_hotspot/geometry';
import {getState} from 'mod_hotspot/repository';
import {clamp, make, run} from 'mod_hotspot/util';

const WIDTH = 480;
const MARGIN = 0.06;

/**
 * Cuts a region out of a picture and marks the pin.
 *
 * @param {HTMLCanvasElement} picture
 * @param {String} shape
 * @param {Object} geometry
 * @returns {HTMLCanvasElement}
 */
export const crop = (picture, shape, geometry) => {
    const box = bounds(shape, geometry);
    const w = clamp(box.w + 2 * MARGIN, 0.3, 1);
    const h = clamp(Math.max(box.h + 2 * MARGIN, w * 0.6 * picture.width / picture.height), 0, 1);
    const x = clamp(box.x + box.w / 2 - w / 2, 0, 1 - w);
    const y = clamp(box.y + box.h / 2 - h / 2, 0, 1 - h);
    const canvas = make('canvas');
    canvas.width = Math.round(w * picture.width);
    canvas.height = Math.round(h * picture.height);
    const context = canvas.getContext('2d');
    context.drawImage(picture, -x * picture.width, -y * picture.height);
    context.lineWidth = Math.max(3, canvas.width / 150);
    context.strokeStyle = '#b91c1c';
    const path = new Path2D();
    const place = (px, py) => [(px - x) * picture.width, (py - y) * picture.height];
    if (outline(shape, geometry)) {
        const points = shape === 'rect'
            ? [[box.x, box.y], [box.x + box.w, box.y], [box.x + box.w, box.y + box.h], [box.x, box.y + box.h]]
            : geometry.points;
        points.forEach(([px, py], index) => path[index ? 'lineTo' : 'moveTo'](...place(px, py)));
        path.closePath();
    } else {
        path.arc(...place(box.x, box.y), canvas.width / 25, 0, 2 * Math.PI);
    }
    context.stroke(path);
    return canvas;
};

/**
 * Lines of a source file.
 *
 * @param {Object} adapter
 * @param {{start: Number, end: Number}} geometry
 * @returns {HTMLElement}
 */
const excerpt = (adapter, {start, end}) => {
    const box = make('div', 'mhs-code');
    box.dir = 'ltr';
    box.append(...adapter.lines.slice(start - 1, Math.min(end, start + 24)).map((line) => line.cloneNode(true)));
    return box;
};

/**
 * Fills the sheet.
 *
 * @param {HTMLElement} root
 */
const start = async(root) => {
    const state = await getState(Number(root.dataset.cmid));
    const print = root.querySelector('[data-action="print"]');
    const status = root.querySelector('[data-region="status"]');
    const adapters = {};
    const pictures = {};
    status.textContent = await getString('sheet_loading', 'mod_hotspot');
    root.addEventListener('change', (event) => {
        const part = event.target.dataset.part;
        if (part) {
            root.querySelector(`[data-region="${part}"]`).hidden = !event.target.checked;
        }
    });
    print.addEventListener('click', () => window.print());
    let failed = false;
    for (const pin of root.querySelectorAll('.mhs-sheetpin')) {
        const {side, shape, page, time} = pin.dataset;
        const target = pin.querySelector('[data-region="crop"]');
        const media = state.media.find((other) => other.side === side);
        if (!target || !media) {
            continue;
        }
        try {
            if (!adapters[side]) {
                adapters[side] = adapterFor(media, root.dataset);
                await adapters[side].open();
            }
            const geometry = JSON.parse(pin.dataset.geometry);
            if (shape === 'line_range') {
                target.replaceChildren(excerpt(adapters[side], geometry));
                continue;
            }
            // Several pins of one page share its picture. Only the last page is kept.
            const key = `${side}-${page}-${time}`;
            if (pictures.key !== key) {
                // Small shapes need a larger picture to stay readable.
                pictures.picture = await adapters[side].snapshot(Number(page), WIDTH * 3, Number(time));
                pictures.key = key;
            }
            const canvas = crop(pictures.picture, shape, geometry);
            const image = make('img');
            image.alt = '';
            image.src = canvas.toDataURL('image/jpeg', 0.85);
            target.replaceChildren(image);
        } catch (error) {
            window.console.warn(error);
            failed = true;
            target.remove();
        }
    }
    status.textContent = failed ? await getString('sheet_failed', 'mod_hotspot') : '';
    print.disabled = false;
    root.classList.add('mhs-ready');
};

/** Starts the study sheet. */
export const init = () => {
    const root = document.querySelector('[data-region="mhs-sheet"]');
    if (root) {
        run(() => start(root));
    }
};

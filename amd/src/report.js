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
 * Shows the figures of the report on the file.
 *
 * @module     mod_hotspot/report
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {centre} from 'mod_hotspot/geometry';
import {build, loadWords} from 'mod_hotspot/model';
import {getState} from 'mod_hotspot/repository';
import {run} from 'mod_hotspot/util';
import {openPanes, watchSize} from 'mod_hotspot/viewer';

/**
 * Shows one figure on all files.
 *
 * @param {Pane[]} panes
 * @param {Object[]} pins
 * @param {Object} figures By id of the pin
 */
const show = (panes, pins, figures) => {
    const most = Math.max(1, ...Object.values(figures));
    const items = pins.map((pin) => {
        const figure = figures[pin.id] || 0;
        return {...pin, label: String(figure), title: `${pin.title}: ${figure}`, figure};
    });
    panes.forEach((pane) => {
        const draw = () => pane.setHeat(items.filter((item) => item.side === pane.side && item.figure).map((item) => ({
            ...centre(item.shape, item.geometry),
            pagenum: item.pagenum,
            line: item.geometry.start || 0,
            weight: item.figure / most,
        })));
        pane.setItems(items);
        pane.redraw = draw;
        draw();
    });
};

/**
 * Starts the report.
 *
 * @param {HTMLElement} root
 */
const start = async(root) => {
    watchSize(root);
    const [state, words] = await Promise.all([getState(Number(root.dataset.cmid)), loadWords()]);
    const {pins} = build(state, words);
    const panes = await openPanes(root.querySelector('[data-region="panes"]'), state.media, root.dataset);
    const rows = [...root.querySelectorAll('[data-pin]')];
    const read = (name) => Object.fromEntries(rows.map((row) => [row.dataset.pin, Number(row.dataset[name])]));
    panes.forEach((pane) => {
        pane.on('page', () => pane.redraw());
        pane.on('pin', (key) => {
            const row = rows.find((other) => `p${other.dataset.pin}` === key);
            rows.forEach((other) => other.classList.toggle('mhs-active', other === row));
            row?.scrollIntoView({block: 'nearest'});
        });
    });
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-figure]');
        if (button) {
            root.querySelectorAll('[data-figure]').forEach((other) =>
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false'));
            show(panes, pins, read(button.dataset.figure));
        }
    });
    show(panes, pins, read('viewed'));
    root.classList.add('mhs-ready');
};

/** Starts the report, if there is one. */
export const init = () => {
    const root = document.querySelector('[data-region="mhs-report"]');
    if (root) {
        run(() => start(root));
    }
};

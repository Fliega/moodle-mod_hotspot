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
 * Draws the pages for questions with drag and drop before the form is sent.
 *
 * @module     mod_hotspot/questions
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {adapterFor} from 'mod_hotspot/canvas_engine';
import {getState} from 'mod_hotspot/repository';
import {run} from 'mod_hotspot/util';

/** @type {Number} Width that fits into a quiz page. */
const WIDTH = 600;
const HEIGHT = 700;

/**
 * Draws the pages with at least two chosen pins.
 *
 * @param {HTMLElement} root
 * @returns {Promise<Object>} Pictures as base64 by side and page
 */
const draw = async(root) => {
    const counts = {};
    root.querySelectorAll('[type="checkbox"][data-page]:checked').forEach((box) => {
        counts[box.dataset.page] = (counts[box.dataset.page] || 0) + 1;
    });
    const pages = Object.keys(counts).filter((page) => counts[page] > 1).slice(0, 30);
    const images = {};
    if (!pages.length) {
        return images;
    }
    const state = await getState(Number(root.dataset.cmid));
    const adapters = {};
    for (const key of pages) {
        const [side, page] = key.split('-');
        const media = state.media.find((other) => other.side === side);
        if (media && ['image', 'pdf'].includes(media.type)) {
            if (!adapters[side]) {
                adapters[side] = adapterFor(media, root.dataset);
                await adapters[side].open();
            }
            let canvas = await adapters[side].snapshot(Number(page), WIDTH);
            if (canvas.height > HEIGHT) {
                canvas = await adapters[side].snapshot(Number(page), WIDTH * HEIGHT / canvas.height);
            }
            images[key] = canvas.toDataURL('image/jpeg', 0.88).split(',')[1];
        }
    }
    return images;
};

/** Waits for the form. */
export const init = () => {
    const root = document.querySelector('[data-region="mhs-questions"]');
    const form = root?.querySelector('form');
    if (!form) {
        return;
    }
    let isReady = false;
    let isDrawing = false;
    form.addEventListener('submit', (event) => {
        const drags = form.querySelector('[type="checkbox"][name="drags"]');
        if (isReady || event.defaultPrevented || event.submitter?.name === 'cancel' || !drags?.checked) {
            return;
        }
        event.preventDefault();
        if (isDrawing) {
            return;
        }
        isDrawing = true;
        run(async() => {
            try {
                const images = await draw(root);
                form.querySelector('[data-region="mhs-images"]').value = JSON.stringify(images);
                isReady = true;
                form.requestSubmit(event.submitter);
            } finally {
                // When the form stays open, other pins can be chosen, and they need other pages.
                isReady = false;
                isDrawing = false;
            }
        });
    });
};

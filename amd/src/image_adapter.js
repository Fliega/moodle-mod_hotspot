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
 * Shows an image.
 *
 * @module     mod_hotspot/image_adapter
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {make} from 'mod_hotspot/util';

/** One image. */
export default class ImageAdapter {
    /**
     * Prepares the element.
     *
     * @param {Object} media
     */
    constructor(media) {
        this.media = media;
        this.pages = 1;
        this.element = make('img', 'mhs-image');
        this.element.alt = media.name;
        this.element.draggable = false;
    }

    /** Loads the image. */
    async open() {
        await new Promise((resolve, reject) => {
            this.element.addEventListener('load', resolve, {once: true});
            this.element.addEventListener('error', () => reject(new Error(this.media.name)), {once: true});
            this.element.src = this.media.url;
        });
        // A drawing without a size of its own has none.
        this.size = {w: this.element.naturalWidth || 800, h: this.element.naturalHeight || 600};
    }

    /**
     * Picture of the image.
     *
     * @param {Number} number Not used, an image has one page
     * @param {Number} width
     * @returns {Promise<HTMLCanvasElement>}
     */
    async snapshot(number, width) {
        const canvas = make('canvas');
        canvas.width = Math.round(width);
        canvas.height = Math.max(1, Math.round(width * this.size.h / this.size.w));
        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(this.element, 0, 0, canvas.width, canvas.height);
        return canvas;
    }
}

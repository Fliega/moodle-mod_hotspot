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
 * Shows pages of a PDF file with the bundled copy of PDF.js.
 *
 * @module     mod_hotspot/pdf_adapter
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fold, make} from 'mod_hotspot/util';

/** @type {Number} Largest number of pixels of one page, so that phones do not run out of memory. */
const MAX_PIXELS = 12000000;

/** @type {Promise|null} */
let library = null;

/**
 * Loads PDF.js once.
 *
 * @param {String} base Address of its folder
 * @returns {Promise<Object>}
 */
const load = (base) => {
    library = library || new Promise((resolve, reject) => {
        const script = make('script');
        script.type = 'module';
        script.src = `${base}pdf.min.js`;
        script.addEventListener('load', () => {
            const pdfjs = window.pdfjsLib;
            pdfjs.GlobalWorkerOptions.workerSrc = `${base}pdf.worker.min.js`;
            resolve(pdfjs);
        });
        script.addEventListener('error', () => {
            library = null;
            reject(new Error('PDF.js could not be loaded.'));
        });
        document.head.append(script);
    });
    return library;
};

/** One PDF file. */
export default class PdfAdapter {
    /**
     * Prepares the elements.
     *
     * @param {Object} media
     * @param {String} base Address of the folder of PDF.js
     */
    constructor(media, base) {
        this.media = media;
        this.base = base;
        this.element = make('div', 'mhs-page');
        this.canvas = make('canvas');
        this.canvas.setAttribute('aria-hidden', 'true');
        this.layer = make('div', 'mhs-textlayer');
        this.element.append(this.canvas, this.layer);
        this.texts = {};
        this.drawing = 0;
    }

    /** Opens the file. */
    async open() {
        this.pdfjs = await load(this.base);
        this.file = await this.pdfjs.getDocument({
            url: this.media.url,
            cMapUrl: `${this.base}cmaps/`,
            cMapPacked: true,
            standardFontDataUrl: `${this.base}standard_fonts/`,
            iccUrl: `${this.base}iccs/`,
            wasmUrl: `${this.base}wasm/`,
        }).promise;
        this.pages = this.file.numPages;
        await this.show(1);
    }

    /**
     * Turns to a page.
     *
     * @param {Number} number
     */
    async show(number) {
        this.page = await this.file.getPage(number);
        this.view = this.page.getViewport({scale: 1});
        this.size = {w: this.view.width, h: this.view.height};
        this.drawnwidth = 0;
        this.layer.replaceChildren();
    }

    /**
     * Fits the page to a width. The old picture is stretched until the new one is ready.
     *
     * @param {Number} width
     */
    resize(width) {
        this.layer.style.setProperty('--total-scale-factor', width / this.size.w);
    }

    /**
     * Draws the page sharply.
     *
     * @param {Number} width
     */
    async draw(width) {
        const limit = Math.sqrt(MAX_PIXELS * this.size.w / this.size.h);
        const pixels = Math.round(Math.min(width * Math.min(window.devicePixelRatio || 1, 2), limit));
        if (pixels === this.drawnwidth) {
            return;
        }
        const turn = ++this.drawing;
        const fresh = this.drawnwidth === 0;
        this.drawnwidth = pixels;
        const page = this.page;
        const canvas = await this.picture(page, pixels);
        if (turn !== this.drawing) {
            return;
        }
        this.canvas.width = canvas.width;
        this.canvas.height = canvas.height;
        this.canvas.getContext('2d').drawImage(canvas, 0, 0);
        if (fresh) {
            await this.write(page);
        }
    }

    /**
     * Draws a page on a canvas of its own.
     *
     * @param {Object} page
     * @param {Number} width
     * @returns {Promise<HTMLCanvasElement>}
     */
    async picture(page, width) {
        const viewport = page.getViewport({scale: width / page.getViewport({scale: 1}).width});
        const canvas = make('canvas');
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        await page.render({canvas, viewport}).promise;
        return canvas;
    }

    /**
     * Puts the text over the picture, so that it can be selected and read aloud.
     *
     * @param {Object} page
     */
    async write(page) {
        const content = await page.getTextContent();
        if (page !== this.page) {
            return;
        }
        const layer = make('div');
        const text = new this.pdfjs.TextLayer({textContentSource: content, container: layer, viewport: this.view});
        await text.render();
        if (page === this.page) {
            this.layer.replaceChildren(...layer.childNodes);
        }
    }

    /**
     * Picture of any page.
     *
     * @param {Number} number
     * @param {Number} width
     * @returns {Promise<HTMLCanvasElement>}
     */
    async snapshot(number, width) {
        return this.picture(await this.file.getPage(number), width);
    }

    /**
     * Finds a text on all pages.
     *
     * @param {String} query
     * @param {Function} isStale Whether the person has gone on typing
     * @returns {Promise<Array<{pagenum: Number, snippet: String}>>}
     */
    async search(query, isStale) {
        const wanted = fold(query);
        const found = [];
        for (let number = 1; number <= this.pages && found.length < 50 && !isStale(); number++) {
            if (this.texts[number] === undefined) {
                const page = await this.file.getPage(number);
                const content = await page.getTextContent();
                this.texts[number] = content.items.map((item) => item.str + (item.hasEOL ? ' ' : '')).join('').replace(/\s+/g, ' ');
            }
            const text = this.texts[number];
            const at = fold(text).indexOf(wanted);
            if (at >= 0) {
                const start = Math.max(0, at - 30);
                found.push({pagenum: number, snippet: (start ? '...' : '') + text.slice(start, at + wanted.length + 40)});
            }
        }
        return found;
    }
}

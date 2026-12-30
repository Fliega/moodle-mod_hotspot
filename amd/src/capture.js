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
 * Lets a person choose a place with mouse, finger or keyboard.
 *
 * @module     mod_hotspot/capture
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {outline, rectangle, share} from 'mod_hotspot/geometry';
import {clamp, make, waitForPerson} from 'mod_hotspot/util';

const SVG = 'http://www.w3.org/2000/svg';
const ARROWS = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};

/** @type {Set<Picker>} Pickers that wait for a place. */
const open = new Set();

/** Waits for one place on one file. */
class Picker {
    /**
     * Prepares the picker.
     *
     * @param {Pane} pane
     * @param {String} tool Shape
     * @param {Function} finish Called with the place
     */
    constructor(pane, tool, finish) {
        this.pane = pane;
        this.tool = tool;
        this.finish = finish;
        this.points = [];
        this.at = {x: 0.5, y: 0.5};
        this.cleaners = [];
    }

    /**
     * Listens until the picker is closed.
     *
     * @param {EventTarget} target
     * @param {String} name
     * @param {Function} work
     */
    listen(target, name, work) {
        target.addEventListener(name, work);
        this.cleaners.push(() => target.removeEventListener(name, work));
    }

    /** Starts to listen. */
    async start() {
        if (this.pane.type === 'code') {
            await this.startLines();
        } else if (this.pane.type === 'audio') {
            await this.startMoment();
        } else {
            await this.startSurface();
        }
    }

    /**
     * Ends with a place.
     *
     * @param {Object} geometry
     * @param {String} shape
     */
    done(geometry, shape = this.tool) {
        const time = this.pane.time;
        const isTimed = ['video', 'audio'].includes(this.pane.type);
        this.finish({
            side: this.pane.side,
            shape,
            geometry: JSON.stringify(geometry),
            pagenum: this.pane.page,
            timestart: isTimed ? Math.round(time * 100) / 100 : 0,
            timeend: isTimed ? Math.round((time + 3) * 100) / 100 : 0,
        });
    }

    /** Stops to listen. */
    close() {
        this.cleaners.forEach((clean) => clean());
        this.cleaners = [];
        open.delete(this);
    }

    /** Pictures, pages and videos: a layer over the file. */
    async startSurface() {
        const layer = make('div', `mhs-capture mhs-capture-${this.tool}`);
        layer.tabIndex = 0;
        layer.setAttribute('role', 'application');
        layer.setAttribute('aria-label', await getString(`capture_${this.tool}`, 'mod_hotspot'));
        this.preview = document.createElementNS(SVG, 'svg');
        this.preview.setAttribute('viewBox', '0 0 1000 1000');
        this.preview.setAttribute('preserveAspectRatio', 'none');
        this.preview.setAttribute('class', 'mhs-shapes');
        this.cross = make('span', 'mhs-cross');
        this.cross.hidden = true;
        this.voice = make('span', 'mhs-voice');
        this.voice.setAttribute('role', 'status');
        layer.append(this.preview, this.cross, this.voice);
        this.pane.stage.append(layer);
        this.layer = layer;
        this.cleaners.push(() => layer.remove());
        this.listen(layer, 'click', (event) => this.onClick(event));
        this.listen(layer, 'dblclick', () => this.complete());
        this.listen(layer, 'keydown', (event) => this.onKey(event));
        this.listen(layer, 'pointermove', (event) => this.onMove(event));
        if (this.tool === 'rect') {
            this.listen(layer, 'pointerdown', (event) => this.onDown(event));
            this.listen(layer, 'pointerup', (event) => this.onUp(event));
        }
    }

    /**
     * Place under the pointer.
     *
     * @param {PointerEvent} event
     * @returns {{x: Number, y: Number}}
     */
    read(event) {
        const box = this.layer.getBoundingClientRect();
        return {x: share((event.clientX - box.left) / box.width), y: share((event.clientY - box.top) / box.height)};
    }

    /**
     * Distance of two places in pixels.
     *
     * @param {{x: Number, y: Number}} a
     * @param {{x: Number, y: Number}} b
     * @returns {Number}
     */
    gap(a, b) {
        return Math.hypot((a.x - b.x) * this.pane.width, (a.y - b.y) * this.pane.height);
    }

    /**
     * First corner of a rectangle.
     *
     * @param {PointerEvent} event
     */
    onDown(event) {
        if (event.button === 0 && !this.points.length) {
            this.points = [this.read(event)];
            this.isDragging = true;
            this.layer.setPointerCapture(event.pointerId);
        }
    }

    /**
     * Second corner of a rectangle that was dragged.
     *
     * @param {PointerEvent} event
     */
    onUp(event) {
        const place = this.read(event);
        if (this.isDragging && this.gap(this.points[0], place) > 5) {
            this.add(place);
        }
    }

    /**
     * A click sets the next corner.
     *
     * @param {PointerEvent} event
     */
    onClick(event) {
        this.cross.hidden = true;
        if (this.isDragging) {
            // Without a movement the first corner is set, and the next click sets the other one.
            this.isDragging = false;
            return;
        }
        this.add(this.read(event));
    }

    /**
     * Shows the shape so far.
     *
     * @param {PointerEvent} event
     */
    onMove(event) {
        this.at = this.read(event);
        this.show();
    }

    /**
     * Keys: arrows move the crosshair, Enter sets a corner.
     *
     * @param {KeyboardEvent} event
     */
    onKey(event) {
        const arrow = ARROWS[event.key];
        if (arrow) {
            const step = event.shiftKey ? 0.05 : 0.01;
            this.at = {x: share(this.at.x + arrow[0] * step), y: share(this.at.y + arrow[1] * step)};
            this.cross.hidden = false;
            this.cross.style.left = `${this.at.x * 100}%`;
            this.cross.style.top = `${this.at.y * 100}%`;
            this.cross.scrollIntoView({block: 'nearest', inline: 'nearest'});
            this.voice.textContent = `${Math.round(this.at.x * 100)} %, ${Math.round(this.at.y * 100)} %`;
            this.show();
        } else if (event.key === 'Enter' || event.key === ' ') {
            const last = this.points[this.points.length - 1];
            if (this.tool === 'polygon' && last && this.gap(last, this.at) < 1) {
                this.complete();
            } else {
                this.cross.hidden = false;
                this.add(this.at);
            }
        } else if (event.key === 'Backspace') {
            this.points.pop();
            this.show();
        } else {
            return;
        }
        event.preventDefault();
    }

    /**
     * Adds a corner.
     *
     * @param {{x: Number, y: Number}} place
     */
    add(place) {
        const first = this.points[0];
        if (this.tool === 'point') {
            this.done(place);
        } else if (this.tool === 'rect') {
            this.points.push(place);
            const box = rectangle(this.points[0], place);
            if (this.points.length > 1 && box.w > 0 && box.h > 0) {
                this.done(box);
            } else {
                this.points.length = 1;
            }
        } else if (this.points.length > 2 && this.gap(first, place) < 12) {
            this.complete();
        } else {
            this.points.push(place);
        }
        this.show();
    }

    /** Closes a polygon. The second click of a double click has set its last corner twice. */
    complete() {
        const points = this.points.filter((point, index) => !index || this.gap(point, this.points[index - 1]) > 2);
        if (this.tool === 'polygon' && points.length > 2) {
            this.done({points: points.map((point) => [point.x, point.y])});
        }
    }

    /** Draws the shape so far. */
    show() {
        let path = '';
        if (this.points.length && this.tool === 'rect') {
            path = outline('rect', rectangle(this.points[0], this.at));
        } else if (this.points.length) {
            path = outline('polygon', {points: [...this.points, this.at].map((point) => [point.x, point.y])});
        }
        const element = document.createElementNS(SVG, 'path');
        element.setAttribute('vector-effect', 'non-scaling-stroke');
        element.setAttribute('d', path);
        element.setAttribute('class', 'mhs-shape mhs-active');
        this.preview.replaceChildren(element);
    }

    /** Source files: the first and the last line. */
    async startLines() {
        const code = this.pane.adapter.element;
        const lines = this.pane.adapter.lines;
        const scroller = this.pane.scroller;
        const isSingle = this.tool === 'line';
        let from = 0;
        let cursor = 0;
        const paint = (to) => lines.forEach((line, index) => {
            const number = index + 1;
            line.classList.toggle('mhs-chosen', to > 0 && number >= Math.min(from || to, to) && number <= Math.max(from || to, to));
        });
        const choose = (number) => {
            if (from || isSingle) {
                const [start, end] = [from || number, number].sort((a, b) => a - b);
                this.done({start, end}, 'line_range');
            } else {
                from = number;
                paint(number);
            }
        };
        const label = scroller.getAttribute('aria-label');
        scroller.setAttribute('aria-label', await getString(isSingle ? 'capture_line' : 'capture_line_range', 'mod_hotspot'));
        code.classList.add('mhs-picking');
        this.cleaners.push(() => {
            scroller.setAttribute('aria-label', label);
            code.classList.remove('mhs-picking');
            from = 0;
            paint(0);
        });
        const lineAt = (event) => Number(event.target.closest('[data-line]')?.dataset.line || 0);
        this.listen(code, 'click', (event) => lineAt(event) && choose(lineAt(event)));
        this.listen(code, 'pointermove', (event) => lineAt(event) && paint(lineAt(event)));
        this.listen(scroller, 'keydown', (event) => {
            const step = ARROWS[event.key]?.[1];
            if (step) {
                cursor = clamp((cursor || 1) + (cursor ? step : 0), 1, lines.length);
                paint(cursor);
                lines[cursor - 1].scrollIntoView({block: 'nearest'});
                event.preventDefault();
            } else if (event.key === 'Enter' && cursor && event.target === scroller) {
                choose(cursor);
                event.preventDefault();
            }
        });
    }

    /** Recordings: the current moment. */
    async startMoment() {
        const button = make('button', 'btn btn-primary mhs-moment', await getString('capture_moment', 'mod_hotspot'));
        button.type = 'button';
        this.pane.adapter.element.append(button);
        this.cleaners.push(() => button.remove());
        this.listen(button, 'click', () => this.done({x: 0.5, y: 0.5}, 'point'));
    }

    /** Puts the keyboard on the file. */
    focus() {
        const target = this.layer || this.pane.adapter.element.querySelector('.mhs-moment') || this.pane.scroller;
        target.focus({preventScroll: true});
    }
}

/** Stops waiting for a place. */
export const cancel = () => [...open].forEach((picker) => picker.cancel());

/**
 * Waits until a person has chosen a place on one of the files.
 *
 * @param {Pane[]} panes
 * @param {Function} toolFor Shape for a pane, or an empty text to leave it out
 * @returns {Promise<Object|null>} Null if it was cancelled
 */
export const pick = async(panes, toolFor) => {
    cancel();
    const chosen = panes.filter((pane) => !pane.host && toolFor(pane));
    let ready = null;
    const place = new Promise((resolve) => {
        const pickers = [];
        const end = (place) => {
            document.removeEventListener('keydown', onKey);
            pickers.forEach((picker) => picker.close());
            resolve(place);
        };
        const onKey = (event) => {
            if (event.key === 'Escape') {
                end(null);
            }
        };
        document.addEventListener('keydown', onKey);
        chosen.forEach((pane) => {
            const picker = new Picker(pane, toolFor(pane), end);
            picker.cancel = () => end(null);
            pickers.push(picker);
            open.add(picker);
        });
        ready = Promise.all(pickers.map((picker) => picker.start())).then(() => pickers[0]?.focus()).catch(() => end(null));
    });
    await ready;
    return waitForPerson(place);
};

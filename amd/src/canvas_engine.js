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
 * One file on the screen: zoom, pages, pins, shapes, camera, heatmap.
 *
 * @module     mod_hotspot/canvas_engine
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {renderForPromise} from 'core/templates';
import CodeAdapter from 'mod_hotspot/code_adapter';
import {bounds, centre, outline} from 'mod_hotspot/geometry';
import ImageAdapter from 'mod_hotspot/image_adapter';
import MediaAdapter from 'mod_hotspot/media_adapter';
import PdfAdapter from 'mod_hotspot/pdf_adapter';
import {clamp, debounce, Emitter, isCalm, make} from 'mod_hotspot/util';

const SVG = 'http://www.w3.org/2000/svg';
const MAX_ZOOM = 8;
/** @type {Number} Seconds for which a pin without an end stays on a video. */
const MOMENT = 3;

/**
 * Makes the part that knows the kind of file.
 *
 * @param {Object} media
 * @param {Object} config
 * @returns {Object}
 */
export const adapterFor = (media, config) => {
    switch (media.type) {
        case 'pdf':
            return new PdfAdapter(media, config.pdfjs);
        case 'code':
            return new CodeAdapter(media);
        case 'video':
        case 'audio':
            return new MediaAdapter(media);
        default:
            return new ImageAdapter(media);
    }
};

/** One file on the screen. */
export class Pane extends Emitter {
    /**
     * Shows a file in an element.
     *
     * @param {HTMLElement} container
     * @param {Object} media
     * @param {Object} config
     * @returns {Promise<Pane>}
     */
    static async create(container, media, config) {
        const {html} = await renderForPromise('mod_hotspot/pane', {
            name: media.name,
            side: media.side,
            zooms: media.type !== 'audio',
            haspages: media.type === 'pdf',
            plays: ['video', 'audio'].includes(media.type),
        });
        container.insertAdjacentHTML('beforeend', html);
        const pane = new Pane(container.lastElementChild, media, config);
        await pane.open();
        return pane;
    }

    /**
     * Prepares the pane.
     *
     * @param {HTMLElement} root
     * @param {Object} media
     * @param {Object} config
     */
    constructor(root, media, config) {
        super();
        this.root = root;
        this.media = media;
        this.type = media.type;
        this.side = media.side;
        const find = (name) => root.querySelector(`[data-region="${name}"]`);
        this.scroller = find('scroller');
        this.stage = find('stage');
        this.shapes = find('shapes');
        this.pins = find('pins');
        this.adapter = adapterFor(media, config);
        this.items = [];
        this.active = '';
        this.isDimmed = false;
        this.zoom = 1;
        this.page = 1;
        this.host = null;
        this.moving = 0;
        root.classList.add(`mhs-is-${media.type}`);
    }

    /** Opens the file. */
    async open() {
        this.root.classList.add('mhs-loading');
        try {
            await this.adapter.open();
        } finally {
            this.root.classList.remove('mhs-loading');
        }
        this.stage.prepend(this.adapter.element);
        this.draw = debounce(() => this.sharpen(), 150);
        const player = this.root.querySelector('[data-region="player"]');
        if (player) {
            this.adapter.connect(player);
            this.adapter.on('time', () => this.onTime());
            this.adapter.on('length', () => {
                // The file was late: now its size and the places on the timeline are known.
                this.layout();
                this.render();
            });
        }
        this.listen();
        this.layout();
        await this.sharpen();
        new ResizeObserver(() => this.layout()).observe(this.scroller);
        this.showPage();
    }

    /** Listens to buttons, wheel, keys and fingers. */
    listen() {
        const tools = {
            'in': () => this.zoomTo(this.zoom * 1.25),
            out: () => this.zoomTo(this.zoom / 1.25),
            fit: () => this.zoomTo(1),
            previous: () => this.turn(this.page - 1),
            next: () => this.turn(this.page + 1),
        };
        this.root.addEventListener('click', (event) => {
            const tool = event.target.closest('[data-tool]');
            const pin = event.target.closest('[data-key]');
            if (tool && tools[tool.dataset.tool]) {
                tools[tool.dataset.tool]();
            } else if (pin && !this.isPanned) {
                this.emit('pin', pin.dataset.key);
            }
        });
        const input = this.root.querySelector('[data-tool="page"]');
        if (input) {
            input.max = this.adapter.pages;
            input.addEventListener('change', () => this.turn(Number(input.value) || this.page));
        }
        this.scroller.addEventListener('wheel', (event) => {
            if (event.ctrlKey || event.metaKey) {
                event.preventDefault();
                this.zoomTo(this.zoom * Math.exp(-event.deltaY / 300), event);
            }
        }, {passive: false});
        this.scroller.addEventListener('keydown', (event) => {
            const keys = {
                '+': tools.in,
                '=': tools.in,
                '-': tools.out,
                '0': tools.fit,
                'PageDown': tools.next,
                'PageUp': tools.previous,
            };
            const isPlain = !event.ctrlKey && !event.metaKey && !event.altKey;
            const hasPages = this.adapter.pages > 1 || !event.key.startsWith('Page');
            if (isPlain && hasPages && event.target === this.scroller && keys[event.key]) {
                event.preventDefault();
                keys[event.key]();
            }
        });
        this.scroller.addEventListener('scroll', () => {
            if (!this.isSilent) {
                this.emit('view');
            }
        });
        this.listenToPan();
        this.listenToPinch();
    }

    /** Moves the picture with the mouse. */
    listenToPan() {
        let from = null;
        this.scroller.addEventListener('pointerdown', (event) => {
            const isFree = !event.target.closest('button, .mhs-textlayer span, .mhs-code, .mhs-capture, .mhs-divider');
            this.isPanned = false;
            if (event.pointerType === 'mouse' && event.button === 0 && isFree) {
                from = {x: event.clientX + this.scroller.scrollLeft, y: event.clientY + this.scroller.scrollTop};
            }
        });
        window.addEventListener('pointermove', (event) => {
            if (!from) {
                return;
            }
            const x = from.x - event.clientX;
            const y = from.y - event.clientY;
            if (this.isPanned || Math.hypot(x - this.scroller.scrollLeft, y - this.scroller.scrollTop) > 4) {
                this.isPanned = true;
                this.scroller.scrollTo(x, y);
            }
        });
        window.addEventListener('pointerup', () => {
            from = null;
            // The click that follows belongs to the movement.
            window.setTimeout(() => {
                this.isPanned = false;
            });
        });
    }

    /** Zooms with two fingers. */
    listenToPinch() {
        let start = null;
        const read = (touches) => ({
            clientX: (touches[0].clientX + touches[1].clientX) / 2,
            clientY: (touches[0].clientY + touches[1].clientY) / 2,
            gap: Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY) || 1,
        });
        this.scroller.addEventListener('touchstart', (event) => {
            start = event.touches.length === 2 ? {...read(event.touches), zoom: this.zoom} : null;
        }, {passive: true});
        this.scroller.addEventListener('touchmove', (event) => {
            if (start && event.touches.length === 2 && this.type !== 'audio') {
                event.preventDefault();
                const now = read(event.touches);
                this.zoomTo(start.zoom * now.gap / start.gap, now);
            }
        }, {passive: false});
    }

    /**
     * Whether the file has a surface that can be larger than its frame.
     *
     * @returns {Boolean}
     */
    get isPicture() {
        return this.type !== 'code' && this.type !== 'audio';
    }

    /** Gives the file its size. */
    layout() {
        const percent = this.root.querySelector('.mhs-percent');
        if (percent) {
            percent.textContent = `${Math.round(this.zoom * 100)} %`;
        }
        if (!this.isPicture) {
            this.stage.style.setProperty('--mhs-zoom', this.zoom);
            this.fitFrame(this.stage.offsetHeight);
            return;
        }
        // A file opens at its top. Later changes of the size keep the place that is shown.
        const isTop = !this.height || (this.zoom === 1 && !this.scroller.scrollTop);
        const view = this.view();
        const {w, h} = this.adapter.size;
        let width = this.host ? this.host.width : 0;
        if (!this.host) {
            // Room for the scroll bars, so that they do not change the size again.
            const room = {w: this.scroller.offsetWidth - 18};
            this.fitFrame(room.w * h / w);
            room.h = this.scroller.offsetHeight - 18;
            const fit = this.type === 'pdf' ? room.w : Math.min(room.w, room.h * w / h);
            width = Math.max(50, fit) * this.zoom;
        }
        this.width = width;
        this.height = width * h / w;
        this.stage.style.width = `${this.width}px`;
        this.stage.style.height = `${this.height}px`;
        if (this.adapter.resize) {
            this.adapter.resize(width);
        }
        if (this.width && !this.host) {
            this.setView(view);
            if (isTop) {
                this.scroller.scrollTop = 0;
            }
        }
        this.draw();
        this.emit('layout');
    }

    /**
     * Makes the frame lower when the file needs less room.
     *
     * @param {Number} height
     */
    fitFrame(height) {
        this.scroller.style.setProperty('--mhs-fit', `${Math.min(800, Math.ceil(height) + 20)}px`);
    }

    /** Draws a PDF page in the new size. */
    async sharpen() {
        if (this.adapter.draw && this.width) {
            await this.adapter.draw(this.width);
        }
    }

    /**
     * What can be seen at the moment.
     *
     * @returns {{zoom: Number, x: Number, y: Number}} Middle of the view as shares of the page
     */
    view() {
        const scroller = this.scroller;
        return {
            zoom: Math.round(this.zoom * 100) / 100,
            x: clamp((scroller.scrollLeft + scroller.clientWidth / 2 - this.offset('Left')) / (this.width || 1), 0, 1),
            y: clamp((scroller.scrollTop + scroller.clientHeight / 2 - this.offset('Top')) / (this.height || 1), 0, 1),
        };
    }

    /**
     * Space before the page.
     *
     * @param {String} edge Left or Top
     * @returns {Number}
     */
    offset(edge) {
        return this.stage[`offset${edge}`];
    }

    /**
     * Moves a place to the middle.
     *
     * @param {{x: Number, y: Number}} view
     */
    setView(view) {
        this.isSilent = true;
        this.scroller.scrollLeft = view.x * this.width + this.offset('Left') - this.scroller.clientWidth / 2;
        this.scroller.scrollTop = view.y * this.height + this.offset('Top') - this.scroller.clientHeight / 2;
        window.requestAnimationFrame(() => {
            this.isSilent = false;
        });
    }

    /**
     * Zooms.
     *
     * @param {Number} zoom
     * @param {{clientX: Number, clientY: Number}|null} at Place that stays where it is
     */
    zoomTo(zoom, at = null) {
        if (this.host) {
            this.host.zoomTo(zoom, at);
            return;
        }
        const box = this.stage.getBoundingClientRect();
        const old = this.zoom;
        this.zoom = clamp(zoom, this.type === 'code' ? 0.6 : 1, MAX_ZOOM);
        this.layout();
        if (at && this.isPicture) {
            const factor = this.zoom / old;
            this.scroller.scrollLeft += (at.clientX - box.left) * (factor - 1);
            this.scroller.scrollTop += (at.clientY - box.top) * (factor - 1);
        }
        this.emit('view');
    }

    /**
     * Moves the camera.
     *
     * @param {{zoom: Number, x: Number, y: Number}} target
     * @returns {Promise<void>}
     */
    async fly(target) {
        const pane = this.host || this;
        const from = pane.view();
        const turn = ++pane.moving;
        const length = isCalm() || document.hidden ? 0 : 500;
        const start = performance.now();
        const step = (share) => {
            const eased = share * share * (3 - 2 * share);
            const mix = (name) => from[name] + (target[name] - from[name]) * eased;
            pane.zoom = clamp(mix('zoom'), 1, MAX_ZOOM);
            pane.layout();
            pane.setView({x: mix('x'), y: mix('y')});
        };
        if (length) {
            await new Promise((resolve) => {
                const tick = (now) => {
                    const share = clamp((now - start) / length, 0, 1);
                    if (share === 1 || turn !== pane.moving) {
                        resolve();
                        return;
                    }
                    step(share);
                    window.requestAnimationFrame(tick);
                };
                window.requestAnimationFrame(tick);
            });
        }
        if (turn === pane.moving) {
            step(1);
            pane.emit('view');
        }
    }

    /**
     * Turns to a page.
     *
     * @param {Number} number
     */
    async turn(number) {
        const page = clamp(Math.round(number), 1, this.adapter.pages);
        if (page === this.page) {
            this.showPage();
            return;
        }
        this.page = page;
        await this.adapter.show(page);
        if (page !== this.page) {
            return;
        }
        this.layout();
        this.scroller.scrollTop = 0;
        this.render();
        await this.sharpen();
        this.showPage();
        this.emit('page', page);
        this.emit('view');
    }

    /** Shows the number of the page. */
    showPage() {
        const input = this.root.querySelector('[data-tool="page"]');
        if (input) {
            input.value = this.page;
            this.root.querySelector('[data-region="pages"]').textContent = `/ ${this.adapter.pages}`;
            this.root.querySelector('[data-tool="previous"]').disabled = this.page === 1;
            this.root.querySelector('[data-tool="next"]').disabled = this.page === this.adapter.pages;
        }
    }

    /**
     * Current moment of a video or recording.
     *
     * @returns {Number}
     */
    get time() {
        return this.adapter.time || 0;
    }

    /** Shows the pins of the new moment. */
    onTime() {
        const visible = this.visible().map((item) => item.key).join();
        if (visible !== this.shown) {
            this.render();
        }
        this.emit('time', this.time);
    }

    /**
     * Sets the pins.
     *
     * @param {Object[]} items With key, shape, geometry, color, ink, label, title
     * @param {String} active Key of the open pin
     * @param {Boolean} isDimmed Whether everything else becomes darker
     */
    setItems(items, active = '', isDimmed = false) {
        this.items = items.filter((item) => item.side === this.side);
        this.active = active;
        this.isDimmed = isDimmed;
        this.render();
    }

    /**
     * Pins of this page and moment.
     *
     * @returns {Object[]}
     */
    visible() {
        const isTimed = this.type === 'video';
        return this.items.filter((item) => {
            const end = Math.max(item.timeend, item.timestart + MOMENT);
            const isNow = !isTimed || (this.time >= item.timestart - 0.3 && this.time <= end);
            return item.pagenum === this.page && isNow;
        });
    }

    /** Draws pins and shapes. */
    render() {
        const visible = this.visible();
        this.shown = visible.map((item) => item.key).join();
        const focused = this.root.contains(document.activeElement) ? document.activeElement.dataset.key : '';
        if (this.type === 'code') {
            this.renderLines(visible);
        } else if (this.type !== 'audio') {
            this.pins.replaceChildren(...visible.map((item) => this.button(item)));
            this.shapes.replaceChildren(...visible.flatMap((item) => this.shape(item)), ...this.dimmer(visible));
        }
        if (this.adapter.mark) {
            this.adapter.mark(this.items, this.active);
        }
        if (focused) {
            const again = this.root.querySelector(`[data-key="${focused}"]`);
            if (again) {
                again.focus({preventScroll: true});
            }
        }
        this.emit('render');
    }

    /**
     * Button of a pin.
     *
     * @param {Object} item
     * @returns {HTMLElement}
     */
    button(item) {
        const button = make('button', 'mhs-pin', item.label);
        const place = centre(item.shape, item.geometry);
        button.type = 'button';
        button.dataset.key = item.key;
        button.title = item.title;
        button.setAttribute('aria-label', item.title);
        button.style.left = `${place.x * 100}%`;
        button.style.top = `${place.y * 100}%`;
        this.moveAside(button, item);
        button.style.setProperty('--mhs-pin', item.color);
        button.style.setProperty('--mhs-ink', item.ink);
        button.classList.toggle('mhs-active', item.key === this.active);
        button.classList.toggle('mhs-seen', Boolean(item.viewed));
        button.classList.toggle('mhs-own', item.kind !== 'pin');
        if (item.key === this.active) {
            button.setAttribute('aria-current', 'true');
        }
        return button;
    }

    /**
     * Puts the number beside a flat area, such as a line of text, so that it can be read.
     *
     * @param {HTMLElement} button
     * @param {Object} item
     */
    moveAside(button, item) {
        const box = item.shape === 'rect' ? item.geometry : null;
        if (!box || box.h * this.height > 48 || box.w * this.width < 3 * box.h * this.height) {
            return;
        }
        const isLeft = box.x * this.width > 36;
        button.style.left = `${(isLeft ? box.x : box.x + box.w) * 100}%`;
        button.classList.add(isLeft ? 'mhs-before' : 'mhs-after');
    }

    /**
     * Area of a pin.
     *
     * @param {Object} item
     * @returns {SVGElement[]}
     */
    shape(item) {
        const path = outline(item.shape, item.geometry);
        if (!path) {
            return [];
        }
        const element = document.createElementNS(SVG, 'path');
        element.setAttribute('vector-effect', 'non-scaling-stroke');
        element.setAttribute('d', path);
        element.setAttribute('class', item.key === this.active ? 'mhs-shape mhs-active' : 'mhs-shape');
        element.dataset.key = item.key;
        element.style.setProperty('--mhs-pin', item.color);
        return [element];
    }

    /**
     * Darkens everything around the open pin.
     *
     * @param {Object[]} visible
     * @returns {SVGElement[]}
     */
    dimmer(visible) {
        const item = this.isDimmed ? visible.find((other) => other.key === this.active) : null;
        if (!item) {
            return [];
        }
        let hole = outline(item.shape, item.geometry);
        if (!hole) {
            const {x, y} = item.geometry;
            const rx = 80;
            const ry = rx * this.width / this.height;
            hole = `M${x * 1000 - rx} ${y * 1000}a${rx} ${ry} 0 1 0 ${2 * rx} 0a${rx} ${ry} 0 1 0 ${-2 * rx} 0Z`;
        }
        const element = document.createElementNS(SVG, 'path');
        element.setAttribute('vector-effect', 'non-scaling-stroke');
        element.setAttribute('d', `M0 0H1000V1000H0Z${hole}`);
        element.setAttribute('class', 'mhs-dimmer');
        return [element];
    }

    /**
     * Marks the lines of a source file.
     *
     * @param {Object[]} items
     */
    renderLines(items) {
        const lines = this.adapter.lines;
        this.adapter.element.querySelectorAll('.mhs-linepins').forEach((element) => element.remove());
        lines.forEach((line) => {
            line.classList.remove('mhs-marked', 'mhs-active');
            line.style.removeProperty('--mhs-pin');
        });
        this.adapter.element.classList.toggle('mhs-dimmed', this.isDimmed && items.some((item) => item.key === this.active));
        items.forEach((item) => {
            const isActive = item.key === this.active;
            lines.slice(item.geometry.start - 1, item.geometry.end).forEach((line) => {
                line.classList.add('mhs-marked');
                if (isActive || !line.classList.contains('mhs-active')) {
                    line.style.setProperty('--mhs-pin', item.color);
                }
                line.classList.toggle('mhs-active', isActive || line.classList.contains('mhs-active'));
            });
            const first = lines[item.geometry.start - 1];
            if (first) {
                const last = first.lastElementChild;
                const box = last.classList.contains('mhs-linepins') ? last : first.appendChild(make('span', 'mhs-linepins'));
                box.append(this.button(item));
            }
        });
    }

    /**
     * Brings a pin into view.
     *
     * @param {Object} item
     * @param {{zoom: Number, x: Number, y: Number}|null} camera Saved view
     * @param {Boolean} isClose Whether the camera goes to the pin even if it can be seen
     */
    async focusOn(item, camera = null, isClose = false) {
        await this.turn(item.pagenum);
        if (this.adapter.seek) {
            this.adapter.pause();
            await this.adapter.seek(item.timestart);
            this.render();
        }
        if (this.type === 'code') {
            const line = this.adapter.lines[item.geometry.start - 1];
            if (line) {
                const top = line.offsetTop - this.scroller.clientHeight / 3;
                this.scroller.scrollTo({top, behavior: isCalm() ? 'auto' : 'smooth'});
            }
            return;
        }
        if (this.type === 'audio') {
            return;
        }
        if (camera) {
            await this.fly(camera);
            return;
        }
        const box = bounds(item.shape, item.geometry);
        const place = centre(item.shape, item.geometry);
        if (isClose) {
            const size = Math.max(box.w, box.h);
            await this.fly({zoom: size ? clamp(0.5 / size, 1, 3) : Math.max(1, (this.host || this).zoom), ...place});
        } else if (!this.isInView(place)) {
            await this.fly({zoom: (this.host || this).zoom, ...place});
        }
    }

    /**
     * Whether a place can be seen.
     *
     * @param {{x: Number, y: Number}} place
     * @returns {Boolean}
     */
    isInView(place) {
        const frame = (this.host || this).scroller.getBoundingClientRect();
        const box = this.stage.getBoundingClientRect();
        const x = box.left + place.x * box.width;
        const y = box.top + place.y * box.height;
        return x > frame.left + 20 && x < frame.right - 20 && y > frame.top + 20 && y < frame.bottom - 20;
    }

    /**
     * Puts this file over another one, or back beside it.
     *
     * @param {Pane|null} host
     */
    attachTo(host) {
        this.host = host;
        this.root.hidden = Boolean(host);
        this.stage.classList.toggle('mhs-over', Boolean(host));
        (host ? host.stage : this.scroller).append(this.stage);
        this.zoom = host ? host.zoom : 1;
        this.layout();
        this.render();
    }

    /**
     * Draws a heatmap.
     *
     * @param {Array<{x: Number, y: Number, pagenum: Number, line: Number, weight: Number}>} points Empty to remove it
     */
    setHeat(points) {
        const old = this.stage.querySelector('.mhs-heat');
        if (old) {
            old.remove();
        }
        const own = points.filter((point) => point.pagenum === this.page);
        if (this.type === 'code') {
            this.heatLines(own);
            return;
        }
        if (!own.length || !this.isPicture) {
            return;
        }
        const canvas = make('canvas', 'mhs-heat');
        canvas.setAttribute('aria-hidden', 'true');
        canvas.width = 400;
        canvas.height = Math.round(400 * this.height / this.width);
        const context = canvas.getContext('2d');
        // Few points must be visible, many must not become one plate.
        const strength = clamp(3 / Math.sqrt(own.length), 0.12, 0.6);
        own.forEach((point) => {
            const [x, y, radius] = [point.x * 400, point.y * canvas.height, 34];
            const glow = context.createRadialGradient(x, y, 0, x, y, radius);
            glow.addColorStop(0, `rgba(0, 0, 0, ${strength * (point.weight ?? 1)})`);
            glow.addColorStop(1, 'rgba(0, 0, 0, 0)');
            context.fillStyle = glow;
            context.fillRect(x - radius, y - radius, 2 * radius, 2 * radius);
        });
        const picture = context.getImageData(0, 0, canvas.width, canvas.height);
        for (let at = 0; at < picture.data.length; at += 4) {
            const heat = picture.data[at + 3] / 255;
            // From blue over yellow to red.
            picture.data[at] = Math.round(255 * clamp(heat * 2.2, 0, 1));
            picture.data[at + 1] = Math.round(255 * clamp(heat < 0.45 ? heat * 2 : 1.7 - heat * 1.7, 0, 1));
            picture.data[at + 2] = Math.round(255 * clamp(0.9 - heat * 2, 0, 1));
            picture.data[at + 3] = Math.round(255 * clamp(heat * 2.5, 0, 0.75));
        }
        context.putImageData(picture, 0, 0);
        this.stage.insertBefore(canvas, this.shapes);
    }

    /**
     * Shows how often each line was chosen.
     *
     * @param {Object[]} points
     */
    heatLines(points) {
        const counts = {};
        points.forEach((point) => {
            counts[point.line] = (counts[point.line] || 0) + (point.weight ?? 1);
        });
        const most = Math.max(1, ...Object.values(counts));
        this.adapter.lines.forEach((line, index) => {
            const count = counts[index + 1] || 0;
            line.classList.toggle('mhs-hot', count > 0);
            line.style.setProperty('--mhs-heat', `${Math.round(100 * count / most)}%`);
        });
    }
}

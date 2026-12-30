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
 * Full screen for the lecture room, with a pointer and a spotlight on all files.
 *
 * @module     mod_hotspot/presenter
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {make} from 'mod_hotspot/util';

/** Presentation. */
export default class Presenter {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        this.viewer = viewer;
        this.root = viewer.root;
        this.tools = {laser: false, spotlight: false};
        this.marks = viewer.panes.map((pane) => {
            const laser = make('span', 'mhs-laser');
            const shade = make('span', 'mhs-shade');
            [laser, shade].forEach((element) => {
                element.hidden = true;
                element.setAttribute('aria-hidden', 'true');
            });
            pane.stage.append(shade, laser);
            pane.stage.addEventListener('pointermove', (event) => this.point(pane, event));
            pane.stage.addEventListener('pointerleave', () => this.hide());
            return {pane, laser, shade};
        });
        document.addEventListener('fullscreenchange', () => {
            if (!document.fullscreenElement && this.isOn) {
                this.stop();
            }
        });
        document.addEventListener('keydown', (event) => this.onKey(event));
    }

    /** Starts or ends the presentation. */
    async toggle() {
        if (this.isOn) {
            this.stop();
            if (document.fullscreenElement) {
                await document.exitFullscreen();
            }
            return;
        }
        this.isOn = true;
        this.root.classList.add('mhs-presenting');
        this.root.querySelector('[data-action="present"]').setAttribute('aria-pressed', 'true');
        this.viewer.region('presenter').hidden = false;
        if (this.root.requestFullscreen) {
            // Phones without full screen for pages show it over the page.
            await this.root.requestFullscreen().catch(() => null);
        }
    }

    /** Ends the presentation. */
    stop() {
        this.isOn = false;
        this.root.classList.remove('mhs-presenting');
        this.root.querySelector('[data-action="present"]').setAttribute('aria-pressed', 'false');
        this.viewer.region('presenter').hidden = true;
        Object.keys(this.tools).forEach((name) => this.set(name, false));
    }

    /**
     * Switches a tool.
     *
     * @param {String} name laser or spotlight
     */
    switch(name) {
        this.set(name, !this.tools[name]);
    }

    /**
     * Sets a tool.
     *
     * @param {String} name
     * @param {Boolean} isOn
     */
    set(name, isOn) {
        this.tools[name] = isOn;
        this.root.classList.toggle(`mhs-with-${name}`, isOn);
        this.root.querySelector(`[data-action="${name}"]`).setAttribute('aria-pressed', isOn ? 'true' : 'false');
        this.hide();
    }

    /**
     * Shows the pointer at the same place of all files.
     *
     * @param {Pane} source
     * @param {PointerEvent} event
     */
    point(source, event) {
        if (!this.isOn || (!this.tools.laser && !this.tools.spotlight)) {
            return;
        }
        const box = source.stage.getBoundingClientRect();
        const x = `${100 * (event.clientX - box.left) / box.width}%`;
        const y = `${100 * (event.clientY - box.top) / box.height}%`;
        this.marks.forEach(({pane, laser, shade}) => {
            const isSame = pane === source || (pane.type === source.type && pane.isPicture);
            laser.hidden = !this.tools.laser || !isSame;
            shade.hidden = !this.tools.spotlight || !isSame;
            laser.style.left = x;
            laser.style.top = y;
            shade.style.setProperty('--mhs-x', x);
            shade.style.setProperty('--mhs-y', y);
        });
    }

    /** Hides the pointer. */
    hide() {
        this.marks.forEach(({laser, shade}) => {
            laser.hidden = true;
            shade.hidden = true;
        });
    }

    /**
     * Keys of a presenter: arrows and page keys change the pin, L and S switch the tools.
     *
     * @param {KeyboardEvent} event
     */
    onKey(event) {
        const isTyping = event.target.closest?.('input, textarea, select, [contenteditable], .mhs-capture, .mhs-scroller');
        if (!this.isOn || isTyping || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        const keys = {
            ArrowRight: 'next', PageDown: 'next', ArrowLeft: 'previous', PageUp: 'previous',
            l: 'laser', s: 'spotlight', Escape: 'present',
        };
        const action = keys[event.key];
        if (action && !(event.key === 'Escape' && document.fullscreenElement)) {
            event.preventDefault();
            this.root.querySelector(`[data-action="${action}"]`)?.click();
        }
    }
}

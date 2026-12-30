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
 * Two files at once: beside each other, with a slider, or one over the other.
 *
 * @module     mod_hotspot/compare
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {renderForPromise} from 'core/templates';
import {clamp, make} from 'mod_hotspot/util';

/** Connects two files. */
export default class Compare {
    /**
     * Shows the tools.
     *
     * @param {HTMLElement} container
     * @param {Pane[]} panes
     * @returns {Promise<Compare|null>} Null if the files cannot be moved together
     */
    static async create(container, panes) {
        const isStacked = panes.every((pane) => pane.isPicture && pane.type === panes[0].type);
        const isSynced = panes[0].type === panes[1].type;
        if (!isSynced) {
            return null;
        }
        const {html} = await renderForPromise('mod_hotspot/compare', {isstacked: isStacked});
        container.insertAdjacentHTML('beforeend', html);
        return new Compare(container.lastElementChild, panes);
    }

    /**
     * Listens to both files.
     *
     * @param {HTMLElement} root
     * @param {Pane[]} panes
     */
    constructor(root, panes) {
        this.panes = panes;
        this.isSynced = true;
        this.layout = 'side';
        this.slider = root.querySelector('[data-region="share"]');
        this.input = root.querySelector('[data-compare="share"]');
        const sync = root.querySelector('[data-compare="sync"]');
        sync.addEventListener('change', () => {
            this.isSynced = sync.checked;
            this.follow(panes[0]);
        });
        root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-layout]');
            if (button) {
                root.querySelectorAll('[data-layout]').forEach((other) =>
                    other.setAttribute('aria-pressed', other === button ? 'true' : 'false'));
                sync.closest('label').hidden = button.dataset.layout !== 'side';
                this.setLayout(button.dataset.layout);
            }
        });
        this.input.addEventListener('input', () => this.show());
        panes.forEach((pane) => {
            pane.on('view', () => this.follow(pane));
            pane.on('page', () => this.follow(pane));
        });
        panes[0].on('layout', () => panes[1].host && panes[1].layout());
        this.divider = make('span', 'mhs-divider');
        this.listenToDivider();
    }

    /** Moves the border with the mouse or a finger. The slider does the same for the keyboard. */
    listenToDivider() {
        this.divider.addEventListener('pointerdown', (event) => {
            this.divider.setPointerCapture(event.pointerId);
            event.preventDefault();
        });
        this.divider.addEventListener('pointermove', (event) => {
            if (this.divider.hasPointerCapture(event.pointerId)) {
                const box = this.panes[0].stage.getBoundingClientRect();
                this.input.value = 100 * clamp((event.clientX - box.left) / box.width, 0, 1);
                this.show();
            }
        });
    }

    /**
     * Changes the layout.
     *
     * @param {String} layout side, slider or overlay
     */
    setLayout(layout) {
        const [first, second] = this.panes;
        this.layout = layout;
        const isStacked = layout !== 'side';
        this.slider.hidden = !isStacked;
        this.input.value = 50;
        if (isStacked !== Boolean(second.host)) {
            second.attachTo(isStacked ? first : null);
            if (isStacked) {
                second.turn(first.page);
            }
        }
        this.divider.remove();
        if (layout === 'slider') {
            first.stage.append(this.divider);
        }
        this.show();
        first.layout();
    }

    /** Shows the share of the second file. */
    show() {
        const value = Number(this.input.value);
        const style = this.panes[1].stage.style;
        style.clipPath = this.layout === 'slider' ? `inset(0 0 0 ${value}%)` : '';
        style.setProperty('--mhs-share', this.layout === 'overlay' ? value / 100 : 1);
        this.divider.style.left = `${value}%`;
    }

    /**
     * Makes sure that a pin is not covered.
     *
     * @param {Object} item
     * @param {Number} x
     */
    reveal(item, x) {
        const isSecond = item.side === 'secondary';
        if (this.layout === 'slider') {
            const value = Number(this.input.value);
            const share = 100 * x;
            if (isSecond && share < value + 3) {
                this.input.value = Math.max(0, share - 5);
            } else if (!isSecond && share > value - 3) {
                this.input.value = Math.min(100, share + 5);
            }
        } else if (this.layout === 'overlay') {
            this.input.value = isSecond ? 80 : 20;
        }
        this.show();
    }

    /**
     * Moves the other file to the same place.
     *
     * @param {Pane} source
     */
    follow(source) {
        const other = this.panes.find((pane) => pane !== source);
        if (this.isFollowing || (!this.isSynced && !other.host)) {
            return;
        }
        this.isFollowing = true;
        if (source.page !== other.page && source.page <= other.adapter.pages) {
            other.turn(source.page);
        }
        if (!other.host && !source.host) {
            const view = source.view();
            if (other.zoom !== source.zoom) {
                other.zoom = source.zoom;
                other.layout();
            }
            if (source.isPicture) {
                other.setView(view);
            } else {
                other.scroller.scrollTop = source.scroller.scrollTop;
            }
        }
        // Scroll events of the other file arrive a moment later.
        window.requestAnimationFrame(() => window.requestAnimationFrame(() => {
            this.isFollowing = false;
        }));
    }
}

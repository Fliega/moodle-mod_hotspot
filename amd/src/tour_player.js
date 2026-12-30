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
 * Ways through the pins: free, step by step, or by decisions.
 *
 * @module     mod_hotspot/tour_player
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/** Free exploration. */
export class Explore {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        this.viewer = viewer;
        this.name = 'explore';
        this.isDimmed = false;
    }

    /** Starts without an open pin. */
    async enter() {
        await this.viewer.close();
    }

    /** Nothing to clean up. */
    leave() {
        this.viewer.stopPlayers();
    }

    /**
     * Pins on the files.
     *
     * @returns {Object[]}
     */
    items() {
        const viewer = this.viewer;
        return [...viewer.pins.filter((pin) => viewer.isShown(pin) || pin.key === viewer.active), ...viewer.notes];
    }

    /**
     * Pins in the outline.
     *
     * @returns {Object[]}
     */
    list() {
        return this.viewer.pins.filter((pin) => this.viewer.isShown(pin));
    }

    /**
     * Pin before or after the open one.
     *
     * @param {Number} step
     * @returns {Object|undefined}
     */
    neighbour(step) {
        const list = this.list();
        const at = list.findIndex((pin) => pin.key === this.viewer.active);
        return at < 0 ? list[step > 0 ? 0 : list.length - 1] : list[at + step];
    }

    /**
     * Opens a pin.
     *
     * @param {Object} item
     */
    async open(item) {
        await this.viewer.show(item);
    }

    /**
     * Choices under the text of a pin.
     *
     * @returns {Object[]}
     */
    branches() {
        return [];
    }

    /**
     * Position in words.
     *
     * @returns {Promise<String>}
     */
    async position() {
        return '';
    }
}

/** Guided tour: one step after the other, with camera and spotlight. */
export class Tour extends Explore {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        super(viewer);
        this.name = 'tour';
        this.isDimmed = true;
    }

    /** Starts with the open pin if it belongs to the tour, else with the first step. */
    async enter() {
        const list = this.list();
        await this.open(list.find((pin) => pin.key === this.viewer.active) || list[0]);
    }

    /**
     * Steps.
     *
     * @returns {Object[]}
     */
    list() {
        return this.viewer.pins.filter((pin) => pin.tourorder).sort((a, b) => a.tourorder - b.tourorder);
    }

    /**
     * Steps on the files.
     *
     * @returns {Object[]}
     */
    items() {
        return this.list();
    }

    /**
     * Goes to a step.
     *
     * @param {Object} item
     */
    async open(item) {
        await this.viewer.show(item, {isClose: true});
    }

    /**
     * Step in words.
     *
     * @returns {Promise<String>}
     */
    async position() {
        const list = this.list();
        const step = list.findIndex((pin) => pin.key === this.viewer.active) + 1;
        return step ? getString('step', 'mod_hotspot', {step, steps: list.length}) : '';
    }
}

/** Decision path: the choice of the person decides which pin comes next. */
export class Branching extends Explore {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        super(viewer);
        this.name = 'branching';
        this.isDimmed = true;
        this.path = [];
    }

    /** Starts at the beginning. */
    async enter() {
        this.path = [];
        await this.open(this.first());
    }

    /**
     * First pin: the first step of the tour, or the first one with choices.
     *
     * @returns {Object}
     */
    first() {
        const pins = this.viewer.pins;
        return pins.find((pin) => pin.tourorder === 1) || pins.find((pin) => pin.hasbranches) || pins[0];
    }

    /**
     * Pins on the way so far.
     *
     * @returns {Object[]}
     */
    list() {
        return this.path.map((key) => this.viewer.find(key)).filter((pin) => pin);
    }

    /**
     * Pins on the files.
     *
     * @returns {Object[]}
     */
    items() {
        return [...new Set(this.list())];
    }

    /**
     * Goes on, or back to a pin on the way.
     *
     * @param {Object} item
     */
    async open(item) {
        const at = this.path.indexOf(item.key);
        this.path = at < 0 ? [...this.path, item.key] : this.path.slice(0, at + 1);
        await this.viewer.show(item, {isClose: true});
    }

    /**
     * Only the way back: the way forward is a decision.
     *
     * @param {Number} step
     * @returns {Object|undefined}
     */
    neighbour(step) {
        return step < 0 ? this.list()[this.path.length - 2] : undefined;
    }

    /**
     * Choices of the open pin.
     *
     * @returns {Object[]}
     */
    branches() {
        const pin = this.viewer.find(this.viewer.active);
        return pin ? pin.branches : [];
    }
}

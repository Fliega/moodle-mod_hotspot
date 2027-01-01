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
 * "Test me": find the place of a pin. The server knows the answer and checks each attempt.
 *
 * @module     mod_hotspot/selftest
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {renderForPromise, replaceNodeContents} from 'core/templates';
import {cancel, pick} from 'mod_hotspot/capture';
import {checkLocation} from 'mod_hotspot/repository';
import {Explore} from 'mod_hotspot/tour_player';
import {clock, reveal, run} from 'mod_hotspot/util';

const ATTEMPTS = 3;

/** Self-test. */
export default class SelfTest extends Explore {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        super(viewer);
        this.name = 'test';
        this.tasks = [];
    }

    /** Starts a new round. */
    async enter() {
        await this.begin(this.viewer.pins.filter((pin) => this.viewer.isShown(pin)));
    }

    /**
     * Starts with some pins in a new order.
     *
     * @param {Object[]} pins
     */
    async begin(pins) {
        const viewer = this.viewer;
        const chosen = pins.length ? pins : viewer.pins;
        this.tasks = chosen
            .map((pin) => ({pin, order: Math.random(), tries: 0, status: 'open'}))
            .sort((a, b) => a.order - b.order);
        this.at = 0;
        this.started = Date.now();
        window.clearInterval(this.timer);
        this.timer = window.setInterval(() => this.showScore(), 1000);
        viewer.active = '';
        viewer.region('outline-tools').hidden = true;
        viewer.region('outline').hidden = true;
        viewer.region('tasks').hidden = false;
        await this.ask();
    }

    /** Ends the round. */
    leave() {
        window.clearInterval(this.timer);
        this.at = -1;
        cancel();
    }

    /**
     * Only solved places are shown.
     *
     * @returns {Object[]}
     */
    items() {
        return this.tasks.filter((task) => task.status !== 'open').map((task) => task.pin);
    }

    /** Places are not opened during the test. */
    async open() {
        // The text would give the answer away.
    }

    /** Asks for the current place until it was found or the attempts are used up. */
    async ask() {
        const task = this.tasks[this.at];
        this.viewer.refreshPanes();
        await this.showTasks();
        this.showScore();
        if (!task) {
            await this.finish();
            return;
        }
        this.viewer.panes.forEach((pane) => pane.adapter.pause?.());
        await this.viewer.setBanner(await getString('test_find', 'mod_hotspot', task.pin.title));
        await this.feedback({});
        this.wait(task);
    }

    /**
     * Waits for the next attempt without blocking the page.
     *
     * @param {Object} task
     */
    async wait(task) {
        const panes = this.viewer.panes;
        const place = await pick(panes, (pane) => (pane.type === 'code' ? 'line' : 'point'));
        if (place && this.isAsking(task)) {
            await run(() => this.check(task, place));
        }
    }

    /**
     * Whether a place is still looked for.
     *
     * @param {Object} task
     * @returns {Boolean}
     */
    isAsking(task) {
        return this.tasks[this.at] === task && task?.status === 'open';
    }

    /**
     * Checks an attempt.
     *
     * @param {Object} task
     * @param {Object} place
     */
    async check(task, place) {
        const pane = this.viewer.panes.find((other) => other.side === place.side);
        const geometry = JSON.parse(place.geometry);
        const lines = {code: geometry.start, audio: -1};
        let result = null;
        try {
            result = await checkLocation(this.viewer.cmid, task.pin.id, {
                side: place.side,
                pagenum: place.pagenum,
                time: place.timestart,
                line: lines[pane.type] ?? 0,
                x: geometry.x ?? 0,
                y: geometry.y ?? 0,
                ratio: pane.isPicture ? pane.width / pane.height : 1,
            });
        } catch (error) {
            // An attempt without an answer does not count.
            if (this.isAsking(task)) {
                this.wait(task);
            }
            throw error;
        }
        if (!this.isAsking(task)) {
            // The place was shown, or the test was left, before the answer came.
            return;
        }
        task.tries++;
        if (result.hit || task.tries >= ATTEMPTS) {
            task.status = result.hit ? 'found' : 'missed';
            this.viewer.active = task.pin.key;
            this.viewer.refreshPanes();
            await this.showTasks();
            this.showScore();
            await this.feedback({found: result.hit, missed: !result.hit, landed: result.landed, solved: true});
            await this.viewer.focusPane(task.pin, false);
        } else {
            await this.feedback({near: result.near, wrong: !result.near, landed: result.landed});
            this.wait(task);
        }
    }

    /**
     * Tells what came of an attempt.
     *
     * @param {Object} result
     */
    async feedback(result) {
        const task = this.tasks[this.at];
        this.result = result;
        const {html, js} = await renderForPromise('mod_hotspot/test_feedback', {
            title: task.pin.title,
            attempt: Math.min(task.tries + 1, ATTEMPTS),
            attempts: ATTEMPTS,
            hint: this.hintFor === task ? task.pin.hint : '',
            canhint: Boolean(task.pin.hint) && this.hintFor !== task && !result.solved,
            islast: this.at === this.tasks.length - 1,
            ...result,
        });
        replaceNodeContents(this.viewer.region('inspector'), html, js);
        if (result.solved) {
            this.viewer.region('inspector').querySelector('[data-action="test-next"]').focus({preventScroll: true});
        }
        if (Object.keys(result).length) {
            reveal(this.viewer.region('inspector'));
        }
    }

    /**
     * Buttons of the test.
     *
     * @param {String} action
     */
    async act(action) {
        const current = this.tasks[this.at];
        if (['test-next', 'test-skip'].includes(action) && this.isAsking(current) === (action === 'test-next')) {
            // The second click of a double click: the next place is asked for already, or this one is shown already.
            return;
        }
        if (action === 'test-next') {
            this.at++;
            this.viewer.active = '';
            await this.ask();
        } else if (action === 'test-hint') {
            this.hintFor = this.tasks[this.at];
            await this.feedback(this.result);
        } else if (action === 'test-skip') {
            const task = this.tasks[this.at];
            cancel();
            task.status = 'missed';
            this.viewer.active = task.pin.key;
            this.viewer.refreshPanes();
            await this.showTasks();
            this.showScore();
            await this.feedback({missed: true, solved: true});
            await this.viewer.focusPane(task.pin, false);
        } else if (action === 'test-again') {
            await this.begin(this.tasks.map((task) => task.pin));
        } else if (action === 'test-missed') {
            await this.begin(this.tasks.filter((task) => task.status === 'missed').map((task) => task.pin));
        }
    }

    /** Shows the tasks. The names of later ones are not given away. */
    async showTasks() {
        const done = this.tasks.filter((task) => task.status !== 'open').length;
        const {html, js} = await renderForPromise('mod_hotspot/test_tasks', {
            percent: Math.round(100 * done / this.tasks.length),
            done,
            total: this.tasks.length,
            tasks: this.tasks.map((task, index) => ({
                number: index + 1,
                title: index <= this.at || this.at >= this.tasks.length ? task.pin.title : '',
                iscurrent: index === this.at,
                found: task.status === 'found',
                missed: task.status === 'missed',
            })),
        });
        replaceNodeContents(this.viewer.region('tasks'), html, js);
    }

    /** Shows points and time. */
    showScore() {
        const found = this.tasks.filter((task) => task.status === 'found').length;
        this.seconds = Math.round((Date.now() - this.started) / 1000);
        this.viewer.region('score').textContent = `${found} / ${this.tasks.length}  ${clock(this.seconds)}`;
    }

    /** Shows the result. */
    async finish() {
        window.clearInterval(this.timer);
        const missed = this.tasks.filter((task) => task.status === 'missed');
        await this.viewer.setBanner('');
        const {html, js} = await renderForPromise('mod_hotspot/test_result', {
            found: this.tasks.length - missed.length,
            total: this.tasks.length,
            time: clock(this.seconds),
            first: this.tasks.filter((task) => task.status === 'found' && task.tries === 1).length,
            hasmissed: missed.length > 0,
            missed: missed.map((task) => ({title: task.pin.title})),
        });
        replaceNodeContents(this.viewer.region('inspector'), html, js);
        this.viewer.focusInspector();
    }
}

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
 * Seminar: everybody places one pin without seeing the others, then the teacher shows all of them.
 *
 * @module     mod_hotspot/seminar
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {saveCancelPromise} from 'core/notification';
import {getString} from 'core/str';
import {renderForPromise, replaceNodeContents} from 'core/templates';
import {add as addToast} from 'core/toast';
import {cancel, pick} from 'mod_hotspot/capture';
import {clusters} from 'mod_hotspot/geometry';
import {setSeminar, submitSeminar} from 'mod_hotspot/repository';
import {Explore} from 'mod_hotspot/tour_player';
import {clock, inkOn, run, waitForPerson} from 'mod_hotspot/util';

const OWN = '#1d4ed8';

/** Seminar. */
export default class Seminar extends Explore {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        super(viewer);
        this.name = 'seminar';
        viewer.panes.forEach((pane) => pane.on('page', () => this.isOpen && this.heat()));
    }

    /** Shows the task or the results. */
    async enter() {
        this.isOpen = true;
        this.viewer.active = '';
        this.viewer.region('outline-tools').hidden = true;
        await this.show();
        this.schedule();
    }

    /** Stops asking the server. */
    leave() {
        this.isOpen = false;
        window.clearTimeout(this.timer);
        cancel();
    }

    /**
     * Own pin on the files.
     *
     * @returns {Object[]}
     */
    items() {
        const own = this.viewer.state.seminar.own;
        return own ? [{
            ...own,
            geometry: JSON.parse(own.geometry),
            key: 'own',
            kind: 'own',
            label: '',
            color: OWN,
            ink: inkOn(OWN),
            title: this.viewer.words.seminar_own,
        }] : [];
    }

    /**
     * No pins of the teacher in the outline.
     *
     * @returns {Object[]}
     */
    list() {
        return [];
    }

    /** Asks for results from time to time: often for the teacher, seldom for a full room of learners. */
    schedule() {
        window.clearTimeout(this.timer);
        const isTeacher = Boolean(this.viewer.config.manages);
        const {revealed} = this.viewer.state.seminar;
        const delay = isTeacher ? 10000 : 40000 + Math.random() * 20000;
        if (!this.isOpen || (revealed && !isTeacher)) {
            return;
        }
        this.timer = window.setTimeout(async() => {
            if (!document.hidden && !this.isPlacing) {
                // A round without an answer is repeated later.
                await this.reload().catch((error) => window.console.warn(error));
            }
            this.schedule();
        }, delay);
    }

    /** Loads the state again and shows what has changed. */
    async reload() {
        const old = JSON.stringify([this.viewer.state.seminar.revealed, this.viewer.state.seminar.count]);
        await this.viewer.load();
        const now = JSON.stringify([this.viewer.state.seminar.revealed, this.viewer.state.seminar.count]);
        if (this.isOpen && old !== now) {
            this.viewer.showTabs();
            await this.viewer.showLayers();
            await this.show();
        }
    }

    /** Shows the task, the own pin and the results. */
    async show() {
        const {state, words} = this.viewer;
        const {seminar} = state;
        const types = Object.fromEntries(state.media.map((media) => [media.side, media.type]));
        const places = this.places(types, words);
        this.viewer.refreshPanes();
        this.heat();
        const {html, js} = await renderForPromise('mod_hotspot/seminar', {
            prompt: seminar.prompt,
            manages: Boolean(this.viewer.config.manages),
            learner: state.learner,
            revealed: seminar.revealed,
            count: seminar.count,
            hasown: Boolean(seminar.own),
            canplace: state.learner && !seminar.revealed,
            hasplaces: places.length > 0,
            places,
        });
        replaceNodeContents(this.viewer.region('inspector'), html, js);
    }

    /**
     * Results as a list, so that nobody depends on the colours.
     *
     * @param {Object} types Kind of file by side
     * @param {Object} words
     * @returns {Object[]}
     */
    places(types, words) {
        const groups = {};
        this.viewer.state.seminar.points.forEach((point) => {
            const key = `${point.side}-${point.pagenum}`;
            (groups[key] = groups[key] || {...point, points: []}).points.push(point);
        });
        return Object.values(groups).flatMap((group) => {
            const type = types[group.side];
            if (type === 'code') {
                const counts = {};
                group.points.forEach((point) => {
                    counts[point.line] = (counts[point.line] || 0) + 1;
                });
                return Object.entries(counts).map(([line, count]) => ({count, where: `${words.line} ${line}`}));
            }
            if (type === 'audio' || type === 'video') {
                // Moments closer than ten seconds belong together.
                return clusters(group.points.map((point) => ({x: point.time / 100, y: 0})), 0.1)
                    .map((cluster) => ({count: cluster.count, where: clock(cluster.x * 100)}));
            }
            const page = type === 'pdf' ? `${words.page} ${group.pagenum}: ` : '';
            return clusters(group.points).map((cluster) => ({
                count: cluster.count,
                where: `${page}${Math.round(cluster.x * 100)} %, ${Math.round(cluster.y * 100)} %`,
            }));
        }).sort((a, b) => b.count - a.count).slice(0, 20);
    }

    /** Shows the results on the files. */
    heat() {
        const {points} = this.viewer.state.seminar;
        this.viewer.panes.forEach((pane) => pane.setHeat(points.filter((point) => point.side === pane.side)));
    }

    /**
     * Buttons of the seminar.
     *
     * @param {String} action
     */
    async act(action) {
        const {cmid} = this.viewer;
        if (action === 'seminar-place') {
            await this.place();
        } else if (action === 'seminar-reveal') {
            await setSeminar(cmid, true);
        } else if (action === 'seminar-hide') {
            await setSeminar(cmid, false);
        } else if (action === 'seminar-clear') {
            try {
                const title = getString('seminar_clear', 'mod_hotspot');
                await waitForPerson(saveCancelPromise(title, getString('seminar_clear_confirm', 'mod_hotspot'), title));
            } catch (error) {
                // The teacher has changed their mind.
                return;
            }
            await setSeminar(cmid, false, true);
        }
        await run(() => this.reload());
        this.schedule();
    }

    /** Places the own pin. */
    async place() {
        this.isPlacing = true;
        await this.viewer.setBanner(await getString('seminar_place_help', 'mod_hotspot'));
        const place = await pick(this.viewer.panes, (pane) => (pane.type === 'code' ? 'line' : 'point'));
        this.isPlacing = false;
        await this.viewer.setBanner('');
        if (place) {
            await submitSeminar(this.viewer.cmid, place);
            await this.viewer.load();
            await this.show();
            await addToast(await getString('seminar_saved', 'mod_hotspot'));
        }
    }
}

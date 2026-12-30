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
 * The viewer: connects files, outline, text of the open pin and the ways through the pins.
 *
 * @module     mod_hotspot/viewer
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {prefetchStrings, prefetchTemplates} from 'core/prefetch';
import {getString} from 'core/str';
import {renderForPromise, replaceNodeContents} from 'core/templates';
import {add as addToast} from 'core/toast';
import {Pane} from 'mod_hotspot/canvas_engine';
import {cancel} from 'mod_hotspot/capture';
import Compare from 'mod_hotspot/compare';
import {centre} from 'mod_hotspot/geometry';
import {build, loadWords} from 'mod_hotspot/model';
import Notes from 'mod_hotspot/notes';
import Presenter from 'mod_hotspot/presenter';
import * as Repository from 'mod_hotspot/repository';
import Seminar from 'mod_hotspot/seminar';
import SelfTest from 'mod_hotspot/selftest';
import {Branching, Explore, Tour} from 'mod_hotspot/tour_player';
import {debounce, fold, make, run, tellUnsaved} from 'mod_hotspot/util';

/** Fetched in the background, so that pins open at once and also after the connection is lost. */
const LATER = {
    templates: ['inspector', 'inspector_empty', 'note_form', 'outline', 'test_feedback', 'test_result', 'test_tasks']
        .map((name) => `mod_hotspot/${name}`),
    strings: [
        'check_empty', 'check_wrong', 'link_copied', 'link_copy', 'note_delete', 'note_place', 'progress', 'step', 'test_find',
    ],
};

/**
 * Sets the size class, because the width depends on the open drawers and not only on the window.
 *
 * @param {HTMLElement} root
 */
export const watchSize = (root) => {
    const update = () => {
        root.classList.toggle('mhs-narrow', root.offsetWidth < 700);
        root.classList.toggle('mhs-medium', root.offsetWidth >= 700 && root.offsetWidth < 1200);
    };
    new ResizeObserver(update).observe(root);
    update();
};

/**
 * Opens the files. A file that cannot be shown does not stop the rest of the page.
 *
 * @param {HTMLElement} container
 * @param {Object[]} media
 * @param {Object} config
 * @returns {Promise<Pane[]>}
 */
export const openPanes = async(container, media, config) => {
    const panes = [];
    container.classList.toggle('mhs-two', media.length > 1);
    container.classList.toggle('mhs-below', media.length > 1 && media[0].type !== media[1].type);
    for (const file of media) {
        const box = container.appendChild(make('div', 'mhs-panebox'));
        try {
            panes.push(await Pane.create(box, file, config));
        } catch (error) {
            window.console.error(error);
            box.replaceChildren(make('div', 'alert alert-danger', await getString('error_file', 'mod_hotspot', file.name)));
        }
    }
    container.querySelector('[data-region="loading"]')?.remove();
    return panes;
};

/** The viewer. */
class Viewer {
    /**
     * Prepares the viewer.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        this.config = root.dataset;
        this.cmid = Number(root.dataset.cmid);
        this.active = '';
        this.hidden = new Set();
        this.found = [];
        this.query = '';
    }

    /**
     * Part of the page.
     *
     * @param {String} name
     * @returns {HTMLElement}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /** Loads everything. */
    async start() {
        watchSize(this.root);
        prefetchTemplates(LATER.templates);
        prefetchStrings('mod_hotspot', LATER.strings);
        prefetchStrings('core', ['changessaved', 'delete']);
        this.words = await loadWords();
        await this.load();
        this.state.layers.filter((layer) => !layer.visible).forEach((layer) => this.hidden.add(layer.id));
        this.panes = await openPanes(this.region('panes'), this.state.media, this.config);
        this.panes.forEach((pane) => pane.on('pin', (key) => run(() => this.open(key))));
        this.compare = this.panes.length > 1 ? await Compare.create(this.region('compare'), this.panes) : null;
        this.modes = {
            explore: new Explore(this),
            tour: new Tour(this),
            branching: new Branching(this),
            test: new SelfTest(this),
            seminar: new Seminar(this),
        };
        this.mode = this.modes.explore;
        this.noteform = new Notes(this);
        this.presenter = new Presenter(this);
        this.listen();
        await this.showLayers();
        this.showTabs();
        await this.showThumbnails();
        await this.enter(this.firstMode());
        await this.followAddress();
        this.root.classList.add('mhs-ready');
    }

    /** Asks the server for the pins. */
    async load() {
        this.state = await Repository.getState(this.cmid);
        Object.assign(this, build(this.state, this.words));
        this.progress = {viewed: this.pins.filter((pin) => pin.viewed).length, total: this.pins.length};
    }

    /**
     * Ways that this activity offers.
     *
     * @returns {Object}
     */
    offered() {
        const {state, pins} = this;
        const isOpen = !state.seminar || pins.length > 0;
        return {
            seminar: Boolean(state.seminar),
            explore: isOpen,
            tour: pins.some((pin) => pin.tourorder),
            branching: pins.length > 0 && (state.mode === 'branching' || pins.some((pin) => pin.hasbranches)),
            test: state.selftest && pins.length > 0 && this.panes.length > 0,
        };
    }

    /**
     * Way at the start.
     *
     * @returns {String}
     */
    firstMode() {
        const offered = this.offered();
        return offered[this.state.mode] ? this.state.mode : 'explore';
    }

    /** Shows the buttons for the ways. */
    showTabs() {
        const offered = this.offered();
        this.region('tabs').querySelectorAll('[data-mode]').forEach((tab) => {
            tab.hidden = !offered[tab.dataset.mode];
            tab.setAttribute('aria-pressed', tab.dataset.mode === this.mode.name ? 'true' : 'false');
        });
        const button = this.root.querySelector('[data-action="add-note"]');
        button.hidden = !this.state.notesallowed || this.mode.name !== 'explore' || !this.panes.length;
    }

    /**
     * Changes the way.
     *
     * @param {String} name
     */
    async enter(name) {
        cancel();
        this.mode.leave();
        this.mode = this.modes[name];
        this.root.dataset.mode = name;
        await this.setBanner('');
        this.region('score').textContent = '';
        this.region('tasks').hidden = true;
        this.region('outline-tools').hidden = false;
        this.region('outline').hidden = false;
        this.panes.forEach((pane) => {
            pane.setHeat([]);
            if (pane.isPicture && !pane.host) {
                pane.zoomTo(1);
            }
        });
        this.showTabs();
        await this.mode.enter();
        this.region('thumbnails').hidden = !this.region('thumbnails').querySelector('button') || name === 'test';
    }

    /** Listens to buttons, search and keys. */
    listen() {
        this.root.addEventListener('click', (event) => {
            const target = event.target.closest('[data-mode], [data-open], [data-goto], [data-action]');
            if (!target || target.disabled || target === this.root) {
                return;
            }
            const {mode, open, action} = target.dataset;
            if (mode) {
                run(() => this.enter(mode));
            } else if (open) {
                run(() => this.open(open));
            } else if (target.dataset.goto) {
                run(() => this.goTo(target.dataset));
            } else {
                run(() => this.act(action, target));
            }
        });
        this.root.addEventListener('submit', (event) => {
            if (event.target.dataset.region === 'check') {
                event.preventDefault();
                run(() => this.answer(event.target));
            }
        });
        const search = debounce(() => run(() => this.search()), 250);
        this.region('search').addEventListener('input', search);
        this.region('layers').addEventListener('change', (event) => {
            const id = Number(event.target.dataset.layer);
            this.hidden[event.target.checked ? 'delete' : 'add'](id);
            run(() => this.refresh());
        });
        window.addEventListener('hashchange', () => run(() => this.followAddress()));
    }

    /**
     * Buttons that belong to no list.
     *
     * @param {String} action
     * @param {HTMLElement} target
     */
    async act(action, target) {
        const actions = {
            previous: () => this.step(-1),
            next: () => this.step(1),
            close: () => this.close(),
            linked: () => this.openLinked(),
            branch: () => this.open(`p${target.dataset.target}`),
            restart: () => this.enter('branching'),
            link: () => this.copyLink(),
            present: () => this.presenter.toggle(),
            laser: () => this.presenter.switch('laser'),
            spotlight: () => this.presenter.switch('spotlight'),
        };
        if (actions[action]) {
            await actions[action]();
        } else if (!await this.noteform.act(action)) {
            await this.mode.act?.(action, target);
        }
    }

    /**
     * Whether the layer of a pin is on.
     *
     * @param {Object} pin
     * @returns {Boolean}
     */
    isShown(pin) {
        return !this.hidden.has(pin.layerid);
    }

    /**
     * Pin or private pin.
     *
     * @param {String} key
     * @returns {Object|undefined}
     */
    find(key) {
        return this.pins.find((pin) => pin.key === key) || this.notes.find((note) => note.key === key);
    }

    /**
     * Opens a pin in the current way.
     *
     * @param {String} key
     */
    async open(key) {
        const item = this.find(key);
        if (!item) {
            return;
        }
        if (item.kind === 'note' || this.mode.items().includes(item) || this.mode.name === 'branching') {
            await this.mode.open(item);
        } else {
            await this.enter('explore');
            await this.mode.open(item);
        }
    }

    /**
     * Goes to the pin before or after the open one.
     *
     * @param {Number} step
     */
    async step(step) {
        const item = this.mode.neighbour(step);
        if (item) {
            await this.mode.open(item);
        }
    }

    /**
     * Shows a pin: its text, its place and its step.
     *
     * @param {Object} item
     * @param {{isClose: Boolean}} options
     */
    async show(item, {isClose = false} = {}) {
        this.active = item.key;
        this.isEditing = false;
        this.refreshPanes();
        await Promise.all([this.inspect(item), this.list()]);
        this.focusInspector();
        this.record(item);
        await this.focusPane(item, isClose);
        if (this.active === item.key && isClose && item.linkedpinid) {
            await this.showLinked(item);
        }
    }

    /**
     * Moves the file to a pin.
     *
     * @param {Object} item
     * @param {Boolean} isClose
     */
    async focusPane(item, isClose) {
        const pane = this.panes.find((other) => other.side === item.side);
        if (pane) {
            await pane.focusOn(item, isClose ? item.viewport : null, isClose);
            this.compare?.reveal(item, centre(item.shape, item.geometry).x || 0);
        }
    }

    /**
     * Shows the pin on the other side, if both files are not moved together anyway.
     *
     * @param {Object} item
     */
    async showLinked(item) {
        const linked = this.find(`p${item.linkedpinid}`);
        const pane = linked && this.panes.find((other) => other.side === linked.side);
        if (pane && !this.compare) {
            await pane.focusOn(linked);
        }
    }

    /** Opens the pin on the other side. */
    async openLinked() {
        const item = this.find(this.active);
        if (item) {
            await this.open(`p${item.linkedpinid}`);
        }
    }

    /** Closes the open pin. */
    async close() {
        this.active = '';
        this.isEditing = false;
        this.stopPlayers();
        await this.refresh();
        const {html, js} = await renderForPromise('mod_hotspot/inspector_empty', {
            haspins: this.pins.length > 0,
            canadd: this.state.notesallowed,
        });
        if (!this.active && !this.isEditing) {
            replaceNodeContents(this.region('inspector'), html, js);
        }
    }

    /** Stops videos and recordings in the text of a pin. */
    stopPlayers() {
        this.region('inspector').querySelectorAll('video, audio').forEach((player) => player.pause());
    }

    /**
     * Shows the text of a pin.
     *
     * @param {Object} item
     * @param {Boolean} passed Whether its question was answered just now
     */
    async inspect(item, passed = false) {
        const isNote = item.kind === 'note';
        const branches = this.mode.branches();
        const check = item.locked ? item.check : null;
        const {html, js} = await renderForPromise('mod_hotspot/inspector', {
            ...item,
            content: item.content || '',
            passed,
            position: isNote ? '' : await this.mode.position(),
            isnote: isNote,
            check: check && {
                ...check,
                ischoice: check.options.length > 0,
                inputtype: check.type === 'single' ? 'radio' : 'checkbox',
            },
            linked: this.find(`p${item.linkedpinid}`)?.title || '',
            branches,
            hasbranches: branches.length > 0,
            isend: this.mode.name === 'branching' && !branches.length && !item.locked,
            walks: this.mode.name !== 'branching',
            hasprevious: Boolean(this.mode.neighbour(-1)),
            hasnext: Boolean(this.mode.neighbour(1)),
        });
        if (this.active !== item.key) {
            return;
        }
        this.stopPlayers();
        replaceNodeContents(this.region('inspector'), html, js);
        if (isNote) {
            // The text of a note is plain text.
            this.region('inspector').querySelector('.mhs-content').textContent = item.note;
        }
    }

    /** Puts the keyboard and the screen reader on the text. */
    focusInspector() {
        const title = this.region('inspector').querySelector('[data-region="title"]');
        title?.focus({preventScroll: true});
        this.region('inspector').scrollTop = 0;
    }

    /**
     * Tells the server that a pin was opened. A problem is named once and does not stop the person.
     *
     * @param {Object} item
     */
    async record(item) {
        if (item.kind !== 'pin' || item.locked || item.viewed || !this.state.learner) {
            return;
        }
        try {
            this.progress = await Repository.viewPin(this.cmid, item.id);
            item.viewed = true;
            this.isWarned = false;
            await this.list();
        } catch (error) {
            window.console.warn(error);
            if (!this.isWarned) {
                this.isWarned = true;
                await tellUnsaved();
            }
        }
    }

    /**
     * Answers the question of the open pin.
     *
     * @param {HTMLFormElement} form
     */
    async answer(form) {
        const item = this.find(this.active);
        const data = new FormData(form);
        const answer = data.getAll('mhs-answer').join(',');
        const result = form.querySelector('[data-region="result"]');
        const button = form.querySelector('[type="submit"]');
        if (!answer) {
            result.textContent = await getString('check_empty', 'mod_hotspot');
            return;
        }
        button.disabled = true;
        try {
            const verdict = await Repository.answerCheck(this.cmid, item.id, answer);
            if (verdict.correct) {
                Object.assign(item, {locked: false, content: verdict.content, branches: verdict.branches});
                item.hasbranches = item.branches.length > 0;
                await this.inspect(item, true);
                this.focusInspector();
                await this.record(item);
                await this.list();
            } else {
                result.textContent = `${await getString('check_wrong', 'mod_hotspot')} ${verdict.hint}`;
            }
        } finally {
            button.disabled = false;
        }
    }

    /** Draws pins and outline again. */
    async refresh() {
        this.refreshPanes();
        await this.list();
    }

    /** Draws the pins again. */
    refreshPanes() {
        this.panes.forEach((pane) => pane.setItems(this.mode.items(), this.active, this.mode.isDimmed));
    }

    /** Shows the outline. */
    async list() {
        const wanted = fold(this.query);
        const matches = (item) => !wanted
            || fold(`${item.title} ${item.badgename} ${item.layer} ${item.note || ''} ${this.plain(item)}`).includes(wanted);
        const entry = (item) => ({...item, content: '', check: null, branches: [], isactive: item.key === this.active});
        const pins = this.mode.list().filter(matches);
        const steps = this.mode.name === 'branching' ? [] : pins.filter((pin) => pin.tourorder);
        const others = pins.filter((pin) => !steps.includes(pin));
        const groups = [
            {name: this.words.tour_steps, items: steps.map(entry)},
            {name: steps.length ? this.words.pins_other : this.words.pins, items: others.map(entry)},
            {name: this.words.notes, items: this.mode.name === 'explore' ? this.notes.filter(matches).map(entry) : []},
        ].filter((group) => group.items.length);
        const turn = this.listing = (this.listing || 0) + 1;
        const {html, js} = await renderForPromise('mod_hotspot/outline', {
            groups,
            found: this.found,
            hasfound: this.found.length > 0,
            nothing: Boolean(wanted) && !groups.length && !this.found.length,
        });
        if (turn !== this.listing) {
            return;
        }
        const outline = this.region('outline');
        const focused = outline.contains(document.activeElement) ? document.activeElement.dataset.open : '';
        replaceNodeContents(outline, html, js);
        if (focused) {
            outline.querySelector(`[data-open="${focused}"]`)?.focus({preventScroll: true});
        }
        await this.showProgress();
    }

    /**
     * Text of a pin without tags, for the search.
     *
     * @param {Object} item
     * @returns {String}
     */
    plain(item) {
        if (item.words === undefined || item.words.source !== item.content) {
            const text = new DOMParser().parseFromString(item.content || '', 'text/html').body.textContent;
            item.words = {source: item.content, text};
        }
        return item.words.text;
    }

    /** Shows how many pins were opened. */
    async showProgress() {
        const {viewed, total} = this.progress;
        this.region('progress').textContent = this.state.learner && total
            ? await getString('progress', 'mod_hotspot', {viewed, total}) : '';
    }

    /** Shows the switches for the layers. */
    async showLayers() {
        const used = this.state.layers.filter((layer) => this.pins.some((pin) => pin.layerid === layer.id));
        const {html, js} = await renderForPromise('mod_hotspot/layers', {
            haslayers: used.length > 1 || (used.length === 1 && this.state.pins.some((pin) => !pin.layerid)),
            layers: used.map((layer) => ({...layer, on: !this.hidden.has(layer.id)})),
        });
        replaceNodeContents(this.region('layers'), html, js);
    }

    /** Searches in pins and files. */
    async search() {
        const query = this.query = this.region('search').value.trim();
        this.found = [];
        await this.list();
        if (query.length < 2) {
            return;
        }
        const isStale = () => query !== this.query;
        for (const pane of this.panes.filter((other) => other.adapter.search)) {
            const found = await pane.adapter.search(query, isStale);
            if (isStale()) {
                return;
            }
            this.found.push(...found.map((entry) => ({
                pagenum: 1,
                line: 0,
                ...entry,
                side: pane.side,
                where: entry.line ? `${this.words.line} ${entry.line}` : `${this.words.page} ${entry.pagenum}`,
            })));
        }
        await this.list();
    }

    /**
     * Goes to a page or line.
     *
     * @param {{goto: String, line: String, side: String}} target
     */
    async goTo(target) {
        const pane = this.panes.find((other) => other.side === target.side);
        await pane.turn(Number(target.goto));
        const line = pane.type === 'code' ? pane.adapter.lines[Number(target.line) - 1] : null;
        line?.scrollIntoView({block: 'center'});
    }

    /** Shows small pictures of the pages, once they are wanted. */
    async showThumbnails() {
        const pane = this.panes.find((other) => other.type === 'pdf' && other.adapter.pages > 1);
        const details = this.region('thumbnails');
        if (!pane) {
            return;
        }
        const box = details.querySelector('.mhs-thumbs');
        for (let number = 1; number <= pane.adapter.pages; number++) {
            const button = make('button', 'mhs-thumb');
            button.type = 'button';
            Object.assign(button.dataset, {'goto': number, side: pane.side});
            button.append(make('span', '', `${this.words.page} ${number}`));
            box.append(button);
        }
        const observer = new IntersectionObserver((entries) => entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
            observer.unobserve(entry.target);
            run(async() => {
                const canvas = await pane.adapter.snapshot(Number(entry.target.dataset.goto), 150);
                canvas.setAttribute('aria-hidden', 'true');
                entry.target.prepend(canvas);
            });
        }), {root: null, rootMargin: '100px'});
        box.querySelectorAll('button').forEach((button) => observer.observe(button));
        const mark = () => box.querySelectorAll('button').forEach((button) =>
            button.classList.toggle('mhs-active', Number(button.dataset.goto) === pane.page));
        pane.on('page', mark);
        mark();
        details.hidden = false;
    }

    /**
     * Shows a task above the file.
     *
     * @param {String} text
     */
    async setBanner(text) {
        const banner = this.region('banner');
        banner.hidden = !text;
        banner.textContent = text;
    }

    /** Opens what the address names: #page=4&pin=9&zoom=1.8 */
    async followAddress() {
        const wanted = new URLSearchParams(window.location.hash.slice(1));
        const pane = this.panes[0];
        const page = Number(wanted.get('page'));
        const zoom = Number(wanted.get('zoom'));
        if (page && pane) {
            await pane.turn(page);
        }
        const item = this.find(`p${Number(wanted.get('pin'))}`);
        if (item) {
            await this.open(item.key);
        }
        if (zoom && pane && pane.type !== 'audio') {
            pane.zoomTo(zoom);
            if (item && pane.isPicture && item.side === pane.side) {
                await pane.fly({zoom: pane.zoom, ...centre(item.shape, item.geometry)});
            }
        }
    }

    /** Copies the address of the open pin or page. */
    async copyLink() {
        const pane = this.panes[0];
        const parts = [];
        const item = this.find(this.active);
        if (pane && pane.adapter.pages > 1) {
            parts.push(`page=${pane.page}`);
        }
        if (item && item.kind === 'pin') {
            parts.push(`pin=${item.id}`);
        }
        if (pane && pane.zoom > 1) {
            parts.push(`zoom=${Math.round(pane.zoom * 10) / 10}`);
        }
        const url = this.config.viewurl + (parts.length ? `#${parts.join('&')}` : '');
        try {
            await navigator.clipboard.writeText(url);
            await addToast(await getString('link_copied', 'mod_hotspot'));
        } catch (error) {
            // Without a secure connection the browser does not allow it.
            const label = await getString('link_copy', 'mod_hotspot');
            window.prompt(label, url); // eslint-disable-line no-alert
        }
    }
}

/** Starts all viewers of the page. */
export const init = () => {
    document.querySelectorAll('[data-region="mhs-viewer"]').forEach((root) => run(() => new Viewer(root).start()));
};

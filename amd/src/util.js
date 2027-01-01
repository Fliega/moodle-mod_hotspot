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
 * Small helpers.
 *
 * @module     mod_hotspot/util
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import TemplateLoader from 'core/local/templates/loader';
import {exception as showException} from 'core/notification';
import Pending from 'core/pending';
import {getStrings} from 'core/str';

/** Pixels at the top and bottom that the bars of the page can cover. */
const EDGE = 80;

/** Pixels of a card that show what it is about. */
const HEAD = 120;

/** @type {String} Colour of pins without a layer */
export const NEUTRAL = '#475569';

/** The server did not answer, or not in a way that can be used. */
export class ConnectionError extends Error {}

/** The session has ended, and nobody has logged in again in another tab. */
export class SessionError extends ConnectionError {}

/** Loaded at the start: a server that is away cannot send them any more. */
const connectionWords = getStrings([
    {key: 'error_connection_title', component: 'mod_hotspot'},
    {key: 'error_connection', component: 'mod_hotspot'},
    {key: 'closebuttontitle', component: 'core'},
    {key: 'error_progress', component: 'mod_hotspot'},
    {key: 'error_session_title', component: 'mod_hotspot'},
    {key: 'error_session', component: 'mod_hotspot'},
    {key: 'error_gone_title', component: 'mod_hotspot'},
    {key: 'error_gone', component: 'mod_hotspot'},
]).catch(() => null);

/**
 * Tells that the connection is lost. Dialogs of Moodle would load their template from the server first.
 *
 * @param {String} title
 * @param {String} text
 * @param {String} close
 */
const showLost = (title, text, close) => {
    document.querySelector('.mhs-lost')?.remove();
    const box = document.createElement('div');
    box.className = 'mhs-lost alert alert-danger';
    const message = document.createElement('div');
    message.setAttribute('role', 'alert');
    const strong = document.createElement('strong');
    strong.textContent = title;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-secondary';
    button.textContent = close;
    button.addEventListener('click', () => box.remove());
    box.append(message, button);
    (document.fullscreenElement || document.body).append(box);
    // Screen readers announce what is added to an element that is already there.
    message.append(strong, document.createElement('br'), text);
};

/**
 * Tells that opened pins are not recorded at the moment.
 *
 * @param {Error} error
 */
export const tellUnsaved = async(error) => {
    const words = await connectionWords;
    if (words && error instanceof SessionError) {
        showLost(words[4], words[5], words[2]);
    } else if (words) {
        showLost(words[0], words[3], words[2]);
    }
};

/** Dialogs and messages of Moodle */
const DIALOGS = ['core/modal', 'core/modal_backdrop', 'core/modal_delete_cancel', 'core/modal_save_cancel',
    'core/local/toast/message'];

/**
 * Loads what later steps need. Moodle keeps a failed request for good, so a short outage after the start would break
 * these steps until the page is loaded again.
 *
 * @param {String[]} templates Names without the component
 * @param {String[]} strings Keys of this plugin
 * @returns {Promise}
 */
export const preload = (templates, strings) => Promise.all([
    ...templates.map((name) => `mod_hotspot/${name}`).concat(DIALOGS).map((name) => TemplateLoader.cachePartials(name)),
    getStrings(strings.map((key) => ({key, component: 'mod_hotspot'}))
        .concat(['cancel', 'changessaved', 'delete'].map((key) => ({key, component: 'core'})))),
]);

/**
 * Whether an error says that the server did not answer. Requests of Moodle itself then end without code and message.
 *
 * @param {*} error
 * @returns {Boolean}
 */
const isLost = (error) => error instanceof ConnectionError || !(error?.errorcode || error?.message);

/**
 * Whether an error says that a pin or layer does not exist any more.
 *
 * @param {*} error
 * @returns {Boolean}
 */
export const isGone = (error) => String(error?.errorcode).startsWith('invalidrecord');

/**
 * Shows an error in words for people.
 *
 * @param {*} error
 */
export const tell = async(error) => {
    const words = isLost(error) || isGone(error) ? await connectionWords : null;
    if (!words) {
        showException(error);
        return;
    }
    const at = error instanceof SessionError ? 4 : 0;
    const [title, text] = isGone(error) ? [words[6], words[7]] : [words[at], words[at + 1]];
    showLost(title, text, words[2]);
};

/** Actions that are being worked on */
const active = new Set();

/**
 * Runs an action of a person. Errors are shown, and browser tests wait for the end.
 *
 * @param {Function} work
 * @returns {Promise<*>}
 */
export const run = async(work) => {
    const action = {pending: new Pending('mod_hotspot/work')};
    active.add(action);
    try {
        return await work();
    } catch (error) {
        await tell(error);
        return undefined;
    } finally {
        active.delete(action);
        action.pending?.resolve();
    }
};

/**
 * Waits for a person. The page does not count as busy in the meantime.
 *
 * @param {Promise} promise
 * @returns {Promise<*>}
 */
export const waitForPerson = async(promise) => {
    const paused = [...active].filter((action) => action.pending);
    paused.forEach((action) => {
        action.pending.resolve();
        action.pending = null;
    });
    try {
        return await promise;
    } finally {
        paused.filter((action) => active.has(action)).forEach((action) => {
            action.pending = new Pending('mod_hotspot/work');
        });
    }
};

/**
 * Number between two limits.
 *
 * @param {Number} value
 * @param {Number} low
 * @param {Number} high
 * @returns {Number}
 */
export const clamp = (value, low, high) => Math.min(high, Math.max(low, value));

/**
 * Calls a function once things have been quiet for a moment.
 *
 * @param {Function} work
 * @param {Number} delay Milliseconds
 * @returns {Function}
 */
export const debounce = (work, delay) => {
    let timer = 0;
    let pending = null;
    return (...args) => {
        window.clearTimeout(timer);
        pending = pending || new Pending('mod_hotspot/delay');
        timer = window.setTimeout(() => {
            work(...args);
            pending.resolve();
            pending = null;
        }, delay);
    };
};

/**
 * Whether this person wants less movement.
 *
 * @returns {Boolean}
 */
export const isCalm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Time such as 3:45.
 *
 * @param {Number} seconds
 * @returns {String}
 */
export const clock = (seconds) => {
    const whole = Math.max(0, Math.floor(seconds || 0));
    const hours = Math.floor(whole / 3600);
    const minutes = Math.floor(whole / 60) % 60;
    const rest = String(whole % 60).padStart(2, '0');
    return hours ? `${hours}:${String(minutes).padStart(2, '0')}:${rest}` : `${minutes}:${rest}`;
};

/**
 * Black or white, whichever is easier to read on a colour.
 *
 * @param {String} color Such as #1d4ed8
 * @returns {String}
 */
export const inkOn = (color) => {
    const parts = [1, 3, 5].map((start) => {
        const share = parseInt(color.slice(start, start + 2), 16) / 255;
        return share <= 0.04045 ? share / 12.92 : ((share + 0.055) / 1.055) ** 2.4;
    });
    const light = 0.2126 * parts[0] + 0.7152 * parts[1] + 0.0722 * parts[2];
    return light > 0.179 ? '#000000' : '#ffffff';
};

/**
 * Makes an element.
 *
 * @param {String} name
 * @param {String} className
 * @param {String} text
 * @returns {HTMLElement}
 */
export const make = (name, className = '', text = '') => {
    const element = document.createElement(name);
    element.className = className;
    element.textContent = text;
    return element;
};

/**
 * Text for places that expect HTML, such as the question of a dialog.
 *
 * @param {String} text
 * @returns {String}
 */
export const escapeText = (text) => make('span', '', text).innerHTML;

/**
 * Text without accents and capitals, for the search.
 *
 * @param {String} text
 * @returns {String}
 */
export const fold = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

/**
 * Shows a card from its top. On narrow pages it stands above or below the list, so a click could change it unseen.
 *
 * @param {HTMLElement} card
 */
export const reveal = (card) => {
    card.scrollTop = 0;
    const {top, height} = card.getBoundingClientRect();
    const start = Math.min(height, HEAD);
    if (top < EDGE || top + start > window.innerHeight - EDGE) {
        card.scrollIntoView({block: height > window.innerHeight - 2 * EDGE ? 'start' : 'nearest'});
    }
};

/** Small base for objects that tell others what happens. */
export class Emitter {
    /** Starts without listeners. */
    constructor() {
        this.listeners = {};
    }

    /**
     * Adds a listener.
     *
     * @param {String} name
     * @param {Function} listener
     * @returns {Emitter}
     */
    on(name, listener) {
        (this.listeners[name] = this.listeners[name] || []).push(listener);
        return this;
    }

    /**
     * Tells all listeners.
     *
     * @param {String} name
     * @param {*} detail
     */
    emit(name, detail) {
        (this.listeners[name] || []).forEach((listener) => listener(detail));
    }
}

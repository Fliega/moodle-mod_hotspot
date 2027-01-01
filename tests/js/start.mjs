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
 * An activity with a source file, as the server prints it, for the tests of the viewer.
 *
 * @module     mod_hotspot/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {load, page, server, settle, stub, template, text, texts} from './kit/moodle.mjs';

export const $ = (selector) => document.querySelector(selector);
export const region = (name) => $(`[data-region="${name}"]`);
export const press = (name) => $(`[data-action="${name}"]`).click();
export const sent = (name) => server.named(`mod_hotspot_${name}`).map(({args}) => args);
/** Message about a lost request. */
export const lost = () => $('.mhs-lost [role="alert"]')?.textContent ?? '';

export const NASTY = '<img src=x onerror=alert(1)> A & B';

/** A pin on lines of a source file as get_state returns it. */
export const pin = (id, title, more = {}) => ({
    id, title, side: 'primary', shape: 'line_range', geometry: `{"start":${id},"end":${id}}`, pagenum: 1, timestart: 0, timeend: 0,
    layerid: 0, linkedpinid: 0, badge: '', hint: '', viewport: '', tourorder: 0, viewed: false, locked: false, hascheck: false,
    content: `<p>Text of ${id}</p>`, check: null, branches: [], ...more,
});

export const state = (more = {}) => ({
    mode: 'explore', selftest: true, learner: true, notesallowed: true,
    media: [{side: 'primary', type: 'code', name: 'buffer.py', url: '', language: 'text', lines: ['a', 'b', 'c', 'd', 'e'], captions: ''}],
    layers: [], pins: [pin(1, 'One'), pin(2, 'Two'), pin(3, 'Three')], notes: [], seminar: null, ...more,
});

/** Media elements of this page load at once, or as the test says. */
export const media = (act = (element) => element.dispatchEvent(new window.Event('load'))) => {
    const create = document.createElement.bind(document);
    document.createElement = (name) => {
        const element = create(name);
        if (['img', 'video', 'audio'].includes(name)) {
            Object.assign(element, {naturalWidth: 800, naturalHeight: 600, readyState: 0, duration: NaN, currentTime: 0, paused: true, pause: () => undefined, textTracks: []});
            let src = '';
            Object.defineProperty(element, 'src', {get: () => src, set: (value) => {
                src = value;
                queueMicrotask(() => act(element));
            }});
        }
        return element;
    };
};

/** Stand-ins for what only the viewer and the studio need. */
export const prepare = (html) => {
    page(html);
    Object.assign(globalThis.stubsOfMoodle('core/config'), {sesskey: 'key', userId: 3});
    stub('core/local/templates/loader', {'default': {cachePartials: async() => undefined}});
    // Texts are loaded early without their values, only to have them in the cache. A text that does not exist still fails.
    stub('core/str', {...globalThis.stubsOfMoodle('core/str'), getStrings: async(list) => list.map(({key, component = 'core', param}) =>
        (component === 'mod_hotspot' && param === undefined && key in texts ? texts[key] : text(key, component, param)))});
    const checker = globalThis.stubsOfMoodle('core_form/changechecker');
    stub('core_form/changechecker', {...checker, resetAllFormDirtyStates: () => checker.markAllFormsSubmitted()});
    window.HTMLElement.prototype.scrollIntoView ??= () => undefined;
};

/** Opens the viewer with a state that can change while the page is open. */
export const open = async(first = state(), answers = {}, before = () => undefined, context = {}) => {
    prepare(template('viewer', {hasmedia: true, cmid: 4, contextid: 1, viewurl: 'https://moodle.test/mod/hotspot/view.php?id=4', ...context}));
    before();
    const current = {state: first};
    server.answers({
        'mod_hotspot_get_state': () => structuredClone(current.state),
        'mod_hotspot_view_pin': ({pinid}) => {
            current.state.pins.find(({id}) => id === pinid).viewed = true;
            return {viewed: current.state.pins.filter(({viewed}) => viewed).length, total: current.state.pins.length};
        },
        ...answers,
    });
    (await load('viewer')).init();
    await settle(40);
    return current;
};

/** Chooses a line of the source file. */
export const choose = async(line) => {
    $(`[data-line="${line}"]`).click();
    await settle();
};

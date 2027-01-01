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
 * The editor, the export to the question bank and the study sheet, also without a server.
 *
 * @module     mod_hotspot/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, refusal, seen, server, settle, stub, template, text, type} from './kit/moodle.mjs';
import {$, lost, media, NASTY, pin, prepare, press, region, sent, state} from './start.mjs';

const layer = (id, name) => ({id, name, color: '#15803d', visible: true});

/** The form of Moodle: it sends with core/ajax, which opens the login page when the session has ended. */
class Form {
    constructor(container) {
        this.container = container;
        this.events = Object.fromEntries(['FORM_SUBMITTED', 'FORM_CANCELLED', 'SUBMIT_BUTTON_PRESSED', 'ERROR'].map((name) => [name, `form:${name}`]));
        container.addEventListener('submit', (event) => {
            event.preventDefault();
            if (!this.trigger(this.events.SUBMIT_BUTTON_PRESSED).defaultPrevented) {
                this.submitFormAjax();
            }
        });
    }
    trigger(name, detail = null) {
        const event = new window.CustomEvent(name, {detail, cancelable: true});
        event.detail ??= detail;
        this.container.dispatchEvent(event);
        return event;
    }
    addEventListener(...args) {
        this.container.addEventListener(...args);
    }
    send(args) {
        return globalThis.stubsOfMoodle('core/ajax').call([{methodname: 'core_form_dynamic_form', args}])[0];
    }
    async load(args) {
        await this.send({load: args});
        this.container.innerHTML = `<form><input name="sesskey" value="key"><input name="side" value="primary"><input name="title" value="">
            <select name="layerid"><option value="0">None</option></select><input type="submit" value="Save"></form>`;
        this.pinid = args.pinid;
    }
    buttons(isOff) {
        this.container.querySelectorAll('input[type="submit"]').forEach((button) => {
            button.disabled = isOff;
        });
    }
    disableButtons() {
        this.buttons(true);
    }
    enableButtons() {
        this.buttons(false);
    }
    async submitFormAjax() {
        this.disableButtons();
        const value = (name) => this.container.querySelector(`[name="${name}"]`).value;
        try {
            const answer = await this.send({pinid: this.pinid, title: value('title'), sesskey: value('sesskey')});
            this.enableButtons();
            this.trigger(this.events.FORM_SUBMITTED, answer);
        } catch (error) {
            this.trigger(this.events.ERROR, error);
        }
    }
}

const open = async(first = state(), answers = {}) => {
    prepare(template('editor', {hasmedia: true, cmid: 4, contextid: 1, shapes: [{shape: 'line_range', label: 'Lines'}]}));
    media();
    stub('jquery', {'default': Object.assign(() => ({on: () => undefined}), {Deferred: () => ({resolve: () => undefined})})});
    stub('core/sortable_list', {'default': Object.assign(class {}, {EVENTS: {DROP: 'drop'}})});
    stub('core_form/dynamicform', {'default': Form});
    const current = {state: first};
    server.answers({
        'mod_hotspot_get_state': () => structuredClone(current.state),
        'core_session_touch': true,
        'core_form_dynamic_form': ({load: isLoad, pinid, title}) => {
            if (isLoad) {
                return {};
            }
            current.state.pins = current.state.pins.map((one) => (one.id === pinid ? {...one, title} : one));
            return {id: pinid};
        },
        ...answers,
    });
    (await load('editor_studio')).init();
    await settle(40);
    return current;
};
const openPin = async(key) => {
    region('lists').querySelector(`[data-open="${key}"]`).click();
    await settle(30);
};
const title = () => $('[name="title"]');
const save = async() => {
    title().closest('form').dispatchEvent(new window.Event('submit', {bubbles: true, cancelable: true}));
    await settle(40);
};
const forms = () => server.named('core_form_dynamic_form').filter(({args}) => !args.load);

for (const name of ['refused', 'down', 'garbage', 'loggedout']) {
    test(`the text of a pin stays in its form and is saved later: "${name}"`, async() => {
        await open();
        await openPin('p1');
        type(title(), 'If p<0.05');
        server.state = name;
        await save();
        assert.ok(lost().includes(text(name === 'loggedout' ? 'error_session' : 'error_connection')), lost());
        assert.equal(title().value, 'If p<0.05');
        assert.ok(!$('[data-region="fields"] input[type="submit"]').disabled);
        assert.deepEqual([seen.signin, seen.went, seen.pending], [[], [], []], 'Nobody is sent to the login page');
        server.state = 'ok';
        await save();
        assert.match(region('lists').textContent, /If p<0\.05/);
        assert.equal(forms().length, 1);
    });
}

test('after a login in another tab the form is sent with the new key', async() => {
    await open();
    await openPin('p1');
    type(title(), 'New');
    const fetch = window.fetch;
    let isOld = true;
    window.fetch = async(url, options) => {
        if (String(url).endsWith('/user/preferences.php')) {
            return {ok: true, status: 200, text: async() => '{"sesskey":"fresh","userId":3}'};
        }
        if (isOld) {
            isOld = false;
            return {ok: true, status: 200, json: async() => ({error: 'x', errorcode: 'invalidsesskey'})};
        }
        return fetch(url, options);
    };
    await save();
    assert.equal(forms()[0].args.sesskey, 'fresh');
});

test('a double click saves a layer once, and a lost request can be repeated', async() => {
    const current = await open(state({layers: [layer(1, 'Machines')]}), {'mod_hotspot_save_layer': ({name}) => {
        current.state.layers.push(layer(2, name));
        return {id: 2};
    }});
    press('add-layer');
    await settle();
    const [modal] = seen.modals;
    type(modal.root.querySelector('[name="name"]'), NASTY);
    modal.root.querySelector('form').reportValidity = () => true;
    server.state = 'down';
    modal.press('save');
    await settle();
    assert.ok(modal.isVisible() && lost().includes(text('error_connection')));
    server.state = 'ok';
    modal.press('save');
    modal.press('save');
    await settle();
    assert.equal(sent('save_layer').length, 2, 'The lost request and one more');
    assert.ok(region('lists').textContent.includes(NASTY));
    assert.equal(document.querySelectorAll('img[src="x"]').length, 0);
});

test('a pin that somebody else has deleted is deleted without an error', async() => {
    const current = await open(state(), {'mod_hotspot_delete_pin': () => {
        current.state.pins = current.state.pins.filter(({id}) => id !== 1);
        throw refusal('invalidrecord');
    }});
    await openPin('p1');
    press('delete');
    await settle();
    seen.questions[0].answer(true);
    await settle(30);
    assert.equal(region('lists').querySelector('[data-open="p1"]'), null);
    assert.deepEqual([seen.exceptions, lost()], [[], '']);
});

test('a layer that somebody else has deleted cannot be renamed, and the page says why', async() => {
    await open(state({layers: [layer(1, 'Machines')]}), {'mod_hotspot_save_layer': () => {
        throw refusal('invalidrecord', 'Can not find data record in database table hotspot_layers.');
    }});
    press('edit-layer');
    await settle();
    seen.modals[0].root.querySelector('form').reportValidity = () => true;
    seen.modals[0].press('save');
    await settle();
    assert.ok(lost().includes(text('error_gone')));
    assert.deepEqual(seen.exceptions, []);
});

test('a step that could not be undone is not lost', async(t) => {
    const point = {shape: 'point', geometry: '{"x":0.5,"y":0.5}'};
    const image = {side: 'primary', type: 'image', url: 'cycle.png', name: 'cycle.png', captions: ''};
    const current = await open(state({pins: [pin(1, 'Boiler', point)], media: [image]}), {'mod_hotspot_move_pin': ({pinid, geometry}) => {
        current.state.pins.find(({id}) => id === pinid).geometry = geometry;
        return {id: pinid};
    }});
    await openPin('p1');
    const moved = () => sent('move_pin').map(({geometry}) => JSON.parse(geometry).x);
    t.mock.timers.enable({apis: ['setTimeout']});
    region('panes').querySelector('.mhs-handle-move').dispatchEvent(
        new window.KeyboardEvent('keydown', {key: 'ArrowRight', bubbles: true, cancelable: true})
    );
    t.mock.timers.tick(800);
    await settle(30);
    const [there] = moved();
    server.state = 'down';
    press('undo');
    await settle(30);
    assert.ok(lost().includes(text('error_connection')));
    assert.ok(!$('[data-action="undo"]').disabled && $('[data-action="redo"]').disabled);
    server.state = 'ok';
    press('undo');
    await settle(30);
    assert.ok(moved().at(-1) < there);
    assert.ok($('[data-action="undo"]').disabled && !$('[data-action="redo"]').disabled);
});

/** The export with the boxes as the form prints them. */
const questions = async(boxes) => {
    prepare(`<div data-region="mhs-questions" data-cmid="4" data-pdfjs=""><form><input type="hidden" data-region="mhs-images" name="images">
        <input type="checkbox" name="drags" checked>${boxes}<input type="submit" name="submitbutton"></form></div>`);
    const form = $('form');
    const gone = [];
    form.requestSubmit = (submitter) => {
        const event = new window.Event('submit', {bubbles: true, cancelable: true});
        event.submitter = submitter;
        form.dispatchEvent(event);
        if (!event.defaultPrevented) {
            gone.push($('[data-region="mhs-images"]').value);
        }
    };
    server.answers({'mod_hotspot_get_state': state()});
    (await load('questions')).init();
    return {gone, submit: () => form.requestSubmit($('[name="submitbutton"]'))};
};

test('questions are sent once after a double click, and again when the server is back', async() => {
    const box = '<input type="checkbox" checked data-page="primary-1" name="pins[1]"><input type="checkbox" checked data-page="primary-1" name="pins[2]">';
    const {gone, submit} = await questions(box);
    server.state = 'down';
    submit();
    await settle();
    assert.deepEqual(gone, []);
    assert.ok(lost().includes(text('error_connection')));
    server.state = 'ok';
    submit();
    submit();
    await settle();
    assert.deepEqual(gone, ['{}']);
    // The form is still open, for example because a field is missing. Other pins can need other pages.
    submit();
    await settle();
    assert.equal(sent('get_state').length, 3, 'The lost request and two more');
});

test('the study sheet shows lines, and a file that is missing does not stop the others', async() => {
    const sheetpin = (id, geometry) => ({id, title: NASTY, where: '', side: 'primary', shape: 'line_range', geometry, pagenum: 1, timestart: 0,
        haspicture: true, locked: false, content: '<p>x</p>', badge: ''});
    prepare(template('study_sheet', {cmid: 4, contextid: 1, pdfjs: '', viewurl: '', name: 'A', course: 'B', date: '', haspins: true,
        pins: [sheetpin(1, 'damaged'), sheetpin(2, '{"start":2,"end":3}')], notes: [], hasnotes: false}));
    server.answers({'mod_hotspot_get_state': state({pins: [pin(1, 'One')]})});
    (await load('study_sheet')).init();
    await settle(30);
    assert.equal(document.querySelectorAll('.mhs-sheetpin .mhs-line').length, 2);
    assert.equal(region('status').textContent, text('sheet_failed'));
    assert.ok(!$('[data-action="print"]').disabled);
    assert.equal(document.querySelectorAll('img[src="x"]').length, 0);
});

test('shapes stay inside of the file', async() => {
    prepare('');
    const {centre, clusters, moveCorner, rectangle, shift} = await load('geometry');
    assert.deepEqual(shift('rect', {x: 0.8, y: 0.8, w: 0.2, h: 0.1}, 0.5, 0.5), {x: 0.8, y: 0.9, w: 0.2, h: 0.1});
    assert.deepEqual(shift('polygon', {points: [[0, 0], [0.5, 0], [0, 0.5]]}, -1, 0.1).points[0], [0, 0.1]);
    assert.deepEqual(rectangle({x: 1, y: 0.2}, {x: 0.5, y: 0}), {x: 0.5, y: 0, w: 0.5, h: 0.2});
    const flat = moveCorner('rect', {x: 0.2, y: 0.2, w: 0.2, h: 0.2}, 2, {x: 0.2, y: 0.2});
    assert.ok(flat.w > 0 && flat.h > 0, 'The server refuses a rectangle without a size');
    assert.deepEqual(centre('line_range', {start: 1, end: 2}), {x: 0, y: 0});
    assert.deepEqual(clusters([{x: 0.1, y: 0.1}, {x: 0.9, y: 0.9}, {x: 0.12, y: 0.1}]).map(({count}) => count), [2, 1]);
});

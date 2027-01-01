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
 * Reading pins, private pins, the self-test and the seminar, also without a server.
 *
 * @module     mod_hotspot/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, modules, refusal, seen, server, settle, stub, text, type} from './kit/moodle.mjs';
import {$, choose, lost, media, NASTY, open, pin, prepare, press, region, sent, state} from './start.mjs';

const show = (isHidden) => {
    document.visibilityState = isHidden ? 'hidden' : 'visible';
    document.dispatchEvent(new window.Event('visibilitychange'));
};
const clock = (t) => t.mock.timers.enable({apis: ['setTimeout', 'setInterval']});
const openPin = async(key) => {
    region('outline').querySelector(`[data-open="${key}"]`).click();
    await settle();
};
/** Title of the open pin without its number. */
const title = () => (region('inspector').querySelector('[data-region="title"]')?.textContent.trim() ?? '').replace(/^N?\d+ /, '');
const field = (name) => $(`[data-region="note-form"] [name="${name}"]`);

/** Opens the form of a new private pin on line 2. */
const write = async(name = 'Ask about p<0.05') => {
    press('add-note');
    await settle();
    await choose(2);
    await choose(2);
    type(field('title'), name);
};
const save = async() => {
    $('[data-region="note-form"]').dispatchEvent(new window.Event('submit', {bubbles: true, cancelable: true}));
    await settle(30);
};

test('all modules load', async() => {
    prepare('');
    stub('jquery', {'default': () => undefined});
    stub('core/sortable_list', {'default': class {}});
    stub('core_form/dynamicform', {'default': class {}});
    await Promise.all(modules().map(load));
});

test('a pin opens with its text, names stay text, and the server hears of it once', async() => {
    await open(state({pins: [pin(1, NASTY), pin(2, 'Two')]}));
    await openPin('p1');
    assert.equal(title(), NASTY);
    assert.equal(document.querySelectorAll('img[src="x"]').length, 0);
    await openPin('p2');
    await openPin('p1');
    assert.deepEqual(sent('view_pin').map(({pinid}) => pinid), [1, 2]);
    assert.equal(region('progress').textContent, text('progress', undefined, {viewed: 2, total: 2}));
    assert.deepEqual([seen.pending, seen.exceptions], [[], []]);
});

for (const [name, message] of Object.entries({refused: 'error_progress', down: 'error_progress', garbage: 'error_progress', loggedout: 'error_session'})) {
    test(`pins can be read on while the server is "${name}"`, async() => {
        await open();
        server.state = name;
        await openPin('p1');
        assert.match(region('inspector').textContent, /Text of 1/);
        assert.ok(lost().includes(text(message)), lost());
        assert.deepEqual([seen.signin, seen.went, seen.exceptions, seen.pending], [[], [], [], []]);
        // The next pin does not repeat the message.
        $('.mhs-lost button').click();
        await openPin('p2');
        assert.equal(lost(), '');
        server.state = 'ok';
        await openPin('p1');
        assert.equal(region('progress').textContent, text('progress', undefined, {viewed: 1, total: 3}));
    });
}

test('the text of a locked pin comes only after the right answer', async() => {
    const check = {type: 'keyword', question: 'Which part?', options: [], hint: ''};
    await open(state({pins: [pin(1, 'Turbine', {locked: true, hascheck: true, content: '', check})]}), {
        'mod_hotspot_answer_check': ({answer}) => (answer === 'turbine'
            ? {correct: true, hint: '', content: '<p>Steam does the work.</p>', branches: []} : {correct: false, hint: NASTY, content: '', branches: []}),
    });
    await openPin('p1');
    const form = () => $('[data-region="check"]');
    const answer = async(value) => {
        type(form().querySelector('[name="mhs-answer"]'), value);
        form().dispatchEvent(new window.Event('submit', {bubbles: true, cancelable: true}));
        await settle();
    };
    await answer('');
    assert.equal(form().querySelector('[data-region="result"]').textContent, text('check_empty'));
    await answer('pump');
    assert.ok(form().querySelector('[data-region="result"]').textContent.endsWith(NASTY));
    assert.equal(sent('view_pin').length, 0);
    server.state = 'loggedout';
    await answer('turbine');
    assert.ok(lost().includes(text('error_session')));
    assert.equal(form().querySelector('[name="mhs-answer"]').value, 'turbine');
    assert.ok(!form().querySelector('[type="submit"]').disabled);
    server.state = 'ok';
    await answer('turbine');
    assert.match(region('inspector').textContent, /Steam does the work/);
    assert.equal(sent('view_pin').length, 1);
});

/** Server that stores private pins. */
const storing = (current) => ({title: name, note, noteid, geometry}) => {
    const id = noteid || 70 + current().notes.length;
    const entry = {id, title: name, note, confidence: 'review', side: 'primary', shape: 'line_range', geometry, pagenum: 1, timestart: 0, timeend: 0};
    current().notes = [...current().notes.filter((other) => other.id !== id), entry];
    return {id};
};
const withNotes = async() => {
    let current = null;
    current = await open(state(), {'mod_hotspot_save_note': (args) => storing(() => current.state)(args)});
    return current;
};

for (const name of ['refused', 'down', 'garbage', 'loggedout']) {
    test(`a private pin stays in its form and is saved later: "${name}"`, async() => {
        await withNotes();
        await write();
        type(field('note'), 'Two\nlines');
        server.state = name;
        await save();
        assert.ok(lost().includes(text(name === 'loggedout' ? 'error_session' : 'error_connection')), lost());
        assert.deepEqual([field('title').value, field('note').value], ['Ask about p<0.05', 'Two\nlines']);
        assert.deepEqual([seen.signin, seen.went, seen.pending], [[], [], []], 'Nobody is sent to the login page');
        server.state = 'ok';
        await save();
        assert.equal(title(), 'Ask about p<0.05');
        assert.equal(region('outline').querySelectorAll('[data-open^="n"]').length, 1);
    });
}

test('a server that never answers does not hold the form for ever', async(t) => {
    await withNotes();
    await write();
    clock(t);
    server.state = 'hanging';
    await save();
    assert.ok($('[data-region="note-form"] [type="submit"]').disabled);
    await save();
    t.mock.timers.tick(30000);
    await settle(30);
    assert.ok(lost().includes(text('error_connection')));
    assert.ok(!$('[data-region="note-form"] [type="submit"]').disabled);
    assert.equal(sent('save_note').length, 1, 'The second click was ignored');
});

test('after a login in another tab the pin is saved with the new key, but not for another person', async() => {
    for (const [user, works] of [[3, true], [8, false]]) {
        await withNotes();
        await write();
        let isOld = true;
        const fetch = window.fetch;
        window.fetch = async(url, options) => {
            if (String(url).endsWith('/user/preferences.php')) {
                return {ok: true, status: 200, text: async() => `{"sesskey":"fresh","userId":${user}}`};
            }
            if (isOld && String(url).includes('sesskey=key')) {
                return {ok: true, status: 200, json: async() => [{error: true, exception: {errorcode: 'invalidsesskey', message: 'x'}}]};
            }
            return fetch(url, options);
        };
        globalThis.fetch = window.fetch;
        await save();
        isOld = false;
        assert.equal(title() === 'Ask about p<0.05', works);
        assert.equal(lost().includes(text('error_session')), !works);
        assert.equal(sent('save_note').length, works ? 1 : 0);
    }
});

test('deleting a private pin that is gone already is no error', async() => {
    const note = {id: 7, title: NASTY, note: 'x', confidence: '', side: 'primary', shape: 'line_range', geometry: '{"start":1,"end":1}', pagenum: 1, timestart: 0, timeend: 0};
    const current = await open(state({notes: [note]}), {'mod_hotspot_delete_note': () => {
        current.state.notes = [];
        throw refusal('invalidrecord', 'Can not find data record in database table');
    }});
    await openPin('n7');
    press('delete-note');
    press('delete-note');
    await settle();
    assert.ok(!seen.questions[0].question.includes('<img'), 'The name is escaped in the question');
    seen.questions.forEach(({answer}) => answer(true));
    await settle(30);
    assert.equal(region('outline').querySelectorAll('[data-open^="n"]').length, 0);
    assert.deepEqual([seen.exceptions, lost()], [[], '']);
});

test('the button for a private pin ends the choice of a place when it is pressed again', async() => {
    await open();
    press('add-note');
    await settle();
    assert.equal(region('banner').textContent, text('note_place'));
    press('add-note');
    await settle();
    assert.ok(region('banner').hidden);
    await choose(2);
    assert.equal(field('title'), null);
});

/** Starts the self-test. The order is random, so the current title is read from the banner. */
const startTest = async(t, check) => {
    clock(t);
    await open(state({pins: [pin(1, 'One'), pin(2, 'Two')]}), {'mod_hotspot_check_location': check});
    $('[data-mode="test"]').click();
    await settle();
};
const status = () => region('tasks').textContent;

test('a double click on "Next" leaves no place out of the self-test', async(t) => {
    await startTest(t, () => ({hit: true, near: false, landed: ''}));
    await choose(1);
    const next = $('[data-action="test-next"]');
    next.click();
    next.click();
    await settle();
    assert.ok(!region('banner').hidden, 'The second place is asked for');
    await choose(2);
    press('test-next');
    await settle();
    assert.equal(sent('check_location').length, 2);
    assert.match(region('inspector').textContent, /2/);
});

test('an answer that comes after the place was shown does not change the result', async(t) => {
    let answer = null;
    await startTest(t, () => new Promise((resolve) => {
        answer = resolve;
    }));
    await choose(1);
    press('test-skip');
    await settle();
    const before = [status(), region('score').textContent.split(' ')[0]];
    answer({hit: true, near: false, landed: ''});
    await settle();
    assert.deepEqual([status(), region('score').textContent.split(' ')[0]], before);
    // And one that comes after the test was left.
    press('test-next');
    await settle();
    await choose(1);
    $('[data-mode="explore"]').click();
    await settle();
    answer({hit: false, near: true, landed: ''});
    await settle();
    assert.deepEqual([seen.exceptions, seen.pending], [[], []]);
});

test('an attempt without an answer does not count', async(t) => {
    await startTest(t, () => ({hit: false, near: false, landed: NASTY}));
    server.state = 'down';
    await choose(1);
    assert.ok(lost().includes(text('error_connection')));
    server.state = 'ok';
    for (let attempt = 0; attempt < 3; attempt++) {
        assert.equal($('[data-action="test-next"]'), null);
        await choose(1);
    }
    assert.ok($('[data-action="test-next"]'));
    assert.equal(document.querySelectorAll('img[src="x"]').length, 0);
});

const seminar = (more = {}) => ({prompt: '<p>Where?</p>', revealed: false, count: 0, points: [], own: null, ...more});
const own = (line) => ({id: 9, side: 'primary', shape: 'line_range', geometry: `{"start":${line},"end":${line}}`, pagenum: 1, timestart: 0, timeend: 0});

test('a learner places a pin in a seminar, and sees when a new round takes it away', async(t) => {
    clock(t);
    const current = await open(state({mode: 'seminar', pins: [], seminar: seminar()}), {'mod_hotspot_submit_seminar': () => {
        current.state.seminar.own = own(2);
        return {};
    }});
    press('seminar-place');
    await settle();
    // A round of the timer must not take the choice away.
    t.mock.timers.tick(60000);
    await settle();
    assert.equal(region('banner').textContent, text('seminar_place_help'));
    await choose(2);
    assert.deepEqual(seen.toasts.map(({message}) => message), [text('seminar_saved')]);
    assert.ok(region('inspector').textContent.includes(text('seminar_placed')));
    current.state.seminar.own = null;
    t.mock.timers.tick(60000);
    await settle();
    assert.ok(region('inspector').textContent.includes(text('seminar_intro')));
});

test('a second click on "Place my pin" ends the choice', async(t) => {
    clock(t);
    await open(state({mode: 'seminar', pins: [], seminar: seminar()}));
    press('seminar-place');
    await settle();
    press('seminar-place');
    await settle();
    assert.ok(region('banner').hidden);
    await choose(2);
    assert.equal(sent('submit_seminar').length, 0);
});

test('a teacher opens the results once, whatever is clicked meanwhile', async(t) => {
    clock(t);
    const current = await open(state({mode: 'seminar', learner: false, seminar: seminar({count: 3})}), {'mod_hotspot_set_seminar': ({revealed}) => {
        current.state.seminar.revealed = revealed;
        return {};
    }}, undefined, {manages: true});
    const button = $('[data-action="seminar-reveal"]');
    button.click();
    button.click();
    await settle();
    assert.deepEqual(sent('set_seminar').map(({revealed}) => revealed), [true]);
    assert.ok($('[data-action="seminar-hide"]'));
    // A new round whose question is closed with the cross leaves the other buttons usable.
    press('seminar-clear');
    await settle();
    press('seminar-hide');
    await settle();
    assert.deepEqual(sent('set_seminar').map(({revealed}) => revealed), [true, false]);
});

test('the seminar is silent in a hidden tab and up to date when somebody comes back', async(t) => {
    clock(t);
    const current = await open(state({mode: 'seminar', learner: false, seminar: seminar({count: 1})}), {}, undefined, {manages: true});
    const asked = () => sent('get_state').length;
    show(true);
    const before = asked();
    t.mock.timers.tick(30000);
    await settle();
    assert.equal(asked(), before);
    current.state.seminar.count = 5;
    show(false);
    await settle();
    assert.equal(asked(), before + 1);
    assert.match(region('inspector').textContent, /5/);
    // The end of the login is said once, and the page goes on by itself after it.
    server.state = 'loggedout';
    t.mock.timers.tick(10000);
    await settle();
    assert.ok(lost().includes(text('error_session')));
    $('.mhs-lost button').click();
    t.mock.timers.tick(10000);
    await settle();
    assert.equal(lost(), '');
    assert.deepEqual([seen.signin, seen.went], [[], []]);
    server.state = 'ok';
    current.state.seminar.count = 6;
    t.mock.timers.tick(10000);
    await settle();
    assert.match(region('inspector').textContent, /6/);
});

const video = {side: 'primary', type: 'video', name: 'pump.mp4', url: 'https://moodle.test/pump.mp4', language: '', lines: [], captions: ''};

test('pins can be read when a video is missing', async() => {
    await open(state({media: [video], pins: [pin(1, 'One', {shape: 'point', geometry: '{"x":0.5,"y":0.5}', timestart: 2, timeend: 3})]}), {},
        () => media((element) => element.dispatchEvent(new window.Event('error'))));
    assert.ok(region('panes').textContent.includes(text('error_file', undefined, 'pump.mp4')));
    await openPin('p1');
    assert.match(region('inspector').textContent, /Text of 1/);
});

test('a video that does not arrive holds the page for 15 seconds, and is completed when it is late', async(t) => {
    clock(t);
    let player = null;
    await open(state({media: [video], pins: [pin(1, 'One', {shape: 'point', geometry: '{"x":0.5,"y":0.5}', timestart: 5, timeend: 6})]}), {},
        () => media((element) => {
            player = element;
        }));
    assert.equal(region('outline').textContent.trim(), '');
    t.mock.timers.tick(15000);
    await settle(40);
    await openPin('p1');
    assert.match(region('inspector').textContent, /Text of 1/);
    Object.assign(player, {readyState: 1, duration: 10, videoWidth: 640, videoHeight: 360});
    player.dispatchEvent(new window.Event('durationchange'));
    assert.match($('[data-player="clock"]').textContent, /0:10/);
    assert.equal(Number($('[data-player="seek"]').max), 10);
    assert.equal($('.mhs-mark').style.insetInlineStart, '50%');
});

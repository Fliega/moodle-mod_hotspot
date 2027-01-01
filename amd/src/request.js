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
 * Requests that leave the page as it is when they fail.
 *
 * core/ajax opens the login page once the session has ended, and the private pin that somebody is writing would be lost. Here
 * each request ends within a time, with an error that says what has happened.
 *
 * @module     mod_hotspot/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {ConnectionError, SessionError} from 'mod_hotspot/util';

/** @type {Number} Milliseconds after which a request counts as lost. */
const LIMIT = 30000;

/** @type {String[]} What Moodle answers when the session has ended or was replaced by another one. */
const SESSION = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/**
 * Fetches an address, but not for ever.
 *
 * @param {String} url
 * @param {Object} options
 * @param {Function} read Reads the body, which counts towards the limit as well
 * @returns {Promise<*>}
 */
const fetchInTime = async(url, options, read) => {
    const control = new AbortController();
    const timer = window.setTimeout(() => control.abort(), LIMIT);
    try {
        return await read(await window.fetch(url, {credentials: 'same-origin', signal: control.signal, ...options}));
    } catch (error) {
        throw new ConnectionError();
    } finally {
        window.clearTimeout(timer);
    }
};

/**
 * Takes over the key of a new session after a login in another tab.
 *
 * Each page holds the key. The preferences are a small page that every person can open. The key only counts when the same
 * person has logged in: at a shared computer nothing may be sent in the name of the next person.
 *
 * @param {String} used Key of the request that has failed
 * @returns {Promise<Boolean>} Whether there is a new key
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request failed at the same time and was quicker.
        return true;
    }
    const html = await fetchInTime(`${Config.wwwroot}/user/preferences.php`, {}, (response) => response.text());
    const key = html.match(/"sesskey":"(\w+)"/)?.[1];
    const user = html.match(/"userId":(\d+)/)?.[1];
    if (!key || key === used || Number(user) !== Number(Config.userId)) {
        return false;
    }
    Config.sesskey = key;
    return true;
};

/**
 * Sends one request.
 *
 * @param {String} methodname
 * @param {Object} args
 * @returns {Promise<*>}
 */
const send = async(methodname, args) => {
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`;
    const answer = await fetchInTime(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, (response) => response.json());
    const result = Array.isArray(answer) ? answer[0] : answer;
    const problem = result?.exception ?? (result?.errorcode ? result : null);
    if (problem) {
        throw Object.assign(new Error(problem.message ?? problem.error), problem);
    }
    if (!result || !('data' in result)) {
        throw new ConnectionError();
    }
    return result.data;
};

/**
 * Calls a web service. After a new login in another tab the request is sent once more.
 *
 * @param {String} methodname
 * @param {Object} args
 * @returns {Promise<*>}
 */
export const request = async(methodname, args) => {
    const used = Config.sesskey;
    try {
        return await send(methodname, args);
    } catch (error) {
        if (!SESSION.includes(error.errorcode)) {
            throw error;
        }
        if (!await renewKey(used)) {
            throw new SessionError();
        }
        return send(methodname, args);
    }
};

/**
 * Makes sure that the login is still there before a form of Moodle is sent, which would open the login page otherwise. The
 * form gets the new key if the person has logged in again.
 *
 * @param {HTMLElement} place Element around the form
 */
export const keepLogin = async(place) => {
    await request('core_session_touch', {});
    place.querySelectorAll('input[name="sesskey"]').forEach((field) => {
        field.value = Config.sesskey;
    });
};

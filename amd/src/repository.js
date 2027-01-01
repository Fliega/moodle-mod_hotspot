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
 * Calls to the web services.
 *
 * @module     mod_hotspot/repository
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {request} from 'mod_hotspot/request';
import {isGone} from 'mod_hotspot/util';

/**
 * Calls one web service.
 *
 * @param {String} name
 * @param {Object} args
 * @returns {Promise<Object>}
 */
const call = (name, args) => request(`mod_hotspot_${name}`, args);

/**
 * Deletes something. What is gone already counts as deleted: the answer to the first request can be lost on its way.
 *
 * @param {String} name
 * @param {Object} args
 * @returns {Promise<Object>}
 */
const remove = async(name, args) => {
    try {
        return await call(name, args);
    } catch (error) {
        if (isGone(error)) {
            return {};
        }
        throw error;
    }
};

/**
 * Everything one person can see.
 *
 * @param {Number} cmid
 * @param {Boolean} studio
 * @returns {Promise<Object>}
 */
export const getState = (cmid, studio = false) => call('get_state', {cmid, studio});

/**
 * Tells that a pin was opened.
 *
 * @param {Number} cmid
 * @param {Number} pinid
 * @returns {Promise<Object>}
 */
export const viewPin = (cmid, pinid) => call('view_pin', {cmid, pinid});

/**
 * Answers the question of a pin.
 *
 * @param {Number} cmid
 * @param {Number} pinid
 * @param {String} answer
 * @returns {Promise<Object>}
 */
export const answerCheck = (cmid, pinid, answer) => call('answer_check', {cmid, pinid, answer});

/**
 * Checks a place in the self-test.
 *
 * @param {Number} cmid
 * @param {Number} pinid
 * @param {Object} place
 * @returns {Promise<Object>}
 */
export const checkLocation = (cmid, pinid, place) => call('check_location', {cmid, pinid, ...place});

/**
 * Saves a private pin.
 *
 * @param {Number} cmid
 * @param {Object} note
 * @returns {Promise<Object>}
 */
export const saveNote = (cmid, note) => call('save_note', {cmid, ...note});

/**
 * Deletes a private pin.
 *
 * @param {Number} cmid
 * @param {Number} noteid
 * @returns {Promise<Object>}
 */
export const deleteNote = (cmid, noteid) => remove('delete_note', {cmid, noteid});

/**
 * Places the own pin in a seminar.
 *
 * @param {Number} cmid
 * @param {Object} place
 * @returns {Promise<Object>}
 */
export const submitSeminar = (cmid, place) => call('submit_seminar', {cmid, ...place});

/**
 * Shows or hides the results of a seminar.
 *
 * @param {Number} cmid
 * @param {Boolean} revealed
 * @param {Boolean} clear Whether a new round starts
 * @returns {Promise<Object>}
 */
export const setSeminar = (cmid, revealed, clear = false) => call('set_seminar', {cmid, revealed, clear});

/**
 * Moves a pin.
 *
 * @param {Number} cmid
 * @param {Number} pinid
 * @param {Object} place
 * @returns {Promise<Object>}
 */
export const movePin = (cmid, pinid, place) => call('move_pin', {cmid, pinid, ...place});

/**
 * Deletes a pin.
 *
 * @param {Number} cmid
 * @param {Number} pinid
 * @returns {Promise<Object>}
 */
export const deletePin = (cmid, pinid) => remove('delete_pin', {cmid, pinid});

/**
 * Saves the order of the tour.
 *
 * @param {Number} cmid
 * @param {Number[]} pinids
 * @returns {Promise<Object>}
 */
export const orderTour = (cmid, pinids) => call('order_tour', {cmid, pinids});

/**
 * Saves a layer.
 *
 * @param {Number} cmid
 * @param {Object} layer
 * @returns {Promise<Object>}
 */
export const saveLayer = (cmid, layer) => call('save_layer', {cmid, ...layer});

/**
 * Deletes a layer. Its pins stay.
 *
 * @param {Number} cmid
 * @param {Number} layerid
 * @returns {Promise<Object>}
 */
export const deleteLayer = (cmid, layerid) => remove('delete_layer', {cmid, layerid});

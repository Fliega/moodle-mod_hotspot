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
 * Private pins of a learner.
 *
 * @module     mod_hotspot/notes
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {deleteCancelPromise} from 'core/notification';
import {getString} from 'core/str';
import {renderForPromise, replaceNodeContents} from 'core/templates';
import {add as addToast} from 'core/toast';
import {watchForm} from 'core_form/changechecker';
import {cancel, pick} from 'mod_hotspot/capture';
import {build} from 'mod_hotspot/model';
import {deleteNote, getState, saveNote} from 'mod_hotspot/repository';
import {escapeText, reveal, run, waitForPerson} from 'mod_hotspot/util';

/** Private pins. */
export default class Notes {
    /**
     * Works for one viewer.
     *
     * @param {Object} viewer
     */
    constructor(viewer) {
        this.viewer = viewer;
        viewer.root.addEventListener('submit', (event) => {
            if (event.target.dataset.region === 'note-form') {
                event.preventDefault();
                run(() => this.save(event.target));
            }
        });
    }

    /**
     * Runs an action.
     *
     * @param {String} action
     * @returns {Promise<Boolean>} False if it belongs to somebody else
     */
    async act(action) {
        const actions = {
            'add-note': () => this.add(),
            'edit-note': () => this.edit(this.viewer.find(this.viewer.active)),
            'cancel-note': () => this.viewer.close(),
            'delete-note': () => this.remove(),
        };
        if (!actions[action]) {
            return false;
        }
        await actions[action]();
        return true;
    }

    /** Asks for a place, then for the text. */
    async add() {
        const viewer = this.viewer;
        if (viewer.isPicking) {
            cancel();
            return;
        }
        viewer.isPicking = true;
        let place = null;
        try {
            await viewer.setBanner(await getString('note_place', 'mod_hotspot'));
            place = await pick(viewer.panes, (pane) => (pane.type === 'code' ? 'line_range' : 'point'));
        } finally {
            viewer.isPicking = false;
            await viewer.setBanner('');
        }
        if (place) {
            await this.edit({id: 0, title: '', note: '', confidence: 'review', ...place});
        }
    }

    /**
     * Shows the form.
     *
     * @param {Object} note
     */
    async edit(note) {
        const viewer = this.viewer;
        this.note = note;
        viewer.active = note.key || '';
        viewer.isEditing = true;
        const {html, js} = await renderForPromise('mod_hotspot/note_form', {
            title: note.title,
            note: note.note,
            marks: ['review', 'mastered', 'examkey'].map((value) => ({
                value,
                label: viewer.words[`confidence_${value}`],
                checked: value === (note.confidence || 'review'),
            })),
        });
        replaceNodeContents(viewer.region('inspector'), html, js);
        // The browser asks before a text is lost that is not saved yet.
        watchForm(viewer.region('inspector').querySelector('form'));
        viewer.region('inspector').querySelector('[name="title"]').focus({preventScroll: true});
        reveal(viewer.region('inspector'));
    }

    /**
     * Saves the form. The text stays in the form if the server does not answer.
     *
     * @param {HTMLFormElement} form
     */
    async save(form) {
        const button = form.querySelector('[type="submit"]');
        if (button.disabled) {
            return;
        }
        const data = new FormData(form);
        const {id, shape, geometry, side, pagenum, timestart, timeend} = this.note;
        button.disabled = true;
        try {
            const saved = await saveNote(this.viewer.cmid, {
                noteid: id,
                title: data.get('title'),
                note: data.get('note'),
                confidence: data.get('confidence') || '',
                geometry: typeof geometry === 'string' ? geometry : JSON.stringify(geometry),
                shape, side, pagenum, timestart, timeend,
            });
            // Saving again after a failure below must not add a second pin.
            this.note = {...this.note, id: saved.id};
            await this.reload();
            await this.viewer.open(`n${saved.id}`);
            await addToast(await getString('changessaved'));
        } finally {
            button.disabled = false;
        }
    }

    /** Deletes the open private pin. */
    async remove() {
        const note = this.viewer.find(this.viewer.active);
        try {
            const question = getString('note_delete', 'mod_hotspot', escapeText(note.title));
            await waitForPerson(deleteCancelPromise(getString('delete'), question, getString('delete')));
        } catch (error) {
            // The person has changed their mind.
            return;
        }
        if (!this.viewer.find(note.key)) {
            // A double click has opened two dialogs.
            return;
        }
        await deleteNote(this.viewer.cmid, note.id);
        await this.reload();
        await this.viewer.close();
    }

    /** Loads the private pins again. */
    async reload() {
        const state = await getState(this.viewer.cmid);
        this.viewer.notes = build(state, this.viewer.words).notes;
    }
}

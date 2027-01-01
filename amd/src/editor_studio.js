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
 * The studio: draw pins, edit their texts, layers and the order of the tour.
 *
 * @module     mod_hotspot/editor_studio
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';
import {deleteCancelPromise, saveCancelPromise} from 'core/notification';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import SortableList from 'core/sortable_list';
import {getString} from 'core/str';
import {render, renderForPromise, replaceNodeContents} from 'core/templates';
import {add as addToast} from 'core/toast';
import {isAnyWatchedFormDirty, resetAllFormDirtyStates} from 'core_form/changechecker';
import DynamicForm from 'core_form/dynamicform';
import {cancel, pick} from 'mod_hotspot/capture';
import {showHandles} from 'mod_hotspot/handles';
import {build, loadWords} from 'mod_hotspot/model';
import * as Repository from 'mod_hotspot/repository';
import {keepLogin} from 'mod_hotspot/request';
import {ConnectionError, escapeText, preload, reveal, run, waitForPerson} from 'mod_hotspot/util';
import {openPanes, watchSize} from 'mod_hotspot/viewer';

const COLORS = ['#1d4ed8', '#b91c1c', '#15803d', '#7e22ce', '#b45309', '#0e7490', '#be185d', '#4d7c0f'];

/** The studio. */
class Studio {
    /**
     * Prepares the studio.
     *
     * @param {HTMLElement} root
     */
    constructor(root) {
        this.root = root;
        this.cmid = Number(root.dataset.cmid);
        this.active = '';
        this.past = [];
        this.future = [];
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
        const later = preload(['editor_lists'], ['discard', 'discard_confirm']);
        this.words = await loadWords();
        await later;
        this.handlewords = {
            move: await getString('handle_move', 'mod_hotspot'),
            corner: await getString('handle_corner', 'mod_hotspot'),
        };
        this.movetitle = await getString('tour_move', 'mod_hotspot');
        this.state = await Repository.getState(this.cmid, true);
        this.pins = build(this.state, this.words).pins;
        this.panes = await openPanes(this.region('panes'), this.state.media, this.root.dataset);
        this.panes.forEach((pane) => {
            pane.on('pin', (key) => run(() => this.open(key)));
            pane.on('render', () => showHandles(pane, this.isDrawing ? null : this.find(this.active), this.handlewords,
                (geometry, old) => run(() => this.moved(geometry, old))));
        });
        this.form = new DynamicForm(this.region('fields'), 'mod_hotspot\\form\\pin_form');
        this.listen();
        await this.refresh();
        this.root.classList.add('mhs-ready');
    }

    /** Listens to buttons and to the form. */
    listen() {
        this.root.addEventListener('click', (event) => {
            const target = event.target.closest('[data-draw], [data-open], [data-action]');
            if (!target || !this.root.contains(target)) {
                return;
            }
            const {draw, open, action} = target.dataset;
            if (draw !== undefined) {
                run(() => this.draw(draw));
            } else if (open) {
                run(() => this.open(open));
            } else if (action) {
                run(() => this.act(action, Number(target.dataset.id || 0)));
            }
        });
        this.region('opacity').addEventListener('input', (event) => {
            this.root.style.setProperty('--mhs-opacity', event.target.value / 100);
        });
        // The view at the moment of saving can become the camera of the pin.
        this.region('fields').addEventListener('submit', () => this.keepCamera(), true);
        this.form.addEventListener(this.form.events.SUBMIT_BUTTON_PRESSED, (event) => {
            event.preventDefault();
            run(() => this.submit());
        });
        this.form.addEventListener(this.form.events.FORM_SUBMITTED, (event) => {
            event.preventDefault();
            run(() => this.saved(event.detail.id));
        });
        this.form.addEventListener(this.form.events.FORM_CANCELLED, (event) => {
            event.preventDefault();
            run(() => this.close());
        });
        // Moodle leaves the buttons switched off after a failed request, and the text could not be saved any more.
        this.form.addEventListener(this.form.events.ERROR, (event) => {
            event.preventDefault();
            this.form.enableButtons();
            const error = event.detail;
            run(() => Promise.reject(error?.errorcode ? error : new ConnectionError()));
        });
        const sortable = new SortableList('[data-region="mhs-studio"] [data-region="tour"]', {isHorizontal: false});
        sortable.getElementName = (element) => $.Deferred().resolve(element.attr('data-title'));
        $(this.region('lists')).on(SortableList.EVENTS.DROP, '.mhs-step', (event, info) => {
            if (info.positionChanged) {
                const ids = [...this.region('tour').querySelectorAll('.mhs-step:not(.sortable-list-is-dragged)')]
                    .map((step) => Number(step.dataset.id));
                run(() => this.order([...new Set(ids)]));
            }
        });
    }

    /**
     * Buttons.
     *
     * @param {String} action
     * @param {Number} id Layer
     */
    async act(action, id) {
        const actions = {
            'undo': () => this.travel(this.past, this.future, 'from'),
            'redo': () => this.travel(this.future, this.past, 'to'),
            'grid': () => {
                const button = this.root.querySelector('[data-action="grid"]');
                button.setAttribute('aria-pressed', this.root.classList.toggle('mhs-with-grid') ? 'true' : 'false');
            },
            'delete': () => this.remove(),
            'add-layer': () => this.editLayer({id: 0, name: '', color: this.nextColor(), visible: true}),
            'edit-layer': () => this.editLayer(this.state.layers.find((layer) => layer.id === id)),
            'delete-layer': () => this.removeLayer(this.state.layers.find((layer) => layer.id === id)),
        };
        if (actions[action]) {
            await actions[action]();
        }
    }

    /**
     * Pin by its key.
     *
     * @param {String} key
     * @returns {Object|undefined}
     */
    find(key) {
        return this.pins.find((pin) => pin.key === key);
    }

    /** Loads the pins again. */
    async reload() {
        this.state = await Repository.getState(this.cmid, true);
        this.pins = build(this.state, this.words).pins;
        await this.refresh();
    }

    /** Draws pins and lists. */
    async refresh() {
        this.panes.forEach((pane) => pane.setItems(this.pins, this.active));
        const entry = (pin) => ({...pin, content: '', isactive: pin.key === this.active, movetitle: this.movetitle});
        const tour = this.pins.filter((pin) => pin.tourorder).map(entry);
        const others = this.pins.filter((pin) => !pin.tourorder).map(entry);
        const {html, js} = await renderForPromise('mod_hotspot/editor_lists', {
            layers: this.state.layers,
            tour,
            hastour: tour.length > 0,
            others,
            hasothers: others.length > 0,
        });
        const focused = this.region('lists').contains(document.activeElement) ? document.activeElement.dataset.open : '';
        replaceNodeContents(this.region('lists'), html, js);
        if (focused) {
            this.region('lists').querySelector(`[data-open="${focused}"]`)?.focus({preventScroll: true});
        }
        this.root.querySelector('[data-action="undo"]').disabled = !this.past.length;
        this.root.querySelector('[data-action="redo"]').disabled = !this.future.length;
    }

    /**
     * Asks before unsaved texts are lost.
     *
     * @returns {Promise<Boolean>} Whether to go on
     */
    async mayLeave() {
        if (!isAnyWatchedFormDirty()) {
            return true;
        }
        try {
            await waitForPerson(saveCancelPromise(
                getString('discard', 'mod_hotspot'),
                getString('discard_confirm', 'mod_hotspot'),
                getString('discard', 'mod_hotspot')
            ));
        } catch (error) {
            // The teacher wants to stay.
            return false;
        }
        resetAllFormDirtyStates();
        return true;
    }

    /**
     * Shows which tool is on.
     *
     * @param {String} tool
     */
    markTool(tool) {
        this.root.querySelectorAll('[data-draw]').forEach((button) =>
            button.setAttribute('aria-pressed', button.dataset.draw === tool ? 'true' : 'false'));
    }

    /**
     * Draws a new pin.
     *
     * @param {String} shape Empty to stop
     */
    async draw(shape) {
        cancel();
        if (!shape || !await this.mayLeave()) {
            return;
        }
        await this.close();
        const banner = this.region('banner');
        this.markTool(shape);
        this.isDrawing = true;
        banner.textContent = await getString(`capture_${shape}`, 'mod_hotspot');
        banner.hidden = false;
        const fits = {code: ['line_range'], audio: ['point']};
        const isFit = (pane) => (fits[pane.type] || ['point', 'rect', 'polygon']).includes(shape);
        const place = await pick(this.panes, (pane) => (isFit(pane) ? shape : ''));
        this.isDrawing = false;
        banner.hidden = true;
        this.markTool('');
        if (place) {
            const layer = this.state.layers.find((other) => other.id === this.lastlayer) || this.state.layers[0];
            await this.edit({pinid: 0, layerid: layer ? layer.id : 0, ...place}, await getString('pin_new', 'mod_hotspot'));
        }
    }

    /**
     * Opens a pin.
     *
     * @param {String} key
     */
    async open(key) {
        const pin = this.find(key);
        if (!pin || this.isDrawing || key === this.active || !await this.mayLeave()) {
            return;
        }
        this.active = key;
        const pane = this.panes.find((other) => other.side === pin.side);
        await Promise.all([
            this.refresh(),
            this.edit({pinid: pin.id, shape: pin.shape, side: pin.side}, pin.title),
        ]);
        await pane?.focusOn(pin);
    }

    /**
     * Shows the form.
     *
     * @param {Object} args
     * @param {String} title
     */
    async edit(args, title) {
        this.region('intro').hidden = true;
        this.region('form').hidden = false;
        this.region('formtitle').textContent = title;
        this.root.querySelector('[data-action="delete"]').hidden = !args.pinid;
        await keepLogin(this.region('fields'));
        await this.form.load({cmid: this.cmid, camera: '', ...args});
        const field = this.region('fields').querySelector('[name="title"]');
        (args.pinid ? this.region('formtitle') : field).focus({preventScroll: true});
        reveal(this.region('form').parentElement);
    }

    /** Closes the form. */
    async close() {
        this.active = '';
        this.region('fields').replaceChildren();
        this.region('form').hidden = true;
        this.region('intro').hidden = false;
        await this.refresh();
    }

    /** Puts the current view into the form. */
    keepCamera() {
        const side = this.region('fields').querySelector('[name="side"]')?.value;
        const field = this.region('fields').querySelector('[name="camera"]');
        const pane = this.panes.find((other) => other.side === side);
        if (field && pane && pane.isPicture) {
            field.value = JSON.stringify(pane.view());
        }
        this.lastlayer = Number(this.region('fields').querySelector('[name="layerid"]')?.value || 0);
    }

    /** Sends the form. Moodle would open the login page after the end of the login, and the text would be lost. */
    async submit() {
        this.form.disableButtons();
        try {
            await keepLogin(this.region('fields'));
        } finally {
            this.form.enableButtons();
        }
        await this.form.submitFormAjax();
    }

    /**
     * After saving a pin.
     *
     * @param {Number} id
     */
    async saved(id) {
        this.active = '';
        await this.reload();
        await addToast(await getString('changessaved'));
        await this.open(`p${id}`);
    }

    /** Deletes the open pin. */
    async remove() {
        const pin = this.find(this.active);
        try {
            const question = getString('pin_delete', 'mod_hotspot', escapeText(pin.title));
            await waitForPerson(deleteCancelPromise(getString('delete'), question, getString('delete')));
        } catch (error) {
            // The teacher has changed their mind.
            return;
        }
        await Repository.deletePin(this.cmid, pin.id);
        this.past = this.past.filter((move) => move.id !== pin.id);
        this.future = this.future.filter((move) => move.id !== pin.id);
        resetAllFormDirtyStates();
        await this.close();
        await this.reload();
    }

    /**
     * Saves a new place.
     *
     * @param {Object} geometry
     * @param {Object} old
     */
    async moved(geometry, old) {
        const pin = this.find(this.active);
        const move = {id: pin.id, from: old, to: geometry};
        this.past.push(move);
        this.future = [];
        try {
            await this.place(move.id, geometry);
        } catch (error) {
            this.past.pop();
            await this.refresh();
            throw error;
        }
    }

    /**
     * Sends a place to the server.
     *
     * @param {Number} id
     * @param {Object} geometry
     */
    async place(id, geometry) {
        const pin = this.find(`p${id}`);
        await Repository.movePin(this.cmid, id, {
            geometry: JSON.stringify(geometry),
            pagenum: pin.pagenum,
            timestart: pin.timestart,
            timeend: pin.timeend,
        });
        pin.geometry = geometry;
        if (this.active === pin.key) {
            this.fillPlace(geometry);
        }
        await this.refresh();
    }

    /**
     * Shows a new place in the open form, so that saving the form does not bring back the old one.
     *
     * @param {Object} geometry
     */
    fillPlace(geometry) {
        const fields = this.region('fields');
        const stored = fields.querySelector('[name="geometry"]');
        if (stored) {
            stored.value = JSON.stringify(geometry);
        }
        ['x', 'y', 'w', 'h'].forEach((name) => {
            const field = fields.querySelector(`[name="place_${name}"]`);
            if (field && geometry[name] !== undefined) {
                field.value = String(Math.round(geometry[name] * 10000) / 100);
            }
        });
    }

    /**
     * Undoes or repeats a movement.
     *
     * @param {Object[]} source
     * @param {Object[]} target
     * @param {String} end from or to
     */
    async travel(source, target, end) {
        const move = source.pop();
        if (move) {
            target.push(move);
            try {
                await this.place(move.id, move[end]);
            } catch (error) {
                // The pin has not moved, so the step can be taken again.
                target.pop();
                source.push(move);
                await this.refresh();
                throw error;
            }
        }
    }

    /**
     * Saves the order of the tour.
     *
     * @param {Number[]} ids
     */
    async order(ids) {
        await Repository.orderTour(this.cmid, ids);
        await this.reload();
    }

    /**
     * Colour that is not used yet.
     *
     * @returns {String}
     */
    nextColor() {
        const used = this.state.layers.map((layer) => layer.color);
        return COLORS.find((color) => !used.includes(color)) || COLORS[used.length % COLORS.length];
    }

    /**
     * Asks for name and colour of a layer.
     *
     * @param {Object} layer
     */
    async editLayer(layer) {
        const modal = await ModalSaveCancel.create({
            title: getString(layer.id ? 'layer_edit' : 'layer_add', 'mod_hotspot'),
            body: render('mod_hotspot/layer_form', layer),
            show: true,
            removeOnClose: true,
        });
        const root = modal.getRoot();
        let isSaving = false;
        const save = (event) => {
            event.preventDefault();
            const form = root[0].querySelector('form');
            if (!isSaving && form.reportValidity()) {
                isSaving = true;
                run(async() => {
                    const data = new FormData(form);
                    try {
                        await Repository.saveLayer(this.cmid, {
                            layerid: layer.id,
                            name: data.get('name'),
                            color: data.get('color'),
                            visible: data.has('visible'),
                        });
                    } finally {
                        isSaving = false;
                    }
                    modal.destroy();
                    await this.reload();
                    await this.updateLayers();
                });
            }
        };
        root.on(ModalEvents.save, save);
        root.on('submit', 'form', save);
    }

    /** Shows new layers in the open form without losing its texts. */
    async updateLayers() {
        const select = this.region('fields').querySelector('[name="layerid"]');
        if (select) {
            const chosen = select.value;
            const options = this.state.layers.map((layer) => new Option(layer.name, layer.id));
            select.replaceChildren(select.options[0], ...options);
            select.value = [...select.options].some((option) => option.value === chosen) ? chosen : '0';
        }
    }

    /**
     * Deletes a layer. Its pins stay.
     *
     * @param {Object} layer
     */
    async removeLayer(layer) {
        try {
            const question = getString('layer_delete', 'mod_hotspot', escapeText(layer.name));
            await waitForPerson(deleteCancelPromise(getString('delete'), question, getString('delete')));
        } catch (error) {
            // The teacher has changed their mind.
            return;
        }
        await Repository.deleteLayer(this.cmid, layer.id);
        await this.reload();
        await this.updateLayers();
    }
}

/** Starts the studio. */
export const init = () => {
    const root = document.querySelector('[data-region="mhs-studio"]');
    if (root) {
        run(() => new Studio(root).start());
    }
};

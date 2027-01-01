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
 * Shows a video or a recording, and its timeline with the pinned moments.
 *
 * @module     mod_hotspot/media_adapter
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {clamp, clock, Emitter, make} from 'mod_hotspot/util';

/** @type {Number} Milliseconds to wait for a file. After that the page opens without it, so that the pins can be read. */
const PATIENCE = 15000;

/** One video or recording. */
export default class MediaAdapter extends Emitter {
    /**
     * Prepares the player.
     *
     * @param {Object} media
     */
    constructor(media) {
        super();
        this.media = media;
        this.pages = 1;
        this.isAudio = media.type === 'audio';
        this.player = make(this.isAudio ? 'audio' : 'video', 'mhs-video');
        this.player.preload = 'metadata';
        this.player.playsInline = true;
        this.element = this.isAudio ? make('div', 'mhs-audio', media.name) : this.player;
        if (this.isAudio) {
            this.element.append(this.player);
        }
        if (media.captions) {
            const track = make('track');
            track.kind = 'captions';
            track.src = media.captions;
            track.label = 'CC';
            this.player.append(track);
        }
    }

    /** Loads the length and the size. */
    async open() {
        await new Promise((resolve, reject) => {
            // A slow server may never send the start of the file, and some phones load nothing before the first touch.
            const timer = window.setTimeout(resolve, PATIENCE);
            const end = (finish, value) => () => {
                window.clearTimeout(timer);
                finish(value);
            };
            this.player.addEventListener('loadedmetadata', end(resolve), {once: true});
            this.player.addEventListener('error', end(reject, new Error(this.media.name)), {once: true});
            this.player.src = this.media.url;
        });
        this.size = {w: this.player.videoWidth || 16, h: this.player.videoHeight || 9};
        if (this.player.readyState > 0) {
            await this.findLength();
        } else {
            this.length = 0;
        }
    }

    /** Some recordings do not know their length before they were read to the end. */
    async findLength() {
        if (!Number.isFinite(this.player.duration)) {
            await new Promise((resolve) => {
                const timer = window.setTimeout(resolve, 5000);
                this.player.addEventListener('durationchange', () => {
                    window.clearTimeout(timer);
                    resolve();
                }, {once: true});
                this.player.currentTime = 1e7;
            });
            this.player.currentTime = 0;
        }
        this.length = Number.isFinite(this.player.duration) ? this.player.duration : 0;
    }

    /**
     * Current moment.
     *
     * @returns {Number}
     */
    get time() {
        return this.player.currentTime;
    }

    /**
     * Goes to a moment.
     *
     * @param {Number} time
     */
    async seek(time) {
        const target = clamp(time, 0, this.length || time);
        if (Math.abs(this.player.currentTime - target) < 0.01) {
            return;
        }
        await new Promise((resolve) => {
            // A server that does not support parts of files never answers this.
            const timer = window.setTimeout(resolve, 4000);
            this.player.addEventListener('seeked', () => {
                window.clearTimeout(timer);
                resolve();
            }, {once: true});
            this.player.currentTime = target;
        });
    }

    /** Stops the player. */
    pause() {
        this.player.pause();
    }

    /**
     * Connects the buttons under the picture.
     *
     * @param {HTMLElement} root
     */
    connect(root) {
        const find = (name) => root.querySelector(`[data-player="${name}"]`);
        const [play, seek, label, sound, speed, captions] = ['play', 'seek', 'clock', 'sound', 'speed', 'captions'].map(find);
        this.track = find('marks');
        seek.max = this.length || 1;
        const update = () => {
            seek.value = this.time;
            seek.setAttribute('aria-valuetext', clock(this.time));
            label.textContent = `${clock(this.time)} / ${clock(this.length)}`;
            this.emit('time', this.time);
        };
        const press = (button, isOn) => button.setAttribute('aria-pressed', isOn ? 'true' : 'false');
        play.addEventListener('click', () => (this.player.paused ? this.player.play().catch(() => update()) : this.player.pause()));
        ['play', 'pause'].forEach((name) => this.player.addEventListener(name, () => {
            root.classList.toggle('mhs-playing', !this.player.paused);
            press(play, !this.player.paused);
        }));
        ['timeupdate', 'seeked'].forEach((name) => this.player.addEventListener(name, update));
        this.player.addEventListener('durationchange', () => {
            if (Number.isFinite(this.player.duration)) {
                // The length of a file that was late.
                this.length = this.player.duration;
                this.size = {w: this.player.videoWidth || 16, h: this.player.videoHeight || 9};
                seek.max = this.length || 1;
                update();
                this.emit('length', this.length);
            }
        });
        seek.addEventListener('input', () => {
            this.player.currentTime = Number(seek.value);
        });
        sound.addEventListener('click', () => {
            this.player.muted = !this.player.muted;
            press(sound, !this.player.muted);
        });
        speed.addEventListener('change', () => {
            this.player.playbackRate = Number(speed.value);
        });
        captions.hidden = !this.media.captions;
        captions.addEventListener('click', () => {
            const track = this.player.textTracks[0];
            track.mode = track.mode === 'showing' ? 'hidden' : 'showing';
            press(captions, track.mode === 'showing');
        });
        if (this.media.captions) {
            this.player.textTracks[0].mode = 'hidden';
        }
        update();
    }

    /**
     * Shows the pinned moments on the timeline.
     *
     * @param {Object[]} items
     * @param {String} active Key of the open pin
     */
    mark(items, active) {
        if (!this.track) {
            return;
        }
        this.track.replaceChildren(...items.map((item) => {
            const button = make('button', 'mhs-mark', item.label);
            button.type = 'button';
            button.dataset.key = item.key;
            button.title = `${clock(item.timestart)} ${item.title}`;
            button.setAttribute('aria-label', button.title);
            button.classList.toggle('mhs-active', item.key === active);
            button.style.insetInlineStart = `${100 * clamp(item.timestart / (this.length || 1), 0, 1)}%`;
            button.style.setProperty('--mhs-pin', item.color);
            button.style.setProperty('--mhs-ink', item.ink);
            return button;
        }));
    }

    /**
     * Picture of a moment.
     *
     * @param {Number} number Not used
     * @param {Number} width
     * @param {Number} time
     * @returns {Promise<HTMLCanvasElement>}
     */
    async snapshot(number, width, time = 0) {
        await this.seek(time);
        const canvas = make('canvas');
        canvas.width = Math.round(width);
        canvas.height = Math.round(width * this.size.h / this.size.w);
        canvas.getContext('2d').drawImage(this.player, 0, 0, canvas.width, canvas.height);
        return canvas;
    }
}

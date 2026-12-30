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
 * Shows a source file with line numbers and highlighting. The highlighting works line by line and only builds text nodes,
 * so nothing in the file can become HTML.
 *
 * @module     mod_hotspot/code_adapter
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fold, make} from 'mod_hotspot/util';

const WORDS = {
    c: 'abstract as async auto await bool boolean break byte case catch char class const constexpr continue ' +
        'default defer delete do double else enum export extends extern false final finally float fn for ' +
        'foreach from func function go goto if implements import in inline instanceof int interface let long ' +
        'match mut namespace new nil null nullptr operator override package private protected pub public ' +
        'return self short signed sizeof static string struct super switch template this throw throws true ' +
        'try type typedef typename typeof union unsigned using var virtual void volatile when where while ' +
        'with yield',
    php: 'abstract and array as bool break callable case catch class clone const continue declare default do ' +
        'echo else elseif empty enum extends false final finally float fn for foreach function global if ' +
        'implements include instanceof int interface isset list match namespace new null or parent print ' +
        'private protected public readonly require require_once return self static string switch throw trait ' +
        'true try unset use var void while xor yield',
    css: 'important inherit initial none auto var calc import media supports keyframes',
    script: 'and as assert async await begin break case class continue def del do done elif else end ensure esac ' +
        'except false False fi finally for from function global if import in is lambda local module next nil ' +
        'None nonlocal not null or pass raise repeat require rescue return self then true True try unless ' +
        'until when while with yield TRUE FALSE NULL',
    matlab: 'break case catch classdef continue else elseif end false for function global if otherwise parfor ' +
        'persistent return switch true try while begin documentclass usepackage section subsection',
    sql: 'add all alter and as asc begin between by case create cross default delete desc distinct drop else ' +
        'elsif end entity exists false for foreign from full function group having if in index inner insert ' +
        'into is join key left let library like limit local module null not of on or order outer port primary ' +
        'process references return right select set signal table then true union unique update use values ' +
        'view when where while with architecture',
    markup: '',
};

const LINE_COMMENTS = {c: '//', php: '//|#(?!\\[)', script: '#', matlab: '%', sql: '--'};
const BLOCKS = {c: ['/*', '*/'], php: ['/*', '*/'], css: ['/*', '*/'], sql: ['/*', '*/'], markup: ['<!--', '-->']};

/**
 * Rules for one kind of language.
 *
 * @param {String} language
 * @returns {{words: Set, pattern: RegExp, block: String[]|undefined}}
 */
const rulesFor = (language) => {
    const words = (WORDS[language] || '').split(' ');
    const parts = [
        `(?<comment>${LINE_COMMENTS[language] ? `(?:${LINE_COMMENTS[language]}).*` : '(?!)'})`,
        '(?<string>"(?:[^"\\\\]|\\\\.)*"?|\'(?:[^\'\\\\]|\\\\.)*\'?|`(?:[^`\\\\]|\\\\.)*`?)',
        '(?<number>\\b(?:0[xXbB][0-9a-fA-F_]+|\\d[\\d_]*(?:\\.\\d+)?(?:[eE][+-]?\\d+)?)\\w*)',
        language === 'markup' ? '(?<word></?[\\w:-]+|/?>)' : '(?<word>[$@#]?[A-Za-z_][\\w-]*)',
    ];
    if (language !== 'css' && language !== 'markup') {
        parts[3] = '(?<word>[$@#]?[A-Za-z_]\\w*)';
    }
    // SQL and similar languages do not mind capitals.
    const isLoose = language === 'sql';
    return {
        isKeyword: (word) => language === 'markup' || words.includes(isLoose ? word.toLowerCase() : word),
        pattern: new RegExp(parts.join('|'), 'g'),
        block: BLOCKS[language],
    };
};

/**
 * Adds one piece of a line.
 *
 * @param {HTMLElement} line
 * @param {String} text
 * @param {String} kind
 */
const add = (line, text, kind = '') => {
    if (text) {
        line.append(kind ? make('span', `mhs-${kind}`, text) : document.createTextNode(text));
    }
};

/**
 * Adds a piece outside of a block comment.
 *
 * @param {HTMLElement} line
 * @param {String} text
 * @param {Object} rules
 */
const addCode = (line, text, rules) => {
    let at = 0;
    for (const match of text.matchAll(rules.pattern)) {
        const {comment, string, number, word} = match.groups;
        add(line, text.slice(at, match.index));
        at = match.index + match[0].length;
        if (word) {
            const call = text[at] === '(' ? 'call' : '';
            add(line, word, rules.isKeyword(word) ? 'keyword' : call);
        } else {
            add(line, match[0], (comment && 'comment') || (string && 'string') || (number && 'number') || '');
        }
    }
    add(line, text.slice(at));
};

/**
 * Fills one line.
 *
 * @param {HTMLElement} line
 * @param {String} text
 * @param {Object} rules
 * @param {Boolean} inside Whether a block comment is open
 * @returns {Boolean} Whether one is open afterwards
 */
const highlight = (line, text, rules, inside) => {
    const [open, close] = rules.block || ['', ''];
    let rest = text;
    let isInside = inside;
    while (rest) {
        const at = rules.block ? rest.indexOf(isInside ? close : open) : -1;
        // A comment sign after a line comment or inside of a string does not count.
        const isHidden = !isInside && at > 0 && /["'`]|\/\//.test(rest.slice(0, at));
        const end = at < 0 || isHidden ? rest.length : at + (isInside ? close.length : 0);
        if (isInside) {
            add(line, rest.slice(0, end), 'comment');
        } else {
            addCode(line, rest.slice(0, end), rules);
        }
        if (at < 0 || isHidden) {
            return isInside;
        }
        rest = rest.slice(end);
        isInside = !isInside;
        if (isInside && rest.indexOf(close, open.length) >= 0) {
            const stop = rest.indexOf(close, open.length) + close.length;
            add(line, rest.slice(0, stop), 'comment');
            rest = rest.slice(stop);
            isInside = false;
        }
    }
    return isInside;
};

/** One source file. */
export default class CodeAdapter {
    /**
     * Prepares the element.
     *
     * @param {Object} media
     */
    constructor(media) {
        this.media = media;
        this.pages = 1;
        this.element = make('div', 'mhs-code');
        this.element.dir = 'ltr';
        this.lines = [];
    }

    /** Builds the lines. */
    async open() {
        const rules = this.media.language === 'text' ? null : rulesFor(this.media.language);
        let isInside = false;
        this.lines = this.media.lines.map((text, index) => {
            const line = make('div', 'mhs-line');
            line.dataset.line = index + 1;
            const number = make('span', 'mhs-lineno', String(index + 1));
            const code = make('code', 'mhs-text');
            if (rules) {
                isInside = highlight(code, text, rules, isInside);
            } else {
                code.textContent = text;
            }
            if (!text) {
                code.append(make('br'));
            }
            line.append(number, code);
            return line;
        });
        this.element.append(...this.lines);
    }

    /**
     * Finds a text.
     *
     * @param {String} query
     * @returns {Promise<Array<{line: Number, snippet: String}>>}
     */
    async search(query) {
        const wanted = fold(query);
        return this.media.lines
            .map((text, index) => ({line: index + 1, snippet: text.trim().slice(0, 90), isHit: fold(text).includes(wanted)}))
            .filter((entry) => entry.isHit)
            .slice(0, 50);
    }
}

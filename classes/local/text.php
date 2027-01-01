<?php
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

namespace mod_hotspot\local;

/**
 * Texts people have written.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text {
    /** @var string Tags that a name can contain, for example from a language filter */
    private const TAGS = 'a|abbr|b|bdi|bdo|br|cite|code|del|div|em|font|i|img|ins|kbd|mark|p|q|s|small|span|strong|sub|sup|tt|u';

    /**
     * Name or title as plain text, with filters such as multilang. It has to be escaped on output.
     *
     * The filter for tags cuts "p<0.05", "i<n" and "List<String>", so signs that do not open a tag of HTML are protected first.
     *
     * @param string $text
     * @param \core\context $context
     * @return string
     */
    public static function plain(string $text, \core\context $context): string {
        $text = preg_replace('~<(?!/?(?:' . self::TAGS . ')(?:\s[^<>]*)?/?>)~i', '&lt;', $text);
        $text = format_string($text, true, ['context' => $context]);
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Plain text as HTML, with filters such as MathJax.
     *
     * @param string $text
     * @param \core\context $context
     * @return string
     */
    public static function rich(string $text, \core\context $context): string {
        return format_text(nl2br(s($text)), FORMAT_HTML, ['context' => $context, 'para' => false]);
    }

    /**
     * Cuts a text and removes what is not valid UTF-8.
     *
     * @param string $text
     * @param int $length
     * @return string
     */
    public static function limit(string $text, int $length): string {
        return \core_text::substr(trim(fix_utf8($text)), 0, $length);
    }

    /**
     * Reads a stored JSON text.
     *
     * @param string|null $json
     * @return array Empty if it cannot be read
     */
    public static function decode(?string $json): array {
        $data = json_decode((string) $json, true, 8);
        return is_array($data) ? $data : [];
    }
}

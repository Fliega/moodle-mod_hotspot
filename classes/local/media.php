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
 * Files that pins are placed on.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class media {
    /** @var string[] File areas by side */
    public const AREAS = ['primary' => 'media', 'secondary' => 'media2'];

    /** @var string[] Kinds that can stand beside another file */
    public const COMPARABLE = ['image', 'pdf', 'code'];

    /** @var int Largest source file in bytes */
    public const MAX_CODE = 512000;

    /** @var int Longest source file in lines */
    public const MAX_LINES = 5000;

    /** @var string[] Languages of the highlighting by file extension */
    public const LANGUAGES = [
        'c' => 'c', 'h' => 'c', 'cpp' => 'c', 'cc' => 'c', 'hpp' => 'c', 'cs' => 'c', 'java' => 'c', 'kt' => 'c',
        'swift' => 'c', 'go' => 'c', 'rs' => 'c', 'scala' => 'c', 'dart' => 'c', 'js' => 'c', 'mjs' => 'c', 'jsx' => 'c',
        'ts' => 'c', 'tsx' => 'c', 'php' => 'php', 'css' => 'css', 'scss' => 'css', 'py' => 'script', 'rb' => 'script',
        'r' => 'script', 'jl' => 'script', 'sh' => 'script', 'bash' => 'script', 'pl' => 'script', 'yml' => 'script',
        'yaml' => 'script', 'toml' => 'script', 'ini' => 'script', 'm' => 'matlab', 'sql' => 'sql', 'lua' => 'sql',
        'hs' => 'sql', 'html' => 'markup', 'htm' => 'markup', 'xml' => 'markup', 'json' => 'c', 'txt' => 'text',
        'md' => 'text', 'csv' => 'text', 'log' => 'text', 'tex' => 'matlab', 'asm' => 'text', 's' => 'text', 'f90' => 'text',
        'vhd' => 'sql', 'v' => 'c',
    ];

    /** @var string[] Images that every browser shows */
    private const IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml', 'image/avif'];

    /**
     * Whether a file outside of Moodle is an image that can carry pins. Its name and its content have to say so.
     *
     * @param string $path
     * @return bool
     */
    public static function is_image(string $path): bool {
        return in_array(mimeinfo('type', basename($path)), self::IMAGES, true)
            && str_starts_with((string) mime_content_type($path), 'image/');
    }

    /**
     * Kind of a file.
     *
     * @param \stored_file $file
     * @return string|null Null if it cannot be used
     */
    public static function detect(\stored_file $file): ?string {
        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (isset(self::LANGUAGES[$extension])) {
            return $file->get_filesize() <= self::MAX_CODE ? 'code' : null;
        }
        $mimetype = (string) $file->get_mimetype();
        return match (true) {
            in_array($mimetype, self::IMAGES, true) => 'image',
            $mimetype === 'application/pdf' => 'pdf',
            str_starts_with($mimetype, 'video/') => 'video',
            str_starts_with($mimetype, 'audio/') => 'audio',
            default => null,
        };
    }

    /**
     * File in an area of the activity.
     *
     * @param int $contextid
     * @param string $area
     * @return \stored_file|null
     */
    public static function file(int $contextid, string $area): ?\stored_file {
        $files = get_file_storage()->get_area_files($contextid, 'mod_hotspot', $area, 0, 'id', false, 0, 0, 1);
        return reset($files) ?: null;
    }

    /**
     * Address of a file. It changes with the content, so browsers do not show an old one.
     *
     * @param \stored_file $file
     * @return \core\url
     */
    public static function url(\stored_file $file): \core\url {
        $url = \core\url::make_pluginfile_url(
            $file->get_contextid(),
            'mod_hotspot',
            $file->get_filearea(),
            0,
            $file->get_filepath(),
            $file->get_filename()
        );
        $url->param('rev', substr($file->get_contenthash(), 0, 10));
        return $url;
    }

    /**
     * What the viewer needs to know about the file of one side.
     *
     * @param activity $activity
     * @param string $side
     * @return array|null Null without a file
     */
    public static function export(activity $activity, string $side): ?array {
        $file = self::file($activity->context->id, self::AREAS[$side]);
        if (!$file) {
            return null;
        }
        $type = self::detect($file) ?? '';
        $captions = $type === 'video' ? self::file($activity->context->id, 'captions') : null;
        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        return [
            'type' => $type,
            'side' => $side,
            'name' => $file->get_filename(),
            'url' => self::url($file)->out(false),
            'captions' => $captions ? self::url($captions)->out(false) : '',
            'language' => $type === 'code' ? self::LANGUAGES[$extension] : '',
            'lines' => $type === 'code' ? self::lines($file) : [],
        ];
    }

    /**
     * Lines of a source file.
     *
     * @param \stored_file $file
     * @return string[]
     */
    public static function lines(\stored_file $file): array {
        $content = $file->get_content();
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        // Signs that cannot be shown would break the answer of the web service.
        $content = preg_replace('/^\x{FEFF}|[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $content);
        $lines = preg_split('/\r\n|\r|\n/', rtrim($content));
        return array_slice($lines, 0, self::MAX_LINES);
    }

    /**
     * Whether two files can be shown together: two of a kind to compare, or a recording with the material it is about.
     *
     * @param string|null $first
     * @param string|null $second
     * @return bool
     */
    public static function fits(?string $first, ?string $second): bool {
        return in_array($second, self::COMPARABLE, true) && ($first === $second || in_array($first, ['video', 'audio'], true));
    }

    /**
     * Stores the kind of the files, and leaves the second one out when it does not fit.
     *
     * @param int $id Activity
     * @param int $contextid
     */
    public static function refresh(int $id, int $contextid): void {
        global $DB;
        $primary = self::file($contextid, 'media');
        $secondary = self::file($contextid, 'media2');
        $type = $primary ? self::detect($primary) : null;
        $second = $secondary ? self::detect($secondary) : null;
        $fits = self::fits($type, $second);
        $DB->update_record('hotspot', [
            'id' => $id,
            'mediatype' => $type,
            'mediatype2' => $fits ? $second : null,
            'diffenabled' => (int) $fits,
        ]);
    }
}

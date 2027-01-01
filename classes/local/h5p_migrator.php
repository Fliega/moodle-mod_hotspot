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
 * Turns a package of the type H5P.ImageHotspots into an activity with pins.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p_migrator {
    /** @var string */
    public const LIBRARY = 'H5P.ImageHotspots';

    /** @var int Largest size of all files in a package */
    private const MAX_SIZE = 268435456;

    /** @var int Most files in a package */
    private const MAX_FILES = 5000;

    /** @var int Largest description in bytes */
    private const MAX_JSON = 2097152;

    /** @var string Folder with the unpacked package */
    private readonly string $folder;

    /** @var array Content of the package */
    private readonly array $content;

    /** @var string Title of the package */
    public readonly string $title;

    /**
     * Unpacks a package.
     *
     * @param \stored_file $package
     */
    public function __construct(\stored_file $package) {
        $packer = get_file_packer('application/zip');
        $files = $package->list_files($packer);
        if (!$files || count($files) > self::MAX_FILES || array_sum(array_column($files, 'size')) > self::MAX_SIZE) {
            throw new \moodle_exception('error_h5p', 'mod_hotspot');
        }
        $this->folder = realpath(make_request_directory());
        $package->extract_to_pathname($packer, $this->folder);
        $main = $this->read('h5p.json');
        if (($main['mainLibrary'] ?? '') !== self::LIBRARY) {
            throw new \moodle_exception('error_h5ptype', 'mod_hotspot');
        }
        $this->content = $this->read('content/content.json');
        $title = is_string($main['title'] ?? null) ? html_entity_decode($main['title'], ENT_QUOTES | ENT_HTML5) : '';
        $this->title = text::limit($title, 200) ?: get_string('modulename', 'mod_hotspot');
    }

    /**
     * Reads a description.
     *
     * @param string $name
     * @return array
     */
    private function read(string $name): array {
        $path = $this->path($name);
        $data = $path && filesize($path) <= self::MAX_JSON ? json_decode(file_get_contents($path), true, 64) : null;
        if (!is_array($data)) {
            throw new \moodle_exception('error_h5p', 'mod_hotspot');
        }
        return $data;
    }

    /**
     * File of the package. Names that lead out of its folder are refused.
     *
     * @param mixed $name
     * @return string|null
     */
    private function path(mixed $name): ?string {
        $path = is_string($name) ? realpath($this->folder . '/' . $name) : false;
        return $path && is_file($path) && str_starts_with($path, $this->folder . '/') ? $path : null;
    }

    /**
     * Adds an activity to a course.
     *
     * @param \stdClass $course
     * @param int $section Number of the section
     * @param bool $visible
     * @return activity
     */
    public function create(\stdClass $course, int $section, bool $visible = true): activity {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/modlib.php');
        $image = $this->path('content/' . ($this->content['image']['path'] ?? ''));
        if (!$image || !media::is_image($image)) {
            throw new \moodle_exception('error_h5pimage', 'mod_hotspot');
        }
        $info = (object) [
            'modulename' => 'hotspot',
            'module' => $DB->get_field('modules', 'id', ['name' => 'hotspot'], MUST_EXIST),
            'course' => $course->id,
            'section' => $section,
            'visible' => (int) $visible,
            'visibleoncoursepage' => 1,
            'cmidnumber' => '',
            'groupmode' => $course->groupmode,
            'groupingid' => 0,
            'name' => $this->title,
            'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'media' => $this->draft($image),
            'defaultmode' => 'explore',
            'allowselftest' => 1,
            'allowstudentpins' => 1,
            'completionpins' => 0,
            'seminarprompt' => '',
        ];
        $info = add_moduleinfo($info, $course);
        $activity = activity::from_cmid((int) $info->coursemodule);
        try {
            $this->add_pins($activity);
        } catch (\Throwable $e) {
            // The page reports the package as left out, so no half of it may stay in the course.
            $actions = \core_courseformat\formatactions::cm($course);
            if (method_exists($actions, 'delete')) {
                $actions->delete((int) $activity->cm->id);
            } else {
                course_delete_module($activity->cm->id);
            }
            throw $e;
        }
        return $activity;
    }

    /**
     * Puts a file into the draft area of the current person.
     *
     * @param string $path
     * @return int Id of the draft area
     */
    private function draft(string $path): int {
        global $CFG, $USER;
        require_once($CFG->libdir . '/filelib.php');
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => clean_param(basename($path), PARAM_FILE),
            'userid' => $USER->id,
        ], $path);
        return $draftid;
    }

    /**
     * Adds a pin for each hotspot.
     *
     * @param activity $activity
     */
    private function add_pins(activity $activity): void {
        global $DB;
        $pins = new pins($activity);
        $layers = layers::all($activity->id);
        $layer = reset($layers);
        $color = $this->content['color'] ?? '';
        if (is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            layers::save($activity->id, (int) $layer->id, $layer->name, $color, true);
        }
        $hotspots = is_array($this->content['hotspots'] ?? null) ? array_slice($this->content['hotspots'], 0, pins::MAX) : [];
        foreach (array_values($hotspots) as $index => $hotspot) {
            $header = is_string($hotspot['header'] ?? null) ? html_entity_decode($hotspot['header'], ENT_QUOTES | ENT_HTML5) : '';
            $position = is_array($hotspot['position'] ?? null) ? $hotspot['position'] : [];
            $pin = $pins->save(0, [
                'shape' => 'point',
                'geometry' => [
                    'x' => is_numeric($position['x'] ?? null) ? $position['x'] / 100 : 0.5,
                    'y' => is_numeric($position['y'] ?? null) ? $position['y'] / 100 : 0.5,
                ],
                'title' => trim($header) !== '' ? $header : get_string('pinnumber', 'mod_hotspot', $index + 1),
                'layerid' => $layer->id,
                'intour' => true,
            ]);
            $html = '';
            foreach (is_array($hotspot['content'] ?? null) ? $hotspot['content'] : [] as $part) {
                $html .= is_array($part) ? $this->part($part, $activity, (int) $pin->id) : '';
            }
            $DB->set_field('hotspot_pins', 'content', $html, ['id' => $pin->id]);
        }
    }

    /**
     * Text, picture or video of a hotspot as HTML.
     *
     * @param array $part
     * @param activity $activity
     * @param int $pinid
     * @return string
     */
    private function part(array $part, activity $activity, int $pinid): string {
        $library = is_string($part['library'] ?? null) ? strtok($part['library'], ' ') : '';
        $params = is_array($part['params'] ?? null) ? $part['params'] : [];
        if ($library === 'H5P.Image') {
            $name = $this->store($params['file']['path'] ?? null, $activity, $pinid);
            $alt = is_string($params['alt'] ?? null) ? html_entity_decode($params['alt'], ENT_QUOTES | ENT_HTML5) : '';
            return $name === null ? '' : \core\output\html_writer::tag('p', \core\output\html_writer::empty_tag('img', [
                'src' => '@@PLUGINFILE@@/' . rawurlencode($name),
                'alt' => $alt,
                'class' => 'img-fluid',
            ]));
        }
        if ($library === 'H5P.Video') {
            return $this->video($params, $activity, $pinid);
        }
        return is_string($params['text'] ?? null) ? clean_text($params['text'], FORMAT_HTML) : '';
    }

    /**
     * Link to a video. Moodle shows it in a player.
     *
     * @param array $params
     * @param activity $activity
     * @param int $pinid
     * @return string
     */
    private function video(array $params, activity $activity, int $pinid): string {
        $path = $params['sources'][0]['path'] ?? null;
        if (!is_string($path)) {
            return '';
        }
        if (preg_match('~^https?://~i', $path)) {
            $url = clean_param($path, PARAM_URL);
            $label = $url;
        } else {
            $label = $this->store($path, $activity, $pinid);
            $url = $label === null ? '' : '@@PLUGINFILE@@/' . rawurlencode($label);
        }
        return $url === '' ? '' : \core\output\html_writer::tag('p', \core\output\html_writer::link($url, s($label)));
    }

    /**
     * Stores a picture or video of the package with a pin.
     *
     * @param mixed $name
     * @param activity $activity
     * @param int $pinid
     * @return string|null Name, null if it cannot be used
     */
    private function store(mixed $name, activity $activity, int $pinid): ?string {
        global $USER;
        $path = is_string($name) ? $this->path('content/' . $name) : null;
        if (!$path || !preg_match('~^(image|video|audio)/~', mime_content_type($path))) {
            return null;
        }
        $filename = clean_param(basename($path), PARAM_FILE);
        $record = [
            'contextid' => $activity->context->id,
            'component' => 'mod_hotspot',
            'filearea' => 'content',
            'itemid' => $pinid,
            'filepath' => '/',
            'filename' => $filename,
            'userid' => $USER->id,
        ];
        $fs = get_file_storage();
        if (!$fs->file_exists($activity->context->id, 'mod_hotspot', 'content', $pinid, '/', $filename)) {
            $fs->create_file_from_pathname($record, $path);
        }
        return $filename;
    }

    /**
     * Packages of activities in a course that the current person may read.
     *
     * @param \stdClass $course
     * @return \stored_file[] By course module
     */
    public static function candidates(\stdClass $course): array {
        $candidates = [];
        foreach (get_fast_modinfo($course)->get_instances_of('h5pactivity') as $cm) {
            $context = \core\context\module::instance($cm->id);
            if (!$cm->uservisible || !has_capability('moodle/course:manageactivities', $context)) {
                continue;
            }
            $files = get_file_storage()->get_area_files($context->id, 'mod_h5pactivity', 'package', 0, 'id', false, 0, 0, 1);
            $file = reset($files);
            if ($file && self::is_hotspot_package($file)) {
                $candidates[(int) $cm->id] = $file;
            }
        }
        return $candidates;
    }

    /**
     * Whether a package has the right type. Only its description is read.
     *
     * @param \stored_file $file
     * @return bool
     */
    private static function is_hotspot_package(\stored_file $file): bool {
        $path = make_request_directory() . '/package.h5p';
        $file->copy_content_to($path);
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        $json = $zip->getFromName('h5p.json', self::MAX_JSON);
        $zip->close();
        return (text::decode((string) $json)['mainLibrary'] ?? '') === self::LIBRARY;
    }
}

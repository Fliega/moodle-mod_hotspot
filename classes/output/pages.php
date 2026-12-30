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

namespace mod_hotspot\output;

use mod_hotspot\local\activity;
use mod_hotspot\local\analytics;
use mod_hotspot\local\geometry_engine;
use mod_hotspot\local\notes;
use mod_hotspot\local\pins;
use mod_hotspot\local\progress;
use mod_hotspot\local\text;

/**
 * Data for the templates of the pages.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pages {
    /**
     * Data for the script of a page.
     *
     * @param activity $activity
     * @return array
     */
    private static function config(activity $activity): array {
        return [
            'cmid' => (int) $activity->cm->id,
            'contextid' => $activity->context->id,
            'pdfjs' => (new \core\url('/mod/hotspot/thirdparty/pdfjs/'))->out(false),
            'viewurl' => $activity->url()->out(false),
        ];
    }

    /**
     * Viewer.
     *
     * @param activity $activity
     * @return array
     */
    public static function viewer(activity $activity): array {
        $manages = $activity->can('managepins');
        $record = $activity->record;
        return self::config($activity) + [
            'manages' => $manages,
            'workspaceurl' => $activity->url('workspace')->out(false),
            'sheeturl' => $activity->shows_pins() ? $activity->url('export')->out(false) : '',
            'hasmedia' => (bool) $record->mediatype,
            'settingsurl' => (new \core\url('/course/modedit.php', ['update' => $activity->cm->id]))->out(false),
            'needspins' => $manages && $record->mediatype && !(new pins($activity))->all(),
        ];
    }

    /**
     * Studio.
     *
     * @param activity $activity
     * @return array
     */
    public static function workspace(activity $activity): array {
        $types = [$activity->record->mediatype];
        if ($activity->record->diffenabled) {
            $types[] = $activity->record->mediatype2;
        }
        $shapes = array_unique(array_merge(...array_map([geometry_engine::class, 'shapes'], $types)));
        return self::viewer($activity) + [
            'questionsurl' => $activity->url('questions')->out(false),
            'shapes' => array_values(array_map(fn(string $shape): array => [
                'shape' => $shape,
                'label' => get_string('shape_' . $shape, 'mod_hotspot'),
            ], $shapes)),
        ];
    }

    /**
     * Report.
     *
     * @param activity $activity
     * @param int $viewerid
     * @param int $groupid
     * @return array
     */
    public static function report(activity $activity, int $viewerid, int $groupid): array {
        $analytics = new analytics($activity, $viewerid, $groupid);
        $rows = $analytics->rows();
        $heat = array_map(fn(array $row): array => ['id' => $row['id'], 'percent' => $row['percent']], $rows);
        return self::config($activity) + [
            'learners' => $analytics->learners(),
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'haspages' => $activity->record->mediatype === 'pdf',
            'heat' => json_encode($heat, JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * Study sheet: pins of the teacher that are open to a person, and the own notes.
     *
     * @param activity $activity
     * @param int $userid
     * @return array
     */
    public static function sheet(activity $activity, int $userid): array {
        $progress = new progress($activity, $userid);
        $passed = $progress->pins(progress::PASSED);
        $rows = [];
        foreach ((new pins($activity))->all() as $id => $pin) {
            $locked = $pin->microcheck && !isset($passed[$id]) && !$activity->can('managepins');
            $rows[] = self::place($pin, $activity) + [
                'title' => text::plain($pin->title, $activity->context),
                'locked' => $locked,
                'content' => $locked ? '' : pins::content($pin, $activity),
                'badge' => $pin->badge ? get_string('badge_' . $pin->badge, 'mod_hotspot') : '',
            ];
        }
        $own = [];
        foreach ($activity->is_learner() ? (new notes($activity, $userid))->all() : [] as $note) {
            $own[] = self::place($note, $activity) + [
                'title' => $note->title,
                'note' => $note->content,
                'badge' => $note->confidence ? get_string('confidence_' . $note->confidence, 'mod_hotspot') : '',
            ];
        }
        return self::config($activity) + [
            'name' => text::plain($activity->record->name, $activity->context),
            'course' => text::plain($activity->cm->get_course()->fullname, $activity->context),
            'date' => userdate(activity::now(), get_string('strftimedate', 'langconfig')),
            'pins' => $rows,
            'haspins' => (bool) $rows,
            'notes' => $own,
            'hasnotes' => (bool) $own,
        ];
    }

    /**
     * Place of a pin for its picture, and in words.
     *
     * @param \stdClass $pin
     * @param activity $activity
     * @return array
     */
    private static function place(\stdClass $pin, activity $activity): array {
        $type = $pin->side === 'secondary' ? $activity->record->mediatype2 : $activity->record->mediatype;
        $where = '';
        if ($type === 'pdf') {
            $where = get_string('pagenumber', 'mod_hotspot', $pin->pagenum);
        } else if ($type === 'code') {
            $lines = text::decode($pin->geometry);
            $where = get_string($lines['start'] === $lines['end'] ? 'linenumber' : 'linerange', 'mod_hotspot', $lines);
        } else if (in_array($type, ['video', 'audio'], true)) {
            $where = self::clock((float) $pin->timestart);
        }
        return [
            'id' => (int) $pin->id,
            'where' => $where,
            'side' => $pin->side,
            'shape' => $pin->shape,
            'geometry' => $pin->geometry,
            'pagenum' => (int) $pin->pagenum,
            'timestart' => (float) $pin->timestart,
            'haspicture' => in_array($type, ['image', 'pdf', 'code', 'video'], true),
        ];
    }

    /**
     * Time such as 3:45.
     *
     * @param float $seconds
     * @return string
     */
    private static function clock(float $seconds): string {
        return sprintf('%d:%02d', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }
}

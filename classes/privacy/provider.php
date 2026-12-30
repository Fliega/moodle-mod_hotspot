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

namespace mod_hotspot\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_hotspot\local\activity;

/**
 * Personal data: private pins, answers in seminars and what learners did with pins.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Tables with a person */
    private const TABLES = ['hotspot_pins', 'hotspot_telemetry'];

    /**
     * Data that is stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'hotspot_pins' => ['userid', 'seminar', 'geometry', 'title', 'content', 'confidence', 'timecreated'],
            'hotspot_telemetry' => ['userid', 'pinid', 'status', 'attempts', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $texts = [];
            foreach ($fields as $field) {
                $texts[$field] = 'privacy:metadata:' . $table . ':' . $field;
            }
            $collection->add_database_table($table, $texts, 'privacy:metadata:' . $table);
        }
        return $collection;
    }

    /**
     * Contexts with data of a person.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::TABLES as $table) {
            $list->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'hotspot'
                   JOIN {{$table}} t ON t.hotspotid = cm.instance
                  WHERE t.userid = :userid",
                ['level' => CONTEXT_MODULE, 'userid' => $userid]
            );
        }
        return $list;
    }

    /**
     * People with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $id = self::instance($userlist->get_context());
        foreach ($id ? self::TABLES : [] as $table) {
            $sql = "SELECT userid FROM {{$table}} WHERE hotspotid = :id AND userid > 0";
            $userlist->add_from_sql('userid', $sql, ['id' => $id]);
        }
    }

    /**
     * Activity of a context.
     *
     * @param \context $context
     * @return int 0 if it is another context
     */
    private static function instance(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('hotspot', $context->instanceid) : false;
        return $cm ? (int) $cm->instance : 0;
    }

    /**
     * Exports the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $id = self::instance($context);
            if (!$id) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            $rows = $DB->get_records('hotspot_pins', ['hotspotid' => $id, 'userid' => $user->id], 'id');
            $data->pins = array_values(array_map(fn(\stdClass $row): array => [
                'seminar' => transform::yesno($row->seminar),
                'title' => $row->title,
                'note' => $row->content,
                'mark' => $row->confidence,
                'page' => $row->pagenum,
                'place' => $row->geometry,
                'timecreated' => transform::datetime($row->timecreated),
            ], $rows));
            $rows = $DB->get_records_sql(
                'SELECT t.id, p.title, t.status, t.attempts, t.timemodified
                   FROM {hotspot_telemetry} t
                   JOIN {hotspot_pins} p ON p.id = t.pinid
                  WHERE t.hotspotid = ? AND t.userid = ?
               ORDER BY t.id',
                [$id, $user->id]
            );
            $data->actions = array_values(array_map(fn(\stdClass $row): array => [
                'pin' => $row->title,
                'action' => get_string('status_' . $row->status, 'mod_hotspot'),
                'attempts' => $row->attempts,
                'time' => transform::datetime($row->timemodified),
            ], $rows));
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);
        }
    }

    /**
     * Deletes the data of everybody in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        $id = self::instance($context);
        if ($id) {
            activity::delete_user_data($id);
        }
    }

    /**
     * Deletes the data of one person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            $id = self::instance($context);
            if ($id) {
                activity::delete_user_data($id, (int) $contextlist->get_user()->id);
            }
        }
    }

    /**
     * Deletes the data of several people.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $id = self::instance($userlist->get_context());
        foreach ($id ? $userlist->get_userids() : [] as $userid) {
            activity::delete_user_data($id, (int) $userid);
        }
    }
}

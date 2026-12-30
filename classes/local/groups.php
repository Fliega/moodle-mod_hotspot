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
 * Whose data a person may see. With separate groups this is limited to the own groups, and no group means nobody.
 *
 * @package    mod_hotspot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class groups {
    /**
     * Groups a person may look into.
     *
     * @param activity $activity
     * @param int $userid
     * @return int[]|null Null without a limit
     */
    public static function allowed(activity $activity, int $userid): ?array {
        $separate = groups_get_activity_groupmode($activity->cm) == SEPARATEGROUPS;
        if (!$separate || has_capability('moodle/site:accessallgroups', $activity->context, $userid)) {
            return null;
        }
        $groups = groups_get_all_groups($activity->cm->course, $userid, $activity->cm->groupingid, 'g.id', false, true);
        return array_map('intval', array_keys($groups));
    }

    /**
     * SQL for the learners a person may see.
     *
     * @param activity $activity
     * @param int $viewerid
     * @param int $groupid Only this group, 0 for all that are allowed
     * @return array SQL that returns ids, and its parameters
     */
    public static function learners_sql(activity $activity, int $viewerid, int $groupid = 0): array {
        $groups = self::allowed($activity, $viewerid);
        if ($groupid) {
            $groups = $groups === null || in_array($groupid, $groups, true) ? [$groupid] : [];
        }
        [$sql, $params] = get_enrolled_sql($activity->context, 'mod/hotspot:participate', $groups ?? 0, true);
        // An empty list means "no limit" to the function above.
        return $groups === [] ? ["SELECT id FROM {user} WHERE 1 = 0", []] : [$sql, $params];
    }
}

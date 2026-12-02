<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace quizaccess_examproctor\local;

/**
 * Group access for the proctoring report and images, as the core quiz reports apply it.
 *
 * In separate groups mode a viewer without moodle/site:accessallgroups sees only learners in the groups they may
 * access in this activity. A group chosen in the group menu narrows the report in any group mode.
 *
 * @package    quizaccess_examproctor
 * @copyright  2026 32Mins Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_access {
    /**
     * Whether the viewer is limited to some groups in this activity (separate groups, no access to all groups).
     *
     * @param \cm_info|\stdClass $cm
     * @param \context_module $context
     * @param int $viewerid 0 = current user
     * @return bool
     */
    public static function is_restricted($cm, \context_module $context, int $viewerid = 0): bool {
        return groups_get_activity_groupmode($cm) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', $context, $viewerid ?: null);
    }

    /**
     * Ids of the groups whose learners the viewer may see, or null when there is no limit.
     *
     * @param \cm_info|\stdClass $cm
     * @param \context_module $context
     * @param int $groupid group chosen in the group menu (0 = all the viewer may see)
     * @param int $viewerid 0 = current user
     * @return int[]|null
     */
    public static function visible_groupids($cm, \context_module $context, int $groupid = 0, int $viewerid = 0): ?array {
        $restricted = self::is_restricted($cm, $context, $viewerid);
        $allowed = $restricted ? array_map('intval', array_keys(groups_get_activity_allowed_groups($cm, $viewerid))) : null;
        if ($groupid > 0) {
            // A restricted viewer may only pick one of their own groups.
            return ($allowed === null || in_array($groupid, $allowed, true)) ? [$groupid] : [];
        }
        return $allowed;
    }

    /**
     * SQL to add to a WHERE clause that limits a user id column to the visible groups.
     *
     * @param \cm_info|\stdClass $cm
     * @param \context_module $context
     * @param string $useridfield for example 'a.userid'
     * @param int $groupid group chosen in the group menu (0 = all the viewer may see)
     * @return array [sql starting with ' AND ' or '', params]
     */
    public static function where_sql($cm, \context_module $context, string $useridfield, int $groupid = 0): array {
        global $DB;
        $groupids = self::visible_groupids($cm, $context, $groupid);
        if ($groupids === null) {
            return ['', []];
        }
        if (!$groupids) {
            return [' AND 1 = 0', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'epgrp');
        return [" AND $useridfield IN (SELECT epgm.userid FROM {groups_members} epgm WHERE epgm.groupid $insql)", $params];
    }

    /**
     * Whether the viewer may see the proctoring data of one learner.
     *
     * @param \cm_info|\stdClass $cm
     * @param \context_module $context
     * @param int $userid the learner
     * @param int $viewerid 0 = current user
     * @return bool
     */
    public static function can_view_user($cm, \context_module $context, int $userid, int $viewerid = 0): bool {
        $groupids = self::visible_groupids($cm, $context, 0, $viewerid);
        if ($groupids === null) {
            return true;
        }
        $usergroups = array_map('intval', array_keys(groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id')));
        return (bool) array_intersect($groupids, $usergroups);
    }
}

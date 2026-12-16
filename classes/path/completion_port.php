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

/**
 * What a path reads and writes of a course's completion.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * Course completion facts and writes, behind one seam.
 */
interface completion_port {
    /**
     * One health line's facts: site and course switches, activity counts, lock, hand-made rule.
     *
     * @param int $courseid Course id
     * @return array{siteenabled: bool, enabled: bool, activities: int, markable: int, locked: bool, custom: bool}
     */
    public function health(int $courseid): array;

    /**
     * Activities that can count, in course order.
     *
     * @param int $courseid Course id
     * @return array[] Each: id, name, modname, icon, tracked
     */
    public function activities(int $courseid): array;

    /**
     * Course fields a path sets.
     *
     * @param int $courseid Course id
     * @return array{enablecompletion: int, startdate: int, enddate: int}
     */
    public function fields(int $courseid): array;

    /**
     * Sets course fields.
     *
     * @param int $courseid Course id
     * @param array $fields Field => value
     */
    public function write_fields(int $courseid, array $fields): void;

    /**
     * An activity's completion tracking (0 none, 1 manual, 2 automatic).
     *
     * @param int $cmid Course module id
     * @return int
     */
    public function cm_completion(int $cmid): int;

    /**
     * Sets an activity's completion tracking.
     *
     * @param int $cmid Course module id
     * @param int $completion Tracking
     */
    public function write_cm_completion(int $cmid, int $completion): void;

    /**
     * The course's completion criteria; null when there are none.
     *
     * @param int $courseid Course id
     * @return array|null {activities: int[], aggregation: int, activityaggregation: int, other: string[]}
     */
    public function criteria(int $courseid): ?array;

    /**
     * Replaces the course's criteria with activity criteria, or removes them; refused when locked.
     *
     * @param int $courseid Course id
     * @param array|null $criteria Criteria with no other types, or null
     */
    public function write_criteria(int $courseid, ?array $criteria): void;
}

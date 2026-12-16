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
     * One health line's facts: site and course switches, activity counts, whether the course has completion criteria.
     *
     * @param int $courseid Course id
     * @return array{siteenabled: bool, enabled: bool, activities: int, markable: int, criteria: bool, url: string}
     */
    public function health(int $courseid): array;

    /**
     * Activities in course order, each with its completion conditions in Moodle's words.
     *
     * @param int $courseid Course id
     * @return array[] Each: id, name, modname, icon, tracked, conditions, url
     */
    public function activities(int $courseid): array;

    /**
     * Activities with completion conditions, in course order; cheaper than activities().
     *
     * @param int $courseid Course id
     * @return int[] Course module ids
     */
    public function tracked(int $courseid): array;

    /**
     * Course dates a path sets.
     *
     * @param int $courseid Course id
     * @return array{startdate: int, enddate: int}
     */
    public function fields(int $courseid): array;

    /**
     * Sets course dates.
     *
     * @param int $courseid Course id
     * @param array $fields Field => value
     */
    public function write_fields(int $courseid, array $fields): void;

    /**
     * Whether Moodle has the course complete for a user.
     *
     * @param int $courseid Course id
     * @param int $userid User id
     * @return bool
     */
    public function course_done(int $courseid, int $userid): bool;

    /**
     * Whether Moodle has an activity complete for a user, as course completion counts it.
     *
     * @param int $courseid Course id
     * @param int $cmid Course module id
     * @param int $userid User id
     * @return bool
     */
    public function cm_done(int $courseid, int $cmid, int $userid): bool;
}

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
 * What the availability reader and writer need to know about a course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

/**
 * Course facts the reader and writer look up: activities, grade items, tracked activities per section.
 */
interface lookup {
    /**
     * Whether an activity exists in the course.
     *
     * @param int $cmid Course module id
     * @return bool
     */
    public function cm_exists(int $cmid): bool;

    /**
     * The activity owning a grade item, or null.
     *
     * @param int $gradeitemid Grade item id
     * @return int|null
     */
    public function cm_for_gradeitem(int $gradeitemid): ?int;

    /**
     * The main grade item of an activity, or null.
     *
     * @param int $cmid Course module id
     * @return int|null
     */
    public function gradeitem_for_cm(int $cmid): ?int;

    /**
     * Activities with completion on, per section id, in course order.
     *
     * @return array<int, int[]>
     */
    public function tracked_by_section(): array;

    /**
     * Course start date.
     *
     * @return int
     */
    public function course_start(): int;
}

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
 * Who is in a path's courses.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * Cohort enrolments a path reads and writes.
 */
interface enrolment_port {
    /**
     * Whether a cohort can be enrolled at all on this site.
     *
     * @return bool
     */
    public function available(): bool;

    /**
     * Cohort enrolment instances of a course.
     *
     * @param int $courseid Course id
     * @return array<int, int> Instance id by cohort id
     */
    public function cohorts(int $courseid): array;

    /**
     * Adds a cohort enrolment and enrols its members now.
     *
     * @param int $courseid Course id
     * @param int $cohortid Cohort id
     * @return int Instance id
     */
    public function add(int $courseid, int $cohortid): int;

    /**
     * Removes one enrolment instance and its enrolments.
     *
     * @param int $instanceid Instance id
     */
    public function remove(int $instanceid): void;

    /**
     * A cohort's name, empty when it is gone.
     *
     * @param int $cohortid Cohort id
     * @return string
     */
    public function cohort_name(int $cohortid): string;

    /**
     * Names the cohort a path will create when it is saved.
     *
     * @param string $name Its name, the path's name
     */
    public function name_pending(string $name): void;
}

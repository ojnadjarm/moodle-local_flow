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
 * How entry to a path's courses is held back.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\model\step;

/**
 * A course-access policy: what it writes and whether Moodle enforces a course's order for a user.
 */
interface course_gate {
    /**
     * Policy name stored on the path.
     *
     * @return string
     */
    public function policy(): string;

    /**
     * Whether the policy holds a course step back until the courses before it are finished.
     *
     * @param step $step Course step
     * @return bool
     */
    public function locks(step $step): bool;

    /**
     * Wanted writes that make Moodle enforce the path's order, or remove the path's lock.
     *
     * @param flow $path Path
     * @return array[] Wants for the planner
     */
    public function plan(flow $path): array;

    /**
     * Whether Moodle holds the user back from a course step.
     *
     * @param flow $path Path
     * @param step $step Course step
     * @param int $userid User id
     * @return bool
     */
    public function enforced(flow $path, step $step, int $userid): bool;
}

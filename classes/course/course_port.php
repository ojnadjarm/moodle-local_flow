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
 * What the flow services need from one course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\course;

use local_flow\availability\lookup;

/**
 * Sections and activities of a course with their current availability, and the one way to write it.
 */
interface course_port extends lookup {
    /**
     * Course id.
     *
     * @return int
     */
    public function courseid(): int;

    /**
     * Sections and activities in course order.
     *
     * @return array[] Each: key, kind, id, name, sectionid, number, modname, icon, visible, tracked, graded, json, hash
     */
    public function targets(): array;

    /**
     * The availability JSON stored now, read fresh.
     *
     * @param string $key Target key, section:ID or cm:ID
     * @return string|null
     */
    public function current(string $key): ?string;

    /**
     * Writes a target's availability and refreshes core caches and events.
     *
     * @param string $key Target key
     * @param string|null $json Core JSON, null to clear
     */
    public function write(string $key, ?string $json): void;
}

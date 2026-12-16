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
 * The course-access policies a path can take.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * Off, Hidden or Not enrolled: policy name to strategy.
 */
final class gates {
    /** @var string Policy of a new path. */
    public const DEFAULT = lock_gate::HIDDEN;

    /** @var string[] Known policies. */
    public const POLICIES = [open_gate::POLICY, lock_gate::HIDDEN, lock_gate::ENROL];

    /**
     * The strategy of a policy; unknown names are Off.
     *
     * @param string $policy Policy name
     * @return course_gate
     */
    public static function of(string $policy): course_gate {
        return in_array($policy, [lock_gate::HIDDEN, lock_gate::ENROL], true) ? new lock_gate($policy) : new open_gate();
    }
}

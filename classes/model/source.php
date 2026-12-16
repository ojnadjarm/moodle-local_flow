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
 * Source of an after gate.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\model;

/**
 * What an after gate waits for: an activity, a section, a course or the previous activity.
 */
final class source {
    /** @var string An activity. */
    public const CM = 'cm';
    /** @var string A whole section. */
    public const SECTION = 'section';
    /** @var string A course in a path. */
    public const COURSE = 'course';
    /** @var string The previous activity on the course page. */
    public const PREVIOUS = 'previous';

    /**
     * Builds a source.
     *
     * @param string $kind One of the kind constants
     * @param int $id Instance id (0 for previous, or a missing activity)
     */
    public function __construct(
        /** @var string Kind. */
        public readonly string $kind,
        /** @var int Instance id. */
        public readonly int $id,
    ) {
        if (!in_array($kind, [self::CM, self::SECTION, self::COURSE, self::PREVIOUS], true)) {
            throw new \InvalidArgumentException('Unknown source kind ' . $kind);
        }
    }

    /**
     * Key shared with the step this source points at.
     *
     * @return string
     */
    public function key(): string {
        return $this->kind . ':' . $this->id;
    }
}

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
 * In-memory course facts.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

/**
 * A lookup built from arrays, for tests and for callers that already hold the facts.
 */
final class array_lookup implements lookup {
    /**
     * Builds the lookup.
     *
     * @param int[] $cmids Activities in the course
     * @param array<int, int> $gradeitems Grade item id => course module id
     * @param array<int, int[]> $tracked Section id => tracked course module ids
     * @param int $start Course start date
     */
    public function __construct(
        /** @var int[] Activities. */
        private readonly array $cmids = [],
        /** @var array<int, int> Grade items. */
        private readonly array $gradeitems = [],
        /** @var array<int, int[]> Tracked activities per section. */
        private readonly array $tracked = [],
        /** @var int Course start. */
        private readonly int $start = 0,
    ) {
    }

    #[\Override]
    public function cm_exists(int $cmid): bool {
        return in_array($cmid, $this->cmids, true);
    }

    #[\Override]
    public function cm_for_gradeitem(int $gradeitemid): ?int {
        return $this->gradeitems[$gradeitemid] ?? null;
    }

    #[\Override]
    public function gradeitem_for_cm(int $cmid): ?int {
        $found = array_search($cmid, $this->gradeitems, true);
        return $found === false ? null : (int) $found;
    }

    #[\Override]
    public function tracked_by_section(): array {
        return $this->tracked;
    }

    #[\Override]
    public function course_start(): int {
        return $this->start;
    }
}

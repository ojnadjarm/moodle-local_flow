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
 * A course seen as if some activities already had completion on.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\course;

/**
 * Wraps a course so the planner can compile section gates for activities the same Apply will let learners mark done.
 */
final class pending_tracking implements course_port {
    /**
     * Wraps a course.
     *
     * @param course_port $port Course
     * @param int[] $cmids Activities that will be tracked
     */
    public function __construct(
        /** @var course_port Course. */
        private readonly course_port $port,
        /** @var int[] Activities that will be tracked. */
        private readonly array $cmids,
    ) {
    }

    #[\Override]
    public function tracked_by_section(): array {
        $tracked = $this->port->tracked_by_section();
        $pending = array_flip($this->cmids);
        $order = [];
        foreach ($this->port->targets() as $target) {
            if ($target['kind'] === 'cm') {
                $order[$target['sectionid']][] = $target['id'];
            }
        }
        foreach ($order as $sectionid => $cmids) {
            $have = array_flip($tracked[$sectionid] ?? []);
            $tracked[$sectionid] = array_values(array_filter($cmids, fn($id) => isset($have[$id]) || isset($pending[$id])));
        }
        return $tracked;
    }

    #[\Override]
    public function courseid(): int {
        return $this->port->courseid();
    }

    #[\Override]
    public function targets(): array {
        return $this->port->targets();
    }

    #[\Override]
    public function current(string $key): ?string {
        return $this->port->current($key);
    }

    #[\Override]
    public function write(string $key, ?string $json): void {
        $this->port->write($key, $json);
    }

    #[\Override]
    public function cm_exists(int $cmid): bool {
        return $this->port->cm_exists($cmid);
    }

    #[\Override]
    public function cm_for_gradeitem(int $gradeitemid): ?int {
        return $this->port->cm_for_gradeitem($gradeitemid);
    }

    #[\Override]
    public function gradeitem_for_cm(int $cmid): ?int {
        return $this->port->gradeitem_for_cm($cmid);
    }

    #[\Override]
    public function course_start(): int {
        return $this->port->course_start();
    }
}

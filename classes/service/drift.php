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
 * Marks course flows Moodle changed under.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\course\moodle_course_adapter;
use local_flow\store\flow_repository;

/**
 * Flags steps whose compiled rule no longer matches the course; never writes to the course.
 */
final class drift {
    /**
     * Builds the drift check.
     *
     * @param flow_repository $repository Flow tables
     */
    public function __construct(
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
    ) {
    }

    /**
     * Flags the course flow's drifted steps.
     *
     * @param int $courseid Course id
     * @return string[] Step keys newly flagged
     */
    public function course(int $courseid): array {
        $stored = $this->repository->for_course($courseid);
        if (!$stored) {
            return [];
        }
        $flagged = [];
        foreach ((new course_flow($this->repository))->load(new moodle_course_adapter($courseid))->steps() as $key => $step) {
            if ($step->needsupdate && !$stored->step($key)?->needsupdate) {
                $this->repository->flag($stored->id, $key);
                $flagged[] = $key;
            }
        }
        return $flagged;
    }
}

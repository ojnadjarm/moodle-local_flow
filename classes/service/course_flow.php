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
 * Loads a course's flow: core restrictions plus the flow tables.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\availability\compiler;
use local_flow\course\course_port;
use local_flow\model\flow;
use local_flow\model\step;
use local_flow\store\flow_repository;

/**
 * One step per section and activity, gates read from core, editor data from the flow tables.
 */
final class course_flow {
    /**
     * Builds the loader.
     *
     * @param flow_repository $repository Flow tables
     */
    public function __construct(
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
    ) {
    }

    /**
     * The course's flow as Moodle has it now.
     *
     * @param course_port $port Course port
     * @return flow
     */
    public function load(course_port $port): flow {
        $courseid = $port->courseid();
        $stored = $this->repository->for_course($courseid)
            ?? new flow(
                flow::SCOPE_COURSE,
                [],
                [],
                0,
                \context_course::instance($courseid)->id,
                $courseid,
                get_string('courseflow', 'local_flow')
            );
        $targets = $port->targets();
        $json = array_column($targets, 'json', 'key');
        $settings = array_map(fn(step $s) => $s->settings, $stored->steps());
        $read = (new compiler())->decompile($json, $settings, $port);
        $steps = [];
        foreach ($targets as $i => $target) {
            $old = $stored->step($target['key']);
            $steps[] = new step(
                $target['kind'],
                $target['id'],
                $read[$target['key']]['gates'] ?? [],
                $old?->label ?? '',
                $old?->x,
                $old?->y,
                $old?->settings ?? [],
                $target['hash'],
                ($old?->needsupdate ?? false) || ($read[$target['key']]['needsupdate'] ?? false),
                $i
            );
        }
        $known = array_flip(array_column($targets, 'key'));
        $suggested = array_values(array_filter($stored->suggested, fn($e) => isset($known[$e->from], $known[$e->to])));
        return $stored->with(['steps' => $steps, 'suggested' => $suggested]);
    }
}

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
 * What other plugins may read from Path flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow;

use local_flow\path\path_reader;
use local_flow\service\student_graph;
use local_flow\store\flow_repository;

/**
 * Facade for other plugins; changes are additive only.
 */
final class api {
    /**
     * A course's flow for a learner; null when the course has no guided flow.
     *
     * @param int $courseid Course id
     * @param int $userid User id
     * @return array|null {steps: [{kind, id, state, reason, opens}], edges: [{from, to, kind}]}
     */
    public static function student_graph(int $courseid, int $userid): ?array {
        return (new student_graph())->build($courseid, $userid);
    }

    /**
     * A path for a learner taking it. A step is blocked where a teacher suspended the learner in a course of a locked
     * order and nothing else holds it back; outside a lock such a course is left out.
     *
     * @param int $pathid Path id
     * @param int $userid User id
     * @return array {id, name, enforced, steps, edges}
     * @throws \moodle_exception When the user does not take the path
     */
    public static function path_graph(int $pathid, int $userid): array {
        $path = (new flow_repository())->get($pathid);
        $reader = new path_reader();
        if (!$path || $path->scope !== 'path' || !$reader->member($path, $userid)) {
            throw new \moodle_exception('error:notinpath', 'local_flow');
        }
        return $reader->graph($path, $userid);
    }

    /**
     * Paths a learner takes with progress counts.
     *
     * @param int $userid User id
     * @return array[] Each: id, name, done, total
     */
    public static function paths_for_user(int $userid): array {
        $reader = new path_reader();
        $result = [];
        foreach ($reader->for_user($userid) as $path) {
            $graph = $reader->graph($path, $userid);
            $result[] = ['id' => $path->id, 'name' => $graph['name'], 'total' => count($graph['steps']),
                'done' => count(array_filter($graph['steps'], fn($s) => $s['state'] === 'done'))];
        }
        return $result;
    }
}

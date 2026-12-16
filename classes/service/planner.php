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
 * Plans the writes that turn Moodle into the wanted flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\availability\compiler;
use local_flow\availability\reader;
use local_flow\availability\writer;
use local_flow\course\course_port;
use local_flow\course\pending_tracking;
use local_flow\model\flow;
use local_flow\write\cm_completion;
use local_flow\write\planned_write;
use local_flow\write\writer_registry;

/**
 * Diffs wanted states against Moodle per target: unchanged targets drop out, changed-under-you targets are conflicts.
 */
final class planner {
    /**
     * Builds a planner.
     *
     * @param writer_registry $writers Target writers
     */
    public function __construct(
        /** @var writer_registry Writers. */
        private readonly writer_registry $writers,
    ) {
    }

    /**
     * Planned writes for the wanted states.
     *
     * @param array[] $wants Each: kind, targetid, label, after, courseid
     * @param array<string, string> $seen Hash of the state the user saw, by kind:targetid
     * @return planned_write[]
     */
    public function plan(array $wants, array $seen = []): array {
        $writes = [];
        foreach ($wants as $want) {
            $writer = $this->writers->get($want['kind']);
            $current = $writer->current($want['targetid']);
            if ($writer->same($current, $want['after'])) {
                continue;
            }
            $key = $want['kind'] . ':' . $want['targetid'];
            $conflict = isset($seen[$key]) && $seen[$key] !== '' && $seen[$key] !== sha1((string) $current);
            $writes[] = new planned_write(
                $want['kind'],
                $want['targetid'],
                $want['label'],
                $current,
                $want['after'],
                $writer->describe($want['targetid'], $current),
                $writer->describe($want['targetid'], $want['after']),
                $conflict,
                (int) ($want['courseid'] ?? 0),
                0,
                0,
                false,
                (string) ($want['refused'] ?? '')
            );
        }
        return $writes;
    }

    /**
     * Wanted restrictions per section and activity of a course flow, and the "mark as done" fixes it asks for.
     *
     * @param flow $flow Wanted flow
     * @param course_port $port Course port
     * @return array[] Wants
     */
    public static function course_wants(flow $flow, course_port $port): array {
        $names = array_column($port->targets(), 'name', 'key');
        $wants = [];
        $track = [];
        foreach ($port->targets() as $target) {
            $step = $flow->step($target['key']);
            if ($target['kind'] === 'cm' && !$target['tracked'] && !empty($step?->settings['track'])) {
                $track[] = $target['id'];
                $wants[] = ['kind' => cm_completion::KIND, 'targetid' => $target['id'], 'label' => $target['name'],
                    'after' => json_encode(['completion' => COMPLETION_TRACKING_MANUAL]), 'courseid' => $port->courseid()];
            }
        }
        $port = $track ? new pending_tracking($port, $track) : $port;
        foreach ((new compiler())->compile($flow, $port) as $key => $gates) {
            if (!isset($names[$key])) {
                continue;
            }
            if (!$flow->step($key)) {
                $gates = array_merge((new reader())->read($port->current($key), $port), $gates);
            }
            [$kind, $id] = explode(':', $key);
            $wants[] = ['kind' => 'availability_' . $kind, 'targetid' => (int) $id, 'label' => $names[$key],
                'after' => (new writer())->write($gates, $port), 'courseid' => $port->courseid()];
        }
        return $wants;
    }

    /**
     * Hashes the user saw, from the steps of a loaded flow.
     *
     * @param flow $flow Flow as the editor loaded it
     * @return array<string, string>
     */
    public static function seen(flow $flow): array {
        $seen = [];
        foreach ($flow->steps() as $step) {
            if ($step->hash !== '' && $step->kind !== 'course') {
                $seen['availability_' . $step->kind . ':' . $step->instanceid] = $step->hash;
            }
        }
        return $seen;
    }
}

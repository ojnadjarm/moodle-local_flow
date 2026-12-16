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
 * A learner's place on a path.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\model\gate;

/**
 * Done, Up next, open or waiting per course, from course completion only; nothing is stored.
 */
final class path_state {
    /** @var string Course finished. */
    public const DONE = 'done';
    /** @var string First open course not finished, in path order. */
    public const UPNEXT = 'upnext';
    /** @var string Open. */
    public const OPEN = 'open';
    /** @var string Waits for another course or a start date. */
    public const WAITING = 'waiting';

    /**
     * Builds the state reader.
     *
     * @param course_gate|null $gate Access policy, null for the path's own
     */
    public function __construct(
        /** @var course_gate|null Access policy, null for the path's own. */
        private readonly ?course_gate $gate = null,
    ) {
    }

    /**
     * States per course id, in path order.
     *
     * @param flow $path Path
     * @param bool[] $done Finished per course id
     * @param string[] $names Course names per id
     * @param int $userid User id
     * @param int $now Time now
     * @return array<int, array{state: string, reason: string, enforced: bool}>
     */
    public function states(flow $path, array $done, array $names, int $userid, int $now): array {
        $states = [];
        $upnext = false;
        $policy = $this->gate ?? gates::of($path->accesspolicy);
        foreach ($path->steps() as $step) {
            $courseid = $step->instanceid;
            $reason = $this->waits_for($step->gates, $done, $names, $now);
            if (!empty($done[$courseid])) {
                $state = self::DONE;
                $reason = '';
            } else if ($reason !== '') {
                $state = self::WAITING;
            } else {
                $state = $upnext ? self::OPEN : self::UPNEXT;
                $upnext = true;
            }
            $states[$courseid] = ['state' => $state, 'reason' => $reason, 'enforced' => $policy->enforced($path, $step, $userid)];
        }
        return $states;
    }

    /**
     * Why a course waits, empty when it does not.
     *
     * @param gate[] $gates Course step gates
     * @param bool[] $done Finished per course id
     * @param string[] $names Course names per id
     * @param int $now Time now
     * @return string
     */
    private function waits_for(array $gates, array $done, array $names, int $now): string {
        foreach ($gates as $gate) {
            if ($gate->type === gate::STARTS && $gate->time > $now) {
                $date = userdate($gate->time, get_string('strftimedatefullshort', 'langconfig'));
                return get_string('reason:starts', 'local_flow', $date);
            }
            if ($gate->type !== gate::AFTER) {
                continue;
            }
            $finished = array_filter($gate->sources, fn($s) => !empty($done[$s->id]));
            if (!$finished) {
                $wanted = array_map(fn($s) => '“' . ($names[$s->id] ?? '') . '”', $gate->sources);
                $what = count($wanted) > 1 ? get_string('words:anyof', 'local_flow', implode(', ', $wanted)) : $wanted[0];
                return get_string('reason:after', 'local_flow', $what);
            }
        }
        return '';
    }
}

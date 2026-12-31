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
    /** @var string Waits for another course or a start date, or is not open to the learner. */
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
     * States per course id the learner sees, in path order; a locked course open in another way is open here too.
     *
     * @param flow $path Path
     * @param bool[] $done Finished per course id
     * @param string[] $names Names per id of the courses the learner sees
     * @param bool[] $enter Moodle lets the learner in, per course id
     * @param bool[] $held A teacher's suspension keeps the learner out, per course id
     * @param int $userid User id
     * @param int $now Time now
     * @return array[] Each: state, reason, enforced (Moodle keeps the learner out), enter, blocked (held, no longer waiting)
     */
    public function states(flow $path, array $done, array $names, array $enter, array $held, int $userid, int $now): array {
        $states = [];
        $upnext = false;
        $policy = $this->gate ?? gates::of($path->accesspolicy);
        foreach ($path->steps() as $step) {
            $courseid = $step->instanceid;
            if (!isset($names[$courseid])) {
                continue;
            }
            $locked = $policy->enforced($path, $step, $userid);
            $enters = $enter[$courseid] || (!$locked && !$held[$courseid] && enrol_selfenrol_available($courseid));
            $after = $this->waits_for($step->gates_of(gate::AFTER), $done, $names);
            $starts = $this->starts($step->gates_of(gate::STARTS), $now);
            $blocked = $held[$courseid] && (!empty($done[$courseid]) || !$locked || $after === '');
            $reason = '';
            if (!empty($done[$courseid])) {
                $state = self::DONE;
                $reason = $blocked ? get_string('reason:noaccess', 'local_flow') : '';
            } else if (!$enters && !($locked && $after !== '')) {
                $state = self::WAITING;
                $reason = get_string('reason:noaccess', 'local_flow');
            } else if ($after !== '' && !($locked && $enters)) {
                $state = self::WAITING;
                $reason = $after;
            } else if ($starts !== '') {
                $state = self::WAITING;
                $reason = $starts;
            } else if ($after !== '' || $upnext) {
                $state = self::OPEN;
            } else {
                $state = self::UPNEXT;
                $upnext = true;
            }
            $states[$courseid] = ['state' => $state, 'reason' => $reason, 'enforced' => !$enters, 'enter' => $enters,
                'blocked' => $blocked];
        }
        return $states;
    }

    /**
     * The start date still to come, in words, or empty.
     *
     * @param gate[] $gates Start gates
     * @param int $now Time now
     * @return string
     */
    private function starts(array $gates, int $now): string {
        $time = $gates[0]->time ?? 0;
        $format = get_string('strftimedatefullshort', 'langconfig');
        return $time > $now ? get_string('reason:starts', 'local_flow', userdate($time, $format)) : '';
    }

    /**
     * Which courses a course waits for, in words, empty when it does not.
     *
     * @param gate[] $gates After gates
     * @param bool[] $done Finished per course id
     * @param string[] $names Names per id of the courses the learner sees
     * @return string
     */
    private function waits_for(array $gates, array $done, array $names): string {
        foreach ($gates as $gate) {
            $finished = array_filter($gate->sources, fn($s) => !empty($done[$s->id]));
            if (!$finished) {
                $seen = array_filter($gate->sources, fn($s) => isset($names[$s->id]));
                if (!$seen) {
                    return get_string('reason:afterhidden', 'local_flow');
                }
                $wanted = array_values(array_map(fn($s) => '“' . $names[$s->id] . '”', $seen));
                $what = count($wanted) > 1 ? get_string('words:anyof', 'local_flow', implode(', ', $wanted)) : $wanted[0];
                return get_string('reason:after', 'local_flow', $what);
            }
        }
        return '';
    }
}

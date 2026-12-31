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
 * A learner's paths read from core.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\store\flow_repository;

/**
 * Who takes a path and what each learner sees of it.
 */
final class path_reader {
    /**
     * Builds the reader.
     *
     * @param flow_repository $repository Flow tables
     * @param path_state $state State rules
     * @param lock_enrolment $locks Lock enrolments
     */
    public function __construct(
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
        /** @var path_state State rules. */
        private readonly path_state $state = new path_state(),
        /** @var lock_enrolment Lock enrolments. */
        private readonly lock_enrolment $locks = new lock_enrolment(),
    ) {
    }

    /**
     * Whether a user takes a path: in its cohort, or for a path without one a learner in all of its courses, two at least; a
     * teacher's suspension in some of them does not end that.
     *
     * @param flow $path Path
     * @param int $userid User id
     * @return bool
     */
    public function member(flow $path, int $userid): bool {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        if ($path->cohortid) {
            return cohort_is_member($path->cohortid, $userid);
        }
        $capability = 'moodle/course:isincompletionreports';
        $in = 0;
        $active = false;
        foreach ($path->steps() as $step) {
            $context = \context_course::instance($step->instanceid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            $enters = is_enrolled($context, $userid, $capability, true);
            if (!$enters && !(is_enrolled($context, $userid, $capability) && $this->locks->held($step->instanceid, $userid))) {
                return false;
            }
            $active = $active || $enters;
            $in++;
        }
        return $active && $in > 1;
    }

    /**
     * Whether a user takes any path.
     *
     * @param int $userid User id
     * @return bool
     */
    public function takes_any(int $userid): bool {
        foreach ($this->repository->paths() as $path) {
            if ($this->member($path, $userid)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Paths a user takes, by name.
     *
     * @param int $userid User id
     * @return flow[]
     */
    public function for_user(int $userid): array {
        return array_values(array_filter($this->repository->paths(), fn(flow $p) => $this->member($p, $userid)));
    }

    /**
     * The path as a learner sees it; courses the user cannot see are left out, and so are those outside the lock where a
     * teacher suspended them.
     *
     * @param flow $path Path
     * @param int $userid User id
     * @return array
     */
    public function graph(flow $path, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $finished = new finished_when();
        $courses = [];
        $rules = [];
        $done = [];
        $enter = [];
        $held = [];
        foreach ($path->steps() as $step) {
            $course = $DB->get_record('course', ['id' => $step->instanceid]);
            if (!$course) {
                $done[$step->instanceid] = true;
                continue;
            }
            $rules[$course->id] = $finished->rule((int) $course->id, $step->settings);
            $done[$course->id] = $finished->done((int) $course->id, $rules[$course->id], $userid);
            $context = \context_course::instance($course->id);
            if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context, $userid)) {
                continue;
            }
            $courses[$course->id] = $course;
            $enter[$course->id] = can_access_course($course, $userid, '', true);
            $held[$course->id] = !$enter[$course->id] && $this->locks->held((int) $course->id, $userid);
        }
        $path = $this->without_held($path, $held, $userid);
        $names = array_map(fn($c) => format_string($c->fullname, true, ['context' => \context_course::instance($c->id),
            'escape' => false]), $courses);
        $states = $this->state->states($path, $done, $names, $enter, $held, $userid, time());
        $steps = [];
        $order = 0;
        $policy = gates::of($path->accesspolicy);
        $enforced = false;
        foreach ($path->steps() as $step) {
            $course = $courses[$step->instanceid] ?? null;
            if (!$course) {
                continue;
            }
            $state = $states[$course->id];
            $enforced = $enforced || $policy->enforced($path, $step, $userid);
            $starts = $step->gates_of(gate::STARTS)[0]->time ?? null;
            $ends = $step->gates_of(gate::ENDS)[0]->time ?? null;
            $image = \core_course\external\course_summary_exporter::get_course_image($course);
            $steps[] = [
                'courseid' => (int) $course->id, 'name' => $names[$course->id], 'image' => $image ?: '',
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'order' => $order++, 'x' => $step->x, 'y' => $step->y, 'state' => $state['state'],
                'reason' => $state['reason'], 'enforced' => $state['enforced'], 'enter' => $state['enter'],
                'blocked' => $state['blocked'],
                'starts' => $starts, 'ends' => $ends,
                'progress' => $this->progress($course, $rules[$course->id], $done[$course->id], $userid),
                'enrolled' => is_enrolled(\context_course::instance($course->id), $userid, '', true),
            ];
        }
        $edges = [];
        foreach ($path->edges() as $edge) {
            [, $from] = explode(':', $edge->from);
            [, $to] = explode(':', $edge->to);
            if (isset($courses[$from], $courses[$to])) {
                $edges[] = ['from' => (int) $from, 'to' => (int) $to, 'kind' => $edge->kind];
            }
        }
        return ['id' => $path->id, 'name' => format_string($path->name, true, ['escape' => false]), 'enforced' => $enforced,
            'steps' => $steps, 'edges' => $edges];
    }

    /**
     * The path without the courses a teacher suspended the learner in, but for those in a locked order: under the lock, or
     * waited for by a course that is.
     *
     * @param flow $path Path
     * @param bool[] $held Held per course id
     * @param int $userid User id
     * @return flow
     */
    private function without_held(flow $path, array $held, int $userid): flow {
        if (!array_filter($held)) {
            return $path;
        }
        $policy = gates::of($path->accesspolicy);
        $ordered = [];
        foreach ($path->steps() as $step) {
            if ($policy->enforced($path, $step, $userid)) {
                $ordered[$step->instanceid] = true;
                foreach ($step->gates_of(gate::AFTER) as $gate) {
                    $ordered += array_fill_keys(array_column($gate->sources, 'id'), true);
                }
            }
        }
        foreach ($path->steps() as $key => $step) {
            if (!empty($held[$step->instanceid]) && !isset($ordered[$step->instanceid])) {
                $path = $path->around_step($key);
            }
        }
        return $path;
    }

    /**
     * Percent done by the step's own rule: picked activities done, or Moodle's course progress.
     *
     * @param \stdClass $course Course
     * @param array $rule Rule
     * @param bool $done Step finished
     * @param int $userid User id
     * @return int
     */
    private function progress(\stdClass $course, array $rule, bool $done, int $userid): int {
        if ($done) {
            return 100;
        }
        if ($rule['type'] === finished_when::ACTIVITIES && $rule['cmids']) {
            $port = new moodle_completion_adapter();
            $count = count(array_filter($rule['cmids'], fn($cmid) => $port->cm_done((int) $course->id, $cmid, $userid)));
            return (int) round(100 * $count / count($rule['cmids']));
        }
        return (int) round((float) \core_completion\progress::get_course_progress_percentage($course, $userid));
    }
}

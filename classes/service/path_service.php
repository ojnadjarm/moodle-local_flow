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
 * Plans, applies and undoes a path across its courses.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\step;
use local_flow\path\cohort_enrolment_adapter;
use local_flow\path\completion_port;
use local_flow\path\course_gate;
use local_flow\path\enrolment_port;
use local_flow\path\finished_when;
use local_flow\path\moodle_completion_adapter;
use local_flow\path\open_gate;
use local_flow\store\flow_repository;
use local_flow\store\owned_ledger;
use local_flow\store\revision_repository;
use local_flow\write\course_field;
use local_flow\write\criteria;
use local_flow\write\enrol_instance;
use local_flow\write\writer_registry;

/**
 * A path's Review, Apply, Undo and delete: per course, what changes in Moodle.
 */
final class path_service {
    /** @var writer_registry Writers. */
    private writer_registry $writers;

    /**
     * Builds the service.
     *
     * @param completion_port $completion Completion port
     * @param enrolment_port $enrolment Enrolment port
     * @param course_gate $gate Access policy
     * @param flow_repository $repository Flow tables
     */
    public function __construct(
        /** @var completion_port Completion port. */
        private readonly completion_port $completion = new moodle_completion_adapter(),
        /** @var enrolment_port Enrolment port. */
        private readonly enrolment_port $enrolment = new cohort_enrolment_adapter(),
        /** @var course_gate Access policy. */
        private readonly course_gate $gate = new open_gate(),
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
    ) {
        $this->writers = writer_registry::path($completion, $enrolment);
    }

    /**
     * A stored path or an exception.
     *
     * @param int $id Path id
     * @return flow
     */
    public function get(int $id): flow {
        $path = $this->repository->get($id);
        if (!$path || $path->scope !== flow::SCOPE_PATH) {
            throw new \moodle_exception('error:nopath', 'local_flow');
        }
        return $path;
    }

    /**
     * The path with each course's health, for the editor and the wizard.
     *
     * @param int $id Path id
     * @return array
     */
    public function load(int $id): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $path = $this->get($id);
        $courses = [];
        foreach ($path->steps() as $step) {
            $course = $DB->get_record('course', ['id' => $step->instanceid]);
            if ($course) {
                $courses[] = $this->course_info($course);
            }
        }
        $cohorts = array_values(array_map(
            fn($c) => ['id' => (int) $c->id, 'name' => format_string($c->name)],
            cohort_get_available_cohorts(\context::instance_by_id($path->contextid), 0, 0, 0)
        ));
        $revisions = new revision_repository();
        return [
            'flow' => $path->to_array(),
            'courses' => $courses,
            'cohorts' => $cohorts,
            'history' => array_map(fn($r) => ['id' => (int) $r->id, 'summary' => $r->summary, 'time' => (int) $r->timecreated,
                'undone' => (bool) $r->undone], $revisions->history($path->id)),
            'canundo' => (bool) $revisions->last_applied($path->id),
            'readonly' => empty($CFG->enablecompletion),
        ];
    }

    /**
     * One course as the path editor shows it.
     *
     * @param \stdClass $course Course record
     * @return array
     */
    public function course_info(\stdClass $course): array {
        return [
            'id' => (int) $course->id,
            'name' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'startdate' => (int) $course->startdate,
            'enddate' => (int) $course->enddate,
            'health' => $this->completion->health($course->id),
            'activities' => $this->completion->activities($course->id),
        ];
    }

    /**
     * The wanted path from editor data, with server-owned fields from the stored path.
     *
     * @param int $id Path id
     * @param array $data Editor data
     * @return flow
     */
    public function wanted(int $id, array $data): flow {
        global $DB;
        $stored = $this->get($id);
        $data['scope'] = flow::SCOPE_PATH;
        $data['steps'] = array_values(array_filter(
            (array) ($data['steps'] ?? []),
            fn($s) => ($s['kind'] ?? '') === step::COURSE && $DB->record_exists('course', ['id' => (int) ($s['instanceid'] ?? 0)])
        ));
        $wanted = flow::from_array($data);
        $steps = array_map(fn(step $s) => $s->with(['needsupdate' => false]), array_values($wanted->steps()));
        return $wanted->with(['steps' => $steps, 'needsupdate' => false, 'id' => $stored->id, 'contextid' => $stored->contextid,
            'courseid' => 0, 'accesspolicy' => $stored->accesspolicy, 'mode' => flow::MODE_GUIDED]);
    }

    /**
     * Wanted writes per course: what finishes it, the "mark as done" fix, dates, the group of people.
     *
     * @param flow $path Wanted path
     * @return array[] Wants
     */
    public function wants(flow $path): array {
        global $DB;
        $ledger = new owned_ledger();
        $finished = new finished_when($this->completion);
        $wants = [];
        foreach ($path->steps() as $step) {
            $course = $DB->get_record('course', ['id' => $step->instanceid]);
            if (!$course) {
                continue;
            }
            $label = format_string($course->fullname);
            $rule = $step->settings['finished'] ?? $path->settings['finished'] ?? ['type' => finished_when::ALL];
            $owns = $path->id && $ledger->get($path->id, criteria::KIND, (int) $course->id);
            $own = $finished->wants((int) $course->id, $label, $rule, (bool) $owns);
            $dates = array_filter([
                'startdate' => $step->gates_of(gate::STARTS)[0]->time ?? null,
                'enddate' => $step->gates_of(gate::ENDS)[0]->time ?? null,
            ], fn($t) => $t !== null);
            if ($dates) {
                $own = $this->with_fields($own, (int) $course->id, $label, $dates);
            }
            if ($path->cohortid) {
                $current = (new enrol_instance($this->enrolment))->current((int) $course->id);
                $own[] = ['kind' => enrol_instance::KIND, 'targetid' => (int) $course->id, 'label' => $label,
                    'after' => enrol_instance::with_cohort($current, $path->cohortid), 'courseid' => (int) $course->id];
            }
            array_push($wants, ...$own);
        }
        return array_merge($wants, $this->gate->plan($path));
    }

    /**
     * Wants with course fields merged into one course_field want.
     *
     * @param array[] $wants Wants of one course
     * @param int $courseid Course id
     * @param string $label Course name
     * @param array $fields Fields to set
     * @return array[]
     */
    private function with_fields(array $wants, int $courseid, string $label, array $fields): array {
        foreach ($wants as $i => $want) {
            if ($want['kind'] === course_field::KIND) {
                $merged = array_merge(json_decode($want['after'], true), $fields);
                ksort($merged);
                $wants[$i]['after'] = json_encode($merged);
                return $wants;
            }
        }
        $merged = array_merge($this->completion->fields($courseid), $fields);
        ksort($merged);
        array_unshift($wants, ['kind' => course_field::KIND, 'targetid' => $courseid, 'label' => $label,
            'after' => json_encode($merged), 'courseid' => $courseid]);
        return $wants;
    }

    /**
     * Planned writes for the Review, in course order.
     *
     * @param flow $wanted Wanted path
     * @return \local_flow\write\planned_write[]
     */
    public function preview(flow $wanted): array {
        if ($wanted->has_cycle()) {
            throw new \moodle_exception('error:cycle', 'local_flow');
        }
        return (new planner($this->writers))->plan($this->wants($wanted));
    }

    /**
     * Saves and applies the path; courses taken out of it lose what the path wrote there.
     *
     * @param flow $wanted Wanted path
     * @param int $userid User
     * @return array{revisionid: int, applied: array, skipped: array}
     */
    public function apply(flow $wanted, int $userid): array {
        $this->check_courses($wanted);
        $applier = new applier($this->writers);
        $kept = array_map(fn(step $s) => $s->instanceid, $wanted->steps());
        $removed = $applier->remove_owned(
            $wanted,
            $userid,
            get_string('summary:removed', 'local_flow'),
            fn($owned) => $owned->kind !== \local_flow\write\cm_completion::KIND && !in_array((int) $owned->targetid, $kept)
        );
        $writes = $this->preview($wanted);
        $courses = count(array_unique(array_map(fn($w) => $w->courseid, $writes)));
        $result = $applier->apply($wanted, $writes, $userid, get_string('summary:courses', 'local_flow', $courses));
        return ['revisionid' => $result['revisionid'], 'applied' => array_merge($removed['applied'], $result['applied']),
            'skipped' => array_merge($removed['skipped'], $result['skipped'])];
    }

    /**
     * Undoes the path's last apply.
     *
     * @param int $id Path id
     * @param int $userid User
     * @return array{revisionid: int, applied: array, skipped: array}
     */
    public function undo(int $id, int $userid): array {
        return (new applier($this->writers))->undo($this->get($id), $userid);
    }

    /**
     * Deletes a path: what it wrote and still owns goes, everything else stays.
     *
     * @param int $id Path id
     * @param int $userid User
     * @return array{revisionid: int, applied: array, skipped: array}
     */
    public function delete(int $id, int $userid): array {
        $path = $this->get($id);
        $result = (new applier($this->writers))->remove_owned($path, $userid, get_string('summary:deleted', 'local_flow'));
        $this->repository->delete($path->id);
        \local_flow\event\path_deleted::create([
            'objectid' => $path->id,
            'context' => \context::instance_by_id($path->contextid),
            'other' => ['name' => $path->name],
        ])->trigger();
        return $result;
    }

    /**
     * Requires the right to change each course of the path.
     *
     * @param flow $wanted Wanted path
     */
    private function check_courses(flow $wanted): void {
        foreach ($wanted->steps() as $step) {
            $context = \context_course::instance($step->instanceid);
            require_capability('moodle/course:update', $context);
            if ($wanted->cohortid) {
                require_capability('enrol/cohort:config', $context);
            }
        }
    }
}

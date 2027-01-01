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
use local_flow\path\enrolment_port;
use local_flow\path\gates;
use local_flow\path\lock_enrolment;
use local_flow\path\moodle_completion_adapter;
use local_flow\path\path_cohort;
use local_flow\store\flow_repository;
use local_flow\store\owned_ledger;
use local_flow\store\revision_repository;
use local_flow\write\course_field;
use local_flow\write\enrol_instance;
use local_flow\write\lock_instance;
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
     * @param flow_repository $repository Flow tables
     */
    public function __construct(
        /** @var completion_port Completion port. */
        private readonly completion_port $completion = new moodle_completion_adapter(),
        /** @var enrolment_port Enrolment port. */
        private readonly enrolment_port $enrolment = new cohort_enrolment_adapter(),
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
    ) {
        $this->writers = writer_registry::path($completion, $enrolment);
    }

    /**
     * Checks the user may manage paths in a category or site context.
     *
     * @param \context $context Category or system context
     * @return \context
     */
    public static function require_manage(\context $context): \context {
        if (!in_array($context->contextlevel, [CONTEXT_SYSTEM, CONTEXT_COURSECAT])) {
            throw new \moodle_exception('error:nopath', 'local_flow');
        }
        require_capability('local/flow:managepaths', $context);
        return $context;
    }

    /**
     * Checks the user may manage a stored path.
     *
     * @param int $id Path id
     * @return \context
     */
    public static function require_manage_path(int $id): \context {
        return self::require_manage(\context::instance_by_id((new self())->get($id)->contextid));
    }

    /**
     * Checks the user may manage a stored path, or with id 0 create one in a context.
     *
     * @param int $id Path id, 0 for a new path
     * @param int $contextid Context of a new path
     * @return \context
     */
    public static function require_manage_path_or_new(int $id, int $contextid): \context {
        return $id ? self::require_manage_path($id) : self::require_manage(\context::instance_by_id($contextid));
    }

    /**
     * Saves a draft path: flow tables only, nothing in the courses changes.
     *
     * @param int $id Path id, 0 for new
     * @param \context $context Context of a new path
     * @param array $data Editor data
     * @param int $userid User
     * @return flow Saved path
     */
    public function save(int $id, \context $context, array $data, int $userid): flow {
        $stored = $id ? $this->get($id) : null;
        $data['scope'] = flow::SCOPE_PATH;
        $data['mode'] = flow::MODE_GUIDED;
        $data['id'] = $stored?->id ?? 0;
        $data['contextid'] = $stored?->contextid ?? $context->id;
        $data['courseid'] = 0;
        $data['accesspolicy'] = self::policy($data, $stored?->accesspolicy ?? gates::DEFAULT);
        $data['name'] = trim((string) ($data['name'] ?? '')) ?: get_string('untitledpath', 'local_flow');
        $path = flow::from_array($data);
        $known = $stored ? array_keys($stored->steps()) : [];
        foreach ($path->steps() as $key => $step) {
            if (!in_array($key, $known, true)) {
                require_capability('moodle/course:update', \context_course::instance($step->instanceid));
            }
        }
        $saved = $this->repository->save($path, $userid);
        if (!$stored) {
            \local_flow\event\path_created::create([
                'objectid' => $saved->id,
                'context' => \context::instance_by_id($saved->contextid),
                'other' => ['name' => $saved->name],
            ])->trigger();
        }
        return $saved;
    }

    /**
     * The access policy the editor sent when it is a known one, else the fallback.
     *
     * @param array $data Editor data
     * @param string $fallback Policy kept
     * @return string
     */
    private static function policy(array $data, string $fallback): string {
        $policy = (string) ($data['accesspolicy'] ?? '');
        return in_array($policy, gates::POLICIES, true) ? $policy : $fallback;
    }

    /**
     * Courses the user may put in a path: only those they can edit.
     *
     * @param string $query Search words
     * @param int $limit Most results
     * @param int[] $ids Course ids, to read these courses instead of searching
     * @return array[] Each: course_info() plus shortname and category
     */
    public function search_courses(string $query, int $limit = 20, array $ids = []): array {
        global $DB;
        if ($ids) {
            $courses = array_filter(
                $DB->get_records_list('course', 'id', $ids),
                fn($c) => has_capability('moodle/course:update', \context_course::instance($c->id))
            );
        } else {
            $courses = \core_course_category::search_courses(
                ['search' => $query],
                ['limit' => $limit],
                ['moodle/course:update']
            );
        }
        $result = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            $result[] = $this->course_info(get_course($course->id)) + [
                'shortname' => format_string($course->shortname, true, ['context' => $context, 'escape' => false]),
                'category' => format_string(
                    \core_course_category::get($course->category, IGNORE_MISSING, true)?->name ?? '',
                    true,
                    ['escape' => false]
                ),
            ];
        }
        return $result;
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
     * The path with each course's health, for the editor and the wizard; id 0 is a new path, not stored yet.
     *
     * @param int $id Path id
     * @param \context|null $context Context of a new path
     * @return array
     */
    public function load(int $id, ?\context $context = null): array {
        global $CFG, $DB;
        $path = $id ? $this->get($id) : flow::from_array(['scope' => flow::SCOPE_PATH, 'contextid' => $context->id,
            'name' => get_string('newpath', 'local_flow'), 'mode' => flow::MODE_GUIDED, 'accesspolicy' => gates::DEFAULT]);
        $courses = [];
        foreach ($path->steps() as $step) {
            $course = $DB->get_record('course', ['id' => $step->instanceid]);
            if ($course) {
                $courses[] = $this->course_info($course);
            }
        }
        $cohorts = new path_cohort();
        $own = $cohorts->find($path->id);
        $canpeople = path_cohort::can_manage();
        $flow = $path->to_array();
        $flow['people'] = null;
        if ($canpeople && $own && $path->cohortid === (int) $own->id) {
            $flow['people'] = $cohorts->members((int) $own->id);
        } else if (!$path->cohortid && $canpeople) {
            $flow['people'] = [];
        }
        $revisions = new revision_repository();
        return [
            'flow' => $flow,
            'courses' => $courses,
            'cohorts' => $cohorts->available(\context::instance_by_id($path->contextid)),
            'who' => ['canpeople' => $canpeople, 'own' => $own ? (int) $own->id : 0],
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
            'name' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id),
                'escape' => false]),
            'startdate' => (int) $course->startdate,
            'enddate' => (int) $course->enddate,
            'health' => $this->completion->health($course->id),
            'activities' => $this->completion->activities($course->id),
        ];
    }

    /**
     * The wanted path from editor data, with server-owned fields from the stored path.
     * Picked people (data "people") stand for the path's own cohort, made on apply.
     *
     * @param int $id Path id, 0 for a new path
     * @param array $data Editor data
     * @param \context|null $context Context of a new path
     * @return flow
     */
    public function wanted(int $id, array $data, ?\context $context = null): flow {
        global $DB;
        $stored = $id ? $this->get($id) : null;
        $data['scope'] = flow::SCOPE_PATH;
        $data['steps'] = array_values(array_filter(
            (array) ($data['steps'] ?? []),
            fn($s) => ($s['kind'] ?? '') === step::COURSE && $DB->record_exists('course', ['id' => (int) ($s['instanceid'] ?? 0)])
        ));
        if (is_array($data['people'] ?? null)) {
            $own = $stored ? (new path_cohort())->find($stored->id) : null;
            $data['cohortid'] = $own ? (int) $own->id : ($data['people'] ? path_cohort::PENDING : 0);
        }
        $wanted = flow::from_array($data);
        $steps = array_map(fn(step $s) => $s->with(['needsupdate' => false]), array_values($wanted->steps()));
        return $wanted->with(['steps' => $steps, 'needsupdate' => false, 'id' => $stored?->id ?? 0,
            'contextid' => $stored?->contextid ?? $context->id, 'courseid' => 0,
            'accesspolicy' => self::policy($data, $stored?->accesspolicy ?? gates::DEFAULT), 'mode' => flow::MODE_GUIDED]);
    }

    /**
     * Wanted writes per course: the path's own enrolment first (so nobody's last enrolment goes), dates, the group of people.
     * Completion is only read, never written.
     *
     * @param flow $path Wanted path
     * @return array[] Wants
     */
    public function wants(flow $path): array {
        global $DB;
        $gate = gates::of($path->accesspolicy);
        $own = enrol_is_enabled('self');
        $wants = [];
        foreach ($path->steps() as $step) {
            $course = $DB->get_record('course', ['id' => $step->instanceid]);
            if (!$course) {
                continue;
            }
            $label = format_string($course->fullname, true, ['escape' => false]);
            $dates = array_filter([
                'startdate' => $step->gates_of(gate::STARTS)[0]->time ?? null,
                'enddate' => $step->gates_of(gate::ENDS)[0]->time ?? null,
            ], fn($t) => $t !== null);
            if ($dates) {
                $merged = array_merge($this->completion->fields((int) $course->id), $dates);
                ksort($merged);
                $wants[] = ['kind' => course_field::KIND, 'targetid' => (int) $course->id, 'label' => $label,
                    'after' => json_encode($merged), 'courseid' => (int) $course->id];
            }
            // Without self enrolment the lock is refused: the cohort's enrolment stays as it is.
            if ($path->cohortid && ($own || !$gate->locks($step))) {
                $after = $this->cohort_after($path, (int) $course->id, $own);
                $wants[] = ['kind' => enrol_instance::KIND, 'targetid' => (int) $course->id, 'label' => $label,
                    'after' => $after, 'courseid' => (int) $course->id];
            }
        }
        return array_merge($gate->plan($path), $wants);
    }

    /**
     * The cohorts a course should have: not the one the path added where it has an enrolment of its own, else the path's.
     *
     * @param flow $path Path
     * @param int $courseid Course id
     * @param bool $own The path has its own enrolment in the course
     * @return string
     */
    private function cohort_after(flow $path, int $courseid, bool $own): string {
        $writer = $this->enrolments($path->id);
        $current = $writer->current($courseid);
        if (!$own) {
            return enrol_instance::with_cohort($current, $path->cohortid);
        }
        $owned = (new owned_ledger())->get($path->id, enrol_instance::KIND, $courseid);
        $instanceid = $owned->ownerdata['instances'][$path->cohortid] ?? null;
        $keep = !$instanceid || $writer->other_user($courseid, $path->cohortid);
        return $keep ? $current : enrol_instance::without_cohort($current, $path->cohortid);
    }

    /**
     * The cohort enrolment writer, writing for one path.
     *
     * @param int $pathid Path id
     * @return enrol_instance
     */
    private function enrolments(int $pathid): enrol_instance {
        $writer = $this->writers->get(enrol_instance::KIND);
        $writer->writes_for($pathid);
        return $writer;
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
        if ($wanted->cohortid === path_cohort::PENDING) {
            $this->enrolment->name_pending($wanted->name ?: get_string('untitledpath', 'local_flow'));
        }
        $this->writers->get(lock_instance::KIND)->taken_by($wanted->id, $wanted->cohortid);
        $writes = (new planner($this->writers))->plan($this->wants($wanted));
        return array_map(fn($w) => $w->kind === lock_instance::KIND ? $this->lock_keeps($wanted, $w) : $w, $writes);
    }

    /**
     * A lock write that tells whether learners keep the course though its turn has not come.
     *
     * @param flow $path Wanted path
     * @param \local_flow\write\planned_write $write Lock write
     * @return \local_flow\write\planned_write
     */
    private function lock_keeps(flow $path, \local_flow\write\planned_write $write): \local_flow\write\planned_write {
        $step = $path->step('course:' . $write->courseid);
        $locks = $step && $path->cohortid && gates::of($path->accesspolicy)->locks($step);
        return $locks && (new lock_enrolment())->keeps($path, $step, impact::CAP) ? $write->with_keep() : $write;
    }

    /**
     * Saves and applies the path; courses taken out of it lose what the path wrote there.
     * A new path (id 0) is stored first, all in one transaction.
     * With picked people, the path's own cohort is made or updated first and the path takes it.
     *
     * @param flow $wanted Wanted path
     * @param int $userid User
     * @param int[]|null $people Users of the path's own cohort, null when the path takes an existing cohort
     * @return array{id: int, revisionid: int, applied: array, skipped: array}
     */
    public function apply(flow $wanted, int $userid, ?array $people = null): array {
        global $DB;
        $this->check_courses($wanted);
        $transaction = $wanted->id ? null : $DB->start_delegated_transaction();
        if (!$wanted->id) {
            $context = \context::instance_by_id($wanted->contextid);
            $saved = $this->save(0, $context, $wanted->to_array(), $userid);
            $wanted = $wanted->with(['id' => $saved->id, 'name' => $saved->name]);
        }
        $cohorts = new path_cohort();
        if ($people !== null) {
            require_capability('moodle/cohort:manage', \context_system::instance());
            require_capability('moodle/cohort:assign', \context_system::instance());
            $wanted = $wanted->with(['cohortid' => $cohorts->sync($wanted, $people)]);
        }
        $cohorts->rename($wanted);
        $this->enrolments($wanted->id);
        $applier = new applier($this->writers);
        $kept = array_map(fn(step $s) => $s->instanceid, $wanted->steps());
        $removed = $applier->remove_owned(
            $wanted,
            $userid,
            get_string('summary:removed', 'local_flow'),
            fn($owned) => !in_array((int) $owned->targetid, $kept)
        );
        $writes = $this->preview($wanted);
        $courses = count(array_unique(array_map(fn($w) => $w->courseid, $writes)));
        $summary = get_string($courses === 1 ? 'summary:coursesone' : 'summary:courses', 'local_flow', $courses);
        $result = $applier->apply($wanted, $writes, $userid, $summary);
        // A new order, finish rule or cohort changes who may enter without changing any enrolment method.
        (new lock_enrolment())->sync_path($wanted->id);
        $transaction?->allow_commit();
        return ['id' => $wanted->id, 'revisionid' => $result['revisionid'],
            'applied' => array_merge($removed['applied'], $result['applied']),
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
        $this->enrolments($id);
        return (new applier($this->writers))->undo($this->get($id), $userid);
    }

    /**
     * Deletes a path: what it wrote and still owns goes, with its own cohort; everything else stays.
     *
     * @param int $id Path id
     * @param int $userid User
     * @return array{revisionid: int, applied: array, skipped: array}
     */
    public function delete(int $id, int $userid): array {
        $path = $this->get($id);
        $this->enrolments($id);
        $result = (new applier($this->writers))->remove_owned($path, $userid, get_string('summary:deleted', 'local_flow'));
        $this->repository->delete($path->id);
        (new path_cohort())->delete($path->id);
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

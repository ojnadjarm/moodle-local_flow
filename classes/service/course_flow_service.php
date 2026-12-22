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
 * Use cases of the editor: load, preview, apply, undo, turn off.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\availability\compiler;
use local_flow\course\moodle_course_adapter;
use local_flow\model\flow;
use local_flow\model\step;
use local_flow\store\flow_repository;
use local_flow\store\revision_repository;
use local_flow\write\planned_write;
use local_flow\write\writer_registry;

/**
 * Wires ports, planner and applier for one course flow; external functions call only this.
 */
final class course_flow_service {
    /** @var moodle_course_adapter Course port. */
    private moodle_course_adapter $port;
    /** @var writer_registry Writers. */
    private writer_registry $writers;

    /**
     * Builds the service for one course.
     *
     * @param int $courseid Course id
     */
    public function __construct(int $courseid) {
        $this->port = new moodle_course_adapter($courseid);
        $this->writers = writer_registry::course($this->port);
    }

    /**
     * Checks the user may change the course's flow.
     *
     * @param int $courseid Course id
     * @return \context_course
     */
    public static function require_edit(int $courseid): \context_course {
        $context = \context_course::instance($courseid);
        require_capability('local/flow:edit', $context);
        require_capability('moodle/course:update', $context);
        return $context;
    }

    /**
     * The flow as Moodle has it, with what the editor shows around it.
     *
     * @return array
     */
    public function load(): array {
        global $CFG;
        $flow = (new course_flow())->load($this->port);
        $courseid = $this->port->courseid();
        $groups = array_values(array_map(
            fn($g) => ['id' => (int) $g->id, 'name' => format_string($g->name, true, ['escape' => false])],
            groups_get_all_groups($courseid)
        ));
        $groupings = array_values(array_map(
            fn($g) => ['id' => (int) $g->id, 'name' => format_string($g->name, true, ['escape' => false])],
            groups_get_all_groupings($courseid)
        ));
        $history = array_map(fn($r) => ['id' => (int) $r->id, 'summary' => $r->summary, 'time' => (int) $r->timecreated,
            'undone' => (bool) $r->undone], (new revision_repository())->history($flow->id));
        return [
            'flow' => $flow->to_array(),
            'targets' => array_map(fn($t) => array_diff_key($t, ['json' => 1]), $this->port->targets()),
            'groups' => $groups,
            'groupings' => $groupings,
            'coursestart' => $this->port->course_start(),
            'history' => $history,
            'canundo' => (bool) (new revision_repository())->last_applied($flow->id),
            'readonly' => empty($CFG->enableavailability),
        ];
    }

    /**
     * The wanted flow from editor data, with server-owned fields from Moodle.
     *
     * @param array $data Flow array from the editor
     * @return flow
     */
    public function wanted(array $data): flow {
        $current = (new course_flow())->load($this->port);
        $known = array_column($this->port->targets(), 'key', 'key');
        $data['steps'] = array_values(array_filter(
            (array) ($data['steps'] ?? []),
            fn($s) => isset($known[($s['kind'] ?? '') . ':' . ($s['instanceid'] ?? 0)])
        ));
        $wanted = flow::from_array($data);
        $steps = array_map(fn(step $s) => $s->with(['needsupdate' => false, 'settings' => array_merge(
            array_diff_key($s->settings, ['sectionlinks' => true]),
            compiler::section_links($s, $this->port)
        )]), array_values($wanted->steps()));
        return $wanted->with(['steps' => $steps, 'needsupdate' => false, 'id' => $current->id, 'scope' => flow::SCOPE_COURSE,
            'contextid' => $current->contextid, 'courseid' => $current->courseid, 'name' => $current->name,
            'accesspolicy' => 'open', 'cohortid' => 0]);
    }

    /**
     * Planned writes with impact counts.
     *
     * @param flow $wanted Wanted flow
     * @return planned_write[]
     */
    public function preview(flow $wanted): array {
        if ($wanted->has_cycle()) {
            throw new \moodle_exception('error:cycle', 'local_flow');
        }
        if ($wanted->mode === flow::MODE_FREE) {
            return [];
        }
        $writes = (new planner($this->writers))->plan(planner::course_wants($wanted, $this->port), planner::seen($wanted));
        return (new impact())->measure($writes);
    }

    /**
     * Applies the wanted flow; switching to Free removes what the flow wrote.
     *
     * @param flow $wanted Wanted flow
     * @param int $userid User
     * @return array{revisionid: int, applied: array, skipped: array}
     */
    public function apply(flow $wanted, int $userid): array {
        $this->check_activities($wanted);
        $applier = new applier($this->writers);
        if ($wanted->mode === flow::MODE_FREE) {
            $stored = (new flow_repository())->save($wanted, $userid);
            return $applier->remove_owned($stored, $userid, get_string('summary:turnoff', 'local_flow'));
        }
        $writes = $this->preview($wanted);
        $summary = get_string(count($writes) === 1 ? 'summary:changedone' : 'summary:changed', 'local_flow', count($writes));
        $result = $applier->apply($wanted, $writes, $userid, $summary);
        return ['revisionid' => $result['revisionid'], 'applied' => $result['applied'], 'skipped' => $result['skipped']];
    }

    /**
     * Undoes the last apply.
     *
     * @param int $userid User
     * @return array{revisionid: int, applied: array, skipped: array}
     */
    public function undo(int $userid): array {
        $flow = (new flow_repository())->for_course($this->port->courseid());
        if (!$flow) {
            return ['revisionid' => 0, 'applied' => [], 'skipped' => []];
        }
        return (new applier($this->writers))->undo($flow, $userid);
    }

    /**
     * Requires the right to manage each activity whose restrictions would change.
     *
     * @param flow $wanted Wanted flow
     */
    private function check_activities(flow $wanted): void {
        if ($wanted->mode === flow::MODE_FREE) {
            return;
        }
        foreach (planner::course_wants($wanted, $this->port) as $want) {
            if ($want['kind'] === 'availability_cm') {
                require_capability('moodle/course:manageactivities', \context_module::instance($want['targetid']));
            }
        }
    }
}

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
 * Flows in the flow tables.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\store;

use local_flow\availability\compiler;
use local_flow\model\edge;
use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\model\step;

/**
 * Saves and loads flows; course-flow gates are not stored here, core holds them.
 */
final class flow_repository {
    /**
     * Saves a flow with its steps and edges.
     *
     * @param flow $flow Flow
     * @param int $userid User saving it
     * @return flow The flow with its id
     */
    public function save(flow $flow, int $userid): flow {
        global $DB;
        if ($flow->has_cycle()) {
            throw new \moodle_exception('error:cycle', 'local_flow');
        }
        $now = time();
        $row = (object) [
            'scope' => $flow->scope, 'contextid' => $flow->contextid, 'courseid' => $flow->courseid,
            'name' => \core_text::substr($flow->name, 0, 255), 'mode' => $flow->mode, 'accesspolicy' => $flow->accesspolicy,
            'cohortid' => $flow->cohortid, 'settings' => json_encode($flow->settings), 'needsupdate' => (int) $flow->needsupdate,
            'timemodified' => $now, 'usermodified' => $userid,
        ];
        $transaction = $DB->start_delegated_transaction();
        if ($flow->id) {
            $row->id = $flow->id;
            $DB->update_record('local_flow', $row);
        } else {
            $row->timecreated = $now;
            $row->id = $DB->insert_record('local_flow', $row);
        }
        $existing = [];
        foreach ($DB->get_records('local_flow_step', ['flowid' => $row->id]) as $record) {
            $existing[$record->kind . ':' . $record->instanceid] = $record;
        }
        $ids = [];
        foreach ($flow->steps() as $key => $step) {
            $record = (object) [
                'flowid' => $row->id, 'kind' => $step->kind, 'instanceid' => $step->instanceid, 'sortorder' => $step->sortorder,
                'x' => $step->x, 'y' => $step->y, 'label' => \core_text::substr($step->label, 0, 255),
                'settings' => json_encode($this->step_settings($flow, $step)), 'hash' => $step->hash,
                'needsupdate' => (int) $step->needsupdate,
            ];
            if (isset($existing[$key])) {
                $record->id = $existing[$key]->id;
                $DB->update_record('local_flow_step', $record);
                unset($existing[$key]);
            } else {
                $record->id = $DB->insert_record('local_flow_step', $record);
            }
            $ids[$key] = $record->id;
        }
        if ($existing) {
            $DB->delete_records_list('local_flow_step', 'id', array_column($existing, 'id'));
        }
        $DB->delete_records('local_flow_edge', ['flowid' => $row->id]);
        foreach ($flow->edges() as $edge) {
            $stored = $edge->kind === edge::SUGGESTED || $flow->scope === flow::SCOPE_PATH;
            if ($stored && isset($ids[$edge->from], $ids[$edge->to])) {
                $DB->insert_record('local_flow_edge', ['flowid' => $row->id, 'fromstepid' => $ids[$edge->from],
                    'tostepid' => $ids[$edge->to], 'kind' => $edge->kind, 'mode' => $edge->mode, 'anygroup' => $edge->anygroup]);
            }
        }
        $transaction->allow_commit();
        return $this->get((int) $row->id);
    }

    /**
     * What a step row stores in settings.
     *
     * @param flow $flow Flow
     * @param step $step Step
     * @return array
     */
    private function step_settings(flow $flow, step $step): array {
        $settings = $step->settings;
        unset($settings['meanings'], $settings['sections'], $settings['starts'], $settings['ends']);
        if ($flow->scope === flow::SCOPE_COURSE) {
            return array_merge($settings, compiler::meanings($step));
        }
        foreach ([gate::STARTS, gate::ENDS] as $type) {
            $found = $step->gates_of($type);
            if ($found) {
                $settings[$type] = $found[0]->time;
            }
        }
        return $settings;
    }

    /**
     * One flow, or null.
     *
     * @param int $id Flow id
     * @return flow|null
     */
    public function get(int $id): ?flow {
        global $DB;
        $row = $DB->get_record('local_flow', ['id' => $id]);
        return $row ? $this->build($row) : null;
    }

    /**
     * The flow of a course, or null when the course has none yet.
     *
     * @param int $courseid Course id
     * @return flow|null
     */
    public function for_course(int $courseid): ?flow {
        global $DB;
        $row = $DB->get_record('local_flow', ['scope' => flow::SCOPE_COURSE, 'courseid' => $courseid]);
        return $row ? $this->build($row) : null;
    }

    /**
     * Paths, optionally only those of some contexts.
     *
     * @param int[]|null $contextids Context ids, null = all
     * @return flow[]
     */
    public function paths(?array $contextids = null): array {
        global $DB;
        $params = ['scope' => flow::SCOPE_PATH];
        $where = 'scope = :scope';
        if ($contextids !== null) {
            if (!$contextids) {
                return [];
            }
            [$in, $inparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED);
            $where .= ' AND contextid ' . $in;
            $params += $inparams;
        }
        return array_values(array_map(
            fn($row) => $this->build($row),
            $DB->get_records_select('local_flow', $where, $params, 'name, id')
        ));
    }

    /**
     * Paths holding a course.
     *
     * @param int $courseid Course id
     * @return flow[]
     */
    public function paths_with_course(int $courseid): array {
        global $DB;
        $sql = "SELECT DISTINCT f.*
                  FROM {local_flow} f
                  JOIN {local_flow_step} s ON s.flowid = f.id
                 WHERE f.scope = :scope AND s.kind = :kind AND s.instanceid = :courseid";
        $rows = $DB->get_records_sql($sql, ['scope' => flow::SCOPE_PATH, 'kind' => step::COURSE, 'courseid' => $courseid]);
        return array_values(array_map(fn($row) => $this->build($row), $rows));
    }

    /**
     * Flags a flow, and optionally one step, as needing an update.
     *
     * @param int $flowid Flow id
     * @param string|null $stepkey Step key
     */
    public function flag(int $flowid, ?string $stepkey = null): void {
        global $DB;
        $DB->set_field('local_flow', 'needsupdate', 1, ['id' => $flowid]);
        if ($stepkey) {
            [$kind, $instanceid] = explode(':', $stepkey);
            $DB->set_field('local_flow_step', 'needsupdate', 1, ['flowid' => $flowid, 'kind' => $kind,
                'instanceid' => (int) $instanceid]);
        }
    }

    /**
     * Deletes a flow and everything stored with it.
     *
     * @param int $id Flow id
     */
    public function delete(int $id): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $revisions = $DB->get_fieldset_select('local_flow_revision', 'id', 'flowid = ?', [$id]);
        if ($revisions) {
            $DB->delete_records_list('local_flow_rev_item', 'revisionid', $revisions);
        }
        foreach (['local_flow_revision', 'local_flow_owned', 'local_flow_edge', 'local_flow_step'] as $table) {
            $DB->delete_records($table, ['flowid' => $id]);
        }
        $DB->delete_records('local_flow', ['id' => $id]);
        $transaction->allow_commit();
    }

    /**
     * Builds the model from rows.
     *
     * @param \stdClass $row Flow row
     * @return flow
     */
    private function build(\stdClass $row): flow {
        global $DB;
        $records = $DB->get_records('local_flow_step', ['flowid' => $row->id], 'sortorder, id');
        $keys = [];
        foreach ($records as $record) {
            $keys[$record->id] = $record->kind . ':' . $record->instanceid;
        }
        $after = [];
        $suggested = [];
        foreach ($DB->get_records('local_flow_edge', ['flowid' => $row->id], 'id') as $edge) {
            if (!isset($keys[$edge->fromstepid], $keys[$edge->tostepid])) {
                continue;
            }
            if ($edge->kind === edge::SUGGESTED) {
                $suggested[] = new edge($keys[$edge->fromstepid], $keys[$edge->tostepid], edge::SUGGESTED);
            } else {
                $after[$edge->tostepid][$edge->anygroup][] = $edge;
            }
        }
        $steps = [];
        foreach ($records as $record) {
            $settings = (array) json_decode((string) $record->settings, true);
            $gates = [];
            foreach ($after[$record->id] ?? [] as $group) {
                $sources = array_map(fn($e) => new source(source::COURSE, (int) explode(':', $keys[$e->fromstepid])[1]), $group);
                $gates[] = gate::after($sources, $group[0]->mode);
            }
            if ($row->scope === flow::SCOPE_PATH) {
                foreach ([gate::STARTS, gate::ENDS] as $type) {
                    if (!empty($settings[$type])) {
                        $gates[] = gate::$type((int) $settings[$type]);
                    }
                    unset($settings[$type]);
                }
            }
            $steps[] = new step(
                $record->kind,
                (int) $record->instanceid,
                $gates,
                $record->label,
                $record->x === null ? null : (float) $record->x,
                $record->y === null ? null : (float) $record->y,
                $settings,
                $record->hash,
                (bool) $record->needsupdate,
                (int) $record->sortorder
            );
        }
        return new flow(
            $row->scope,
            $steps,
            $suggested,
            (int) $row->id,
            (int) $row->contextid,
            (int) $row->courseid,
            $row->name,
            $row->mode,
            $row->accesspolicy,
            (int) $row->cohortid,
            (array) json_decode((string) $row->settings, true),
            (bool) $row->needsupdate
        );
    }
}

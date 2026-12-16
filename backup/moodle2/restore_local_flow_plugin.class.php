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
 * Restore of a course's flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the course flow and points its steps at the restored sections and activities.
 */
class restore_local_flow_plugin extends restore_local_plugin {
    /** @var int Restored flow id, 0 when skipped. */
    private int $flowid = 0;

    /**
     * Paths at course level.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element('local_flow', $this->get_pathfor('/flow')),
            new restore_path_element('local_flow_step', $this->get_pathfor('/flow/steps/step')),
            new restore_path_element('local_flow_edge', $this->get_pathfor('/flow/edges/edge')),
        ];
    }

    /**
     * The flow row; a course that already has a flow keeps its own.
     *
     * @param array $data Flow data
     */
    public function process_local_flow($data) {
        global $DB;
        $data = (object) $data;
        $courseid = $this->task->get_courseid();
        if ($DB->record_exists('local_flow', ['courseid' => $courseid, 'scope' => 'course'])) {
            return;
        }
        $oldid = $data->id;
        unset($data->id);
        $data->scope = 'course';
        $data->courseid = $courseid;
        $data->contextid = \context_course::instance($courseid)->id;
        $data->cohortid = 0;
        $data->usermodified = $this->task->get_userid();
        $this->flowid = $DB->insert_record('local_flow', $data);
        $this->set_mapping('local_flow', $oldid, $this->flowid);
    }

    /**
     * A step, still with its old section or activity id.
     *
     * @param array $data Step data
     */
    public function process_local_flow_step($data) {
        global $DB;
        if (!$this->flowid) {
            return;
        }
        $data = (object) $data;
        $oldid = $data->id;
        unset($data->id);
        $data->flowid = $this->flowid;
        $this->set_mapping('local_flow_step', $oldid, $DB->insert_record('local_flow_step', $data));
    }

    /**
     * A suggested edge between restored steps.
     *
     * @param array $data Edge data
     */
    public function process_local_flow_edge($data) {
        global $DB;
        $data = (object) $data;
        $from = $this->get_mappingid('local_flow_step', $data->fromstepid);
        $to = $this->get_mappingid('local_flow_step', $data->tostepid);
        if (!$this->flowid || !$from || !$to) {
            return;
        }
        unset($data->id);
        $data->flowid = $this->flowid;
        $data->fromstepid = $from;
        $data->tostepid = $to;
        $DB->insert_record('local_flow_edge', $data);
    }

    /**
     * Once sections and activities exist: new ids, new hashes, steps left out of the backup dropped.
     */
    public function after_restore_course() {
        if ($this->flowid) {
            (new \local_flow\store\restore_remapper())->remap(
                $this->flowid,
                $this->task->get_courseid(),
                fn(string $kind, int $oldid) => (int) $this->get_mappingid(
                    $kind === 'cm' ? 'course_module' : 'course_section',
                    $oldid
                )
            );
        }
    }
}

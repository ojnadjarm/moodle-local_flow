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
 * Turns the cohort enrolments that paths made into their own.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\upgrade;

use local_flow\model\flow;
use local_flow\model\step;
use local_flow\path\gates;
use local_flow\path\lock_enrolment;
use local_flow\path\open_gate;
use local_flow\store\flow_repository;
use local_flow\store\owned_ledger;
use local_flow\write\enrol_instance;
use local_flow\write\lock_instance;

/**
 * Moodle's cohort sync ends every suspension, and nobody can suspend in it by hand. The enrolment is changed where it stands:
 * the same people stay in with the same dates and grades, and who is suspended stays suspended.
 */
final class enrolment_migration {
    /**
     * Builds the migration.
     *
     * @param flow_repository $repository Flow tables
     * @param lock_enrolment $locks The paths' enrolments
     * @param owned_ledger $ledger What paths own
     */
    public function __construct(
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
        /** @var lock_enrolment The paths' enrolments. */
        private readonly lock_enrolment $locks = new lock_enrolment(),
        /** @var owned_ledger What paths own. */
        private readonly owned_ledger $ledger = new owned_ledger(),
    ) {
    }

    /**
     * Changes every cohort enrolment a path made and a path still lives on; one made by hand is not touched.
     */
    public function run(): void {
        global $DB;
        if (!enrol_is_enabled('self')) {
            return;
        }
        foreach ($DB->get_records('local_flow_owned', ['kind' => enrol_instance::KIND], 'id') as $owned) {
            $courseid = (int) $owned->targetid;
            foreach ((array) (json_decode((string) $owned->ownerdata, true)['instances'] ?? []) as $cohortid => $instanceid) {
                $instance = $DB->get_record('enrol', ['id' => $instanceid, 'courseid' => $courseid, 'enrol' => 'cohort']);
                $paths = $instance ? $this->living_on($courseid, (int) $cohortid) : [];
                if (!$paths) {
                    continue;
                }
                $transaction = $DB->start_delegated_transaction();
                $this->ledger->disown((int) $owned->flowid, enrol_instance::KIND, $courseid);
                foreach (array_values($paths) as $i => $path) {
                    if ($i === 0) {
                        $this->convert($instance, $path);
                    } else {
                        $this->locks->add($courseid, $path->id, open_gate::POLICY);
                        $this->locks->sync_path($path->id, $courseid);
                    }
                    $this->own($path, $courseid);
                }
                $transaction->allow_commit();
            }
        }
        foreach ($this->repository->paths() as $path) {
            $this->history($path);
        }
    }

    /**
     * Paths that let a cohort into a course from the start and have no enrolment of their own there.
     *
     * @param int $courseid Course id
     * @param int $cohortid Cohort id
     * @return flow[]
     */
    private function living_on(int $courseid, int $cohortid): array {
        return array_filter($this->repository->paths_with_course($courseid), fn(flow $path) => $path->cohortid === $cohortid
            && !gates::of($path->accesspolicy)->locks($path->step(step::COURSE . ':' . $courseid))
            && !$this->locks->instance($courseid, $path->id));
    }

    /**
     * Turns a cohort enrolment into a path's own.
     *
     * @param \stdClass $instance Cohort enrolment instance
     * @param flow $path Path
     */
    private function convert(\stdClass $instance, flow $path): void {
        global $DB;
        $context = \context_course::instance($instance->courseid);
        $people = $DB->get_records_sql("SELECT ue.id, ue.userid, ue.status, cm.id AS member
                                          FROM {user_enrolments} ue
                                     LEFT JOIN {cohort_members} cm ON cm.userid = ue.userid AND cm.cohortid = ?
                                         WHERE ue.enrolid = ?", [$instance->customint1, $instance->id]);
        $this->locks->take_over($instance, $path->id);
        foreach ($people as $ue) {
            if ($instance->roleid) {
                role_assign($instance->roleid, $ue->userid, $context->id);
                role_unassign($instance->roleid, $ue->userid, $context->id, 'enrol_cohort', $instance->id);
            }
            if ((int) $ue->status === ENROL_USER_SUSPENDED && !$ue->member) {
                // Moodle suspended them when they left the cohort: back in it, they get in.
                $this->locks->keep_out((int) $ue->id, false);
            }
        }
        $DB->set_field('groups_members', 'component', 'enrol_self', ['component' => 'enrol_cohort', 'itemid' => $instance->id]);
    }

    /**
     * Records a path's enrolment as its own work, so that deleting the path takes it back.
     *
     * @param flow $path Path
     * @param int $courseid Course id
     */
    private function own(flow $path, int $courseid): void {
        $hash = sha1((string) (new lock_instance())->current($courseid));
        $data = ['paths' => [$path->id => open_gate::POLICY]];
        $this->ledger->own($path->id, lock_instance::KIND, $courseid, $hash, 0, $data);
    }

    /**
     * Rewrites the saves that can still be undone: the path's cohort joining a course is its own enrolment there now.
     *
     * @param flow $path Path
     */
    private function history(flow $path): void {
        global $DB;
        $items = $DB->get_records_sql("SELECT i.*
                                         FROM {local_flow_rev_item} i
                                         JOIN {local_flow_revision} r ON r.id = i.revisionid
                                        WHERE r.flowid = ? AND r.undone = 0 AND i.kind = ?", [$path->id, enrol_instance::KIND]);
        foreach ($items as $item) {
            if (!$this->locks->instance((int) $item->targetid, $path->id)) {
                continue;
            }
            $same = ['revisionid' => $item->revisionid, 'targetid' => $item->targetid, 'kind' => lock_instance::KIND];
            $lock = $DB->get_record('local_flow_rev_item', $same);
            $states = [];
            foreach (['databefore', 'dataafter'] as $side) {
                $states[$side] = $lock ? (string) $lock->$side : '{}';
                if (isset(json_decode((string) $item->$side, true)[$path->cohortid])) {
                    $mode = json_decode($states[$side], true)[$path->id] ?? open_gate::POLICY;
                    $states[$side] = lock_instance::with_path($states[$side], $path->id, $mode);
                }
            }
            $DB->update_record('local_flow_rev_item', ['id' => $lock->id ?? $item->id, 'kind' => lock_instance::KIND] + $states);
            if ($lock) {
                $DB->delete_records('local_flow_rev_item', ['id' => $item->id]);
            }
        }
    }
}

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
 * Drift observers.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow;

use local_flow\path\finished_when;
use local_flow\path\gates;
use local_flow\path\lock_enrolment;
use local_flow\path\open_gate;
use local_flow\service\applier;
use local_flow\service\drift;
use local_flow\store\flow_repository;

/**
 * Turns course changes into "Needs update" flags.
 */
final class observer {
    /**
     * An activity or the course changed: check the course flow, and the paths whose picked activities are all gone.
     *
     * @param \core\event\base $event Event
     */
    public static function course_changed(\core\event\base $event): void {
        if ($event->courseid && $event->courseid != SITEID) {
            (new drift())->course((int) $event->courseid);
            $finished = new finished_when();
            $repository = new flow_repository();
            foreach ($repository->paths_with_course((int) $event->courseid) as $path) {
                $step = $path->step('course:' . $event->courseid);
                $rule = $finished->rule($step->instanceid, $step->settings);
                if ($rule['type'] === finished_when::ACTIVITIES && !$rule['cmids'] && !$step->needsupdate) {
                    $repository->flag($path->id, $step->key());
                }
            }
        }
    }

    /**
     * A deleted course takes its own flow with it and leaves every path it was in; those paths are flagged and what
     * waited for it opens.
     *
     * @param \core\event\course_deleted $event Event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        $repository = new flow_repository();
        $own = $repository->for_course((int) $event->objectid);
        if ($own) {
            $repository->delete($own->id);
        }
        foreach ($repository->paths_with_course((int) $event->objectid) as $path) {
            $saved = $repository->save($path->without_step('course:' . $event->objectid), (int) $event->userid);
            $repository->flag($saved->id);
            if ($saved->accesspolicy !== open_gate::POLICY) {
                (new lock_enrolment())->sync_path($saved->id);
            }
        }
    }

    /**
     * Criteria, a cohort enrolment or a path's own enrolment changed by hand in a course: its paths are flagged.
     *
     * @param \core\event\base $event Event
     */
    public static function path_course_changed(\core\event\base $event): void {
        if (applier::writing() || !$event->courseid) {
            return;
        }
        if ($event instanceof \core\event\enrol_instance_deleted && ($event->other['enrol'] ?? '') !== 'cohort') {
            $instance = $event->get_record_snapshot('enrol', $event->objectid);
            if ($instance->enrol !== 'self' || $instance->customchar1 !== lock_enrolment::MARK) {
                return;
            }
        }
        $repository = new flow_repository();
        foreach ($repository->paths_with_course((int) $event->courseid) as $path) {
            $repository->flag($path->id, 'course:' . $event->courseid);
        }
    }

    /**
     * A deleted cohort flags the paths it took, and their courses close for its members.
     *
     * @param \core\event\cohort_deleted $event Event
     */
    public static function cohort_deleted(\core\event\cohort_deleted $event): void {
        $repository = new flow_repository();
        foreach ($repository->paths() as $path) {
            if ($path->cohortid === (int) $event->objectid) {
                $repository->flag($path->id);
                (new lock_enrolment())->sync_path($path->id);
            }
        }
    }

    /**
     * A learner finished an activity or a course: the next course of a locked path opens at once.
     *
     * @param \core\event\base $event course_completed or course_module_completion_updated
     */
    public static function completion_changed(\core\event\base $event): void {
        $userid = (int) ($event->relateduserid ?: $event->userid);
        if (!$userid || !$event->courseid) {
            return;
        }
        foreach ((new flow_repository())->paths_with_course((int) $event->courseid) as $path) {
            if ($path->accesspolicy !== open_gate::POLICY && in_array($path->accesspolicy, gates::POLICIES, true)) {
                (new lock_enrolment())->sync_user($path, $userid, true);
            }
        }
    }

    /**
     * A suspension that ended is no longer the path's own, nor is one saved again without a date, as the bulk edit of the
     * Participants page does: somebody keeps the learner out.
     *
     * @param \core\event\base $event user_enrolment_updated or user_enrolment_deleted
     */
    public static function enrolment_changed(\core\event\base $event): void {
        global $DB;
        if (lock_enrolment::suspending((int) $event->objectid)) {
            return;
        }
        $dated = 'id = ? AND status = ? AND (timestart > 0 OR timeend > 0)';
        if (!$DB->record_exists_select('user_enrolments', $dated, [$event->objectid, ENROL_USER_SUSPENDED])) {
            $DB->delete_records('local_flow_waiting', ['userenrolmentid' => $event->objectid]);
        }
    }

    /**
     * Someone joined or left a cohort: their place on the paths taken by that cohort follows.
     *
     * @param \core\event\base $event cohort_member_added or cohort_member_removed
     */
    public static function cohort_member_changed(\core\event\base $event): void {
        foreach ((new flow_repository())->paths() as $path) {
            if ($path->cohortid === (int) $event->objectid) {
                (new lock_enrolment())->sync_user($path, (int) $event->relateduserid, false);
            }
        }
    }
}

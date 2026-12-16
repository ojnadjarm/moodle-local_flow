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

use local_flow\service\applier;
use local_flow\service\drift;
use local_flow\store\flow_repository;

/**
 * Turns course changes into "Needs update" flags.
 */
final class observer {
    /**
     * An activity or the course changed: check the course flow.
     *
     * @param \core\event\base $event Event
     */
    public static function course_changed(\core\event\base $event): void {
        if ($event->courseid && $event->courseid != SITEID) {
            (new drift())->course((int) $event->courseid);
        }
    }

    /**
     * A deleted course takes its own flow with it and leaves every path it was in; those paths are flagged.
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
        }
    }

    /**
     * Criteria or a cohort enrolment changed by hand in a course: its paths are flagged.
     *
     * @param \core\event\base $event Event
     */
    public static function path_course_changed(\core\event\base $event): void {
        if (applier::writing() || !$event->courseid) {
            return;
        }
        if ($event instanceof \core\event\enrol_instance_deleted && ($event->other['enrol'] ?? '') !== 'cohort') {
            return;
        }
        $repository = new flow_repository();
        foreach ($repository->paths_with_course((int) $event->courseid) as $path) {
            $repository->flag($path->id, 'course:' . $event->courseid);
        }
    }

    /**
     * A deleted cohort flags the paths it took.
     *
     * @param \core\event\cohort_deleted $event Event
     */
    public static function cohort_deleted(\core\event\cohort_deleted $event): void {
        $repository = new flow_repository();
        foreach ($repository->paths() as $path) {
            if ($path->cohortid === (int) $event->objectid) {
                $repository->flag($path->id);
            }
        }
    }
}

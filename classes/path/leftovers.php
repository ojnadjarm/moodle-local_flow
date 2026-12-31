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
 * Locks and cohorts left behind by a path or an install that is gone.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * Turns them into plain Moodle enrolments and cohorts: nobody's access changes and no other path can take them for its own.
 */
final class leftovers {
    /**
     * Lets go of locks and path cohorts.
     *
     * @param bool $all Every one, or only those whose path is gone or no longer has the course
     */
    public static function release(bool $all): void {
        global $DB;
        $mark = ['enrol' => 'self', 'customchar1' => lock_enrolment::MARK];
        foreach ($DB->get_records('enrol', $mark, '', 'id, courseid, customint8') as $lock) {
            $step = ['flowid' => $lock->customint8, 'kind' => 'course', 'instanceid' => $lock->courseid];
            if ($all || !$DB->record_exists('local_flow_step', $step)) {
                $DB->update_record('enrol', (object) ['id' => $lock->id, 'customchar1' => null, 'customint7' => null,
                    'customint8' => null]);
            }
        }
        foreach ($DB->get_records('cohort', ['component' => 'local_flow'], '', 'id, idnumber') as $cohort) {
            $pathid = (int) substr((string) $cohort->idnumber, strlen(path_cohort::PREFIX));
            if ($all || !$DB->record_exists('local_flow', ['id' => $pathid])) {
                $DB->update_record('cohort', (object) ['id' => $cohort->id, 'component' => '', 'idnumber' => null]);
            }
        }
    }
}

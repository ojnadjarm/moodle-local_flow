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
 * Holds each later course back until the courses before it are finished.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\step;
use local_flow\write\lock_instance;

/**
 * Hidden (enrolled but suspended) or Not enrolled until the previous course is finished; Moodle's enrolment enforces it.
 */
final class lock_gate implements course_gate {
    /** @var string Enrolled from the start, suspended until the previous course is finished. */
    public const HIDDEN = 'hidden';
    /** @var string Enrolled only once the previous course is finished. */
    public const ENROL = 'enrol';

    /**
     * Builds the gate.
     *
     * @param string $mode HIDDEN or ENROL
     * @param lock_enrolment $locks Lock enrolments
     */
    public function __construct(
        /** @var string HIDDEN or ENROL. */
        private readonly string $mode,
        /** @var lock_enrolment Lock enrolments. */
        private readonly lock_enrolment $locks = new lock_enrolment(),
    ) {
    }

    #[\Override]
    public function locks(step $step): bool {
        return (bool) $step->gates_of(gate::AFTER);
    }

    #[\Override]
    public function plan(flow $path): array {
        return self::wants($path, fn(step $step) => $this->locks($step) ? $this->mode : open_gate::POLICY);
    }

    #[\Override]
    public function enforced(flow $path, step $step, int $userid): bool {
        return $this->locks($step) && $this->locks->instance($step->instanceid, $path->id) !== null;
    }

    /**
     * The path's own enrolment, a lock or open, wanted in every course.
     *
     * @param flow $path Path
     * @param callable $mode fn(step): string, the policy a course gets
     * @return array[] Wants for the planner
     */
    public static function wants(flow $path, callable $mode): array {
        global $DB;
        $writer = new lock_instance();
        $wants = [];
        foreach ($path->steps() as $step) {
            $course = $DB->get_record('course', ['id' => $step->instanceid]);
            if (!$course) {
                continue;
            }
            $want = $mode($step);
            if ($want === open_gate::POLICY && (!$path->cohortid || !enrol_is_enabled('self'))) {
                $want = null;
            }
            $refused = match (true) {
                $want === null => '',
                !$path->cohortid => get_string('refused:locknocohort', 'local_flow'),
                !enrol_is_enabled('self') => get_string('refused:lockselfoff', 'local_flow'),
                default => '',
            };
            $wants[] = ['kind' => lock_instance::KIND, 'targetid' => (int) $course->id,
                'label' => format_string($course->fullname, true, ['escape' => false]),
                'after' => lock_instance::with_path($writer->current((int) $course->id), $path->id, $want),
                'courseid' => (int) $course->id, 'refused' => $refused];
        }
        return $wants;
    }
}

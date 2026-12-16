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
 * Tests for a path's cohort enrolment.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\service\applier;
use local_flow\service\planner;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use local_flow\write\enrol_instance;
use local_flow\write\writer_registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A cohort joins every course of a path; deleting the path removes only what it made.
 */
#[CoversClass(cohort_enrolment_adapter::class)]
#[CoversClass(enrol_instance::class)]
final class enrolment_test extends \advanced_testcase {
    /**
     * Apply enrols the cohort in five courses; delete leaves the hand-made instance.
     */
    public function test_enrol_and_delete(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $port = new cohort_enrolment_adapter();
        $writers = new writer_registry([new enrol_instance($port)]);
        $cohort = $gen->create_cohort(['name' => 'Starters']);
        $other = $gen->create_cohort(['name' => 'Staff']);
        $member = $gen->create_user();
        cohort_add_member($cohort->id, $member->id);
        $courses = [];
        for ($i = 0; $i < 5; $i++) {
            $courses[] = $gen->create_course();
        }
        $handmade = $port->add($courses[0]->id, $other->id);

        $wants = [];
        foreach ($courses as $course) {
            $wants[] = ['kind' => enrol_instance::KIND, 'targetid' => $course->id, 'label' => $course->fullname,
                'after' => enrol_instance::with_cohort((new enrol_instance($port))->current($course->id), $cohort->id),
                'courseid' => $course->id];
        }
        $writes = (new planner($writers))->plan($wants);
        $this->assertSame('Everyone in “Starters”, “Staff”', $writes[0]->afterwords);
        $flow = registry::path('linear', 'Onboarding', \context_system::instance()->id, array_column($courses, 'id'));
        $applier = new applier($writers);
        $result = $applier->apply($flow, $writes, 2, 'Apply');
        foreach ($courses as $course) {
            $this->assertTrue(is_enrolled(\context_course::instance($course->id), $member));
        }

        $applier->remove_owned($result['flow'], 2, 'Delete');
        (new flow_repository())->delete($result['flow']->id);
        $this->assertSame([$other->id => $handmade], $port->cohorts($courses[0]->id));
        foreach ($courses as $course) {
            $this->assertFalse(is_enrolled(\context_course::instance($course->id), $member));
            $this->assertArrayNotHasKey($cohort->id, $port->cohorts($course->id));
        }
    }
}

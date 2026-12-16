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
 * Tests for planning, applying and undoing a path.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\model\gate;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A five-course path end to end.
 */
#[CoversClass(path_service::class)]
#[CoversClass(\local_flow\observer::class)]
final class path_service_test extends \advanced_testcase {
    /**
     * Review lists five courses; Apply writes them; Undo restores dates and enrolments; completion is never touched.
     */
    public function test_preview_apply_undo_delete_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $cohort = $gen->create_cohort();
        $member = $gen->create_user();
        cohort_add_member($cohort->id, $member->id);
        $courses = [];
        for ($i = 0; $i < 5; $i++) {
            $course = $gen->create_course(['enablecompletion' => 0, 'startdate' => 1000000, 'enddate' => 0]);
            $gen->create_module('page', ['course' => $course->id, 'completion' => 0]);
            $courses[] = $course;
        }
        $repository = new flow_repository();
        $path = registry::path('linear', 'Onboarding', \context_system::instance()->id, array_column($courses, 'id'));
        $path = $path->with(['cohortid' => (int) $cohort->id]);
        $second = $path->step('course:' . $courses[1]->id);
        $path = $path->with_step($second->with_gates(array_merge($second->gates, [gate::starts(2000000), gate::ends(3000000)])));
        $path = $repository->save($path, 2);

        $service = new path_service();
        $wanted = $service->wanted($path->id, $path->to_array());
        $writes = $service->preview($wanted);
        $this->assertSame(
            array_map('intval', array_column($courses, 'id')),
            array_values(array_unique(array_map(fn($w) => $w->courseid, $writes)))
        );
        $kinds = array_map(fn($w) => $w->kind, array_filter($writes, fn($w) => $w->courseid == $courses[1]->id));
        $this->assertSame(['course_field', 'enrol_instance'], array_values($kinds));
        $field = array_values(array_filter($writes, fn($w) => $w->courseid == $courses[1]->id))[0];
        $this->assertStringContainsString('starts', $field->afterwords);

        $result = $service->apply($wanted, 2);
        $this->assertSame(6, count($result['applied']));
        $this->assertEquals(0, $DB->get_field('course', 'enablecompletion', ['id' => $courses[0]->id]));
        [$incourses, $params] = $DB->get_in_or_equal(array_column($courses, 'id'));
        $this->assertEquals(0, $DB->count_records_select('course_modules', "course $incourses AND completion <> 0", $params));
        $this->assertEquals(2000000, $DB->get_field('course', 'startdate', ['id' => $courses[1]->id]));
        $this->assertTrue(is_enrolled(\context_course::instance($courses[4]->id), $member));
        $this->assertSame([], $service->preview($service->wanted($path->id, $path->to_array())));

        $undo = $service->undo($path->id, 2);
        $this->assertSame([], $undo['skipped']);
        foreach ($courses as $course) {
            $this->assertEquals(0, $DB->get_field('course', 'enablecompletion', ['id' => $course->id]));
            $this->assertFalse($DB->record_exists('course_completion_criteria', ['course' => $course->id]));
            $this->assertFalse(is_enrolled(\context_course::instance($course->id), $member));
        }
        $this->assertEquals(1000000, $DB->get_field('course', 'startdate', ['id' => $courses[1]->id]));
        $this->assertFalse($repository->get($path->id)->needsupdate);

        delete_course($courses[2], false);
        $stored = $repository->get($path->id);
        $this->assertTrue($stored->needsupdate);
        $this->assertCount(4, $stored->steps());
    }
}

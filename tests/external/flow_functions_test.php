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
 * Tests for the editor's external functions.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\external;

use local_flow\service\planner_test;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * get, preview, apply and undo as a teacher; refused for a student.
 */
#[CoversClass(get_flow::class)]
#[CoversClass(preview_flow::class)]
#[CoversClass(apply_flow::class)]
#[CoversClass(undo_flow::class)]
final class flow_functions_test extends \core_external\tests\externallib_testcase {
    /**
     * Course, its activities and a teacher and a student.
     *
     * @return array
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        [$course, $page, $quiz, $other, $port] = planner_test::course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        return [$course, $page, $other, $port, $teacher, $student];
    }

    /**
     * The loaded flow with one activity locked after the page.
     *
     * @param int $courseid Course id
     * @param int $pagecmid Page cmid
     * @param int $othercmid Locked cmid
     * @return string JSON
     */
    private function locked(int $courseid, int $pagecmid, int $othercmid): string {
        $loaded = json_decode(get_flow::execute('course', $courseid)['json'], true);
        $flow = $loaded['flow'];
        $flow['mode'] = 'guided';
        foreach ($flow['steps'] as $i => $step) {
            if ($step['kind'] === 'cm' && $step['instanceid'] == $othercmid) {
                $flow['steps'][$i]['gates'] = [['type' => 'after', 'show' => true, 'mode' => 'done',
                    'sources' => [['kind' => 'cm', 'id' => $pagecmid]]]];
            }
        }
        return json_encode($flow);
    }

    /**
     * A teacher loads, previews, applies and undoes.
     */
    public function test_teacher_round_trip(): void {
        [$course, $page, $other, $port, $teacher] = $this->setup_course();
        $this->setUser($teacher);
        $loaded = json_decode(get_flow::execute('course', $course->id)['json'], true);
        $this->assertSame('course', $loaded['flow']['scope']);
        $this->assertNotEmpty($loaded['targets']);
        $this->assertFalse($loaded['canundo']);

        $wanted = $this->locked($course->id, $page->cmid, $other->cmid);
        $preview = preview_flow::execute('course', $course->id, $wanted);
        $preview = \core_external\external_api::clean_returnvalue(preview_flow::execute_returns(), $preview);
        $this->assertCount(1, $preview['writes']);
        $this->assertSame('After “Welcome” is done', $preview['writes'][0]['after']);

        $result = apply_flow::execute('course', $course->id, $wanted);
        $result = \core_external\external_api::clean_returnvalue(apply_flow::execute_returns(), $result);
        $this->assertSame(['Next'], $result['applied']);
        $this->assertNotNull($port->current('cm:' . $other->cmid));
        $this->assertTrue(json_decode(get_flow::execute('course', $course->id)['json'], true)['canundo']);

        $undo = undo_flow::execute('course', $course->id);
        $undo = \core_external\external_api::clean_returnvalue(undo_flow::execute_returns(), $undo);
        $this->assertGreaterThan(0, $undo['revisionid']);
        $this->assertNull($port->current('cm:' . $other->cmid));
    }

    /**
     * Turning the flow off through apply removes what it wrote.
     */
    public function test_turn_off(): void {
        [$course, $page, $other, $port, $teacher] = $this->setup_course();
        $this->setUser($teacher);
        apply_flow::execute('course', $course->id, $this->locked($course->id, $page->cmid, $other->cmid));
        $flow = json_decode(get_flow::execute('course', $course->id)['json'], true)['flow'];
        $flow['mode'] = 'free';
        apply_flow::execute('course', $course->id, json_encode($flow));
        $this->assertNull($port->current('cm:' . $other->cmid));
    }

    /**
     * A section nobody can mark done waits on the fix: Apply turns on manual completion and keeps it when the flow goes off.
     */
    public function test_mark_as_done_fix(): void {
        global $DB;
        [$course, $page, $other, $port, $teacher] = $this->setup_course();
        $this->setUser($teacher);
        $sectionid = (int) $DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 2]);
        $flow = json_decode(get_flow::execute('course', $course->id)['json'], true)['flow'];
        $flow['mode'] = 'guided';
        foreach ($flow['steps'] as $i => $step) {
            if ($step['kind'] === 'cm' && $step['instanceid'] == $page->cmid) {
                $flow['steps'][$i]['gates'] = [['type' => 'after', 'show' => true, 'mode' => 'done',
                    'sources' => [['kind' => 'section', 'id' => $sectionid]]]];
            }
            if ($step['kind'] === 'cm' && $step['instanceid'] == $other->cmid) {
                $flow['steps'][$i]['settings'] = ['track' => true];
            }
        }
        $preview = preview_flow::execute('course', $course->id, json_encode($flow));
        $preview = \core_external\external_api::clean_returnvalue(preview_flow::execute_returns(), $preview);
        $kinds = array_column($preview['writes'], 'kind');
        sort($kinds);
        $this->assertSame(['availability_cm', 'cm_completion'], $kinds);

        apply_flow::execute('course', $course->id, json_encode($flow));
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $DB->get_field('course_modules', 'completion', ['id' => $other->cmid]));
        $this->assertStringContainsString((string) $other->cmid, (string) $port->current('cm:' . $page->cmid));

        $flow = json_decode(get_flow::execute('course', $course->id)['json'], true)['flow'];
        $flow['mode'] = 'free';
        apply_flow::execute('course', $course->id, json_encode($flow));
        $this->assertNull($port->current('cm:' . $page->cmid));
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $DB->get_field('course_modules', 'completion', ['id' => $other->cmid]));
    }

    /**
     * Students may not call any of them.
     */
    public function test_student_refused(): void {
        [$course, , , , , $student] = $this->setup_course();
        $this->setUser($student);
        foreach (['get', 'preview', 'apply', 'undo'] as $name) {
            try {
                match ($name) {
                    'get' => get_flow::execute('course', $course->id),
                    'preview' => preview_flow::execute('course', $course->id, '{}'),
                    'apply' => apply_flow::execute('course', $course->id, '{}'),
                    'undo' => undo_flow::execute('course', $course->id),
                };
                $this->fail($name . ' was allowed');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }
    }
}

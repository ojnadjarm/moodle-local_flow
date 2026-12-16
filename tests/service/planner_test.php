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
 * Tests for the planner.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\course\moodle_course_adapter;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\write\writer_registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Diff and conflicts on a real course.
 */
#[CoversClass(planner::class)]
#[CoversClass(course_flow::class)]
final class planner_test extends \advanced_testcase {
    /**
     * A course with a tracked page in section 1, a quiz in section 1 and a page in section 2.
     *
     * @return array [course, page, quiz, other, port]
     */
    public static function course(): array {
        $gen = \advanced_testcase::getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'numsections' => 2]);
        $page = $gen->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Welcome',
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'section' => 1, 'name' => 'Check', 'grade' => 10,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $other = $gen->create_module('page', ['course' => $course->id, 'section' => 2, 'name' => 'Next']);
        return [$course, $page, $quiz, $other, new moodle_course_adapter($course->id)];
    }

    /**
     * Nothing changed: nothing planned; one step changed: only it is planned, in plain words.
     */
    public function test_unchanged_steps_drop_out(): void {
        $this->resetAfterTest();
        [, $page, , $other, $port] = self::course();
        $flow = (new course_flow())->load($port);
        $planner = new planner(writer_registry::course($port));
        $this->assertSame([], $planner->plan(planner::course_wants($flow, $port), planner::seen($flow)));

        $key = 'cm:' . $other->cmid;
        $flow = $flow->with_step($flow->step($key)->with_gates([gate::after([new source(source::CM, $page->cmid)])]));
        $writes = $planner->plan(planner::course_wants($flow, $port), planner::seen($flow));
        $this->assertCount(1, $writes);
        $this->assertSame('availability_cm', $writes[0]->kind);
        $this->assertSame((int) $other->cmid, $writes[0]->targetid);
        $this->assertSame('Open to everyone', $writes[0]->nowwords);
        $this->assertSame('After “Welcome” is done', $writes[0]->afterwords);
        $this->assertFalse($writes[0]->conflict);
    }

    /**
     * A target changed in Moodle after loading is a conflict.
     */
    public function test_changed_hash_is_conflict(): void {
        $this->resetAfterTest();
        [, $page, $quiz, , $port] = self::course();
        $flow = (new course_flow())->load($port);
        $port->write('cm:' . $quiz->cmid, json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 5]],
            'showc' => [true]]));
        $key = 'cm:' . $quiz->cmid;
        $flow = $flow->with_step($flow->step($key)->with_gates([gate::after([new source(source::CM, $page->cmid)])]));
        $writes = (new planner(writer_registry::course($port)))->plan(planner::course_wants($flow, $port), planner::seen($flow));
        $this->assertCount(1, $writes);
        $this->assertTrue($writes[0]->conflict);
    }

    /**
     * A section in order plans "after previous" on its second activity only.
     */
    public function test_in_order_section(): void {
        $this->resetAfterTest();
        [, $page, $quiz, , $port] = self::course();
        $flow = (new course_flow())->load($port);
        $section = 'section:' . get_fast_modinfo($port->courseid())->get_cm($page->cmid)->section;
        $flow = $flow->with_step($flow->step($section)->with_gates([gate::inorder()]));
        $writes = (new planner(writer_registry::course($port)))->plan(planner::course_wants($flow, $port), planner::seen($flow));
        $this->assertCount(1, $writes);
        $this->assertSame((int) $quiz->cmid, $writes[0]->targetid);
        $this->assertSame('After the previous activity is done', $writes[0]->afterwords);
    }
}

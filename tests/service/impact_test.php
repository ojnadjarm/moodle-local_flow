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
 * Tests for the impact preview.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\model\gate;
use local_flow\model\source;
use local_flow\write\writer_registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Learners losing and gaining access with a change.
 */
#[CoversClass(impact::class)]
final class impact_test extends \advanced_testcase {
    /**
     * Three students: one loses access, one gains, one stays out; the teacher is not counted.
     */
    public function test_lose_and_gain(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        [$course, $page, , $other, $port] = planner_test::course();
        $red = $gen->create_group(['courseid' => $course->id, 'name' => 'Red']);
        $blue = $gen->create_group(['courseid' => $course->id, 'name' => 'Blue']);
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $c = $gen->create_and_enrol($course, 'student');
        $gen->create_and_enrol($course, 'editingteacher');
        $gen->create_group_member(['groupid' => $red->id, 'userid' => $a->id]);
        $gen->create_group_member(['groupid' => $blue->id, 'userid' => $b->id]);
        $key = 'cm:' . $other->cmid;
        $port->write($key, json_encode(['op' => '&', 'c' => [['type' => 'group', 'id' => (int) $red->id]], 'showc' => [true]]));

        $flow = (new course_flow())->load($port);
        $flow = $flow->with_step($flow->step($key)->with_gates([gate::onlyfor('group', (int) $blue->id)]));
        $writes = (new planner(writer_registry::course($port)))->plan(planner::course_wants($flow, $port));
        $writes = (new impact())->measure($writes);
        $this->assertCount(1, $writes);
        $this->assertSame(1, $writes[0]->lose);
        $this->assertSame(1, $writes[0]->gain);
        $this->assertFalse($writes[0]->sampled);
        $this->assertSame('Only for “Blue”', $writes[0]->afterwords);
    }
}

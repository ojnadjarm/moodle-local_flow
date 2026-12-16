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
 * Tests for drift flags.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\store\flow_repository;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/flow/tests/service/planner_test.php');

/**
 * Course changes flag steps; applying again clears the flag.
 */
#[CoversClass(drift::class)]
#[CoversClass(\local_flow\observer::class)]
#[CoversClass(\local_flow\availability\compiler::class)]
final class drift_test extends \advanced_testcase {
    /**
     * An activity added to a section-done source flags the step; Apply writes the new activity in and clears it.
     */
    public function test_new_activity_in_source_section(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $page, , $other] = planner_test::course();
        $key = 'cm:' . $other->cmid;
        $section = get_fast_modinfo($course)->get_cm($page->cmid)->section;
        $service = new course_flow_service($course->id);
        $flow = $service->load()['flow'];
        $flow['mode'] = flow::MODE_GUIDED;
        $wanted = $service->wanted($flow);
        $wanted = $wanted->with_step($wanted->step($key)->with_gates([gate::after([new source(source::SECTION, $section)])]));
        $service->apply($wanted, 2);
        $this->assertFalse((new flow_repository())->for_course($course->id)->step($key)->needsupdate);

        $added = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'section' => 1,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $stored = (new flow_repository())->for_course($course->id);
        $this->assertTrue($stored->step($key)->needsupdate);
        $this->assertTrue($stored->needsupdate);

        $loaded = $service->load()['flow'];
        $step = array_values(array_filter($loaded['steps'], fn($s) => $s['instanceid'] == $other->cmid))[0];
        $this->assertTrue($step['needsupdate']);
        $this->assertSame('section', $step['gates'][0]['sources'][0]['kind']);
        $service->apply($service->wanted($loaded), 2);
        $stored = (new flow_repository())->for_course($course->id);
        $this->assertFalse($stored->step($key)->needsupdate);
        $this->assertStringContainsString('"cm":' . $added->cmid, get_fast_modinfo($course)->get_cm($other->cmid)->availability);
    }

    /**
     * Deleting a course deletes its own flow with it.
     */
    public function test_course_deleted_drops_its_flow(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = planner_test::course();
        $service = new course_flow_service($course->id);
        $flow = $service->load()['flow'];
        $flow['mode'] = flow::MODE_GUIDED;
        $service->apply($service->wanted($flow), 2);
        $id = (new flow_repository())->for_course($course->id)->id;

        delete_course($course, false);
        $this->assertNull((new flow_repository())->for_course($course->id));
        $this->assertFalse($DB->record_exists('local_flow_step', ['flowid' => $id]));
    }

    /**
     * A new start date flags a step opened relative to it; an unrelated course edits nothing.
     */
    public function test_start_date_moves(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , , $other] = planner_test::course();
        $key = 'cm:' . $other->cmid;
        $service = new course_flow_service($course->id);
        $flow = $service->load()['flow'];
        $flow['mode'] = flow::MODE_GUIDED;
        $wanted = $service->wanted($flow);
        $opens = gate::opens(0, true, ['rel' => 'coursestart', 'days' => 7]);
        $wanted = $wanted->with_step($wanted->step($key)->with_gates([$opens]));
        $service->apply($wanted, 2);
        $this->assertSame([], (new drift())->course($course->id));

        update_course((object) ['id' => $course->id, 'startdate' => $course->startdate + DAYSECS]);
        $this->assertTrue((new flow_repository())->for_course($course->id)->step($key)->needsupdate);
    }
}

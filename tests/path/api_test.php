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
 * Tests for the api facade and path states.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\path\moodle_completion_adapter;
use local_flow\path\path_reader;
use local_flow\path\path_state;
use local_flow\service\course_flow_service;
use local_flow\service\planner_test;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/local/flow/tests/service/planner_test.php');

/**
 * What another plugin reads: learner states on a path and in a course.
 */
#[CoversClass(api::class)]
#[CoversClass(path_state::class)]
#[CoversClass(path_reader::class)]
#[CoversClass(\local_flow\path\open_gate::class)]
#[CoversClass(\local_flow\service\student_graph::class)]
final class api_test extends \advanced_testcase {
    /**
     * A course finished when its one page is done.
     *
     * @param array $options Course options
     * @return array{0: \stdClass, 1: \cm_info}
     */
    private function course(array $options = []): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1] + $options);
        $page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        (new moodle_completion_adapter())->write_criteria($course->id, ['activities' => [$page->cmid], 'aggregation' => 1,
            'activityaggregation' => 1, 'other' => []]);
        return [$course, get_fast_modinfo($course->id)->get_cm($page->cmid)];
    }

    /**
     * A three-course line moves Up next as courses finish; outsiders and hidden courses stay out.
     */
    public function test_path_graph(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $courses = [];
        foreach ([[], [], [], ['visible' => 0]] as $options) {
            $courses[] = $this->course($options);
        }
        $student = $gen->create_user();
        foreach ($courses as [$course]) {
            $gen->enrol_user($student->id, $course->id, 'student');
        }
        $path = (new flow_repository())->save(registry::path(
            'linear',
            'Onboarding',
            \context_system::instance()->id,
            array_map(fn($c) => $c[0]->id, $courses)
        ), 2);

        $graph = api::path_graph($path->id, $student->id);
        $this->assertSame(['upnext', 'waiting', 'waiting'], array_column($graph['steps'], 'state'));
        $this->assertFalse($graph['enforced']);
        $expected = array_map(fn($c) => (int) $c[0]->id, array_slice($courses, 0, 3));
        $this->assertSame($expected, array_column($graph['steps'], 'courseid'));
        $this->assertCount(2, $graph['edges']);
        $this->assertStringContainsString($courses[0][0]->fullname, $graph['steps'][1]['reason']);

        (new \completion_info(get_course($courses[0][0]->id)))->update_state($courses[0][1], COMPLETION_COMPLETE, $student->id);
        $graph = api::path_graph($path->id, $student->id);
        $this->assertSame(['done', 'upnext', 'waiting'], array_column($graph['steps'], 'state'));
        $this->assertSame(100, $graph['steps'][0]['progress']);
        $this->assertSame(
            [['id' => $path->id, 'name' => 'Onboarding', 'total' => 3, 'done' => 1]],
            api::paths_for_user($student->id)
        );

        $outsider = $gen->create_user();
        $this->assertSame([], api::paths_for_user($outsider->id));
        $this->assertTrue((new path_reader())->takes_any($student->id));
        $this->assertFalse((new path_reader())->takes_any($outsider->id));
        $this->expectException(\moodle_exception::class);
        api::path_graph($path->id, $outsider->id);
    }

    /**
     * A guided course flow shows a waiting activity with core's reason; Free gives null.
     */
    public function test_student_graph(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $page, , $other] = planner_test::course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->assertNull(api::student_graph($course->id, $student->id));

        $service = new course_flow_service($course->id);
        $data = $service->load()['flow'];
        $data['mode'] = flow::MODE_GUIDED;
        $wanted = $service->wanted($data);
        $key = 'cm:' . $other->cmid;
        $wanted = $wanted->with_step($wanted->step($key)->with_gates([gate::after([new source(source::CM, $page->cmid)])]));
        $service->apply($wanted, 2);

        $graph = api::student_graph($course->id, $student->id);
        $steps = array_column($graph['steps'], null, 'id');
        $this->assertSame('waiting', $steps[$other->cmid]['state']);
        $this->assertStringContainsString('Welcome', $steps[$other->cmid]['reason']);
        $this->assertSame('open', $steps[$page->cmid]['state']);
        $this->assertSame([['from' => 'cm:' . $page->cmid, 'to' => $key, 'kind' => 'after']], $graph['edges']);
    }
}

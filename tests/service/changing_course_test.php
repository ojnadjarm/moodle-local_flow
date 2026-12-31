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
 * A course flow whose sections and activities change while students are on it.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\api;
use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\store\flow_repository;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Two routes from one start that join: sections 2 and 3 open after 1, section 4 after both.
 */
#[CoversClass(student_graph::class)]
#[CoversClass(course_flow_service::class)]
#[CoversClass(\local_flow\observer::class)]
final class changing_course_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Student. */
    private \stdClass $student;
    /** @var int[] Page cmid by section number. */
    private array $pages = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['enablecompletion' => 1, 'numsections' => 4], ['createsections' => true]);
        $this->student = $gen->create_and_enrol($this->course, 'student');
        for ($i = 1; $i <= 4; $i++) {
            $this->pages[$i] = (int) $gen->create_module('page', ['course' => $this->course->id, 'section' => $i,
                'name' => 'Page ' . $i, 'completion' => COMPLETION_TRACKING_MANUAL])->cmid;
        }
        $service = new course_flow_service($this->course->id);
        $data = $service->load()['flow'];
        $wanted = $service->wanted(['mode' => flow::MODE_GUIDED] + $data);
        foreach ([2 => [1], 3 => [1], 4 => [2, 3]] as $section => $sources) {
            $gates = array_map(fn($n) => gate::after([new source(source::SECTION, $this->section($n))]), $sources);
            $wanted = $wanted->with_step($wanted->step('section:' . $this->section($section))->with_gates($gates));
        }
        $service->apply($service->wanted($wanted->to_array()), 2);
    }

    /**
     * A section's id.
     *
     * @param int $number Section number
     * @return int
     */
    private function section(int $number): int {
        return (int) get_fast_modinfo($this->course)->get_section_info($number)->id;
    }

    /**
     * Marks pages done for the student.
     *
     * @param int ...$numbers Page numbers
     */
    private function finish(int ...$numbers): void {
        foreach ($numbers as $number) {
            $cm = get_fast_modinfo($this->course)->get_cm($this->pages[$number]);
            (new \completion_info($this->course))->update_state($cm, COMPLETION_COMPLETE, $this->student->id);
        }
    }

    /**
     * The state of each page a user sees, by page number.
     *
     * @param \stdClass|null $user User, the student by default
     * @return array<int, string>
     */
    private function states(?\stdClass $user = null): array {
        get_fast_modinfo(0, 0, true);
        $graph = api::student_graph($this->course->id, ($user ?? $this->student)->id);
        $states = [];
        foreach ($graph['steps'] as $step) {
            $number = $step['kind'] === 'cm' ? array_search($step['id'], $this->pages) : false;
            if ($number) {
                $states[$number] = $step['state'];
            }
        }
        return $states;
    }

    /**
     * Both routes open after the start, the join after both, and at the end every step is done.
     */
    public function test_routes_branch_and_join(): void {
        $this->assertSame([1 => 'open'], array_filter($this->states(), fn($s) => $s !== 'waiting'));
        $this->finish(1);
        $this->assertSame('open', $this->states()[2]);
        $this->assertSame('open', $this->states()[3]);
        $this->finish(3);
        $this->assertNotSame('open', $this->states()[4] ?? '');
        $this->finish(2);
        $this->assertSame('open', $this->states()[4]);
        $this->finish(4);
        $this->assertSame([1 => 'done', 2 => 'done', 3 => 'done', 4 => 'done'], $this->states());
    }

    /**
     * An activity on one route deleted, or no longer tracked, flags the join; it opens on the next Save.
     */
    public function test_activity_deleted_or_untracked(): void {
        global $DB;
        $this->finish(1, 3);
        course_delete_module($this->pages[2]);
        $key = 'section:' . $this->section(4);
        $repository = new flow_repository();
        $this->assertTrue($repository->for_course($this->course->id)->step($key)->needsupdate);
        $service = new course_flow_service($this->course->id);
        $service->apply($service->wanted($service->load()['flow']), 2);
        $this->assertSame([1 => 'done', 3 => 'done', 4 => 'open'], $this->states());
        $this->assertFalse($repository->for_course($this->course->id)->step($key)->needsupdate);

        $DB->set_field('course_modules', 'completion', COMPLETION_TRACKING_NONE, ['id' => $this->pages[1]]);
        rebuild_course_cache($this->course->id, true);
        $service->apply($service->wanted($service->load()['flow']), 2);
        $this->assertSame([1 => 'open', 3 => 'done', 4 => 'open'], $this->states());
    }

    /**
     * A section hidden, moved or deleted leaves the student's flow; what waited for a deleted one is flagged and opens on Save.
     */
    public function test_section_hidden_moved_deleted(): void {
        $this->finish(1);
        $update = \core_courseformat\formatactions::section($this->course);
        $update->update(get_fast_modinfo($this->course)->get_section_info(3), ['visible' => 0]);
        $this->assertSame([1, 2], array_keys(array_filter($this->states(), fn($s) => $s !== 'waiting')));
        $this->assertArrayNotHasKey(3, $this->states());
        $update->update(get_fast_modinfo($this->course)->get_section_info(3), ['visible' => 1]);
        move_section_to($this->course, 2, 3);
        $this->finish(2, 3);
        $this->assertSame('open', $this->states()[4]);
        course_delete_section($this->course, get_fast_modinfo($this->course)->get_section_info(2), true, false);
        $this->assertSame([1, 2], array_keys($this->states()));
        $this->assertTrue((new flow_repository())->for_course($this->course->id)->needsupdate);
        $service = new course_flow_service($this->course->id);
        $service->apply($service->wanted($service->load()['flow']), 2);
        $this->assertSame([1 => 'done', 2 => 'done', 4 => 'open'], $this->states());
    }

    /**
     * Nothing open: every page waits and nothing fails; a teacher finds every page open.
     */
    public function test_nothing_open_and_teacher(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assertSame(array_fill(1, 4, 'open'), $this->states($teacher));
        course_delete_module($this->pages[1]);
        $this->assertNotContains('open', $this->states());
    }

    /**
     * A course flow inside a course on a path: the path opens the course, the flow orders what is in it.
     */
    public function test_flow_in_a_path_course(): void {
        $cohort = $this->getDataGenerator()->create_cohort();
        cohort_add_member($cohort->id, $this->student->id);
        $path = \local_flow\template\registry::path('linear', 'P', \context_system::instance()->id, [$this->course->id]);
        $path = (new flow_repository())->save($path->with(['cohortid' => (int) $cohort->id]), 2);
        $this->finish(1);
        $step = api::path_graph($path->id, $this->student->id)['steps'][0];
        $this->assertSame(['upnext', 25], [$step['state'], $step['progress']]);
        $this->assertSame('open', $this->states()[2]);
    }
}

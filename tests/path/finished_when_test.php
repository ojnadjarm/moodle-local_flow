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
 * Tests for what finishes a course on a path.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\step;
use local_flow\service\path_service;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');

/**
 * A step is finished by Moodle's own completion: the course's criteria or picked activities; nothing is rewritten.
 */
#[CoversClass(finished_when::class)]
#[CoversClass(moodle_completion_adapter::class)]
final class finished_when_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A course with a manual page, a viewed page, a graded assignment and a page without completion.
     *
     * @return array{0: \stdClass, 1: \stdClass[]}
     */
    private function course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $cms = [
            'manual' => $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]),
            'view' => $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_AUTOMATIC,
                'completionview' => 1]),
            'grade' => $gen->create_module('assign', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_AUTOMATIC,
                'completionusegrade' => 1]),
            'none' => $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_NONE]),
        ];
        return [$course, $cms];
    }

    /**
     * The picker offers only activities with completion conditions, each with its condition in Moodle's words.
     */
    public function test_activities_carry_moodle_conditions(): void {
        [$course, $cms] = $this->course();
        $activities = array_column((new moodle_completion_adapter())->activities($course->id), null, 'id');
        $this->assertTrue($activities[$cms['manual']->cmid]['tracked']);
        $this->assertSame([get_string('completion_manual:markdone', 'course')], $activities[$cms['manual']->cmid]['conditions']);
        $this->assertSame([get_string('detail_desc:view', 'completion')], $activities[$cms['view']->cmid]['conditions']);
        $this->assertContains(get_string('detail_desc:receivegrade', 'completion'), $activities[$cms['grade']->cmid]['conditions']);
        $this->assertFalse($activities[$cms['none']->cmid]['tracked']);
        $this->assertSame([], $activities[$cms['none']->cmid]['conditions']);
        $this->assertStringContainsString('modedit.php?update=' . $cms['none']->cmid, $activities[$cms['none']->cmid]['url']);

        $finished = new finished_when();
        $default = $finished->rule($course->id, []);
        $this->assertSame(finished_when::ACTIVITIES, $default['type']);
        $expected = [(int) $cms['manual']->cmid, (int) $cms['view']->cmid, (int) $cms['grade']->cmid];
        $this->assertSame($expected, $default['cmids']);
        $picked = $finished->rule($course->id, ['finished' => ['type' => 'activities', 'cmids' => [$cms['none']->cmid]]]);
        $this->assertSame([], $picked['cmids']);
        $this->assertNotSame('', $finished->problem($course->id, $picked));
    }

    /**
     * Done follows Moodle's completion of the picked activities, or of the course when the step uses course completion.
     */
    public function test_done_follows_moodle_completion(): void {
        [$course, $cms] = $this->course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $finished = new finished_when();
        $rule = ['type' => finished_when::ACTIVITIES, 'cmids' => [(int) $cms['manual']->cmid, (int) $cms['view']->cmid]];
        $this->assertFalse($finished->done($course->id, $rule, $student->id));

        $modinfo = get_fast_modinfo($course->id);
        $completion = new \completion_info($course);
        $completion->update_state($modinfo->get_cm($cms['manual']->cmid), COMPLETION_COMPLETE, $student->id);
        $this->assertFalse($finished->done($course->id, $rule, $student->id));
        $completion->set_module_viewed($modinfo->get_cm($cms['view']->cmid), $student->id);
        $this->assertTrue($finished->done($course->id, $rule, $student->id));

        $this->assertSame(finished_when::COURSE, $finished->rule($course->id, ['finished' => ['type' => 'course']])['type']);
        $this->assertNotSame('', $finished->problem($course->id, ['type' => finished_when::COURSE, 'cmids' => []]));
        $data = (object) ['id' => $course->id, 'criteria_activity' => [$cms['grade']->cmid => 1]];
        (new \completion_criteria_activity())->update_config($data);
        $course = get_course($course->id);
        $this->assertSame(finished_when::COURSE, $finished->rule($course->id, [])['type']);
        $this->assertSame('', $finished->problem($course->id, ['type' => finished_when::COURSE, 'cmids' => []]));
        $this->assertFalse($finished->done($course->id, ['type' => finished_when::COURSE], $student->id));
        $ccompletion = new \completion_completion(['userid' => $student->id, 'course' => $course->id]);
        $ccompletion->mark_complete();
        $this->assertTrue($finished->done($course->id, ['type' => finished_when::COURSE], $student->id));
    }

    /**
     * Reviewing and applying a path never changes an activity's completion, the course's criteria or its completion switch.
     */
    public function test_apply_never_changes_completion(): void {
        global $DB;
        [$course, $cms] = $this->course();
        $off = $this->getDataGenerator()->create_course(['enablecompletion' => 0]);
        $this->getDataGenerator()->create_module('page', ['course' => $off->id, 'completion' => 0]);
        $cohort = $this->getDataGenerator()->create_cohort();
        $before = $DB->get_records_menu('course_modules', null, 'id', 'id, completion');
        $criteria = $DB->count_records('course_completion_criteria');

        $path = registry::path('linear', 'P', \context_system::instance()->id, [$course->id, $off->id]);
        $path = (new flow_repository())->save($path->with(['cohortid' => (int) $cohort->id]), 2);
        $data = $path->to_array();
        foreach ($data['steps'] as $i => $s) {
            $data['steps'][$i]['settings'] = ['finished' => ['type' => 'activities', 'cmids' => [$cms['none']->cmid]],
                'track' => true];
        }
        $service = new path_service();
        $wanted = $service->wanted($path->id, $data);
        $kinds = array_unique(array_map(fn($w) => $w->kind, $service->preview($wanted)));
        $this->assertSame([], array_diff($kinds, ['enrol_instance', 'lock_instance']));
        $service->apply($wanted, 2);

        $this->assertSame($before, $DB->get_records_menu('course_modules', null, 'id', 'id, completion'));
        $this->assertSame($criteria, $DB->count_records('course_completion_criteria'));
        $this->assertEquals(0, $DB->get_field('course', 'enablecompletion', ['id' => $off->id]));
        $this->assertSame(step::COURSE, $service->get($path->id)->steps()['course:' . $course->id]->kind);
    }
}

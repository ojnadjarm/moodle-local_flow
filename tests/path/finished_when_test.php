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
 * Tests for what finishes a course in a path.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\service\applier;
use local_flow\service\planner;
use local_flow\template\registry;
use local_flow\write\cm_completion;
use local_flow\write\course_field;
use local_flow\write\criteria;
use local_flow\write\writer_registry;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/completion/criteria/completion_criteria_date.php');

/**
 * "Finished when" end to end on real courses.
 */
#[CoversClass(finished_when::class)]
#[CoversClass(moodle_completion_adapter::class)]
#[CoversClass(course_field::class)]
#[CoversClass(cm_completion::class)]
#[CoversClass(criteria::class)]
final class finished_when_test extends \advanced_testcase {
    /** @var moodle_completion_adapter Port. */
    private moodle_completion_adapter $port;

    /** @var writer_registry Writers. */
    private writer_registry $writers;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->port = new moodle_completion_adapter();
        $this->writers = new writer_registry([new course_field($this->port), new cm_completion($this->port),
            new criteria($this->port)]);
    }

    /**
     * Plans and applies a rule on one course.
     *
     * @param \stdClass $course Course
     * @param array $rule Rule
     * @param bool $owns The flow owns the criteria
     * @return array{0: \local_flow\write\planned_write[], 1: array}
     */
    private function apply(\stdClass $course, array $rule, bool $owns = false): array {
        $wants = (new finished_when($this->port))->wants($course->id, $course->fullname, $rule, $owns);
        $writes = (new planner($this->writers))->plan($wants);
        $flow = registry::path('any', 'P', \context_system::instance()->id, [$course->id]);
        return [$writes, (new applier($this->writers))->apply($flow, $writes, 2, 'Apply')];
    }

    /**
     * Marks every activity done for a learner, as the learner would.
     *
     * @param int $courseid Course id
     * @param int $userid Learner
     * @param int|null $only Only this activity
     */
    private function finish(int $courseid, int $userid, ?int $only = null): void {
        $completion = new \completion_info(get_course($courseid));
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if ($only === null || $only === (int) $cm->id) {
                $completion->update_state($cm, COMPLETION_COMPLETE, $userid);
            }
        }
    }

    /**
     * Completion off, nothing markable: apply turns it on, adds the fix and the rule; finishing is instant.
     */
    public function test_all_activities_finishes_without_cron(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 0]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => 0]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => 0]);
        $student = $gen->create_and_enrol($course, 'student');
        $this->assertSame(['siteenabled' => true, 'enabled' => false, 'activities' => 2, 'markable' => 0, 'locked' => false,
            'custom' => false], $this->port->health($course->id));

        [$writes, $result] = $this->apply($course, ['type' => finished_when::ALL]);
        $this->assertSame(['course_field', 'cm_completion', 'cm_completion', 'criteria'], array_column(
            array_map(fn($w) => $w->to_array(), $writes),
            'kind'
        ));
        $this->assertSame('Finished when 2 activities are done', $writes[3]->afterwords);
        $this->assertCount(4, $result['applied']);

        $this->finish($course->id, $student->id);
        $this->assertTrue((new \completion_info(get_course($course->id)))->is_course_complete($student->id));
    }

    /**
     * Turning tracking on for a course made without it also shows learners the completion buttons.
     */
    public function test_tracking_on_shows_completion_conditions(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 0]);
        $DB->set_field('course', 'showcompletionconditions', null, ['id' => $course->id]);
        (new moodle_completion_adapter())->write_fields($course->id, ['enablecompletion' => 1]);
        $this->assertEquals(1, $DB->get_field('course', 'showcompletionconditions', ['id' => $course->id]));
    }

    /**
     * Once a learner has progress the rule is refused, never unlocked.
     */
    public function test_locked_course_refused(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $one = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $student = $gen->create_and_enrol($course, 'student');
        $this->apply($course, ['type' => finished_when::ALL]);
        $this->finish($course->id, $student->id, (int) $one->cmid);
        $before = $this->port->criteria($course->id);
        $this->assertTrue($this->port->health($course->id)['locked']);

        [$writes, $result] = $this->apply($course, ['type' => finished_when::THESE, 'cmids' => [$one->cmid]], true);
        $this->assertNotSame('', $writes[0]->refused);
        $this->assertSame([], $result['applied']);
        $this->assertSame($before, $this->port->criteria($course->id));
    }

    /**
     * A course's hand-made rule stays as it is.
     */
    public function test_hand_made_criteria_untouched(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $data = (object) ['id' => $course->id, 'criteria_date' => 1, 'criteria_date_value' => time() + DAYSECS];
        (new \completion_criteria_date())->update_config($data);
        $before = $this->port->criteria($course->id);
        $this->assertTrue($this->port->health($course->id)['custom']);

        [$writes] = $this->apply($course, ['type' => finished_when::ALL]);
        $this->assertSame([], $writes);
        $this->assertSame($before, $this->port->criteria($course->id));
    }
}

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
 * Students on several paths at once, and paths and courses that change under them.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\api;
use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\model\step;
use local_flow\service\path_service;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

/**
 * What a student can open and what each path says about it.
 */
#[CoversClass(path_reader::class)]
#[CoversClass(path_state::class)]
#[CoversClass(lock_enrolment::class)]
#[CoversClass(leftovers::class)]
#[CoversClass(path_service::class)]
#[CoversClass(\local_flow\write\enrol_instance::class)]
#[CoversClass(\local_flow\observer::class)]
final class several_paths_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Courses A, B and C, each finished by its one page.
     *
     * @param string $names One letter per course
     * @return \stdClass[] Courses, with page
     */
    private function courses(string $names = 'ABC'): array {
        $gen = $this->getDataGenerator();
        return array_map(function ($name) use ($gen) {
            $course = $gen->create_course(['enablecompletion' => 1, 'fullname' => $name]);
            $course->page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
            return $course;
        }, str_split($names));
    }

    /**
     * A cohort with these members.
     *
     * @param \stdClass ...$users Users
     * @return int Cohort id
     */
    private function cohort(\stdClass ...$users): int {
        $id = (int) $this->getDataGenerator()->create_cohort()->id;
        foreach ($users as $user) {
            cohort_add_member($id, $user->id);
        }
        return $id;
    }

    /**
     * Saves a path of courses in a line, a new one or in place of a stored one.
     *
     * @param string $name Path name
     * @param \stdClass[] $courses Courses in order
     * @param string $policy Next course lock
     * @param int $cohortid Cohort, 0 for none
     * @param int $id Stored path, 0 for new
     * @return flow
     */
    private function path(string $name, array $courses, string $policy, int $cohortid, int $id = 0): flow {
        $path = registry::path('linear', $name, \context_system::instance()->id, array_column($courses, 'id'));
        return $this->store($path->with(['cohortid' => $cohortid, 'id' => $id, 'accesspolicy' => $policy]));
    }

    /**
     * Applies a path as the editor's Save does.
     *
     * @param flow $path Path
     * @return flow Stored path
     */
    private function store(flow $path): flow {
        $service = new path_service();
        $result = $service->apply($service->wanted($path->id, $path->to_array(), \context_system::instance()), 2);
        $this->assertSame([], $result['skipped']);
        return $service->get($result['id']);
    }

    /**
     * Marks a course's page done or not done for a learner.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     * @param int $state Completion state
     */
    private function mark(\stdClass $course, \stdClass $user, int $state = COMPLETION_COMPLETE): void {
        $cm = get_fast_modinfo($course->id)->get_cm($course->page->cmid);
        (new \completion_info(get_course($course->id)))->update_state($cm, $state, $user->id);
    }

    /**
     * The courses a user can enter, as letters.
     *
     * @param \stdClass $user User
     * @param \stdClass[] $courses Courses
     * @return string
     */
    private function enters(\stdClass $user, array $courses): string {
        $open = array_filter($courses, fn($c) => is_enrolled(\context_course::instance($c->id), $user, '', true));
        return implode('', array_column($open, 'fullname'));
    }

    /**
     * What a path says: "A done, B upnext, C locked", with Later for a waiting course the student can enter.
     *
     * @param flow $path Path
     * @param \stdClass $user User
     * @return string
     */
    private function says(flow $path, \stdClass $user): string {
        return implode(', ', array_map(function ($s) {
            $state = $s['state'] === 'waiting' ? ($s['enforced'] ? 'locked' : 'later') : $s['state'];
            return $s['name'] . ' ' . $state;
        }, api::path_graph($path->id, $user->id)['steps']));
    }

    /**
     * The next course locks, and the open one.
     *
     * @return array[]
     */
    public static function policies(): array {
        return ['open' => [open_gate::POLICY], 'hidden' => [lock_gate::HIDDEN], 'not enrolled' => [lock_gate::ENROL]];
    }

    /**
     * The two locks.
     *
     * @return array[]
     */
    public static function locks(): array {
        return array_slice(self::policies(), 1);
    }

    /**
     * A shared course does not put a student on another path; without a cohort, who learns in all its courses takes it, also when
     * suspended in one, but not in every one.
     */
    public function test_who_takes_a_path(): void {
        [$a, $b, $c] = $this->courses();
        $gen = $this->getDataGenerator();
        $student = $gen->create_user();
        $mine = $this->path('Mine', [$a, $b], open_gate::POLICY, $this->cohort($student));
        $this->path('Other', [$c, $b], open_gate::POLICY, $this->cohort());
        $this->assertSame([$mine->id], array_column(api::paths_for_user($student->id), 'id'));

        $free = $this->path('Without cohort', [$c, $b], open_gate::POLICY, 0);
        $teacher = $gen->create_and_enrol($c, 'editingteacher');
        $suspended = $gen->create_user();
        $gen->enrol_user($suspended->id, $c->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->path('One course', [$b], open_gate::POLICY, 0);
        $this->assertSame([$mine->id], array_column(api::paths_for_user($student->id), 'id'));
        $gen->enrol_user($student->id, $c->id, 'student');
        $this->assertSame([$mine->id, $free->id], array_column(api::paths_for_user($student->id), 'id'));
        $gen->enrol_user($teacher->id, $b->id, 'editingteacher');
        $gen->enrol_user($suspended->id, $b->id, 'student');
        $this->assertSame([], api::paths_for_user($teacher->id));
        $this->assertSame([$free->id], array_column(api::paths_for_user($suspended->id), 'id'));
        $this->assertSame('B upnext', $this->says($free, $suspended));
        $gen->enrol_user($suspended->id, $b->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->assertSame([], api::paths_for_user($suspended->id));
    }

    /**
     * A course open through one path is open on the other too, is told once, and stays with the student who leaves one path.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_shared_course(string $policy): void {
        global $DB;
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $first = $this->cohort($student);
        $one = $this->path('One', [$a, $b], $policy, $first);
        $two = $this->path('Two', [$c, $b], $policy, $this->cohort($student));
        $this->assertSame('AC', $this->enters($student, $courses));
        $this->assertSame('A upnext, B locked', $this->says($one, $student));

        $sink = $this->redirectMessages();
        $this->mark($a, $student);
        $this->assertSame('ABC', $this->enters($student, $courses));
        $this->assertSame('A done, B upnext', $this->says($one, $student));
        $this->assertSame('C upnext, B open', $this->says($two, $student));
        $this->assertSame('', api::path_graph($two->id, $student->id)['steps'][1]['reason']);
        $this->mark($c, $student);
        $this->assertSame('C done, B upnext', $this->says($two, $student));
        $this->assertCount(1, $sink->get_messages());

        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $b->id]);
        $grade = (object) ['userid' => $student->id, 'rawgrade' => 50];
        grade_update('mod/assign', $b->id, 'mod', 'assign', $assign->id, 0, $grade);
        $this->mark($b, $student);
        $grades = $DB->count_records('grade_grades', ['userid' => $student->id]);
        cohort_remove_member($first, $student->id);
        $this->assertSame('BC', $this->enters($student, $courses));
        $this->assertSame([$two->id], array_column(api::paths_for_user($student->id), 'id'));
        $this->assertSame('C done, B done', $this->says($two, $student));
        $this->assertSame($grades, $DB->count_records('grade_grades', ['userid' => $student->id]));
    }

    /**
     * Both paths open the course at the same moment: one message.
     */
    public function test_one_message_when_both_open(): void {
        [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $this->path('One', [$a, $b], lock_gate::HIDDEN, $this->cohort($student));
        $this->path('Two', [$a, $b], lock_gate::ENROL, $this->cohort($student));
        $sink = $this->redirectMessages();
        $this->mark($a, $student);
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * One path open, the other locked: the open one lets the student in, and the locked one says so.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_open_and_locked_path(string $policy): void {
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $open = $this->path('Open', [$a, $b], open_gate::POLICY, $this->cohort($student));
        $locked = $this->path('Locked', [$c, $b], $policy, $this->cohort($student));
        $this->assertSame('ABC', $this->enters($student, $courses));
        $this->assertSame('A upnext, B later', $this->says($open, $student));
        $this->assertSame('C upnext, B open', $this->says($locked, $student));
    }

    /**
     * The same courses the other way round never lock each other out for good.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_opposite_orders(string $policy): void {
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $there = $this->path('There', [$a, $b, $c], $policy, $this->cohort($student));
        $back = $this->path('Back', [$c, $b, $a], $policy, $this->cohort($student));
        $this->assertSame('A upnext, B locked, C open', $this->says($there, $student));
        $this->assertSame('C upnext, B locked, A open', $this->says($back, $student));
        $this->mark($a, $student);
        $this->assertSame('ABC', $this->enters($student, $courses));
        $this->mark($b, $student);
        $this->assertSame('A done, B done, C upnext', $this->says($there, $student));
        $this->assertSame('C upnext, B done, A done', $this->says($back, $student));
    }

    /**
     * Each path keeps its own "finished when".
     */
    public function test_different_finished_rules(): void {
        [$a, $b] = $this->courses('AB');
        $options = ['course' => $a->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $more = $this->getDataGenerator()->create_module('page', $options);
        $student = $this->getDataGenerator()->create_user();
        $paths = [];
        foreach (['Short' => [$a->page->cmid], 'Long' => [$a->page->cmid, $more->cmid]] as $name => $cmids) {
            $path = registry::path('linear', $name, \context_system::instance()->id, [$a->id, $b->id]);
            $settings = ['finished' => ['type' => 'activities', 'cmids' => $cmids]];
            $step = $path->step('course:' . $a->id)->with(['settings' => $settings]);
            $paths[] = $this->store($path->with_step($step)->with(['cohortid' => $this->cohort($student),
                'accesspolicy' => lock_gate::HIDDEN]));
        }
        $this->mark($a, $student);
        $this->assertSame('A done, B upnext', $this->says($paths[0], $student));
        $this->assertSame('A upnext, B open', $this->says($paths[1], $student));
        $this->assertSame(50, api::path_graph($paths[1]->id, $student->id)['steps'][0]['progress']);
    }

    /**
     * Joining a path with courses finished before: they count, stay open, and the next one opens at once.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('policies')]
    public function test_join_with_finished_courses(string $policy): void {
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_and_enrol($a, 'student');
        $this->getDataGenerator()->enrol_user($student->id, $c->id, 'student');
        $this->mark($a, $student);
        $this->mark($c, $student);
        $cohort = $this->cohort();
        $path = $this->path('Second', [$a, $b, $c], $policy, $cohort);
        cohort_add_member($cohort, $student->id);
        $this->assertSame('ABC', $this->enters($student, $courses));
        $this->assertSame('A done, B upnext, C done', $this->says($path, $student));
    }

    /**
     * Two paths of one cohort: deleting one leaves the other's courses to its students and nothing of its own behind.
     *
     * @param string $policy Next course lock of the deleted path
     */
    #[DataProvider('policies')]
    public function test_delete_one_of_two(string $policy): void {
        global $DB;
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $cohort = $this->cohort($student);
        $one = $this->path('One', [$a, $b], $policy, $cohort);
        $two = $this->path('Two', [$a, $b, $c], open_gate::POLICY, $cohort);
        $three = $this->path('Three', [$c, $b], lock_gate::HIDDEN, $this->cohort($student));
        $service = new path_service();
        $this->assertSame([], $service->delete($one->id, 2)['skipped']);
        $this->assertSame('ABC', $this->enters($student, $courses));
        $this->assertSame('A upnext, B later, C later', $this->says($two, $student));
        $this->assertFalse($DB->record_exists('enrol', ['customchar1' => lock_enrolment::MARK, 'customint8' => $one->id]));

        $this->assertSame([], $service->delete($two->id, 2)['skipped']);
        $this->assertFalse($DB->record_exists('enrol', ['enrol' => 'cohort', 'customint1' => $cohort]));
        $this->assertSame('C', $this->enters($student, $courses));
        $this->assertSame('C upnext, B locked', $this->says($three, $student));
        $this->assertSame([], $service->delete($three->id, 2)['skipped']);
        $this->assertFalse($DB->record_exists('enrol', ['customchar1' => lock_enrolment::MARK]));
        $this->assertSame('', $this->enters($student, $courses));
    }

    /**
     * Turning a lock on or undoing a save in one path never shuts the students of another path of the same cohort out.
     */
    public function test_lock_and_undo_beside_another_path(): void {
        $courses = [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $cohort = $this->cohort($student);
        $one = $this->path('One', [$a, $b], open_gate::POLICY, $cohort);
        $two = $this->path('Two', [$b], open_gate::POLICY, $cohort);
        $one = $this->path('One', [$a, $b], lock_gate::HIDDEN, $cohort, $one->id);
        $this->assertSame('AB', $this->enters($student, $courses));
        $this->assertSame('B upnext', $this->says($two, $student));

        $three = $this->path('Three', [$b, $a], lock_gate::HIDDEN, $this->cohort($student));
        $service = new path_service();
        $this->assertSame([], $service->undo($one->id, 2)['skipped']);
        $locks = new lock_enrolment();
        $this->assertSame(open_gate::POLICY, $locks->instance($b->id, $one->id)->mode);
        $this->assertNotNull($locks->instance($a->id, $three->id));
        $this->assertSame([], $service->undo($three->id, 2)['skipped']);
        $this->assertSame('AB', $this->enters($student, $courses));
    }

    /**
     * A course that opened is never locked again: the one before marked undone, the hourly task, another put before it.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_open_course_stays_open(string $policy): void {
        global $DB;
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $cohort = $this->cohort($student);
        $path = $this->path('Path', [$a, $b], $policy, $cohort);
        $this->assertSame('A', $this->enters($student, $courses));
        $this->mark($a, $student);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $b->id]);
        $grade = (object) ['userid' => $student->id, 'rawgrade' => 50];
        grade_update('mod/assign', $b->id, 'mod', 'assign', $assign->id, 0, $grade);
        $grades = $DB->count_records('grade_grades', ['userid' => $student->id]);

        $this->mark($a, $student, COMPLETION_INCOMPLETE);
        (new lock_enrolment())->sync_path($path->id);
        $this->assertSame('AB', $this->enters($student, $courses));
        $this->assertSame('A upnext, B open', $this->says($path, $student));
        $this->assertSame($grades, $DB->count_records('grade_grades', ['userid' => $student->id]));

        $path = $this->path('Path', [$a, $c, $b], $policy, $cohort, $path->id);
        (new lock_enrolment())->sync_path($path->id);
        $this->assertSame('AB', $this->enters($student, $courses));
        $this->assertSame('A upnext, C locked, B open', $this->says($path, $student));
    }

    /**
     * A lock switched on for a path in use takes no course from who can enter it, with grades and progress, through the tasks,
     * another save, the other lock, a new order, and off and on again; who joins later and a course added later wait.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_lock_on_a_path_in_use(string $policy): void {
        global $DB;
        $courses = [$a, $b, $c, $d] = $this->courses('ABCD');
        $gen = $this->getDataGenerator();
        [$student, $held, $late] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        $cohort = $this->cohort($student, $held);
        $path = $this->path('Path', [$a, $b, $c], open_gate::POLICY, $cohort);
        $this->mark($c, $student);
        $this->mark($c, $student, COMPLETION_INCOMPLETE);
        $assign = $gen->create_module('assign', ['course' => $b->id]);
        $grade = (object) ['userid' => $student->id, 'rawgrade' => 50];
        grade_update('mod/assign', $b->id, 'mod', 'assign', $assign->id, 0, $grade);
        $lock = (new lock_enrolment())->instance($c->id, $path->id);
        enrol_get_plugin('self')->update_user_enrol($lock, $held->id, ENROL_USER_SUSPENDED);
        $kept = fn() => [
            $DB->get_records('user_enrolments', ['userid' => $student->id], 'id', 'id, enrolid, status'),
            $DB->get_records('grade_grades', ['userid' => $student->id], 'id', 'id, itemid, finalgrade'),
            $DB->get_records('course_modules_completion', ['userid' => $student->id], 'id', 'id, completionstate'),
        ];
        $before = $kept();
        $this->assertCount(3, $before[0]);
        $holds = function () use ($courses, $student, $held, $kept, $before): void {
            enrol_cohort_sync(new \null_progress_trace());
            (new \local_flow\task\sync_locks())->execute();
            $this->assertSame('ABC', $this->enters($student, $courses));
            $this->assertSame('AB', $this->enters($held, $courses));
            $this->assertEquals($before, array_map('array_intersect_key', $kept(), $before));
        };

        $path = $this->path('Path', [$a, $b, $c], $policy, $cohort, $path->id);
        $holds();
        $this->assertSame('A upnext, B open, C open', $this->says($path, $student));
        $this->path('Path', [$a, $b, $c], $policy, $cohort, $path->id);
        $holds();
        cohort_add_member($cohort, $late->id);
        $this->assertSame('A', $this->enters($late, $courses));

        foreach ([lock_gate::HIDDEN, lock_gate::ENROL, $policy] as $other) {
            $this->path('Path', [$b, $c, $a], $other, $cohort, $path->id);
            $holds();
            $this->assertSame('AB', $this->enters($late, $courses));
        }
        $this->path('Path', [$a, $b, $c], open_gate::POLICY, $cohort, $path->id);
        $path = $this->path('Path', [$a, $b, $c], $policy, $cohort, $path->id);
        $holds();

        $path = $this->path('Path', [$a, $b, $d, $c], $policy, $cohort, $path->id);
        $holds();
        $this->assertSame('A upnext, B open, D locked, C open', $this->says($path, $student));
        $this->mark($b, $student);
        $this->assertSame('ABCD', $this->enters($student, $courses));
    }

    /**
     * A lock that takes the place of the cohort enrolment a path made while self enrolment was off keeps who is in; where
     * self enrolment is still off the lock is refused and nothing changes.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_lock_in_place_of_a_cohort_enrolment(string $policy): void {
        global $DB;
        set_config('enrol_plugins_enabled', 'manual,cohort');
        $courses = [$a, $b] = $this->courses('AB');
        $gen = $this->getDataGenerator();
        [$student, $held, $late] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        $gen->enrol_user($held->id, $b->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $cohort = $this->cohort($student, $held);
        $path = $this->path('Path', [$a, $b], open_gate::POLICY, $cohort);
        $this->assertSame('AB', $this->enters($student, $courses));
        $assign = $gen->create_module('assign', ['course' => $b->id]);
        $grade = (object) ['userid' => $student->id, 'rawgrade' => 50];
        grade_update('mod/assign', $b->id, 'mod', 'assign', $assign->id, 0, $grade);
        $grades = $DB->get_records('grade_grades', ['userid' => $student->id], 'id', 'id, itemid, finalgrade');

        $service = new path_service();
        $data = ['accesspolicy' => $policy] + $path->to_array();
        $service->apply($service->wanted($path->id, $data), 2);
        $this->assertSame('AB', $this->enters($student, $courses));

        set_config('enrol_plugins_enabled', 'manual,cohort,self');
        $this->path('Path', [$a, $b], $policy, $cohort, $path->id);
        (new lock_enrolment())->sync_path($path->id);
        $this->assertFalse($DB->record_exists('enrol', ['enrol' => 'cohort', 'courseid' => $b->id]));
        $this->assertSame('AB', $this->enters($student, $courses));
        $this->assertSame('A', $this->enters($held, $courses));
        $this->assertEquals($grades, $DB->get_records('grade_grades', ['userid' => $student->id], 'id', 'id, itemid, finalgrade'));
        cohort_add_member($cohort, $late->id);
        $this->assertSame('A', $this->enters($late, $courses));
    }

    /**
     * Leaving a locked path's cohort does what the site's cohort enrolment does; another enrolment keeps the course.
     *
     * @param int $action Moodle's setting for who leaves a cohort
     * @param int $left Enrolments left in the lock
     */
    #[TestWith([ENROL_EXT_REMOVED_UNENROL, 0])]
    #[TestWith([ENROL_EXT_REMOVED_SUSPENDNOROLES, 1])]
    public function test_leaving_follows_moodle(int $action, int $left): void {
        global $DB;
        set_config('unenrolaction', $action, 'enrol_cohort');
        $courses = [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $cohort = $this->cohort($student);
        $path = $this->path('Path', [$a, $b], lock_gate::HIDDEN, $cohort);
        $this->mark($a, $student);
        $this->getDataGenerator()->enrol_user($student->id, $b->id, 'student');
        cohort_remove_member($cohort, $student->id);
        $this->assertSame('B', $this->enters($student, $courses));
        $lock = (new lock_enrolment())->instance($b->id, $path->id);
        $this->assertSame($left, $DB->count_records('user_enrolments', ['enrolid' => $lock->id]));
        $this->assertSame([], api::paths_for_user($student->id));
        cohort_add_member($cohort, $student->id);
        $this->assertSame('AB', $this->enters($student, $courses));
    }

    /**
     * A new order opens at Save what the student may enter now, without waiting for the hourly task.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_new_order_counts_at_once(string $policy): void {
        $courses = [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $cohort = $this->cohort($student);
        $path = $this->path('Path', [$a, $b, $c], $policy, $cohort);
        $this->mark($a, $student);
        $this->assertSame('AB', $this->enters($student, $courses));
        $path = $this->path('Path', [$a, $c, $b], $policy, $cohort, $path->id);
        $this->assertSame('ABC', $this->enters($student, $courses));
        $this->assertSame('A done, C upnext, B open', $this->says($path, $student));
    }

    /**
     * A course hidden from students holds the next one back and says why without its name; finished before, it counts;
     * a deleted course leaves the path and the next one opens at once.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('policies')]
    public function test_course_hidden_or_deleted(string $policy): void {
        [$a, $b, $c] = $this->courses();
        $student = $this->getDataGenerator()->create_user();
        $late = $this->getDataGenerator()->create_user();
        $path = $this->path('Path', [$a, $b, $c], $policy, $this->cohort($student, $late));
        $this->mark($a, $student);
        $this->mark($b, $student);
        update_course((object) ['id' => $b->id, 'visible' => 0]);
        $sink = $this->redirectMessages();
        $this->mark($a, $late);
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame('A done, C upnext', $this->says($path, $student));
        $this->assertSame('A done, C ' . ($policy === open_gate::POLICY ? 'later' : 'locked'), $this->says($path, $late));
        $reason = api::path_graph($path->id, $late->id)['steps'][1]['reason'];
        $this->assertSame(get_string('reason:afterhidden', 'local_flow'), $reason);

        delete_course($b->id, false);
        $this->assertSame('A done, C upnext', $this->says($path, $late));
        $this->assertSame('AC', $this->enters($late, [$a, $c]));
        $this->assertTrue((new flow_repository())->get($path->id)->needsupdate);
    }

    /**
     * The first course hidden from students: Up next goes to the first one they see.
     */
    public function test_first_course_hidden(): void {
        [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $path = registry::path('any', 'Path', \context_system::instance()->id, [$a->id, $b->id]);
        $path = $this->store($path->with(['cohortid' => $this->cohort($student), 'accesspolicy' => open_gate::POLICY]));
        update_course((object) ['id' => $a->id, 'visible' => 0]);
        $this->assertSame('B upnext', $this->says($path, $student));
    }

    /**
     * Two routes join in one course: any of them opens it, or all, as drawn.
     *
     * @param string $policy Lock
     */
    #[DataProvider('locks')]
    public function test_routes_join(string $policy): void {
        $courses = [$a, $b, $c, $d] = $this->courses('ABCD');
        $student = $this->getDataGenerator()->create_user();
        $late = $this->getDataGenerator()->create_user();
        $after = fn(...$from) => gate::after(
            array_map(fn($course) => new source(source::COURSE, (int) $course->id), $from),
            gate::FINISHED
        );
        $step = fn($course, $order, ...$gates) => new step(step::COURSE, (int) $course->id, $gates, sortorder: $order);
        $steps = [$step($a, 0), $step($b, 1, $after($a)), $step($c, 2, $after($a)), $step($d, 3, $after($b, $c))];
        $path = registry::path('linear', 'Routes', \context_system::instance()->id, []);
        $cohort = $this->cohort($student, $late);
        $path = $this->store($path->with(['steps' => $steps, 'cohortid' => $cohort, 'accesspolicy' => $policy]));
        $this->mark($a, $student);
        $this->assertSame('A done, B upnext, C open, D locked', $this->says($path, $student));
        $this->mark($c, $student);
        $this->assertSame('ABCD', $this->enters($student, $courses));
        $this->assertSame('A done, B upnext, C done, D open', $this->says($path, $student));

        $steps[3] = $step($d, 3, $after($b), $after($c));
        $path = $this->store($path->with(['steps' => $steps]));
        $this->mark($a, $late);
        $this->mark($c, $late);
        $this->assertSame('A done, B upnext, C done, D locked', $this->says($path, $late));
        $this->assertSame('A done, B upnext, C done, D open', $this->says($path, $student));
        $this->mark($b, $late);
        $this->assertSame('A done, B done, C done, D upnext', $this->says($path, $late));
    }

    /**
     * Before its start date a course reads Later, never Locked, where Moodle lets the student in.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('policies')]
    public function test_start_date_is_later(string $policy): void {
        $courses = [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $path = registry::path('linear', 'Path', \context_system::instance()->id, [$a->id, $b->id]);
        $step = $path->step('course:' . $b->id);
        $step = $step->with_gates([...$step->gates, gate::starts(time() + WEEKSECS)]);
        $path = $this->store($path->with_step($step)->with(['cohortid' => $this->cohort($student), 'accesspolicy' => $policy]));
        $this->mark($a, $student);
        $this->assertSame('AB', $this->enters($student, $courses));
        $this->assertSame('A done, B later', $this->says($path, $student));
        $this->assertStringContainsString('Starts', api::path_graph($path->id, $student->id)['steps'][1]['reason']);
    }

    /**
     * A path without a lock leaves out the course a teacher suspended someone in; one path finished and another
     * not both count right.
     */
    public function test_suspended_and_finished_paths(): void {
        global $DB;
        [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $one = $this->path('One', [$a], open_gate::POLICY, $this->cohort($student));
        $two = $this->path('Two', [$b], open_gate::POLICY, $this->cohort($student));
        $this->mark($a, $student);
        $this->assertSame([[1, 1], [0, 1]], array_map(fn($p) => [$p['done'], $p['total']], api::paths_for_user($student->id)));
        $enrol = (new lock_enrolment())->instance($b->id, $two->id);
        enrol_get_plugin('self')->update_user_enrol($enrol, $student->id, ENROL_USER_SUSPENDED);
        $this->assertSame('A done', $this->says($one, $student));
        $this->assertSame('', $this->says($two, $student));
    }

    /**
     * A deleted cohort: nobody takes the path any more, and it is flagged for the manager.
     */
    public function test_deleted_cohort(): void {
        global $DB;
        $courses = [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $cohort = $this->cohort($student);
        $path = $this->path('Path', [$a, $b], lock_gate::HIDDEN, $cohort);
        cohort_delete_cohort($DB->get_record('cohort', ['id' => $cohort]));
        $this->assertSame([], api::paths_for_user($student->id));
        $this->assertSame('', $this->enters($student, $courses));
        $this->assertTrue((new flow_repository())->get($path->id)->needsupdate);
    }

    /**
     * Deleting the only activity that finishes a course flags the path: nobody could go on.
     */
    public function test_finishing_activity_deleted(): void {
        [$a, $b] = $this->courses('AB');
        $path = registry::path('linear', 'Path', \context_system::instance()->id, [$a->id, $b->id]);
        $settings = ['finished' => ['type' => 'activities', 'cmids' => [(int) $a->page->cmid]]];
        $path = $this->store($path->with_step($path->step('course:' . $a->id)->with(['settings' => $settings])));
        course_delete_module($a->page->cmid);
        $stored = (new flow_repository())->get($path->id);
        $this->assertTrue($stored->needsupdate);
        $this->assertTrue($stored->step('course:' . $a->id)->needsupdate);
    }

    /**
     * Uninstalling lets go of the locks and cohorts: the same people stay in, and a new path cannot pick the old ones up.
     *
     * @param bool $uninstall The plugin goes, or only the path did
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_leftovers(bool $uninstall): void {
        global $DB;
        $courses = [$a, $b] = $this->courses('AB');
        $student = $this->getDataGenerator()->create_user();
        $service = new path_service();
        $path = registry::path('linear', 'Path', \context_system::instance()->id, [$a->id, $b->id]);
        $data = ['people' => [$student->id], 'accesspolicy' => lock_gate::HIDDEN] + $path->to_array();
        $wanted = $service->wanted(0, $data, \context_system::instance());
        $id = $service->apply($wanted, 2, [(int) $student->id])['id'];
        $this->mark($a, $student);

        leftovers::release(false);
        $this->assertNotNull((new lock_enrolment())->instance($b->id, $id));
        if (!$uninstall) {
            (new flow_repository())->delete($id);
        }
        leftovers::release($uninstall);
        $this->assertSame([], (new lock_enrolment())->instances($b->id));
        $this->assertNull((new path_cohort())->find($id));
        $this->assertSame('AB', $this->enters($student, $courses));
        $this->assertSame(1, $DB->count_records('enrol', ['courseid' => $b->id, 'enrol' => 'self', 'customint6' => 0,
            'name' => 'Path flow: Path']));
    }
}

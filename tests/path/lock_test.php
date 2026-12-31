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
 * Tests for locking a path's next course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\api;
use local_flow\service\path_service;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use local_flow\write\lock_instance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');

/**
 * Hidden and Not enrolled keep course N+1 out of reach until Moodle says course N is finished; Off leaves every course open.
 */
#[CoversClass(lock_gate::class)]
#[CoversClass(lock_enrolment::class)]
#[CoversClass(lock_instance::class)]
#[CoversClass(gates::class)]
#[CoversClass(\local_flow\observer::class)]
final class lock_test extends \advanced_testcase {
    /**
     * Three courses in a line, each finished by its one page; a cohort with one learner; the path applied with a policy.
     *
     * @param string $policy Access policy
     * @return array{0: \stdClass[], 1: \stdClass, 2: \stdClass, 3: \local_flow\model\flow}
     */
    private function path(string $policy): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $courses = [];
        for ($i = 1; $i <= 3; $i++) {
            $course = $gen->create_course(['enablecompletion' => 1, 'fullname' => 'Course ' . $i]);
            $course->page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
            $courses[] = $course;
        }
        $cohort = $gen->create_cohort();
        $learner = $gen->create_user();
        cohort_add_member($cohort->id, $learner->id);
        $path = registry::path('linear', 'Onboarding', \context_system::instance()->id, array_column($courses, 'id'));
        $path = (new flow_repository())->save($path->with(['cohortid' => (int) $cohort->id]), 2);
        $service = new path_service();
        $data = ['accesspolicy' => $policy] + $path->to_array();
        $result = $service->apply($service->wanted($path->id, $data), 2);
        $this->assertSame([], $result['skipped']);
        return [$courses, $learner, $cohort, $service->get($path->id)];
    }

    /**
     * Whether a learner can enter a course and sees it in My courses.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user User
     * @return bool[] [can enter, listed]
     */
    private function access(\stdClass $course, \stdClass $user): array {
        $listed = array_key_exists($course->id, enrol_get_all_users_courses($user->id, true));
        return [is_enrolled(\context_course::instance($course->id), $user, '', true), $listed];
    }

    /**
     * The learner marks the course's page done.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     */
    private function finish(\stdClass $course, \stdClass $user): void {
        $cm = get_fast_modinfo($course->id)->get_cm($course->page->cmid);
        (new \completion_info(get_course($course->id)))->update_state($cm, COMPLETION_COMPLETE, $user->id);
    }

    /**
     * The lock policies.
     *
     * @return array[]
     */
    public static function locks(): array {
        return ['hidden' => [lock_gate::HIDDEN], 'not enrolled' => [lock_gate::ENROL]];
    }

    /**
     * Course 2 cannot be seen or entered until course 1 is finished, then opens at once; course 3 stays locked.
     *
     * @param string $policy Lock policy
     */
    #[DataProvider('locks')]
    public function test_next_course_locked_until_previous_finished(string $policy): void {
        [$courses, $learner, , $path] = $this->path($policy);
        $this->assertSame([true, true], $this->access($courses[0], $learner));
        $this->assertSame([false, false], $this->access($courses[1], $learner));
        $this->assertSame([false, false], $this->access($courses[2], $learner));
        $context = \context_course::instance($courses[1]->id);
        $this->assertSame($policy === lock_gate::HIDDEN, is_enrolled($context, $learner, '', false));

        $graph = api::path_graph($path->id, $learner->id);
        $this->assertTrue($graph['enforced']);
        $this->assertSame([false, true, true], array_column($graph['steps'], 'enforced'));

        $sink = $this->redirectMessages();
        $this->finish($courses[0], $learner);
        $this->assertSame([true, true], $this->access($courses[1], $learner));
        $this->assertSame([false, false], $this->access($courses[2], $learner));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('courseopened', $messages[0]->eventtype);
        $this->assertStringContainsString('Course 2', $messages[0]->subject);

        $this->finish($courses[1], $learner);
        $this->assertSame([true, true], $this->access($courses[2], $learner));
    }

    /**
     * A learner joining later gets course 1 at once and course 2 only after it; leaving removes the lock enrolment.
     *
     * @param string $policy Lock policy
     */
    #[DataProvider('locks')]
    public function test_member_joins_and_leaves(string $policy): void {
        [$courses, , $cohort] = $this->path($policy);
        $late = $this->getDataGenerator()->create_user();
        cohort_add_member($cohort->id, $late->id);
        $this->assertSame([true, true], $this->access($courses[0], $late));
        $this->assertSame([false, false], $this->access($courses[1], $late));
        $this->assertSame($policy === lock_gate::HIDDEN, is_enrolled(\context_course::instance($courses[1]->id), $late));

        cohort_remove_member($cohort->id, $late->id);
        $this->assertFalse(is_enrolled(\context_course::instance($courses[1]->id), $late));
    }

    /**
     * Suspends or activates a learner in a path's lock, as the participants page does.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     * @param int|null $status Status, null leaves it
     * @param int|null $timeend End date, null leaves it
     */
    private function by_hand(\stdClass $course, \stdClass $user, ?int $status, ?int $timeend = null): void {
        $lock = current((new lock_enrolment())->instances($course->id));
        enrol_get_plugin('self')->update_user_enrol($lock, $user->id, $status, null, $timeend);
    }

    /**
     * A learner suspended by a teacher stays out after a sync, a completion and a new course before it, until the teacher
     * lets them in again.
     *
     * @param string $policy Lock policy
     */
    #[DataProvider('locks')]
    public function test_suspension_by_hand_holds(string $policy): void {
        [$courses, $learner, , $path] = $this->path($policy);
        $this->finish($courses[0], $learner);
        $this->assertSame([true, true], $this->access($courses[1], $learner));
        $this->by_hand($courses[1], $learner, ENROL_USER_SUSPENDED);
        $sink = $this->redirectMessages();
        (new lock_enrolment())->sync_path($path->id);
        $this->assertSame([false, false], $this->access($courses[1], $learner));

        $cm = get_fast_modinfo($courses[0]->id)->get_cm($courses[0]->page->cmid);
        $completion = new \completion_info(get_course($courses[0]->id));
        $completion->update_state($cm, COMPLETION_INCOMPLETE, $learner->id);
        $this->finish($courses[0], $learner);
        $this->assertSame([false, false], $this->access($courses[1], $learner));
        $this->assertCount(0, $sink->get_messages());

        $this->by_hand($courses[1], $learner, ENROL_USER_ACTIVE);
        (new lock_enrolment())->sync_path($path->id);
        $this->assertSame([true, true], $this->access($courses[1], $learner));
    }

    /**
     * A waiting learner whose dates a teacher changed still gets in; one let in early and suspended again does not.
     */
    public function test_waiting_learner_touched_by_hand(): void {
        [$courses, $learner, $cohort] = $this->path(lock_gate::HIDDEN);
        $early = $this->getDataGenerator()->create_user();
        cohort_add_member($cohort->id, $early->id);
        $this->by_hand($courses[1], $learner, null, time() + YEARSECS);
        $this->by_hand($courses[1], $early, ENROL_USER_ACTIVE);
        $this->by_hand($courses[1], $early, ENROL_USER_SUSPENDED);
        $this->finish($courses[0], $learner);
        $this->finish($courses[0], $early);
        $this->assertSame([true, true], $this->access($courses[1], $learner));
        $this->assertSame([false, false], $this->access($courses[1], $early));
    }

    /**
     * Where Moodle suspends who leaves a cohort: back in it, the path lets them in, but not who a teacher suspended.
     */
    public function test_back_in_the_cohort(): void {
        set_config('unenrolaction', ENROL_EXT_REMOVED_SUSPENDNOROLES, 'enrol_cohort');
        [$courses, $learner, $cohort] = $this->path(lock_gate::HIDDEN);
        $held = $this->getDataGenerator()->create_user();
        cohort_add_member($cohort->id, $held->id);
        foreach ([$learner, $held] as $user) {
            $this->finish($courses[0], $user);
        }
        $this->by_hand($courses[1], $held, ENROL_USER_SUSPENDED);
        foreach ([$learner, $held] as $user) {
            cohort_remove_member($cohort->id, $user->id);
            $this->assertSame([false, false], $this->access($courses[1], $user));
            cohort_add_member($cohort->id, $user->id);
        }
        $this->assertSame([true, true], $this->access($courses[1], $learner));
        $this->assertSame([false, false], $this->access($courses[1], $held));
    }

    /**
     * Suspensions from before the path marked its own: a teacher's holds, one that waited or an old lock closed again opens.
     */
    public function test_suspensions_from_before(): void {
        global $DB;
        [$courses, $waits, $cohort, $path] = $this->path(lock_gate::HIDDEN);
        $gen = $this->getDataGenerator();
        [$held, $relocked] = [$gen->create_user(), $gen->create_user()];
        foreach ([$held, $relocked] as $user) {
            cohort_add_member($cohort->id, $user->id);
            $this->finish($courses[0], $user);
            $this->by_hand($courses[1], $user, ENROL_USER_SUSPENDED);
        }
        $cm = get_fast_modinfo($courses[0]->id)->get_cm($courses[0]->page->cmid);
        $completion = new \completion_info(get_course($courses[0]->id));
        $completion->update_state($cm, COMPLETION_INCOMPLETE, $relocked->id);
        $DB->delete_records('local_flow_waiting');
        $DB->set_field('user_enrolments', 'timecreated', time() - HOURSECS, ['status' => ENROL_USER_SUSPENDED]);
        $DB->set_field('user_enrolments', 'timemodified', time() - HOURSECS, ['userid' => $waits->id]);

        (new lock_enrolment())->mark_waiting();
        (new lock_enrolment())->sync_path($path->id);
        $this->assertSame([false, false], $this->access($courses[1], $waits));
        foreach ([$waits, $relocked] as $user) {
            $this->finish($courses[0], $user);
            $this->assertSame([true, true], $this->access($courses[1], $user));
        }
        $this->assertSame([false, false], $this->access($courses[1], $held));
        (new lock_enrolment())->sync_path($path->id);
        $this->assertSame([false, false], $this->access($courses[1], $held));
    }

    /**
     * Off keeps today's behaviour: every course open, nothing enforced.
     */
    public function test_off_leaves_every_course_open(): void {
        [$courses, $learner, , $path] = $this->path(open_gate::POLICY);
        foreach ($courses as $course) {
            $this->assertSame([true, true], $this->access($course, $learner));
        }
        $this->assertFalse(api::path_graph($path->id, $learner->id)['enforced']);
    }

    /**
     * Turning the lock off again gives every learner every course; deleting the path removes the lock enrolments.
     */
    public function test_switch_off_and_delete(): void {
        global $DB;
        [$courses, $learner, , $path] = $this->path(lock_gate::HIDDEN);
        $service = new path_service();
        $data = ['accesspolicy' => open_gate::POLICY] + $path->to_array();
        $service->apply($service->wanted($path->id, $data), 2);
        foreach ($courses as $course) {
            $this->assertSame([true, true], $this->access($course, $learner));
        }
        $this->assertFalse($DB->record_exists('enrol', ['customchar1' => 'local_flow']));

        $data = ['accesspolicy' => lock_gate::ENROL] + $path->to_array();
        $service->apply($service->wanted($path->id, $data), 2);
        $this->assertSame([false, false], $this->access($courses[1], $learner));
        $service->delete($path->id, 2);
        $this->assertFalse($DB->record_exists('enrol', ['customchar1' => 'local_flow']));
    }

    /**
     * A saved path with progress stays editable: reorder, change what finishes a course, change the lock; completion holds.
     */
    public function test_edit_saved_path_keeps_completion(): void {
        global $DB;
        [$courses, $learner, , $path] = $this->path(lock_gate::HIDDEN);
        $this->finish($courses[0], $learner);
        $completion = $DB->get_records('course_modules_completion', ['userid' => $learner->id]);
        $this->assertCount(1, $completion);
        $service = new path_service();
        $data = $path->to_array();
        $data['accesspolicy'] = lock_gate::ENROL;
        $pages = array_combine(array_column($courses, 'id'), array_map(fn($c) => (int) $c->page->cmid, $courses));
        $data['steps'] = array_reverse($data['steps']);
        foreach ($data['steps'] as $i => $step) {
            $data['steps'][$i]['sortorder'] = $i;
            $data['steps'][$i]['settings'] = ['finished' => ['type' => 'activities', 'cmids' => [$pages[$step['instanceid']]]]];
        }
        $result = $service->apply($service->wanted($path->id, $data), 2);
        $this->assertSame([], $result['skipped']);
        $this->assertSame(lock_gate::ENROL, $service->get($path->id)->accesspolicy);
        $this->assertEquals($completion, $DB->get_records('course_modules_completion', ['userid' => $learner->id]));
        $this->assertSame([true, true], $this->access($courses[1], $learner));
    }

    /**
     * A new path locks by default (Hidden); a stored path keeps its policy unless the editor sends another known one.
     */
    public function test_default_policy(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $service = new path_service();
        $saved = $service->save(0, \context_system::instance(), ['name' => 'New', 'steps' => []], 2);
        $this->assertSame(lock_gate::HIDDEN, $saved->accesspolicy);
        $saved = $service->save($saved->id, \context_system::instance(), ['name' => 'New', 'accesspolicy' => 'nonsense'], 2);
        $this->assertSame(lock_gate::HIDDEN, $saved->accesspolicy);
        $saved = $service->save($saved->id, \context_system::instance(), ['name' => 'New', 'accesspolicy' => 'open'], 2);
        $this->assertSame(open_gate::POLICY, $saved->accesspolicy);
    }
}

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
 * Tests that a suspended learner stays out of the path's courses.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\api;
use local_flow\model\flow;
use local_flow\output\mypaths_page;
use local_flow\service\path_service;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/enrol/cohort/locallib.php');
require_once($CFG->dirroot . '/local/flow/lib.php');

/**
 * Who a teacher suspended on the Participants page stays out of the path's courses until the teacher lifts it.
 */
#[CoversClass(lock_enrolment::class)]
#[CoversClass(waiting_dialog::class)]
#[CoversClass(path_reader::class)]
#[CoversClass(path_state::class)]
#[CoversClass(mypaths_page::class)]
#[CoversClass(\local_flow\observer::class)]
#[CoversClass(\local_flow\upgrade\enrolment_migration::class)]
final class suspended_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
    }

    /**
     * A course finished by its one page.
     *
     * @param string|null $name Full name
     * @return \stdClass Course, with page
     */
    private function course(?string $name = null): \stdClass {
        $options = ['enablecompletion' => 1] + ($name === null ? [] : ['fullname' => $name]);
        $course = $this->getDataGenerator()->create_course($options);
        $options = ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL];
        $course->page = $this->getDataGenerator()->create_module('page', $options);
        return $course;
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
     * Saves a path of courses in a line.
     *
     * @param \stdClass[] $courses Courses in order
     * @param string $policy Next course lock
     * @param int $cohortid Cohort
     * @param int $id Stored path, 0 for new
     * @return flow
     */
    private function path(array $courses, string $policy, int $cohortid, int $id = 0): flow {
        $path = registry::path('linear', 'Onboarding', \context_system::instance()->id, array_column($courses, 'id'));
        $path = $path->with(['cohortid' => $cohortid, 'id' => $id, 'accesspolicy' => $policy]);
        $service = new path_service();
        $result = $service->apply($service->wanted($id, $path->to_array(), \context_system::instance()), 2);
        $this->assertSame([], $result['skipped']);
        return $service->get($result['id']);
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
     * Whether a learner can enter a course.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     * @return bool
     */
    private function enters(\stdClass $course, \stdClass $user): bool {
        return is_enrolled(\context_course::instance($course->id), $user, '', true);
    }

    /**
     * A learner's only enrolment in a course.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     * @return \stdClass
     */
    private function enrolment(\stdClass $course, \stdClass $user): \stdClass {
        global $DB;
        return $DB->get_record_sql("SELECT ue.*
                                      FROM {user_enrolments} ue
                                      JOIN {enrol} e ON e.id = ue.enrolid
                                     WHERE e.courseid = ? AND ue.userid = ?", [$course->id, $user->id], MUST_EXIST);
    }

    /**
     * Saves the Edit enrolment dialog of the Participants page.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     * @param array $fields Changed fields
     */
    private function dialog(\stdClass $course, \stdClass $user, array $fields): void {
        $ue = $this->enrolment($course, $user);
        $form = $fields + ['ue' => $ue->id, 'ifilter' => '', 'status' => $ue->status, 'duration' => 0,
            'sesskey' => sesskey(), '_qf__enrol_user_enrolment_form' => 1];
        $args = ['formdata' => http_build_query($form, '', '&')];
        $reply = \core_external\external_api::call_external_function('core_enrol_submit_user_enrolment_form', $args);
        $this->assertFalse($reply['error'], json_encode($reply));
        $this->assertTrue($reply['data']['result'], 'The Participants page can change this enrolment');
    }

    /**
     * Opens the Edit enrolment dialog of the Participants page.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user Learner
     * @return string Its HTML
     */
    private function open_dialog(\stdClass $course, \stdClass $user): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        $params = ['enrol', 'user_enrolment_form', \context_course::instance($course->id)->id,
            [['name' => 'ueid', 'value' => $this->enrolment($course, $user)->id]]];
        $service = (object) ['name' => 'core_get_fragment', 'classname' => self::class, 'methodname' => 'fragment'];
        return (local_flow_override_webservice_execution($service, $params) ?: self::fragment(...$params))['html'];
    }

    /**
     * Moodle's fragment service, which cannot run on the command line.
     *
     * @param string $component Component
     * @param string $callback Fragment
     * @param int $contextid Context id
     * @param array $args Arguments
     * @return array
     */
    public static function fragment(string $component, string $callback, int $contextid, array $args): array {
        global $PAGE;
        $args = array_column($args, 'value', 'name') + ['context' => \context::instance_by_id($contextid)];
        $used = (new \ReflectionProperty(\moodle_page::class, '_context'))->getValue($PAGE);
        self::assertNull($used, 'Moodle sets the page up before anything of the path is read');
        $PAGE->set_context($args['context']);
        return ['html' => component_callback($component, 'output_fragment_' . $callback, [$args])];
    }

    /**
     * Everything that runs by itself: Moodle's cohort sync and the path's hourly task.
     */
    private function tasks(): void {
        enrol_cohort_sync(new \null_progress_trace());
        (new \local_flow\task\sync_locks())->execute();
    }

    /**
     * What My paths shows of a path: the count, then per course its name, chip and reason, with "=" before what opens.
     *
     * @param flow $path Path
     * @param \stdClass $user Learner
     * @return string[]
     */
    private function sees(flow $path, \stdClass $user): array {
        global $PAGE;
        $page = new mypaths_page([api::path_graph($path->id, $user->id)]);
        $seen = $page->export_for_template($PAGE->get_renderer('core'))['paths'][0] ?? null;
        return $seen ? array_merge([$seen['summary']], array_map(
            fn($c) => rtrim(($c['url'] ? '=' : '') . $c['name'] . ' ' . $c['chip'] . ' ' . $c['reason']),
            $seen['courses']
        )) : [];
    }

    /**
     * The blocked courses of a path, as the api tells other plugins.
     *
     * @param flow $path Path
     * @param \stdClass $user Learner
     * @return string[] Names
     */
    private function blocked(flow $path, \stdClass $user): array {
        return array_column(array_filter(api::path_graph($path->id, $user->id)['steps'], fn($s) => $s['blocked']), 'name');
    }

    /**
     * An open path leaves out the course a learner is suspended in; the rest joins up and can be finished.
     */
    public function test_open_path_leaves_the_course_out(): void {
        $courses = [$a, $b, $c] = [$this->course('A'), $this->course('B'), $this->course('C')];
        [$held, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $path = $this->path($courses, open_gate::POLICY, $this->cohort($held, $other));
        $this->dialog($b, $held, ['status' => ENROL_USER_SUSPENDED]);
        $this->assertSame(['0 of 2 courses done', '=A Up next', '=C Later After “A” is finished'], $this->sees($path, $held));
        $this->assertSame('0 of 3 courses done', $this->sees($path, $other)[0]);
        $edges = api::path_graph($path->id, $held->id)['edges'];
        $this->assertSame([[(int) $a->id, (int) $c->id]], array_map(fn($e) => [$e['from'], $e['to']], $edges));
        $this->finish($a, $held);
        $this->assertSame(['1 of 2 courses done', '=A Done', '=C Up next'], $this->sees($path, $held));
        $this->finish($c, $held);
        $this->assertSame([[2, 2]], array_map(fn($p) => [$p['done'], $p['total']], api::paths_for_user($held->id)));

        foreach ([$a, $c] as $course) {
            $this->dialog($course, $held, ['status' => ENROL_USER_SUSPENDED]);
        }
        $this->assertSame([], $this->sees($path, $held), 'No empty card');
        $this->dialog($b, $held, ['status' => ENROL_USER_ACTIVE]);
        $this->assertSame(['0 of 1 courses done', '=B Up next'], $this->sees($path, $held));
    }

    /**
     * A locked order keeps the course in its place, blocked, the first one too; later courses wait for it, finished ones stay
     * open.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('locks')]
    public function test_locked_order_shows_the_course_blocked(string $policy): void {
        $courses = [$a, $b] = [$this->course('A'), $this->course('B'), $this->course('C')];
        $held = $this->getDataGenerator()->create_user();
        $path = $this->path($courses, $policy, $this->cohort($held));
        $ask = 'Locked Not open to you. Ask your teacher.';
        $later = 'C Locked After “B” is finished';
        $this->dialog($a, $held, ['status' => ENROL_USER_SUSPENDED]);
        $this->assertSame(['0 of 3 courses done', "A $ask", 'B Locked After “A” is finished', $later], $this->sees($path, $held));
        $this->assertSame(['A'], $this->blocked($path, $held));
        $this->dialog($a, $held, ['status' => ENROL_USER_ACTIVE]);
        $this->assertSame([], $this->blocked($path, $held));

        $this->finish($a, $held);
        $this->dialog($b, $held, ['status' => ENROL_USER_SUSPENDED]);
        $this->assertSame(['1 of 3 courses done', '=A Done', "B $ask", $later], $this->sees($path, $held));
        $this->assertSame(['B'], $this->blocked($path, $held));
        $this->dialog($a, $held, ['status' => ENROL_USER_SUSPENDED]);
        $this->assertSame('A Done Not open to you. Ask your teacher.', $this->sees($path, $held)[1]);

        $this->getDataGenerator()->enrol_user($held->id, $b->id, 'student');
        $this->assertSame('=B Up next', $this->sees($path, $held)[2], 'Open through another enrolment');
    }

    /**
     * Kept out while waiting: the course waits like any other until the learner's turn, then it is blocked.
     */
    public function test_kept_out_shows_blocked_when_the_turn_comes(): void {
        $courses = [$a, $b] = [$this->course('A'), $this->course('B')];
        [$held, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $path = $this->path($courses, lock_gate::HIDDEN, $this->cohort($held, $other));
        $this->dialog($b, $held, ['local_flow_keepout' => 1]);
        $this->assertSame($this->sees($path, $other), $this->sees($path, $held));
        $this->assertSame([], $this->blocked($path, $held));
        $this->finish($a, $held);
        $this->assertSame('B Locked Not open to you. Ask your teacher.', $this->sees($path, $held)[2]);
        $this->assertSame(['B'], $this->blocked($path, $held));
    }

    /**
     * One course on an open and on a locked path: left out of the one, blocked in the other.
     */
    public function test_each_path_follows_its_own_rule(): void {
        [$a, $b, $c] = [$this->course('A'), $this->course('B'), $this->course('C')];
        $held = $this->getDataGenerator()->create_user();
        $open = $this->path([$c, $b], open_gate::POLICY, $this->cohort($held));
        $locked = $this->path([$a, $b], lock_gate::HIDDEN, $this->cohort($held));
        $this->finish($a, $held);
        foreach ([$open, $locked] as $path) {
            $lock = (new lock_enrolment())->instance($b->id, $path->id);
            enrol_get_plugin('self')->update_user_enrol($lock, $held->id, ENROL_USER_SUSPENDED);
        }
        $this->assertSame(['0 of 1 courses done', '=C Up next'], $this->sees($open, $held));
        $this->assertSame(
            ['1 of 2 courses done', '=A Done', 'B Locked Not open to you. Ask your teacher.'],
            $this->sees($locked, $held)
        );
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
     * Suspended in a first course, or anywhere in a path without a lock: out after every sync, in at once when lifted.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('policies')]
    public function test_suspension_holds(string $policy): void {
        $courses = [$this->course(), $this->course()];
        [$held, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $cohort = $this->cohort($held, $other);
        $path = $this->path($courses, $policy, $cohort);
        foreach ($policy === open_gate::POLICY ? $courses : [$courses[0]] as $course) {
            $this->assertTrue($this->enters($course, $held));
            $this->dialog($course, $held, ['status' => ENROL_USER_SUSPENDED]);
            $this->tasks();
            $this->path($courses, $policy, $cohort, $path->id);
            $this->assertFalse($this->enters($course, $held));
            $this->assertTrue($this->enters($course, $other));
            $this->dialog($course, $held, ['status' => ENROL_USER_ACTIVE]);
            $this->assertTrue($this->enters($course, $held));
            $this->tasks();
            $this->assertTrue($this->enters($course, $held));
        }
    }

    /**
     * Waiting for their turn: Moodle shows them suspended already, so the dialog asks; who is kept out stays out when the
     * turn comes, who was asked back in time gets in, and Active lets anybody in at once.
     */
    public function test_kept_out_while_waiting(): void {
        $gen = $this->getDataGenerator();
        $courses = [$this->course(), $this->course()];
        [$held, $back, $dated, $lifted] = [$gen->create_user(), $gen->create_user(), $gen->create_user(), $gen->create_user()];
        $users = [$held, $back, $dated, $lifted];
        $this->path($courses, lock_gate::HIDDEN, $this->cohort(...$users));
        $this->assertStringNotContainsString('local_flow_keepout', $this->open_dialog($courses[0], $held));
        $this->assertStringContainsString('local_flow_keepout', $this->open_dialog($courses[1], $held));
        $this->assertStringNotContainsString('checked', $this->open_dialog($courses[1], $held));
        foreach ([$held, $back, $lifted] as $user) {
            $this->dialog($courses[1], $user, ['local_flow_keepout' => 1]);
            $this->assertStringContainsString('checked', $this->open_dialog($courses[1], $user));
        }
        $this->dialog($courses[1], $back, ['local_flow_keepout' => 0]);
        $this->dialog($courses[1], $dated, ['local_flow_keepout' => 0]);
        $this->tasks();
        foreach ($users as $user) {
            $this->finish($courses[0], $user);
        }
        $this->tasks();
        $this->assertSame([false, true, true, false], array_map(fn($user) => $this->enters($courses[1], $user), $users));
        $this->assertStringNotContainsString('local_flow_keepout', $this->open_dialog($courses[1], $lifted));
        $this->dialog($courses[1], $lifted, ['status' => ENROL_USER_ACTIVE]);
        $this->tasks();
        $this->assertTrue($this->enters($courses[1], $lifted));
    }

    /**
     * The Participants page's bulk edit set to Suspended keeps who is waiting out too.
     */
    public function test_bulk_edit_while_waiting(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/enrol/locallib.php');
        $courses = [$this->course(), $this->course()];
        [$held, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $path = $this->path($courses, lock_gate::HIDDEN, $this->cohort($held, $other));
        $manager = new \course_enrolment_manager($PAGE, get_course($courses[1]->id));
        $operation = enrol_get_plugin('self')->get_bulk_operations($manager)['editselectedusers'];
        $users = $manager->get_users_enrolments([$held->id]);
        $changes = (object) ['status' => ENROL_USER_SUSPENDED, 'timestart' => 0, 'timeend' => 0];
        $this->assertTrue($operation->process($manager, $users, $changes));
        $this->finish($courses[0], $held);
        $this->finish($courses[0], $other);
        $this->tasks();
        $this->assertFalse($this->enters($courses[1], $held));
        $this->assertTrue($this->enters($courses[1], $other));
        $this->assertNotNull($path);
    }

    /**
     * Suspended in another enrolment of the course before the path gets there: the path opens no second way in. One that ran
     * out at its end date is nobody's decision, and one still active is Moodle's.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('policies')]
    public function test_no_second_way_in(string $policy): void {
        $gen = $this->getDataGenerator();
        $courses = [$this->course(), $this->course()];
        [$held, $expired, $active] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        $gen->enrol_user($held->id, $courses[1]->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $gen->enrol_user($expired->id, $courses[1]->id, 'student', 'manual', 0, time() - DAYSECS, ENROL_USER_SUSPENDED);
        $gen->enrol_user($active->id, $courses[1]->id, 'student');
        $this->path($courses, $policy, $this->cohort($held, $expired, $active));
        foreach ([$held, $expired, $active] as $user) {
            $this->finish($courses[0], $user);
        }
        $this->tasks();
        $this->assertFalse($this->enters($courses[1], $held));
        $this->assertTrue($this->enters($courses[1], $expired));
        $this->assertTrue($this->enters($courses[1], $active));

        $manual = enrol_get_plugin('manual');
        $instances = enrol_get_instances($courses[1]->id, true);
        $instance = current(array_filter($instances, fn($i) => $i->enrol === 'manual'));
        $manual->update_user_enrol($instance, $active->id, ENROL_USER_SUSPENDED);
        $this->assertTrue($this->enters($courses[1], $active));
        $manual->update_user_enrol($instance, $held->id, ENROL_USER_ACTIVE);
        $this->tasks();
        $this->assertTrue($this->enters($courses[1], $held));
    }

    /**
     * Who leaves the cohort and comes back gets in again, but not who a teacher suspended.
     */
    public function test_leaving_and_coming_back(): void {
        $course = $this->course();
        [$held, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $cohort = $this->cohort($held, $other);
        $this->path([$course], open_gate::POLICY, $cohort);
        $this->dialog($course, $held, ['status' => ENROL_USER_SUSPENDED]);
        foreach ([$held, $other] as $user) {
            cohort_remove_member($cohort, $user->id);
            $this->tasks();
            $this->assertFalse($this->enters($course, $user));
            cohort_add_member($cohort, $user->id);
        }
        $this->tasks();
        $this->assertFalse($this->enters($course, $held));
        $this->assertTrue($this->enters($course, $other));
    }

    /**
     * A lock switched on leaves who can enter a course in and says so, but not for the suspended; a suspension outlives on and off.
     *
     * @param string $policy Next course lock
     */
    #[DataProvider('locks')]
    public function test_lock_on_and_off(string $policy): void {
        $courses = [$this->course(), $this->course()];
        [$held, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $cohort = $this->cohort($held, $other);
        $path = $this->path($courses, open_gate::POLICY, $cohort);
        foreach ($courses as $course) {
            $this->dialog($course, $held, ['status' => ENROL_USER_SUSPENDED]);
        }
        $service = new path_service();
        $wanted = $service->wanted($path->id, ['accesspolicy' => $policy] + $path->to_array());
        $this->assertSame([true], array_column(array_map(fn($w) => $w->to_array(), $service->preview($wanted)), 'keep'));
        cohort_remove_member($cohort, $other->id);
        $this->assertSame([false], array_column(array_map(fn($w) => $w->to_array(), $service->preview($wanted)), 'keep'));
        cohort_add_member($cohort, $other->id);
        $this->path($courses, $policy, $cohort, $path->id);
        $this->assertTrue($this->enters($courses[0], $other));
        $this->assertTrue($this->enters($courses[1], $other));
        $this->path($courses, open_gate::POLICY, $cohort, $path->id);
        $this->tasks();
        $this->assertTrue($this->enters($courses[1], $other));
        $this->assertFalse($this->enters($courses[0], $held));
        $this->assertFalse($this->enters($courses[1], $held));
    }

    /**
     * Another cohort picked: its members get in, the others leave.
     */
    public function test_another_cohort(): void {
        $courses = [$this->course(), $this->course()];
        [$old, $new] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $path = $this->path($courses, lock_gate::HIDDEN, $this->cohort($old));
        $this->path($courses, lock_gate::HIDDEN, $this->cohort($new), $path->id);
        $this->assertFalse($this->enters($courses[0], $old));
        $this->assertTrue($this->enters($courses[0], $new));
    }

    /**
     * Paths from before: the cohort enrolment becomes the path's own where it stands, nobody gains or loses a course, a
     * cohort enrolment made by hand stays Moodle's, and undoing the save that made it still takes it back.
     */
    public function test_paths_from_before(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        [$own, $byhand] = [$this->course(), $this->course()];
        [$held, $left, $other] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        $cohort = $this->cohort($held, $left, $other);
        $cohorts = enrol_get_plugin('cohort');
        $handmade = $cohorts->add_instance($byhand, ['customint1' => $cohort, 'roleid' => 5, 'customint2' => 0]);
        set_config('unenrolaction', ENROL_EXT_REMOVED_SUSPENDNOROLES, 'enrol_cohort');
        set_config('enrol_plugins_enabled', 'manual,guest,cohort');
        $one = $this->path([$own, $byhand], open_gate::POLICY, $cohort);
        $two = $this->path([$own], open_gate::POLICY, $cohort);
        set_config('enrol_plugins_enabled', 'manual,guest,self,cohort');
        $instance = $DB->get_record('enrol', ['courseid' => $own->id, 'enrol' => 'cohort'], '*', MUST_EXIST);
        cohort_remove_member($cohort, $left->id);
        $cohorts->update_user_enrol($instance, $held->id, ENROL_USER_SUSPENDED);
        $before = $DB->get_records('user_enrolments', ['enrolid' => $instance->id], 'id');
        $this->assertCount(3, $before);

        (new \local_flow\task\own_enrolments())->execute();
        $this->assertEquals($before, $DB->get_records('user_enrolments', ['enrolid' => $instance->id], 'id'));
        $this->assertSame('self', $DB->get_field('enrol', 'enrol', ['id' => $instance->id]));
        $this->assertSame('cohort', $DB->get_field('enrol', 'enrol', ['id' => $handmade]));
        $this->assertFalse($DB->record_exists('role_assignments', ['component' => 'enrol_cohort', 'itemid' => $instance->id]));
        $this->assertNotNull((new lock_enrolment())->instance($own->id, $two->id));
        $this->tasks();
        $enters = fn() => array_map(fn($user) => $this->enters($own, $user), [$held, $left, $other]);
        $this->assertSame([false, false, true], $enters());
        cohort_add_member($cohort, $left->id);
        $this->assertSame([false, true, true], $enters());
        $this->assertTrue(user_has_role_assignment($left->id, 5, \context_course::instance($own->id)->id));

        $service = new path_service();
        $service->delete($two->id, 2);
        $this->assertSame([], $service->undo($one->id, 2)['skipped']);
        $this->assertSame([], (new lock_enrolment())->instances($own->id));
        $this->assertSame([false, false, false], $enters());
        $this->assertTrue($this->enters($byhand, $other));
    }

    /**
     * Moodle's cohort sync by itself: a suspended member is made active again.
     */
    public function test_moodle_cohort_sync_ends_a_suspension(): void {
        global $DB;
        $course = $this->course();
        $user = $this->getDataGenerator()->create_user();
        $plugin = enrol_get_plugin('cohort');
        $id = $plugin->add_instance($course, ['customint1' => $this->cohort($user), 'roleid' => 5, 'customint2' => 0]);
        $plugin->update_user_enrol($DB->get_record('enrol', ['id' => $id]), $user->id, ENROL_USER_SUSPENDED);
        $this->assertFalse($this->enters($course, $user));
        $this->tasks();
        $this->assertTrue($this->enters($course, $user));
    }
}

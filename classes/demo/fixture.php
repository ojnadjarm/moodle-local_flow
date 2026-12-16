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
 * The demo data for testing Path flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\demo;

use local_flow\service\path_service;
use local_flow\store\flow_repository;

/**
 * Creates the demo category, courses, users and cohort; finds what exists and adds only what is missing.
 */
final class fixture {
    /** @var string Category id number. */
    public const CATEGORY = 'local_flow_demo';
    /** @var string Cohort id number. */
    public const COHORT = 'local_flow_demo_starters';
    /** @var string Password of every demo user. */
    public const PASSWORD = 'Flowdemo-2026!';
    /** @var string Short name of the course with its own flow. */
    public const WELCOME = 'LF-WELCOME';

    /** @var array<string, array{0: string, 1: string}> Demo users: username => [first, last]. */
    private const USERS = [
        'lf_teacher' => ['Tara', 'Teacher'], 'lf_manager' => ['Mona', 'Manager'],
        'lf_learner1' => ['Leo', 'Learner'], 'lf_learner2' => ['Lia', 'Learner'], 'lf_learner3' => ['Luca', 'Learner'],
        'lf_learner4' => ['Lena', 'Learner'], 'lf_learner5' => ['Lars', 'Learner'], 'lf_learner6' => ['Lola', 'Learner'],
    ];

    /** @var array<string, array{0: string, 1: string}> Onboarding courses: shortname => [name, kind]. */
    private const ONBOARDING = [
        'LF-ONB1' => ['Onboarding 1: Company basics', 'off'],
        'LF-ONB2' => ['Onboarding 2: Tools and accounts', 'tracked'],
        'LF-ONB3' => ['Onboarding 3: Security essentials', 'untracked'],
        'LF-ONB4' => ['Onboarding 4: Your team', 'handmade'],
        'LF-ONB5' => ['Onboarding 5: First project', 'locked'],
    ];

    /**
     * Builds what is missing.
     *
     * @return array<string, string> Labelled URLs to start testing from
     */
    public function build(): array {
        $category = $this->category();
        $users = [];
        foreach (self::USERS as $username => [$first, $last]) {
            $users[$username] = $this->user($username, $first, $last);
        }
        $cohort = $this->cohort(array_filter($users, fn($u) => str_starts_with($u->username, 'lf_learner')));
        $manager = (int) array_key_first(get_archetype_roles('manager'));
        role_assign($manager, $users['lf_manager']->id, \context_coursecat::instance($category->id));

        $welcome = $this->welcome($category, $users);
        $courses = [];
        foreach (self::ONBOARDING as $shortname => [$name, $kind]) {
            $courses[$shortname] = $this->onboarding($category, $shortname, $name, $kind, $users);
        }
        return [
            'Flow' => (new \moodle_url('/local/flow/flow.php', ['id' => $welcome->id]))->out(false),
            'Paths' => (new \moodle_url('/local/flow/paths.php', ['contextid' => \context_coursecat::instance($category->id)->id]))
                ->out(false),
            'My paths' => (new \moodle_url('/local/flow/mypaths.php'))->out(false),
            'Cohort' => (string) $cohort->id,
        ];
    }

    /**
     * Deletes the demo's paths, courses and their recycle bin copies; users and the cohort stay.
     *
     * @return int[] Paths and courses deleted
     */
    public function teardown(): array {
        global $DB;
        $categoryid = $DB->get_field('course_categories', 'id', ['idnumber' => self::CATEGORY]);
        if (!$categoryid) {
            return [0, 0];
        }
        $context = \context_coursecat::instance($categoryid);
        $service = new path_service();
        $paths = (new flow_repository())->paths([$context->id]);
        foreach ($paths as $path) {
            $service->delete($path->id, (int) get_admin()->id);
        }
        $shortnames = array_merge([self::WELCOME], array_keys(self::ONBOARDING));
        [$in, $params] = $DB->get_in_or_equal($shortnames, SQL_PARAMS_NAMED);
        $where = "category = :category AND shortname $in";
        $courses = $DB->get_records_select('course', $where, ['category' => $categoryid] + $params);
        foreach ($courses as $course) {
            delete_course($course, false);
        }
        if (class_exists(\tool_recyclebin\category_bin::class)) {
            $bin = new \tool_recyclebin\category_bin($categoryid);
            foreach ($bin->get_items() as $item) {
                if (in_array($item->shortname, $shortnames)) {
                    $bin->delete_item($item);
                }
            }
        }
        return [count($paths), count($courses)];
    }

    /**
     * The demo category.
     *
     * @return \core_course_category
     */
    private function category(): \core_course_category {
        global $DB;
        $id = $DB->get_field('course_categories', 'id', ['idnumber' => self::CATEGORY]);
        return $id ? \core_course_category::get($id) : \core_course_category::create([
            'name' => 'Path flow demo', 'idnumber' => self::CATEGORY,
            'description' => 'Courses, people and a group for trying Path flow. Safe to delete.',
        ]);
    }

    /**
     * A demo user.
     *
     * @param string $username Username
     * @param string $first First name
     * @param string $last Last name
     * @return \stdClass
     */
    private function user(string $username, string $first, string $last): \stdClass {
        global $CFG, $DB;
        $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
        if ($user) {
            return $user;
        }
        require_once($CFG->dirroot . '/user/lib.php');
        $id = user_create_user((object) ['username' => $username, 'firstname' => $first, 'lastname' => $last,
            'email' => $username . '@example.com', 'password' => self::PASSWORD, 'auth' => 'manual', 'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id]);
        return $DB->get_record('user', ['id' => $id]);
    }

    /**
     * The group of people who take the demo path.
     *
     * @param \stdClass[] $learners Learners
     * @return \stdClass
     */
    private function cohort(array $learners): \stdClass {
        global $DB;
        $cohort = $DB->get_record('cohort', ['idnumber' => self::COHORT]);
        if (!$cohort) {
            $id = cohort_add_cohort((object) ['name' => 'New starters', 'idnumber' => self::COHORT,
                'contextid' => \context_system::instance()->id, 'description' => 'Path flow demo learners.']);
            $cohort = $DB->get_record('cohort', ['id' => $id]);
        }
        foreach ($learners as $learner) {
            cohort_add_member($cohort->id, $learner->id);
        }
        return $cohort;
    }

    /**
     * A course in the demo category, created when missing.
     *
     * @param \core_course_category $category Category
     * @param string $shortname Short name
     * @param string $name Full name
     * @param array $options More course fields
     * @return array{0: \stdClass, 1: bool} Course and whether it is new
     */
    private function course(\core_course_category $category, string $shortname, string $name, array $options = []): array {
        global $DB;
        $course = $DB->get_record('course', ['shortname' => $shortname]);
        if ($course) {
            return [$course, false];
        }
        $course = create_course((object) (['category' => $category->id, 'shortname' => $shortname, 'fullname' => $name,
            'format' => 'topics', 'startdate' => usergetmidnight(time()), 'enddate' => 0] + $options));
        return [$course, true];
    }

    /**
     * Adds an activity.
     *
     * @param \stdClass $course Course
     * @param string $modname Module
     * @param int $section Section number
     * @param string $name Name
     * @param bool $tracked Learners mark it done
     * @param array $extra More fields
     * @return \stdClass Module info with coursemodule
     */
    private function activity(
        \stdClass $course,
        string $modname,
        int $section,
        string $name,
        bool $tracked,
        array $extra = []
    ): \stdClass {
        $data = (object) ([
            'modulename' => $modname, 'course' => $course->id, 'section' => $section, 'name' => $name, 'visible' => 1,
            'introeditor' => ['text' => $name, 'format' => FORMAT_HTML, 'itemid' => 0],
            'intro' => $name, 'introformat' => FORMAT_HTML, 'cmidnumber' => '',
            'completion' => $tracked ? COMPLETION_TRACKING_MANUAL : COMPLETION_TRACKING_NONE,
            'content' => '<p>' . s($name) . '</p>', 'contentformat' => FORMAT_HTML, 'display' => 0, 'printintro' => 0,
            'printlastmodified' => 0,
        ] + $extra);
        return create_module($data);
    }

    /**
     * The course with its own flow: five sections, a graded quiz, two groups and one hand-made rule.
     *
     * @param \core_course_category $category Category
     * @param \stdClass[] $users Demo users
     * @return \stdClass
     */
    private function welcome(\core_course_category $category, array $users): \stdClass {
        global $DB;
        [$course, $new] = $this->course($category, self::WELCOME, 'Welcome week', ['enablecompletion' => 1, 'numsections' => 5]);
        if ($new) {
            foreach (['Start here', 'Check-in', 'Your first task', 'Deep dive', 'Wrap up'] as $i => $name) {
                $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $i + 1]);
                course_update_section($course, $section, ['name' => $name]);
            }
            $this->activity($course, 'page', 1, 'Read me first', true);
            $this->activity($course, 'page', 1, 'Meet the team', true);
            $this->activity($course, 'quiz', 2, 'Check-in quiz', true, ['grade' => 10, 'quizpassword' => '',
                'preferredbehaviour' => 'deferredfeedback', 'timeopen' => 0, 'timeclose' => 0, 'questiondecimalpoints' => -1,
                'decimalpoints' => 2]);
            $this->activity($course, 'assign', 3, 'Write your intro', true, ['submissiondrafts' => 0,
                'requiresubmissionstatement' => 0, 'sendnotifications' => 0, 'sendlatenotifications' => 0, 'duedate' => 0,
                'cutoffdate' => 0, 'gradingduedate' => 0, 'allowsubmissionsfromdate' => 0, 'grade' => 100, 'teamsubmission' => 0,
                'requireallteammemberssubmit' => 0, 'blindmarking' => 0, 'markingworkflow' => 0, 'markingallocation' => 0,
                'assignsubmission_onlinetext_enabled' => 1]);
            $this->activity($course, 'page', 4, 'How we work', true);
            $this->activity($course, 'page', 5, 'Wrap-up notes', true);
            $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => 4]);
            $handmade = json_encode(['op' => '&', 'showc' => [true],
                'c' => [['type' => 'profile', 'sf' => 'email', 'op' => 'contains', 'v' => 'example.com']]]);
            course_update_section($course, $section, ['availability' => $handmade]);
            foreach (['Blue', 'Green'] as $name) {
                groups_create_group((object) ['courseid' => $course->id, 'name' => $name]);
            }
        }
        $this->states($course);
        $this->enrol($course, $users['lf_teacher'], 'editingteacher');
        foreach (['lf_learner1', 'lf_learner2', 'lf_learner3'] as $username) {
            $this->enrol($course, $users[$username], 'student');
        }
        return $course;
    }

    /**
     * An activity nobody can mark done, and a link to a deleted activity, so the editor shows both states.
     *
     * @param \stdClass $course Welcome course
     */
    private function states(\stdClass $course): void {
        global $DB;
        $modinfo = get_fast_modinfo($course->id);
        $names = [];
        foreach ($modinfo->get_cms() as $cm) {
            $names[$cm->name] = $cm;
        }
        if (!isset($names['Team photos'])) {
            $this->activity($course, 'page', 5, 'Team photos', false);
        }
        $notes = $names['Wrap-up notes'] ?? null;
        if ($notes && empty($notes->availability)) {
            $old = $this->activity($course, 'page', 5, 'Old checklist', true);
            $json = json_encode(['op' => '&', 'showc' => [true], 'c' => [['type' => 'completion', 'cm' => (int) $old->coursemodule,
                'e' => COMPLETION_COMPLETE]]]);
            $DB->set_field('course_modules', 'availability', $json, ['id' => $notes->id]);
            if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
                \core_courseformat\formatactions::cm($course->id)->delete($old->coursemodule);
            } else {
                course_delete_module($old->coursemodule);
            }
            rebuild_course_cache($course->id, true);
        }
    }

    /**
     * One onboarding course in a given starting state.
     *
     * @param \core_course_category $category Category
     * @param string $shortname Short name
     * @param string $name Full name
     * @param string $kind off, tracked, untracked, handmade or locked
     * @param \stdClass[] $users Demo users
     * @return \stdClass
     */
    private function onboarding(
        \core_course_category $category,
        string $shortname,
        string $name,
        string $kind,
        array $users
    ): \stdClass {
        $options = ['enablecompletion' => $kind === 'off' ? 0 : 1, 'numsections' => 1];
        [$course] = $this->course($category, $shortname, $name, $options);
        global $DB;
        $this->enrol($course, $users['lf_teacher'], 'editingteacher');
        $tracked = in_array($kind, ['tracked', 'handmade', 'locked']);
        if (!get_fast_modinfo($course->id)->get_instances_of('page')) {
            foreach (['Overview', 'Guide', 'Checklist'] as $title) {
                $this->activity($course, 'page', 1, $title, $tracked);
            }
        }
        $cmids = array_values(array_map(fn($cm) => (int) $cm->id, get_fast_modinfo($course->id)->get_instances_of('page')));
        $hascriteria = $DB->record_exists('course_completion_criteria', ['course' => $course->id]);
        if ($kind === 'handmade' && !$hascriteria) {
            $data = (object) ['id' => $course->id, 'criteria_date' => 1, 'criteria_date_value' => time() + 30 * DAYSECS];
            \completion_criteria::factory(['criteriatype' => COMPLETION_CRITERIA_TYPE_DATE])->update_config($data);
        }
        if ($kind === 'locked' && !$hascriteria) {
            $data = (object) ['id' => $course->id, 'criteria_activity' => array_fill_keys($cmids, 1)];
            \completion_criteria::factory(['criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY])->update_config($data);
            $learner = $users['lf_learner6'];
            $this->enrol($course, $learner, 'student');
            $cm = get_fast_modinfo($course->id)->get_cm(reset($cmids));
            (new \completion_info(get_course($course->id)))->update_state($cm, COMPLETION_COMPLETE, $learner->id);
        }
        return $course;
    }

    /**
     * Enrols a user manually with a role.
     *
     * @param \stdClass $course Course
     * @param \stdClass $user User
     * @param string $archetype Role archetype
     */
    private function enrol(\stdClass $course, \stdClass $user, string $archetype): void {
        $roleid = (int) array_key_first(get_archetype_roles($archetype));
        if (!is_enrolled(\context_course::instance($course->id), $user)) {
            enrol_try_internal_enrol($course->id, $user->id, $roleid);
        }
    }
}

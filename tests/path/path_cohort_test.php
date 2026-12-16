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
 * Tests for the cohorts a path can take and the one it makes.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\service\path_service;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Who picker list, the path's own cohort made, kept in step, renamed and deleted with the path.
 */
#[CoversClass(path_cohort::class)]
#[CoversClass(path_service::class)]
final class path_cohort_test extends \advanced_testcase {
    /**
     * A saved path of the given courses.
     *
     * @param string $name Path name
     * @param int[] $courseids Courses
     * @param int $contextid Context
     * @return flow
     */
    private function path(string $name, array $courseids, int $contextid = 0): flow {
        $path = registry::path('linear', $name, $contextid ?: \context_system::instance()->id, $courseids);
        return (new flow_repository())->save($path, 2);
    }

    /**
     * A site-level path lists the site's cohorts; a category path also lists its own category's.
     */
    public function test_available_lists_cohorts_of_the_path_context_and_its_parents(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $catcontext = \context_coursecat::instance($category->id);
        $gen->create_cohort(['name' => 'Alpha']);
        $gen->create_cohort(['name' => 'Beta']);
        $gen->create_cohort(['name' => 'Gamma', 'contextid' => $catcontext->id]);

        $site = $this->path('Site path', []);
        $this->assertSame(['Alpha', 'Beta'], array_column((new path_service())->load($site->id)['cohorts'], 'name'));
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_column((new path_cohort())->available($catcontext), 'name'));
    }

    /**
     * With no cohorts the list is empty and a manager may pick people instead.
     */
    public function test_load_with_no_cohorts_offers_people(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $loaded = (new path_service())->load($this->path('Empty', [])->id);
        $this->assertSame([], $loaded['cohorts']);
        $this->assertSame(['canpeople' => true, 'own' => 0], $loaded['who']);
        $this->assertSame([], $loaded['flow']['people']);
    }

    /**
     * Saving picked people makes the path's cohort, enrols it, keeps its members in step and follows the path's name.
     */
    public function test_apply_makes_syncs_and_renames_the_paths_own_cohort(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        [$ann, $bob, $cat] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        $course = $gen->create_course();
        $path = $this->path('Onboarding', [(int) $course->id]);
        $service = new path_service();

        $data = $path->to_array() + ['people' => [['id' => $ann->id], ['id' => $bob->id]]];
        $preview = $service->preview($service->wanted($path->id, $data));
        $enrol = array_values(array_filter($preview, fn($w) => $w->kind === 'enrol_instance'))[0];
        $this->assertStringContainsString(get_string('who:pending', 'local_flow', 'Onboarding'), $enrol->afterwords);
        $this->assertFalse($DB->record_exists('cohort', ['idnumber' => path_cohort::idnumber($path->id)]));

        $service->apply($service->wanted($path->id, $data), 2, [(int) $ann->id, (int) $bob->id]);
        $own = (new path_cohort())->find($path->id);
        $this->assertSame('Onboarding', $own->name);
        $this->assertEquals(\context_system::instance()->id, $own->contextid);
        $this->assertSame('local_flow', $own->component);
        $this->assertEquals($own->id, $service->get($path->id)->cohortid);
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $ann));
        $this->assertSame([(int) $ann->id, (int) $bob->id], $this->members($own->id));

        $data = ['name' => 'Onboarding 2027', 'people' => [$bob->id, $cat->id]] + $service->get($path->id)->to_array();
        $service->apply($service->wanted($path->id, $data), 2, [(int) $bob->id, (int) $cat->id]);
        $this->assertSame([(int) $bob->id, (int) $cat->id], $this->members($own->id));
        $this->assertSame('Onboarding 2027', (new path_cohort())->find($path->id)->name);
        $this->assertFalse(is_enrolled(\context_course::instance($course->id), $ann));
        $loaded = array_column($service->load($path->id)['flow']['people'], 'id');
        sort($loaded);
        $this->assertSame([(int) $bob->id, (int) $cat->id], $loaded);
        $this->assertEquals(1, $DB->count_records('cohort', ['idnumber' => path_cohort::idnumber($path->id)]));
    }

    /**
     * Nobody picked and no cohort yet: nothing is made.
     */
    public function test_sync_with_nobody_makes_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $path = $this->path('Later', []);
        $this->assertSame(0, (new path_cohort())->sync($path, []));
        $this->assertSame(0, $DB->count_records('cohort'));
    }

    /**
     * Deleting a path deletes the cohort it made and never one it only took or that merely shares the idnumber.
     */
    public function test_delete_removes_only_the_cohort_the_path_made(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $service = new path_service();

        $made = $this->path('Made', [(int) $course->id]);
        $service->apply($service->wanted($made->id, $made->to_array() + ['people' => [$user->id]]), 2, [(int) $user->id]);
        $ownid = (int) (new path_cohort())->find($made->id)->id;

        $existing = $gen->create_cohort(['name' => 'Starters']);
        $taken = $this->path('Taken', [(int) $course->id]);
        $taken = (new flow_repository())->save($taken->with(['cohortid' => (int) $existing->id]), 2);
        $lookalike = $this->path('Lookalike', []);
        $impostor = $gen->create_cohort(['name' => 'Hand made', 'idnumber' => path_cohort::idnumber($lookalike->id)]);
        $this->assertNull((new path_cohort())->find($lookalike->id));

        $service->delete($taken->id, 2);
        $service->delete($lookalike->id, 2);
        $this->assertTrue($DB->record_exists('cohort', ['id' => $existing->id]));
        $this->assertTrue($DB->record_exists('cohort', ['id' => $impostor->id]));
        $this->assertTrue($DB->record_exists('cohort', ['id' => $ownid]));

        $service->delete($made->id, 2);
        $this->assertFalse($DB->record_exists('cohort', ['id' => $ownid]));
        $this->assertTrue($DB->record_exists('cohort', ['id' => $existing->id]));
    }

    /**
     * Search finds people by name; a course lists its active learners only.
     */
    public function test_search_and_learners(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $zoe = $gen->create_user(['firstname' => 'Zoe', 'lastname' => 'Quartz']);
        $gen->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace']);
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($zoe->id, $course->id, 'student');
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');

        $cohorts = new path_cohort();
        $this->assertSame([(int) $zoe->id], array_column($cohorts->search('Quartz'), 'id'));
        $this->assertSame([], $cohorts->search(''));
        $this->assertSame([(int) $zoe->id], array_column($cohorts->learners((int) $course->id), 'id'));
    }

    /**
     * Member ids of a cohort, sorted.
     *
     * @param int $cohortid Cohort id
     * @return int[]
     */
    private function members(int $cohortid): array {
        global $DB;
        $ids = array_map('intval', $DB->get_fieldset('cohort_members', 'userid', ['cohortid' => $cohortid]));
        sort($ids);
        return $ids;
    }
}

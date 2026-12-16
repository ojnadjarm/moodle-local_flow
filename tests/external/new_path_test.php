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
 * Tests for a new path, stored only when it is first saved.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\external;

use core_external\external_api;
use local_flow\store\flow_repository;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Loading, reviewing and searching for a new path store nothing; its first save creates it.
 */
#[CoversClass(get_flow::class)]
#[CoversClass(preview_flow::class)]
#[CoversClass(apply_flow::class)]
#[CoversClass(search_people::class)]
final class new_path_test extends \externallib_advanced_testcase {
    /**
     * A manager opens a new path, reviews it, searches people and leaves: nothing stored; Save stores it once.
     */
    public function test_new_path_stored_on_first_save(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $course = $gen->create_course(['category' => $category->id, 'enablecompletion' => 1]);
        $cohort = $gen->create_cohort();
        $this->setAdminUser();
        $contextid = \context_coursecat::instance($category->id)->id;
        $repository = new flow_repository();

        $loaded = external_api::clean_returnvalue(get_flow::execute_returns(), get_flow::execute('path', 0, $contextid));
        $flow = json_decode($loaded['json'], true)['flow'];
        $this->assertSame(0, $flow['id']);
        $this->assertSame($contextid, $flow['contextid']);
        $this->assertSame([], $repository->paths([$contextid]));

        $flow['name'] = 'Starters';
        $flow['cohortid'] = (int) $cohort->id;
        $flow['people'] = null;
        $flow['steps'] = [['kind' => 'course', 'instanceid' => (int) $course->id, 'gates' => [], 'sortorder' => 0,
            'settings' => []]];
        $json = json_encode($flow);
        $writes = external_api::clean_returnvalue(
            preview_flow::execute_returns(),
            preview_flow::execute('path', 0, $json, $contextid)
        );
        $this->assertNotEmpty($writes['writes']);
        external_api::clean_returnvalue(search_people::execute_returns(), search_people::execute(0, 'Admin', 0, $contextid));
        $this->assertSame([], $repository->paths([$contextid]));

        $result = external_api::clean_returnvalue(apply_flow::execute_returns(), apply_flow::execute('path', 0, $json, $contextid));
        $paths = $repository->paths([$contextid]);
        $this->assertCount(1, $paths);
        $this->assertSame($paths[0]->id, $result['id']);
        $this->assertSame('Starters', $paths[0]->name);
        $this->assertTrue($DB->record_exists('enrol', ['courseid' => $course->id, 'enrol' => 'cohort',
            'customint1' => $cohort->id]));

        $student = $gen->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        get_flow::execute('path', 0, $contextid);
    }
}

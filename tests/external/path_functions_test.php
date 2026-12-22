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
 * Tests for the path web services.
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
 * save_path, delete_path and search_courses with their permission checks.
 */
#[CoversClass(save_path::class)]
#[CoversClass(delete_path::class)]
#[CoversClass(search_courses::class)]
#[CoversClass(get_flow::class)]
final class path_functions_test extends \externallib_advanced_testcase {
    /**
     * A course creator saves, finds only editable courses, and deletes; a student cannot.
     */
    public function test_creator_and_student(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $mine = $gen->create_course(['fullname' => 'Welcome aboard']);
        $party = $gen->create_course(['fullname' => 'Welcome party']);
        $quiz = $gen->create_module('quiz', ['course' => $mine->id]);
        $creator = $gen->create_user();
        $creatorrole = $DB->get_field('role', 'id', ['shortname' => 'coursecreator']);
        role_assign($creatorrole, $creator->id, \context_system::instance());
        $gen->enrol_user($creator->id, $mine->id, 'editingteacher');
        $this->setUser($creator);

        $found = external_api::clean_returnvalue(
            search_courses::execute_returns(),
            search_courses::execute('Welcome', 0)
        );
        $this->assertSame([(int) $mine->id], array_column($found, 'id'));
        $this->assertSame(
            get_fast_modinfo($mine->id)->get_cm($quiz->cmid)->get_icon_url()->out(false),
            $found[0]['activities'][0]['icon']['url']
        );
        $this->assertSame(MOD_PURPOSE_ASSESSMENT, $found[0]['activities'][0]['icon']['purpose']);

        $again = search_courses::execute('', 0, [$mine->id, $party->id]);
        $this->assertSame([(int) $mine->id], array_column($again, 'id'));

        $json = json_encode(['name' => 'Starters', 'steps' => [['kind' => 'course', 'instanceid' => $mine->id, 'gates' => [],
            'sortorder' => 0]]]);
        $saved = external_api::clean_returnvalue(save_path::execute_returns(), save_path::execute(0, 0, $json));
        $path = (new flow_repository())->get($saved['id']);
        $this->assertSame('Starters', $path->name);
        $this->assertCount(1, $path->steps());

        $student = $gen->create_and_enrol($mine, 'student');
        $this->setUser($student);
        try {
            save_path::execute(0, 0, $json);
            $this->fail('A student saved a path');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }

        $this->setUser($creator);
        delete_path::execute($saved['id']);
        $this->assertNull((new flow_repository())->get($saved['id']));
    }

    /**
     * Names reach the editor as plain text: an ampersand is not an entity.
     */
    public function test_names_are_plain(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category(['name' => 'People & Culture']);
        $course = $gen->create_course(['fullname' => 'Safety & you', 'shortname' => 'S&Y', 'category' => $category->id]);
        $gen->create_module('page', ['course' => $course->id, 'name' => 'Q&A']);
        course_update_section($course, get_fast_modinfo($course)->get_section_info(1), ['name' => 'Do & say']);

        $found = search_courses::execute('Safety', 0)[0];
        $this->assertSame(
            ['Safety & you', 'S&Y', 'People & Culture', 'Q&A'],
            [$found['name'], $found['shortname'], $found['category'], $found['activities'][0]['name']]
        );
        $flow = json_decode(get_flow::execute('course', $course->id)['json'], true);
        $names = array_column($flow['targets'], 'name');
        $this->assertContains('Do & say', $names);
        $this->assertContains('Q&A', $names);
    }
}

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
 * The database definition.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow;

use local_flow\store\flow_repository;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The plugin installs in a browser on a site with developer debugging, and stays quiet until it is installed.
 */
#[CoversClass(hook_callbacks::class)]
final class install_test extends \advanced_testcase {
    /**
     * Core has no notice about install.xml: with debugging on, Moodle 5.2 stops the install at the first one.
     */
    public function test_install_xml_raises_no_notice(): void {
        global $CFG;
        require_once($CFG->libdir . '/ddllib.php');
        $file = new \xmldb_file(dirname(__DIR__) . '/db/install.xml');
        $this->assertTrue($file->loadXMLStructure());
        $this->assertDebuggingNotCalled();
    }

    /**
     * Between copying the files and the upgrade there are no tables, so the top menu must not read them.
     */
    public function test_menu_waits_for_the_install(): void {
        global $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $courses = [$gen->create_course()->id, $gen->create_course()->id];
        $student = $gen->create_user();
        array_map(fn($courseid) => $gen->enrol_user($student->id, $courseid, 'student'), $courses);
        $this->setUser($student);
        (new flow_repository())->save(registry::path('linear', 'Starters', \context_system::instance()->id, $courses), 2);
        $PAGE->set_url('/');
        $menu = new \core\navigation\views\primary($PAGE);

        $menu->initialise();
        $this->assertContains('local_flow_mypaths', $menu->get_children_key_list());

        unset_config('version', 'local_flow');
        $menu = new \core\navigation\views\primary($PAGE);
        $menu->initialise();
        $this->assertNotContains('local_flow_mypaths', $menu->get_children_key_list());
    }
}

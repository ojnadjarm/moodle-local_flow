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
 * Tests for the demo fixture.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\demo;

use local_flow\path\moodle_completion_adapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * The demo builds and resets on a fresh site, and the testing instructions match what its courses allow.
 */
#[CoversClass(fixture::class)]
final class fixture_test extends \advanced_testcase {
    /**
     * Loads what the CLI scripts load, and nothing more.
     */
    private function load_cli_libraries(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
    }

    /**
     * Build, then reset (teardown and build), in a process where no completion criteria class is loaded yet.
     */
    #[RunInSeparateProcess]
    public function test_build_and_reset_on_fresh_site(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->load_cli_libraries();
        $fixture = new fixture();

        $urls = $fixture->build();
        $this->assertSame(['Flow', 'Paths', 'My paths', 'Cohort'], array_keys($urls));
        $onb4 = $DB->get_field('course', 'id', ['shortname' => 'LF-ONB4']);
        $onb5 = $DB->get_field('course', 'id', ['shortname' => 'LF-ONB5']);
        $this->assertTrue($DB->record_exists('course_completion_criteria', ['course' => $onb4,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_DATE]));
        $this->assertSame(3, $DB->count_records('course_completion_criteria', ['course' => $onb5,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY]));

        $this->assertSame([0, 6], $fixture->teardown());
        $fixture->build();
        $category = $DB->get_field('course_categories', 'id', ['idnumber' => fixture::CATEGORY]);
        $this->assertSame(6, $DB->count_records('course', ['category' => $category]));
    }

    /**
     * The testing instructions take out exactly the demo courses nothing in Moodle can finish.
     */
    public function test_instructions_take_out_unfinishable_courses(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->load_cli_libraries();
        (new fixture())->build();

        $completion = new moodle_completion_adapter();
        $unfinishable = [];
        foreach ($DB->get_records_select('course', "shortname LIKE 'LF-ONB%'", null, 'shortname') as $course) {
            $health = $completion->health((int) $course->id);
            if (!$health['criteria'] && !$health['markable']) {
                $unfinishable[] = (int) substr($course->shortname, -1);
            }
        }
        $this->assertSame([1, 3], $unfinishable);

        $doc = file_get_contents($CFG->dirroot . '/local/flow/testing-instructions.md');
        $this->assertStringContainsString('take Onboarding ' . implode(' and ', $unfinishable) . ' out', $doc);
        $this->assertStringNotContainsString('add the 5 courses;', $doc);
    }
}

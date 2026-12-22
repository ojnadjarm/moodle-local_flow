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
 * Tests for the Moodle course adapter.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\course;

use local_flow\availability\writer;
use local_flow\model\gate;
use local_flow\model\source;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Targets, hashes and writes against a real course.
 */
#[CoversClass(moodle_course_adapter::class)]
final class moodle_course_adapter_test extends \advanced_testcase {
    /**
     * Writing an activity and a section locks both for a student.
     */
    public function test_write_locks_for_student(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'numsections' => 2]);
        $page = $gen->create_module('page', ['course' => $course->id, 'section' => 1, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'section' => 1, 'grade' => 10]);
        $other = $gen->create_module('page', ['course' => $course->id, 'section' => 2]);
        $student = $gen->create_and_enrol($course, 'student');
        $port = new moodle_course_adapter($course->id);

        $targets = array_column($port->targets(), null, 'key');
        $this->assertTrue($targets['cm:' . $page->cmid]['tracked']);
        $this->assertTrue($targets['cm:' . $quiz->cmid]['graded']);
        $this->assertSame(sha1(''), $targets['cm:' . $other->cmid]['hash']);
        $sectionid = $targets['cm:' . $page->cmid]['sectionid'];
        $this->assertSame([$page->cmid], array_map('intval', $port->tracked_by_section()[$sectionid]));
        $this->assertSame($quiz->cmid, $port->cm_for_gradeitem($port->gradeitem_for_cm($quiz->cmid)));

        $after = (new writer())->write([gate::after([new source(source::CM, $page->cmid)])], $port);
        $section2 = $targets['cm:' . $other->cmid]['sectionid'];
        $port->write('cm:' . $quiz->cmid, $after);
        $port->write('section:' . $section2, $after);
        $this->assertSame($after, $port->current('cm:' . $quiz->cmid));
        $this->assertSame($after, $port->current('section:' . $section2));

        $modinfo = get_fast_modinfo($course->id, $student->id);
        $this->assertFalse($modinfo->get_cm($quiz->cmid)->available);
        $this->assertFalse($modinfo->get_cm($other->cmid)->available);
        $this->assertTrue($modinfo->get_cm($page->cmid)->available);

        $port->write('cm:' . $quiz->cmid, null);
        $this->assertNull($port->current('cm:' . $quiz->cmid));
        $this->assertTrue(get_fast_modinfo($course->id, $student->id)->get_cm($quiz->cmid)->available);
    }

    /**
     * Activities carry the icon and purpose the course page draws; sections carry none.
     */
    public function test_targets_carry_module_icon(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['numsections' => 1]);
        $page = $gen->create_module('page', ['course' => $course->id, 'section' => 1]);
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'section' => 1]);
        $modinfo = get_fast_modinfo($course->id);
        $core = \core_course\output\activity_icon::from_cm_info($modinfo->get_cm($page->cmid))->export_for_template($OUTPUT);

        $targets = array_column((new moodle_course_adapter($course->id))->targets(), null, 'key');
        $this->assertSame([
            'url' => $modinfo->get_cm($page->cmid)->get_icon_url()->out(false),
            'purpose' => MOD_PURPOSE_CONTENT,
            'iconclass' => $core['iconclass'],
            'branded' => false,
            'title' => 'Page',
        ], $targets['cm:' . $page->cmid]['icon']);
        $this->assertSame(MOD_PURPOSE_ASSESSMENT, $targets['cm:' . $quiz->cmid]['icon']['purpose']);
        $this->assertStringContainsString('monologo', $targets['cm:' . $quiz->cmid]['icon']['url']);
        $this->assertNull($targets['section:' . $modinfo->get_section_info(1)->id]['icon']);
    }
}

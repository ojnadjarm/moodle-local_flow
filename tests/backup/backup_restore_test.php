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
 * Tests for course flow backup and restore.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\backup;

use local_flow\model\edge;
use local_flow\service\course_flow;
use local_flow\service\planner_test;
use local_flow\store\flow_repository;
use local_flow\store\restore_remapper;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/local/flow/tests/service/planner_test.php');

/**
 * Backup, restore and import carry the flow to the new course's ids.
 */
#[CoversClass(\backup_local_flow_plugin::class)]
#[CoversClass(\restore_local_flow_plugin::class)]
#[CoversClass(restore_remapper::class)]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Backs up a course and restores it into a new one.
     *
     * @param int $courseid Course to back up
     * @param int $mode backup::MODE_GENERAL or backup::MODE_IMPORT
     * @return int New course id
     */
    private function copy(int $courseid, int $mode): int {
        global $CFG, $USER;
        $CFG->keeptempdirectoriesonbackup = true;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id
        );
        $bc->execute_plan();
        $folder = $bc->get_backupid();
        $bc->destroy();
        $newid = \restore_dbops::create_new_course('Copy', 'copy' . $mode, get_course($courseid)->category);
        $rc = new \restore_controller($folder, $newid, \backup::INTERACTIVE_NO, $mode, $USER->id, \backup::TARGET_NEW_COURSE);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newid;
    }

    /**
     * Restore and import: labels, positions and suggested edges follow the new ids and hashes.
     *
     * @param int $mode Backup mode
     */
    #[\PHPUnit\Framework\Attributes\TestWith([\backup::MODE_GENERAL])]
    #[\PHPUnit\Framework\Attributes\TestWith([\backup::MODE_IMPORT])]
    public function test_steps_point_at_new_ids(int $mode): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $page, $quiz, , $port] = planner_test::course();
        $repo = new flow_repository();
        $flow = (new course_flow())->load($port);
        $flow = $flow->with_step($flow->step('cm:' . $page->cmid)->with(['label' => 'Start here', 'x' => 10.0, 'y' => 20.0]))
            ->with(['suggested' => [new edge('cm:' . $page->cmid, 'cm:' . $quiz->cmid, edge::SUGGESTED)]]);
        $repo->save($flow, 2);

        $newid = $this->copy($course->id, $mode);
        $copy = (new course_flow())->load(new \local_flow\course\moodle_course_adapter($newid));
        $this->assertNotSame(0, $copy->id);
        $modinfo = get_fast_modinfo($newid);
        $newpage = $modinfo->get_instances_of('page');
        $newpage = array_values(array_filter($newpage, fn($cm) => $cm->name === 'Welcome'))[0];
        $newquiz = array_values($modinfo->get_instances_of('quiz'))[0];

        $stored = $repo->for_course($newid);
        $step = $stored->step('cm:' . $newpage->id);
        $this->assertSame('Start here', $step->label);
        $this->assertSame(10.0, (float) $step->x);
        $this->assertNull($stored->step('cm:' . $page->cmid));
        $this->assertEquals([new edge('cm:' . $newpage->id, 'cm:' . $newquiz->id, edge::SUGGESTED)], $stored->suggested);
        $this->assertSame($copy->step('cm:' . $newpage->id)->hash, $step->hash);
        foreach ($stored->steps() as $s) {
            $this->assertTrue($s->kind === 'cm' ? (bool) $modinfo->get_cm($s->instanceid)
                : (bool) $modinfo->get_section_info_by_id($s->instanceid));
        }
        $this->assertCount(1, $repo->for_course($course->id)->suggested);
    }
}

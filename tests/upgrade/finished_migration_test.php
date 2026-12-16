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
 * Tests for moving stored paths to Moodle-owned completion.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\upgrade;

use local_flow\store\flow_repository;
use local_flow\store\owned_ledger;
use local_flow\template\registry;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');

/**
 * Old rules become picks or course completion; what the old paths wrote stays in Moodle, no longer owned.
 */
#[CoversClass(finished_migration::class)]
final class finished_migration_test extends \advanced_testcase {
    /**
     * A course with criteria keeps course completion; one without gets its tracked picks; completion data is untouched.
     */
    public function test_migrates_rules_and_releases_completion_writes(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $withcriteria = $gen->create_course(['enablecompletion' => 1]);
        $page = $gen->create_module('page', ['course' => $withcriteria->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $data = (object) ['id' => $withcriteria->id, 'criteria_activity' => [$page->cmid => 1]];
        (new \completion_criteria_activity())->update_config($data);
        $plain = $gen->create_course(['enablecompletion' => 1]);
        $tracked = $gen->create_module('page', ['course' => $plain->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $untracked = $gen->create_module('page', ['course' => $plain->id, 'completion' => COMPLETION_TRACKING_NONE]);
        $student = $gen->create_and_enrol($withcriteria, 'student');
        $cm = get_fast_modinfo($withcriteria->id)->get_cm($page->cmid);
        (new \completion_info($withcriteria))->update_state($cm, COMPLETION_COMPLETE, $student->id);

        $path = registry::path('linear', 'Old', \context_system::instance()->id, [$withcriteria->id, $plain->id]);
        $settings = ['shape' => 'linear', 'finished' => ['type' => 'all']];
        $path = (new flow_repository())->save($path->with(['settings' => $settings]), 2);
        $data = $path->to_array();
        $data['steps'][1]['settings'] = ['finished' => ['type' => 'these', 'cmids' => [$tracked->cmid, $untracked->cmid]]];
        $path = (new flow_repository())->save(\local_flow\model\flow::from_array($data), 2);
        $ledger = new owned_ledger();
        $ledger->own($path->id, 'criteria', (int) $withcriteria->id, 'x', 1, ['criteria' => '{}']);
        $ledger->own($path->id, 'cm_completion', (int) $page->cmid, 'x', 1, ['fields' => ['completion' => ['before' => 0,
            'after' => 1]]]);
        $old = json_encode(['enablecompletion' => 1, 'enddate' => 0, 'startdate' => (int) $plain->startdate]);
        $fields = ['enablecompletion' => ['before' => 0, 'after' => 1],
            'startdate' => ['before' => 5, 'after' => (int) $plain->startdate]];
        $ledger->own($path->id, 'course_field', (int) $plain->id, sha1($old), 1, ['fields' => $fields]);
        $completions = $DB->get_records('course_modules_completion');
        $criteria = $DB->get_records('course_completion_criteria');
        $modules = $DB->get_records_menu('course_modules', null, 'id', 'id, completion');

        $report = (new finished_migration())->run();

        $steps = (new flow_repository())->get($path->id)->steps();
        $this->assertSame(['type' => 'course'], $steps['course:' . $withcriteria->id]->settings['finished']);
        $this->assertSame(
            ['type' => 'activities', 'cmids' => [(int) $tracked->cmid]],
            $steps['course:' . $plain->id]->settings['finished']
        );
        $this->assertArrayNotHasKey('finished', (new flow_repository())->get($path->id)->settings);
        $this->assertNull($ledger->get($path->id, 'criteria', (int) $withcriteria->id));
        $this->assertNull($ledger->get($path->id, 'cm_completion', (int) $page->cmid));
        $field = $ledger->get($path->id, 'course_field', (int) $plain->id);
        $this->assertSame(['startdate'], array_keys($field->ownerdata['fields']));
        $new = json_encode(['enddate' => 0, 'startdate' => (int) $plain->startdate]);
        $this->assertSame(sha1($new), $field->datahash);
        $this->assertEquals($completions, $DB->get_records('course_modules_completion'));
        $this->assertEquals($criteria, $DB->get_records('course_completion_criteria'));
        $this->assertSame($modules, $DB->get_records_menu('course_modules', null, 'id', 'id, completion'));
        $this->assertSame([$path->id => 'Old: 2 courses, 2 completion writes released'], $report);

        $this->assertSame([], (new finished_migration())->run());
    }
}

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
 * Tests for the flow tables.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\store;

use local_flow\model\edge;
use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\model\step;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Save and load paths and course flows, revisions and the owned ledger.
 */
#[CoversClass(flow_repository::class)]
#[CoversClass(revision_repository::class)]
#[CoversClass(owned_ledger::class)]
final class repository_test extends \advanced_testcase {
    /**
     * A path with an any-of gate, dates and a suggested edge survives save and load.
     */
    public function test_path_save_load(): void {
        $this->resetAfterTest();
        $after = fn(array $ids) => gate::after(array_map(fn($id) => new source(source::COURSE, $id), $ids), gate::FINISHED);
        $flow = new flow(
            flow::SCOPE_PATH,
            [
            new step(
                step::COURSE,
                10,
                [gate::starts(1000)],
                'Welcome',
                1.5,
                2,
                ['finishedwhen' => ['rule' => 'these']],
                sortorder: 1
            ),
            new step(step::COURSE, 11, [$after([10])], sortorder: 2),
            new step(step::COURSE, 12, [$after([10, 11]), gate::ends(5000)], sortorder: 3),
            ],
            [new edge('course:10', 'course:12', edge::SUGGESTED)],
            0,
            \context_system::instance()->id,
            0,
            'Onboarding',
            flow::MODE_GUIDED,
            'open',
            7,
            ['shape' => 'line']
        );
        $repo = new flow_repository();
        $saved = $repo->save($flow, 2);
        $this->assertGreaterThan(0, $saved->id);
        $loaded = $repo->get($saved->id);
        $expected = $flow->with(['id' => $saved->id])->to_array();
        $this->assertEquals($expected, $loaded->to_array());
        $this->assertCount(1, $repo->paths());
        $this->assertCount(1, $repo->paths_with_course(11));

        $smaller = $repo->save($loaded->without_step('course:11'), 2);
        $this->assertCount(2, $smaller->steps());
        $this->assertCount(1, $smaller->step('course:12')->gates_of(gate::AFTER)[0]->sources);
    }

    /**
     * A course flow stores labels, positions and the meaning of compiled gates, not the gates.
     */
    public function test_course_flow_save_load(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $flow = new flow(flow::SCOPE_COURSE, [
            new step(step::SECTION, 5, [gate::after([new source(source::SECTION, 4)]),
                gate::opens(0, true, ['rel' => 'coursestart', 'days' => 3])], 'Week 2', 100, 50),
        ], [], 0, \context_course::instance($course->id)->id, $course->id, 'Course flow', flow::MODE_GUIDED);
        $repo = new flow_repository();
        $repo->save($flow, 2);
        $loaded = $repo->for_course($course->id);
        $step = $loaded->step('section:5');
        $this->assertSame([], $step->gates);
        $this->assertSame([4], $step->settings['sections']);
        $this->assertSame(3, $step->settings['meanings']['opens']['days']);
        $this->assertSame('Week 2', $step->label);
        $repo->flag($loaded->id, 'section:5');
        $this->assertTrue($repo->for_course($course->id)->step('section:5')->needsupdate);
        $repo->delete($loaded->id);
        $this->assertNull($repo->for_course($course->id));
    }

    /**
     * Revisions keep the last 20; the ledger records and forgets.
     */
    public function test_revisions_and_ledger(): void {
        $this->resetAfterTest();
        $revisions = new revision_repository();
        for ($i = 1; $i <= 22; $i++) {
            $last = $revisions->add(1, 2, 'Change ' . $i, [['kind' => 'availability_cm', 'targetid' => $i, 'before' => null,
                'after' => '{}']]);
        }
        $this->assertCount(20, $revisions->history(1));
        $this->assertSame('Change 22', $revisions->last_applied(1)->summary);
        $this->assertSame('{}', $revisions->items($last)[0]->dataafter);
        $revisions->mark_undone($last);
        $this->assertSame('Change 21', $revisions->last_applied(1)->summary);

        $ledger = new owned_ledger();
        $ledger->own(1, 'enrol_instance', 44, 'abc', $last, ['cohortid' => 3]);
        $ledger->own(1, 'enrol_instance', 44, 'def', $last, ['cohortid' => 3]);
        $this->assertSame('def', $ledger->get(1, 'enrol_instance', 44)->datahash);
        $this->assertSame(['cohortid' => 3], $ledger->all(1)[0]->ownerdata);
        $this->assertCount(1, $ledger->owners('enrol_instance', 44));
        $ledger->disown(1, 'enrol_instance', 44);
        $this->assertNull($ledger->get(1, 'enrol_instance', 44));
    }
}

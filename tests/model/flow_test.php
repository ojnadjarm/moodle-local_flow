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
 * Tests for the flow model.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\model;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Value objects: gates round trip, edges come from gates, cycles are found.
 */
#[CoversClass(\local_flow\model\flow::class)]
#[CoversClass(\local_flow\model\step::class)]
#[CoversClass(\local_flow\model\gate::class)]
final class flow_test extends \basic_testcase {
    /**
     * Every gate type survives its array form.
     */
    public function test_gates_round_trip(): void {
        $gates = [
            gate::after([new source(source::CM, 4), new source(source::CM, 5)], gate::SCORE, 60, false),
            gate::opens(1762128000, true, ['rel' => 'coursestart', 'days' => 7]),
            gate::closes(1762728000),
            gate::onlyfor('grouping', 3, false),
            gate::inorder(),
            gate::custom('{"type":"profile","sf":"email","op":"isnotempty"}'),
            gate::broken('{"type":"completion","cm":0,"e":1}'),
            gate::starts(10),
            gate::ends(20),
        ];
        foreach ($gates as $gate) {
            $this->assertEquals($gate->to_array(), gate::from_array($gate->to_array())->to_array(), $gate->type);
        }
    }

    /**
     * Two sources of one gate give two edges sharing the any-of group.
     */
    public function test_edges_from_gates(): void {
        $flow = new flow(flow::SCOPE_COURSE, [
            new step(step::SECTION, 1, [], sortorder: 1),
            new step(
                step::SECTION,
                2,
                [gate::after([new source(source::SECTION, 1), new source(source::CM, 9)])],
                sortorder: 2
            ),
        ], [new edge('section:1', 'section:2', edge::SUGGESTED)]);
        $edges = $flow->edges();
        $this->assertCount(3, $edges);
        $this->assertSame('section:1', $edges[0]->from);
        $this->assertSame('cm:9', $edges[1]->from);
        $this->assertSame($edges[0]->anygroup, $edges[1]->anygroup);
        $this->assertSame(edge::SUGGESTED, $edges[2]->kind);
    }

    /**
     * A loop of after gates is a cycle; a line is not.
     */
    public function test_cycle(): void {
        $after = fn(int $id) => [gate::after([new source(source::COURSE, $id)], gate::FINISHED)];
        $line = new flow(flow::SCOPE_PATH, [
            new step(step::COURSE, 1),
            new step(step::COURSE, 2, $after(1)),
            new step(step::COURSE, 3, $after(2)),
        ]);
        $this->assertFalse($line->has_cycle());
        $loop = $line->with_step(new step(step::COURSE, 1, $after(3)));
        $this->assertTrue($loop->has_cycle());
    }

    /**
     * Removing a step drops it from the gates that waited for it.
     */
    public function test_without_step(): void {
        $flow = new flow(flow::SCOPE_PATH, [
            new step(step::COURSE, 1),
            new step(step::COURSE, 2, [gate::after([new source(source::COURSE, 1)], gate::FINISHED)]),
        ]);
        $flow = $flow->without_step('course:1');
        $this->assertCount(1, $flow->steps());
        $this->assertSame([], $flow->step('course:2')->gates);
    }

    /**
     * A course taken out joins up its neighbours: every rule it had, or none, and other ways past it stay.
     */
    public function test_around_step(): void {
        $after = fn(int ...$ids) => gate::after(array_map(fn($id) => new source(source::COURSE, $id), $ids), gate::FINISHED);
        $flow = new flow(flow::SCOPE_PATH, [
            new step(step::COURSE, 1),
            new step(step::COURSE, 2),
            new step(step::COURSE, 3, [$after(1), $after(2)]),
            new step(step::COURSE, 4, [$after(3, 1), gate::starts(10)]),
        ]);
        $waits = fn(flow $flow) => array_map(
            fn($gate) => array_column($gate->sources, 'id'),
            $flow->step('course:4')->gates_of(gate::AFTER)
        );
        $this->assertSame([[1], [1, 2]], $waits($flow->around_step('course:3')));
        $this->assertCount(1, $flow->around_step('course:3')->step('course:4')->gates_of(gate::STARTS));
        $this->assertSame([], $waits($flow->around_step('course:1')));
        $this->assertCount(1, $flow->around_step('course:1')->step('course:3')->gates);
    }

    /**
     * Scope decides which step kinds a flow may hold.
     */
    public function test_scope_guards_kinds(): void {
        $this->expectException(\InvalidArgumentException::class);
        new flow(flow::SCOPE_PATH, [new step(step::SECTION, 1)]);
    }

    /**
     * The whole flow survives its array form.
     */
    public function test_flow_round_trip(): void {
        $flow = new flow(flow::SCOPE_PATH, [
            new step(step::COURSE, 7, [gate::starts(100)], 'Intro', 10.5, 20, ['finishedwhen' => 'all'], 'h', true, 1),
            new step(step::COURSE, 8, [gate::after([new source(source::COURSE, 7)], gate::FINISHED)], sortorder: 2),
        ], [], 3, 1, 0, 'Onboarding', flow::MODE_GUIDED, 'open', 4, ['shape' => 'line']);
        $this->assertEquals($flow->to_array(), flow::from_array($flow->to_array())->to_array());
    }
}

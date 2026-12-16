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
 * Tests for apply, undo and turn-off.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\model\gate;
use local_flow\model\source;
use local_flow\store\owned_ledger;
use local_flow\write\writer_registry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * End to end on a real course: apply, undo, concurrent edits, removing only what the flow wrote.
 */
#[CoversClass(applier::class)]
final class applier_test extends \advanced_testcase {
    /**
     * Apply logs an event, undo restores the JSON, turn-off keeps the hand-made rule.
     */
    public function test_apply_undo_turn_off(): void {
        $this->resetAfterTest();
        [, $page, , $other, $port] = planner_test::course();
        $key = 'cm:' . $other->cmid;
        $handmade = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '>=', 't' => 5]], 'showc' => [true]]);
        $port->write($key, $handmade);
        $registry = writer_registry::course($port);
        $applier = new applier($registry);
        $planner = new planner($registry);

        $flow = (new course_flow())->load($port);
        $gates = array_merge($flow->step($key)->gates, [gate::after([new source(source::CM, $page->cmid)])]);
        $flow = $flow->with_step($flow->step($key)->with_gates($gates));
        $sink = $this->redirectEvents();
        $result = $applier->apply($flow, $planner->plan(planner::course_wants($flow, $port), planner::seen($flow)), 2, 'Lock');
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \local_flow\event\flow_applied);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertGreaterThan(0, $result['revisionid']);
        $this->assertStringContainsString('"type":"completion"', $port->current($key));
        $owned = (new owned_ledger())->get($result['flow']->id, 'availability_cm', $other->cmid);
        $this->assertCount(1, $owned->ownerdata['gates']);

        $applier->undo($result['flow'], 2);
        $this->assertSame($handmade, $port->current($key));
        $this->assertNull((new owned_ledger())->get($result['flow']->id, 'availability_cm', $other->cmid));

        $flow = (new course_flow())->load($port);
        $flow = $flow->with_step($flow->step($key)->with_gates($gates));
        $applier->apply($flow, $planner->plan(planner::course_wants($flow, $port), planner::seen($flow)), 2, 'Lock again');
        $applier->remove_owned($result['flow'], 2, 'Turn off');
        $this->assertSame($handmade, $port->current($key));
    }

    /**
     * A target edited in Moodle between planning and applying is skipped.
     */
    public function test_concurrent_edit_skipped(): void {
        $this->resetAfterTest();
        [, $page, $quiz, $other, $port] = planner_test::course();
        $registry = writer_registry::course($port);
        $flow = (new course_flow())->load($port);
        foreach ([$quiz, $other] as $cm) {
            $flow = $flow->with_step($flow->step('cm:' . $cm->cmid)->with_gates([gate::after([new source(
                source::CM,
                $page->cmid
            )])]));
        }
        $writes = (new planner($registry))->plan(planner::course_wants($flow, $port), planner::seen($flow));
        $this->assertCount(2, $writes);
        $byhand = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '<', 't' => 9]], 'showc' => [true]]);
        $port->write('cm:' . $quiz->cmid, $byhand);
        $result = (new applier($registry))->apply($flow, $writes, 2, 'Lock both');
        $this->assertSame(['Check'], $result['skipped']);
        $this->assertSame(['Next'], $result['applied']);
        $this->assertSame($byhand, $port->current('cm:' . $quiz->cmid));
    }
}

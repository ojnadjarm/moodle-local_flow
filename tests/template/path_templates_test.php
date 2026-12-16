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
 * Tests for path templates and path storage.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\template;

use local_flow\model\edge;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\store\flow_repository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Starting shapes for paths and how paths are stored.
 */
#[CoversClass(linear_path::class)]
#[CoversClass(any_order::class)]
#[CoversClass(registry::class)]
#[CoversClass(flow_repository::class)]
final class path_templates_test extends \advanced_testcase {
    /**
     * Five courses one after another give four finished-edges in order, and survive save and load.
     */
    public function test_linear_five_courses(): void {
        $this->resetAfterTest();
        $path = registry::path('linear', 'Onboarding', 1, [11, 12, 13, 14, 15]);
        $expected = [];
        foreach ([[11, 12], [12, 13], [13, 14], [14, 15]] as [$from, $to]) {
            $expected[] = new edge('course:' . $from, 'course:' . $to, edge::AFTER, gate::FINISHED, 0);
        }
        $this->assertEquals($expected, $path->edges());
        $this->assertSame([], registry::get('linear')->apply($path)->step('course:11')->gates);

        $saved = (new flow_repository())->save($path, 2);
        $this->assertEquals($expected, $saved->edges());
        $this->assertSame(['course:11', 'course:12', 'course:13', 'course:14', 'course:15'], array_keys($saved->steps()));
    }

    /**
     * Any order has no edges; dates stay when the shape changes.
     */
    public function test_any_order_keeps_dates(): void {
        $path = registry::path('linear', 'P', 1, [1, 2]);
        $step = $path->step('course:2');
        $path = $path->with_step($step->with_gates(array_merge($step->gates, [gate::starts(100)])));
        $any = registry::get('any')->apply($path);
        $this->assertSame([], $any->edges());
        $this->assertSame(gate::STARTS, $any->step('course:2')->gates[0]->type);
        $this->assertSame([], registry::path('blank', 'P', 1, [1, 2, 3])->edges());
    }

    /**
     * A cycle is refused; a course in two paths loads in both.
     */
    public function test_cycle_refused_and_shared_course(): void {
        $this->resetAfterTest();
        $repo = new flow_repository();
        $path = registry::path('linear', 'Loop', 1, [21, 22]);
        $first = $path->step('course:21');
        $loop = $path->with_step($first->with_gates([gate::after([new source(source::COURSE, 22)], gate::FINISHED)]));
        try {
            $repo->save($loop, 2);
            $this->fail('A cycle was saved');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:cycle', $e->errorcode);
        }

        $repo->save(registry::path('linear', 'A', 1, [31, 32]), 2);
        $repo->save(registry::path('any', 'B', 1, [33, 32]), 2);
        $names = array_map(fn($f) => $f->name, $repo->paths_with_course(32));
        sort($names);
        $this->assertSame(['A', 'B'], $names);
        foreach ($repo->paths_with_course(32) as $path) {
            $this->assertNotNull($path->step('course:32'));
        }
    }
}

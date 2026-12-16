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
 * Tests for compiled gates.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\model\step;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Compile, write, read back: the semantic gate shows again.
 */
#[CoversClass(compiler::class)]
final class compiler_test extends \advanced_testcase {
    /** @var int Course start used by the cases. */
    private const START = 1762128000;

    /**
     * Course facts: section 100 has 11, 12, 13; section 200 has 21 only.
     *
     * @param int $start Course start
     * @return lookup
     */
    private function lookup(int $start = self::START): lookup {
        return new array_lookup([11, 12, 13, 21], [], [100 => [11, 12, 13], 200 => [21]], $start);
    }

    /**
     * Compiles a flow, writes each target and reads it back.
     *
     * @param flow $flow Flow
     * @param lookup $compilewith Facts at compile time
     * @param lookup $readwith Facts at read time
     * @return array
     */
    private function round(flow $flow, lookup $compilewith, lookup $readwith): array {
        $compiler = new compiler();
        $json = [];
        foreach ($compiler->compile($flow, $compilewith) as $key => $gates) {
            $json[$key] = (new writer())->write($gates, $compilewith);
        }
        $stored = array_map(fn(step $s) => compiler::meanings($s) + compiler::section_links($s, $compilewith), $flow->steps());
        return $compiler->decompile($json, $stored, $readwith);
    }

    /**
     * "In order" writes "after previous" on the 2nd and 3rd activity and reads back as one gate on the section.
     */
    public function test_inorder(): void {
        $flow = new flow(flow::SCOPE_COURSE, [new step(step::SECTION, 100, [gate::inorder()])]);
        $compiled = (new compiler())->compile($flow, $this->lookup());
        $this->assertArrayNotHasKey('cm:11', $compiled);
        $this->assertSame('previous:0', $compiled['cm:12'][0]->sources[0]->key());
        $this->assertSame('previous:0', $compiled['cm:13'][0]->sources[0]->key());
        $back = $this->round($flow, $this->lookup(), $this->lookup());
        $this->assertSame([['type' => 'inorder', 'show' => true]], array_map(
            fn($g) => $g->to_array(),
            $back['section:100']['gates']
        ));
        $this->assertSame([], $back['cm:12']['gates']);
    }

    /**
     * "After section" with one tracked activity reads back as the section thanks to the stored meaning.
     */
    public function test_section_done(): void {
        $flow = new flow(flow::SCOPE_COURSE, [
            new step(step::SECTION, 100, [gate::after([new source(source::SECTION, 200)])]),
        ]);
        $back = $this->round($flow, $this->lookup(), $this->lookup());
        $this->assertSame('section:200', $back['section:100']['gates'][0]->sources[0]->key());
    }

    /**
     * A link from a section with no tracked activity writes nothing, reads back as the link, and is flagged once
     * an activity there gains completion tracking.
     */
    public function test_empty_section_link_kept(): void {
        $empty = new array_lookup([11, 12, 13, 21], [], [100 => [11, 12, 13], 200 => [21], 300 => []]);
        $flow = new flow(flow::SCOPE_COURSE, [
            new step(step::SECTION, 200, [gate::after([new source(source::SECTION, 300)], gate::DONE, null, false)]),
        ]);
        $this->assertNull((new writer())->write((new compiler())->compile($flow, $empty)['section:200'], $empty));
        $back = $this->round($flow, $empty, $empty);
        $this->assertSame('section:300', $back['section:200']['gates'][0]->sources[0]->key());
        $this->assertFalse($back['section:200']['gates'][0]->show);
        $this->assertFalse($back['section:200']['needsupdate']);

        $gained = new array_lookup([11, 12, 13, 21, 31], [], [100 => [11, 12, 13], 200 => [21], 300 => [31]]);
        $back = $this->round($flow, $empty, $gained);
        $this->assertSame('section:300', $back['section:200']['gates'][0]->sources[0]->key());
        $this->assertTrue($back['section:200']['needsupdate']);
    }

    /**
     * An activity that left the linked section's tracked ones (tracking off or deleted) drops out of the link.
     */
    public function test_section_link_follows_activities(): void {
        $flow = new flow(flow::SCOPE_COURSE, [
            new step(step::SECTION, 200, [
                gate::after([new source(source::SECTION, 100)]),
                gate::after([new source(source::CM, 21)]),
            ]),
        ]);
        $untracked = new array_lookup([11, 12, 13, 21], [], [100 => [11, 12], 200 => [21]]);
        $deleted = new array_lookup([11, 12, 21], [], [100 => [11, 12], 200 => [21]]);
        foreach ([$untracked, $deleted] as $after) {
            $back = $this->round($flow, $this->lookup(), $after);
            $this->assertSame(['section:100', 'cm:21'], array_map(
                fn($g) => $g->sources[0]->key(),
                $back['section:200']['gates']
            ));
            $this->assertTrue($back['section:200']['needsupdate']);
        }
    }

    /**
     * "Opens 7 days after the course starts" is written as a date and reads back relative.
     */
    public function test_relative_date(): void {
        $meaning = ['rel' => compiler::COURSESTART, 'days' => 7];
        $flow = new flow(flow::SCOPE_COURSE, [new step(step::SECTION, 200, [gate::opens(0, true, $meaning)])]);
        $compiled = (new compiler())->compile($flow, $this->lookup());
        $this->assertSame(self::START + 7 * 86400, $compiled['section:200'][0]->time);
        $back = $this->round($flow, $this->lookup(), $this->lookup());
        $this->assertSame($meaning, $back['section:200']['gates'][0]->meaning);
        $this->assertFalse($back['section:200']['needsupdate']);
    }

    /**
     * A course start moved since the write flags the step and keeps the written date.
     */
    public function test_moved_start_needs_update(): void {
        $meaning = ['rel' => compiler::COURSESTART, 'days' => 7];
        $flow = new flow(flow::SCOPE_COURSE, [new step(step::SECTION, 200, [gate::opens(0, true, $meaning)])]);
        $back = $this->round($flow, $this->lookup(), $this->lookup(self::START + 86400));
        $this->assertTrue($back['section:200']['needsupdate']);
        $this->assertSame(self::START + 7 * 86400, $back['section:200']['gates'][0]->time);
        $this->assertSame([], $back['section:200']['gates'][0]->meaning);
    }
}

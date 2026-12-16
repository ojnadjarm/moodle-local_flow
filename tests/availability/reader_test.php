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
 * Tests for the availability reader.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\gate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Core JSON cases read into gates.
 */
#[CoversClass(reader::class)]
#[CoversClass(mapper\completion::class)]
#[CoversClass(mapper\grade::class)]
#[CoversClass(mapper\date::class)]
#[CoversClass(mapper\group::class)]
#[CoversClass(mapper\grouping::class)]
final class reader_test extends \advanced_testcase {
    /**
     * Course facts shared by the cases.
     *
     * @return lookup
     */
    public static function lookup(): lookup {
        return new array_lookup([11, 12, 13, 14, 21, 22], [501 => 13, 502 => 21], [100 => [11, 12], 200 => [21, 22], 300 => [14]]);
    }

    /**
     * JSON cases and the gates they read as.
     *
     * @return array
     */
    public static function cases(): array {
        $c = fn(int $cm, int $e = 1) => ['type' => 'completion', 'cm' => $cm, 'e' => $e];
        $root = fn(array $c, ?array $showc = null) => json_encode(['op' => '&', 'c' => $c,
            'showc' => $showc ?? array_fill(0, count($c), true)]);
        $after = fn(array $sources, string $mode = 'done', ?float $min = null, bool $show = true) => array_filter([
            'type' => 'after', 'show' => $show,
            'sources' => array_map(fn($s) => ['kind' => $s[0], 'id' => $s[1]], $sources), 'mode' => $mode, 'min' => $min,
        ], fn($v) => $v !== null);
        $custom = fn(array $leaf, bool $show = true) => ['type' => 'custom', 'show' => $show, 'json' => json_encode($leaf)];
        $profile = ['type' => 'profile', 'sf' => 'email', 'op' => 'isnotempty'];
        $date = fn(string $d, int $t) => ['type' => 'date', 'd' => $d, 't' => $t];
        return [
            'null' => [null, []],
            'empty string' => ['', []],
            'empty tree' => [$root([]), []],
            'done' => [$root([$c(11)]), [$after([['cm', 11]])]],
            'passed' => [$root([$c(13, 2)]), [$after([['cm', 13]], 'passed')]],
            'must be incomplete' => [$root([$c(11, 0)]), [$custom($c(11, 0))]],
            'must fail' => [$root([$c(13, 3)]), [$custom($c(13, 3))]],
            'deleted activity' => [$root([$c(0)]), [['type' => 'broken', 'show' => true, 'json' => json_encode($c(0))]]],
            'missing activity' => [$root([$c(999)]), [['type' => 'broken', 'show' => true, 'json' => json_encode($c(999))]]],
            'previous activity' => [$root([$c(-1)]), [$after([['previous', 0]])]],
            'score' => [$root([['type' => 'grade', 'id' => 501, 'min' => 60]]), [$after([['cm', 13]], 'score', 60.0)]],
            'score range' => [$root([['type' => 'grade', 'id' => 501, 'min' => 60, 'max' => 90]]),
                [$custom(['type' => 'grade', 'id' => 501, 'min' => 60, 'max' => 90])]],
            'course total grade' => [$root([['type' => 'grade', 'id' => 777, 'min' => 50]]),
                [$custom(['type' => 'grade', 'id' => 777, 'min' => 50])]],
            'opens' => [$root([$date('>=', 1762128000)]), [['type' => 'opens', 'show' => true, 'time' => 1762128000]]],
            'closes hidden' => [$root([$date('<', 1762728000)], [false]),
                [['type' => 'closes', 'show' => false, 'time' => 1762728000]]],
            'group' => [$root([['type' => 'group', 'id' => 5]]),
                [['type' => 'onlyfor', 'show' => true, 'target' => 'group', 'targetid' => 5]]],
            'any group' => [$root([['type' => 'group']]),
                [['type' => 'onlyfor', 'show' => true, 'target' => 'group', 'targetid' => 0]]],
            'grouping' => [$root([['type' => 'grouping', 'id' => 7]]),
                [['type' => 'onlyfor', 'show' => true, 'target' => 'grouping', 'targetid' => 7]]],
            'activity grouping' => [$root([['type' => 'grouping', 'activity' => true]]),
                [$custom(['type' => 'grouping', 'activity' => true])]],
            'profile' => [$root([$profile], [false]), [$custom($profile, false)]],
            'third-party condition' => [$root([['type' => 'xyz', 'v' => 1]]), [$custom(['type' => 'xyz', 'v' => 1])]],
            'nested any of' => [$root([['op' => '|', 'c' => [$c(11), $c(21)]]]), [$after([['cm', 11], ['cm', 21]])]],
            'nested or with a date' => [$root([['op' => '|', 'c' => [$c(11), $date('>=', 5)]]]),
                [$custom(['op' => '|', 'c' => [$c(11), $date('>=', 5)]])]],
            'root any of, hidden' => [json_encode(['op' => '|', 'c' => [$c(11), $c(13)], 'show' => false]),
                [$after([['cm', 11], ['cm', 13]], 'done', null, false)]],
            'root or with a date' => [json_encode(['op' => '|', 'c' => [$c(11), $date('<', 5)], 'show' => true]),
                [['type' => 'custom', 'show' => true,
                    'json' => json_encode(['op' => '|', 'c' => [$c(11), $date('<', 5)], 'show' => true]),
                    'meaning' => ['whole' => true]]]],
            'not and' => [json_encode(['op' => '!&', 'c' => [$c(11)], 'show' => true]),
                [['type' => 'custom', 'show' => true,
                    'json' => json_encode(['op' => '!&', 'c' => [$c(11)], 'show' => true]), 'meaning' => ['whole' => true]]]],
            'section done' => [$root([$date('>=', 9), $c(21), $c(22)]),
                [['type' => 'opens', 'show' => true, 'time' => 9], $after([['section', 200]])]],
            'one-activity section stays an activity' => [$root([$c(14)]), [$after([['cm', 14]])]],
            'mixed and in order' => [$root([$c(11), $profile, $date('<', 7)], [true, false, true]), [
                $after([['cm', 11]]), $custom($profile, false), ['type' => 'closes', 'show' => true, 'time' => 7],
            ]],
        ];
    }

    /**
     * Each case reads as expected.
     *
     * @param string|null $json Core JSON
     * @param array $expected Gates in array form
     */
    #[DataProvider('cases')]
    public function test_read(?string $json, array $expected): void {
        $gates = (new reader())->read($json, self::lookup());
        $this->assertSame($expected, array_map(fn(gate $g) => $g->to_array(), $gates));
    }

    /**
     * A section hint lifts a one-activity section.
     */
    public function test_section_hint(): void {
        $json = json_encode(['op' => '&', 'c' => [['type' => 'completion', 'cm' => 14, 'e' => 1]], 'showc' => [true]]);
        $gates = (new reader())->read($json, self::lookup(), [300]);
        $this->assertSame('section:300', $gates[0]->sources[0]->key());
    }
}

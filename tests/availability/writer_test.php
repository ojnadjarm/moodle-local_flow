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
 * Tests for the availability writer.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\gate;
use local_flow\model\source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Round trips over the reader cases.
 */
#[CoversClass(writer::class)]
final class writer_test extends \advanced_testcase {
    /**
     * The reader cases.
     *
     * @return array
     */
    public static function cases(): array {
        return reader_test::cases();
    }

    /**
     * Reading what was written gives the same gates, and custom subtrees come back byte-equal.
     *
     * @param string|null $json Core JSON
     * @param array $expected Gates the JSON reads as (unused)
     */
    #[DataProvider('cases')]
    public function test_round_trip(?string $json, array $expected): void {
        $lookup = reader_test::lookup();
        $reader = new reader();
        $gates = $reader->read($json, $lookup);
        $written = (new writer())->write($gates, $lookup);
        $back = $reader->read($written, $lookup);
        $this->assertSame(
            array_map(fn(gate $g) => $g->to_array(), writer::canonical($gates)),
            array_map(fn(gate $g) => $g->to_array(), $back)
        );
        foreach ($gates as $gate) {
            if ($gate->is_opaque()) {
                $this->assertStringContainsString($gate->json, $written);
            }
        }
        if ($gates && str_starts_with((string) $json, '{"op":"&"') && writer::canonical($gates) == $gates) {
            $this->assertSame(json_encode(json_decode($json)), $written);
        }
    }

    /**
     * Gates built in the editor become the documented core JSON.
     */
    public function test_model_to_json(): void {
        $gates = [
            gate::custom('{"type":"profile","sf":"email","op":"isnotempty"}', false),
            gate::closes(200),
            gate::after([new source(source::CM, 11), new source(source::CM, 13)], gate::SCORE, 50),
            gate::opens(100, false),
        ];
        $lookup = new array_lookup([11, 13], [501 => 11, 502 => 13]);
        $json = (new writer())->write($gates, $lookup);
        $this->assertSame('{"op":"&","c":[{"op":"|","c":[{"type":"grade","id":501,"min":50},' .
            '{"type":"grade","id":502,"min":50}]},{"type":"date","d":">=","t":100},{"type":"date","d":"<","t":200},' .
            '{"type":"profile","sf":"email","op":"isnotempty"}],"showc":[true,false,true,false]}', $json);
        $this->assertNull((new writer())->write([], $lookup));
    }

    /**
     * A section with no tracked activity writes no condition, so it holds nothing back.
     */
    public function test_untracked_section_writes_nothing(): void {
        $lookup = new array_lookup([], [], [9 => []]);
        $this->assertNull((new writer())->write([gate::after([new source(source::SECTION, 9)])], $lookup));
        $this->assertSame(
            '{"op":"&","c":[{"type":"date","d":">=","t":100}],"showc":[true]}',
            (new writer())->write([gate::opens(100), gate::after([new source(source::SECTION, 9)])], $lookup)
        );
    }
}

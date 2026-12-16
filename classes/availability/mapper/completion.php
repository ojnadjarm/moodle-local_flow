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
 * Activity completion conditions.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability\mapper;

use local_flow\availability\condition_mapper;
use local_flow\availability\lookup;
use local_flow\model\gate;
use local_flow\model\source;

/**
 * "After activity X is done or passed", "after the previous activity", and links to missing activities.
 */
final class completion implements condition_mapper {
    /** @var int Core COMPLETION_COMPLETE. */
    private const COMPLETE = 1;
    /** @var int Core COMPLETION_COMPLETE_PASS. */
    private const COMPLETE_PASS = 2;

    #[\Override]
    public function type(): string {
        return 'completion';
    }

    #[\Override]
    public function read(\stdClass $leaf, lookup $lookup): ?gate {
        $cmid = (int) ($leaf->cm ?? 0);
        $expected = (int) ($leaf->e ?? -99);
        if (!in_array($expected, [self::COMPLETE, self::COMPLETE_PASS], true)) {
            return null;
        }
        if ($cmid === \availability_completion\condition::OPTION_PREVIOUS) {
            return $expected === self::COMPLETE ? gate::after([new source(source::PREVIOUS, 0)]) : null;
        }
        if ($cmid <= 0 || !$lookup->cm_exists($cmid)) {
            return gate::broken(json_encode($leaf));
        }
        $mode = $expected === self::COMPLETE ? gate::DONE : gate::PASSED;
        return gate::after([new source(source::CM, $cmid)], $mode);
    }

    #[\Override]
    public function write(gate $gate, ?source $source, lookup $lookup): ?\stdClass {
        if ($gate->type !== gate::AFTER || !$source || !in_array($gate->mode, [gate::DONE, gate::PASSED], true)) {
            return null;
        }
        $expected = $gate->mode === gate::PASSED ? self::COMPLETE_PASS : self::COMPLETE;
        if ($source->kind === source::PREVIOUS) {
            return \availability_completion\condition::get_json(\availability_completion\condition::OPTION_PREVIOUS, $expected);
        }
        if ($source->kind !== source::CM) {
            return null;
        }
        return \availability_completion\condition::get_json($source->id, $expected);
    }
}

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
 * Maps one core availability condition type to gates and back.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\gate;
use local_flow\model\source;

/**
 * One mapper per core condition type; a type with no mapper is read as a custom gate.
 */
interface condition_mapper {
    /**
     * Core condition type this mapper reads, e.g. completion.
     *
     * @return string
     */
    public function type(): string;

    /**
     * Reads one leaf; null when the flow cannot express it (it becomes custom).
     *
     * @param \stdClass $leaf Decoded condition
     * @param lookup $lookup Course facts
     * @return gate|null A gate with show true; the reader sets the flag
     */
    public function read(\stdClass $leaf, lookup $lookup): ?gate;

    /**
     * Writes one leaf for a gate, or for one source of an after gate; null when not this mapper's.
     *
     * @param gate $gate Gate
     * @param source|null $source The source, for after gates
     * @param lookup $lookup Course facts
     * @return \stdClass|null
     */
    public function write(gate $gate, ?source $source, lookup $lookup): ?\stdClass;
}

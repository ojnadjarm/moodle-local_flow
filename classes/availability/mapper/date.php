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
 * Date conditions.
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
 * "Opens" and "closes" at a time.
 */
final class date implements condition_mapper {
    #[\Override]
    public function type(): string {
        return 'date';
    }

    #[\Override]
    public function read(\stdClass $leaf, lookup $lookup): ?gate {
        if (!isset($leaf->t, $leaf->d)) {
            return null;
        }
        return match ($leaf->d) {
            \availability_date\condition::DIRECTION_FROM => gate::opens((int) $leaf->t),
            \availability_date\condition::DIRECTION_UNTIL => gate::closes((int) $leaf->t),
            default => null,
        };
    }

    #[\Override]
    public function write(gate $gate, ?source $source, lookup $lookup): ?\stdClass {
        return match ($gate->type) {
            gate::OPENS => \availability_date\condition::get_json(\availability_date\condition::DIRECTION_FROM, $gate->time),
            gate::CLOSES => \availability_date\condition::get_json(\availability_date\condition::DIRECTION_UNTIL, $gate->time),
            default => null,
        };
    }
}

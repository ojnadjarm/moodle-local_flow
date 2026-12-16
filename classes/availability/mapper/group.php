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
 * Group conditions.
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
 * "Only for group G", or for anyone in a group.
 */
final class group implements condition_mapper {
    #[\Override]
    public function type(): string {
        return 'group';
    }

    #[\Override]
    public function read(\stdClass $leaf, lookup $lookup): ?gate {
        return gate::onlyfor('group', (int) ($leaf->id ?? 0));
    }

    #[\Override]
    public function write(gate $gate, ?source $source, lookup $lookup): ?\stdClass {
        if ($gate->type !== gate::ONLYFOR || $gate->target !== 'group') {
            return null;
        }
        return \availability_group\condition::get_json($gate->targetid);
    }
}

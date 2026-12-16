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
 * Grade conditions.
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
 * "After activity X with a score of at least N%".
 */
final class grade implements condition_mapper {
    #[\Override]
    public function type(): string {
        return 'grade';
    }

    #[\Override]
    public function read(\stdClass $leaf, lookup $lookup): ?gate {
        if (!isset($leaf->min) || isset($leaf->max) || !isset($leaf->id)) {
            return null;
        }
        $cmid = $lookup->cm_for_gradeitem((int) $leaf->id);
        $min = (float) $leaf->min;
        if ($cmid === null || $min < 0 || $min > 100) {
            return null;
        }
        return gate::after([new source(source::CM, $cmid)], gate::SCORE, $min);
    }

    #[\Override]
    public function write(gate $gate, ?source $source, lookup $lookup): ?\stdClass {
        if ($gate->type !== gate::AFTER || $gate->mode !== gate::SCORE || !$source || $source->kind !== source::CM) {
            return null;
        }
        $itemid = $lookup->gradeitem_for_cm($source->id);
        if ($itemid === null) {
            throw new \coding_exception('Activity ' . $source->id . ' has no grade item');
        }
        return \availability_grade\condition::get_json($itemid, $gate->min);
    }
}

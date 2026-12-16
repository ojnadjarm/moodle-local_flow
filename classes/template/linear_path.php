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
 * Each course after the previous one.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\template;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;

/**
 * One after another: every course waits for the previous course to be finished.
 */
final class linear_path implements template {
    #[\Override]
    public function name(): string {
        return 'linear';
    }

    #[\Override]
    public function apply(flow $flow): flow {
        $previous = null;
        foreach ($flow->steps() as $step) {
            $gates = array_values(array_filter($step->gates, fn(gate $g) => $g->type !== gate::AFTER));
            if ($previous) {
                array_unshift($gates, gate::after([new source(source::COURSE, $previous->instanceid)], gate::FINISHED));
            }
            $flow = $flow->with_step($step->with_gates($gates));
            $previous = $step;
        }
        return $flow;
    }
}

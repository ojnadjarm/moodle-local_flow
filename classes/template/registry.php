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
 * Templates by name.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\template;

use local_flow\model\flow;
use local_flow\model\step;

/**
 * Finds templates by name and starts new paths from them.
 */
final class registry {
    /**
     * All templates by name.
     *
     * @return template[]
     */
    public static function all(): array {
        $all = [];
        foreach ([new linear_path(), new any_order()] as $template) {
            $all[$template->name()] = $template;
        }
        return $all;
    }

    /**
     * One template.
     *
     * @param string $name Template name
     * @return template
     */
    public static function get(string $name): template {
        $all = self::all();
        if (!isset($all[$name])) {
            throw new \InvalidArgumentException('Unknown template ' . $name);
        }
        return $all[$name];
    }

    /**
     * A new path over courses in the given order, shaped by a template; "blank" adds no gates.
     *
     * @param string $shape Template name or blank
     * @param string $name Path name
     * @param int $contextid Category or system context id
     * @param int[] $courseids Course ids in order
     * @param array $settings Path settings
     * @return flow
     */
    public static function path(string $shape, string $name, int $contextid, array $courseids, array $settings = []): flow {
        $steps = [];
        foreach (array_values(array_unique($courseids)) as $i => $courseid) {
            $steps[] = new step(step::COURSE, (int) $courseid, [], '', null, null, [], '', false, $i);
        }
        $flow = new flow(flow::SCOPE_PATH, $steps, [], 0, $contextid, 0, $name, flow::MODE_GUIDED, 'open', 0, $settings);
        return $shape === 'blank' ? $flow : self::get($shape)->apply($flow);
    }
}

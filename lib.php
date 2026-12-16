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
 * Navigation callbacks.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds "Paths" to a category's menu for those who manage paths there.
 *
 * @param navigation_node $parentnode Category settings node
 * @param context_coursecat $context Category context
 */
function local_flow_extend_navigation_category_settings(navigation_node $parentnode, context_coursecat $context): void {
    if (has_capability('local/flow:managepaths', $context)) {
        $parentnode->add(
            get_string('paths', 'local_flow'),
            new moodle_url('/local/flow/paths.php', ['contextid' => $context->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_flow_paths',
            new pix_icon('i/course', '')
        );
    }
}

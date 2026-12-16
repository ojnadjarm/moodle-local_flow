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
 * Backup of a course's flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Saves the course flow's row, steps and suggested edges with the course.
 */
class backup_local_flow_plugin extends backup_local_plugin {
    /**
     * Flow structure at course level.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $flow = new backup_nested_element('flow', ['id'], ['name', 'mode', 'accesspolicy', 'settings', 'needsupdate',
            'timecreated', 'timemodified']);
        $steps = new backup_nested_element('steps');
        $step = new backup_nested_element('step', ['id'], ['kind', 'instanceid', 'sortorder', 'x', 'y', 'label', 'settings',
            'hash', 'needsupdate']);
        $edges = new backup_nested_element('edges');
        $edge = new backup_nested_element('edge', ['id'], ['fromstepid', 'tostepid', 'kind', 'mode', 'anygroup']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($flow);
        $flow->add_child($steps);
        $steps->add_child($step);
        $flow->add_child($edges);
        $edges->add_child($edge);

        $flow->set_source_table('local_flow', ['courseid' => backup::VAR_COURSEID,
            'scope' => backup_helper::is_sqlparam('course')]);
        $step->set_source_table('local_flow_step', ['flowid' => backup::VAR_PARENTID], 'sortorder ASC');
        $edge->set_source_table('local_flow_edge', ['flowid' => backup::VAR_PARENTID]);
        return $plugin;
    }
}

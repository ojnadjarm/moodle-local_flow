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
 * Hook callbacks.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow;

/**
 * Navigation entries of Path flow.
 */
class hook_callbacks {
    /**
     * Whether the tables and capabilities exist: core calls the hooks as soon as the files are there.
     *
     * @return bool
     */
    private static function installed(): bool {
        return (bool) get_config('local_flow', 'version');
    }

    /**
     * Adds "My paths" to the primary navigation for users who take a path.
     *
     * @param \core\hook\navigation\primary_extend $hook Hook
     */
    public static function primary_extend(\core\hook\navigation\primary_extend $hook): void {
        global $USER;
        if (!self::installed() || !isloggedin() || isguestuser() || !(new path\path_reader())->takes_any((int) $USER->id)) {
            return;
        }
        $hook->get_primaryview()->add(
            get_string('mypaths', 'local_flow'),
            new \moodle_url('/local/flow/mypaths.php'),
            \navigation_node::TYPE_ROOTNODE,
            null,
            'local_flow_mypaths'
        );
    }

    /**
     * Adds the "Path flow" course tab, before Settings, for users who may edit the course's flow.
     *
     * @param \core\hook\navigation\secondary_extend $hook Hook
     */
    public static function secondary_extend(\core\hook\navigation\secondary_extend $hook): void {
        global $PAGE, $SITE;
        $course = $PAGE->course;
        if (!self::installed() || !$course || $course->id == $SITE->id || $PAGE->context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        if (!has_capability('local/flow:edit', \context_course::instance($course->id))) {
            return;
        }
        $node = \navigation_node::create(
            get_string('pluginname', 'local_flow'),
            new \moodle_url('/local/flow/flow.php', ['id' => $course->id]),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_flow'
        );
        // Right after the course tab, so it never falls into "More".
        $hook->get_secondaryview()->add_node($node, 'editsettings');
    }
}

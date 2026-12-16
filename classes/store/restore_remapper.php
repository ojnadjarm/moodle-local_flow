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
 * Points a restored flow at the restored course's ids.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\store;

use local_flow\course\moodle_course_adapter;

/**
 * Remaps restored steps to new section and activity ids and takes the new course's hashes.
 */
final class restore_remapper {
    /**
     * Remaps every step of a restored flow; steps with no new id are dropped with their edges.
     *
     * @param int $flowid Restored flow id
     * @param int $courseid New course id
     * @param callable $newid fn(string kind, int oldid): int, 0 when not restored
     */
    public function remap(int $flowid, int $courseid, callable $newid): void {
        global $DB;
        $steps = $DB->get_records('local_flow_step', ['flowid' => $flowid]);
        $gone = [];
        foreach ($steps as $step) {
            $step->newid = $newid($step->kind, (int) $step->instanceid);
            if (!$step->newid) {
                $gone[] = $step->id;
            } else {
                $DB->set_field('local_flow_step', 'instanceid', -$step->id, ['id' => $step->id]);
            }
        }
        if ($gone) {
            $DB->delete_records_list('local_flow_edge', 'fromstepid', $gone);
            $DB->delete_records_list('local_flow_edge', 'tostepid', $gone);
            $DB->delete_records_list('local_flow_step', 'id', $gone);
        }
        $targets = array_column((new moodle_course_adapter($courseid))->targets(), 'hash', 'key');
        foreach ($steps as $step) {
            if (!$step->newid) {
                continue;
            }
            $settings = json_decode($step->settings ?: '[]', true) ?: [];
            if (!empty($settings['sections'])) {
                $settings['sections'] = array_values(array_filter(array_map(
                    fn($id) => $newid('section', (int) $id),
                    $settings['sections']
                )));
            }
            $DB->update_record('local_flow_step', (object) [
                'id' => $step->id,
                'instanceid' => $step->newid,
                'settings' => json_encode($settings),
                'hash' => $targets[$step->kind . ':' . $step->newid] ?? '',
            ]);
        }
    }
}

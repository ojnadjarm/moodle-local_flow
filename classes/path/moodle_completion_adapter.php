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
 * Course completion through core.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\course\module_icon;

/**
 * Reads course and activity completion with core's own calls; writes only course dates.
 */
final class moodle_completion_adapter implements completion_port {
    #[\Override]
    public function health(int $courseid): array {
        global $CFG, $DB;
        $activities = $this->activities($courseid);
        $enabled = (bool) get_course($courseid)->enablecompletion;
        return [
            'siteenabled' => !empty($CFG->enablecompletion),
            'enabled' => $enabled,
            'activities' => count($activities),
            'markable' => count(array_filter($activities, fn($a) => $a['tracked'])),
            'criteria' => $enabled && $DB->record_exists('course_completion_criteria', ['course' => $courseid]),
            'url' => (new \moodle_url('/course/completion.php', ['id' => $courseid]))->out(false),
        ];
    }

    #[\Override]
    public function activities(int $courseid): array {
        global $USER;
        $activities = [];
        $cms = $this->cms($courseid);
        $completion = new \completion_info(get_course($courseid));
        foreach ($cms as $cm) {
            $tracked = $completion->is_enabled($cm) != COMPLETION_TRACKING_NONE;
            $activities[] = ['id' => (int) $cm->id, 'name' => $cm->get_formatted_name(['escape' => false]),
                'modname' => $cm->modname, 'icon' => module_icon::of($cm), 'tracked' => $tracked,
                'conditions' => $tracked ? $this->conditions($completion, $cm, (int) $USER->id) : [],
                'url' => (new \moodle_url('/course/modedit.php', ['update' => $cm->id]))->out(false)];
        }
        return $activities;
    }

    /**
     * An activity's completion conditions in core's words.
     *
     * @param \completion_info $completion Course completion
     * @param \cm_info $cm Activity
     * @param int $userid User reading them
     * @return string[]
     */
    private function conditions(\completion_info $completion, \cm_info $cm, int $userid): array {
        if ($cm->completion == COMPLETION_TRACKING_NONE) {
            return [];
        }
        if ($cm->completion != COMPLETION_TRACKING_AUTOMATIC) {
            return [get_string('completion_manual:markdone', 'course')];
        }
        $details = (new \core_completion\cm_completion_details($completion, $cm, $userid))->get_details();
        return array_values(array_map(fn($d) => (string) $d->description, $details));
    }

    #[\Override]
    public function tracked(int $courseid): array {
        $enabled = (bool) get_course($courseid)->enablecompletion;
        $cms = array_filter($this->cms($courseid), fn($cm) => $enabled && $cm->completion != COMPLETION_TRACKING_NONE);
        return array_values(array_map(fn($cm) => (int) $cm->id, $cms));
    }

    /**
     * Activities that can count, in course order.
     *
     * @param int $courseid Course id
     * @return \cm_info[]
     */
    private function cms(int $courseid): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        return array_filter(get_fast_modinfo($courseid)->get_cms(), fn($cm) => !$cm->deletioninprogress && $cm->visible
            && !$cm->get_delegated_section_info()
            && plugin_supports('mod', $cm->modname, FEATURE_MODEDIT_DEFAULT_COMPLETION, true));
    }

    #[\Override]
    public function fields(int $courseid): array {
        $course = get_course($courseid);
        return ['startdate' => (int) $course->startdate, 'enddate' => (int) $course->enddate];
    }

    #[\Override]
    public function write_fields(int $courseid, array $fields): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $allowed = array_map('intval', array_intersect_key($fields, ['startdate' => 1, 'enddate' => 1]));
        update_course((object) (['id' => $courseid] + $allowed));
    }

    #[\Override]
    public function course_done(int $courseid, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        return (new \completion_info(get_course($courseid)))->is_course_complete($userid);
    }

    #[\Override]
    public function cm_done(int $courseid, int $cmid, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $modinfo = get_fast_modinfo($courseid);
        $cm = $modinfo->get_cms()[$cmid] ?? null;
        if (!$cm) {
            return false;
        }
        $state = (new \completion_info($modinfo->get_course()))->get_data($cm, false, $userid)->completionstate;
        return in_array((int) $state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true);
    }
}

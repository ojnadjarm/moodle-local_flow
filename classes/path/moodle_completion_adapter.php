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
 * Reads and writes course completion with core's own calls.
 */
final class moodle_completion_adapter implements completion_port {
    /** @var int Core's COMPLETION_AGGREGATION_ALL. */
    private const ALL = 1;

    #[\Override]
    public function health(int $courseid): array {
        global $CFG;
        $activities = $this->activities($courseid);
        $criteria = $this->criteria($courseid);
        return [
            'siteenabled' => !empty($CFG->enablecompletion),
            'enabled' => (bool) $this->fields($courseid)['enablecompletion'],
            'activities' => count($activities),
            'markable' => count(array_filter($activities, fn($a) => $a['tracked'])),
            'locked' => $this->locked($courseid),
            'custom' => $criteria !== null && ($criteria['other'] || $criteria['activityaggregation'] !== self::ALL),
        ];
    }

    #[\Override]
    public function activities(int $courseid): array {
        $activities = [];
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if (
                $cm->deletioninprogress || !$cm->visible || $cm->get_delegated_section_info()
                    || !plugin_supports('mod', $cm->modname, FEATURE_MODEDIT_DEFAULT_COMPLETION, true)
            ) {
                continue;
            }
            $activities[] = ['id' => (int) $cm->id, 'name' => $cm->get_formatted_name(), 'modname' => $cm->modname,
                'icon' => module_icon::of($cm), 'tracked' => (int) $cm->completion > 0];
        }
        return $activities;
    }

    #[\Override]
    public function fields(int $courseid): array {
        $course = get_course($courseid);
        return ['enablecompletion' => (int) $course->enablecompletion, 'startdate' => (int) $course->startdate,
            'enddate' => (int) $course->enddate];
    }

    #[\Override]
    public function write_fields(int $courseid, array $fields): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $allowed = array_map('intval', array_intersect_key($fields, ['enablecompletion' => 1, 'startdate' => 1, 'enddate' => 1]));
        if (!empty($allowed['enablecompletion']) && get_course($courseid)->showcompletionconditions === null) {
            $default = get_config('moodlecourse', 'showcompletionconditions');
            $allowed['showcompletionconditions'] = $default === false ? 1 : (int) $default;
        }
        update_course((object) (['id' => $courseid] + $allowed));
    }

    #[\Override]
    public function cm_completion(int $cmid): int {
        global $DB;
        return (int) $DB->get_field('course_modules', 'completion', ['id' => $cmid], MUST_EXIST);
    }

    #[\Override]
    public function write_cm_completion(int $cmid, int $completion): void {
        global $DB;
        $courseid = (int) $DB->get_field('course_modules', 'course', ['id' => $cmid], MUST_EXIST);
        $data = ['cmid' => [$cmid], 'completion' => $completion, 'completionview' => 0, 'completionexpected' => 0];
        (new \core_completion\manager($courseid))->apply_completion((object) $data, false);
    }

    #[\Override]
    public function criteria(int $courseid): ?array {
        global $DB;
        $rows = $DB->get_records('course_completion_criteria', ['course' => $courseid], 'id');
        if (!$rows) {
            return null;
        }
        $activities = [];
        $other = [];
        foreach ($rows as $row) {
            if ((int) $row->criteriatype === COMPLETION_CRITERIA_TYPE_ACTIVITY) {
                $activities[] = (int) $row->moduleinstance;
            } else {
                $other[] = (string) $row->criteriatype;
            }
        }
        sort($activities);
        sort($other);
        $methods = $DB->get_records_menu(
            'course_completion_aggr_methd',
            ['course' => $courseid],
            '',
            'COALESCE(criteriatype, 0), method'
        );
        return ['activities' => $activities, 'aggregation' => (int) ($methods[0] ?? self::ALL),
            'activityaggregation' => (int) ($methods[COMPLETION_CRITERIA_TYPE_ACTIVITY] ?? self::ALL), 'other' => $other];
    }

    #[\Override]
    public function write_criteria(int $courseid, ?array $criteria): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        if ($this->locked($courseid)) {
            throw new \moodle_exception('error:criterialocked', 'local_flow');
        }
        if (!empty($criteria['other'])) {
            throw new \coding_exception('Only activity criteria can be written');
        }
        $completion = new \completion_info(get_course($courseid));
        $completion->clear_criteria(false);
        if ($criteria !== null) {
            $data = (object) ['id' => $courseid, 'criteria_activity' => array_fill_keys($criteria['activities'], 1)];
            (new \completion_criteria_activity())->update_config($data);
            $methods = [null => $criteria['aggregation'], COMPLETION_CRITERIA_TYPE_ACTIVITY => $criteria['activityaggregation']];
            foreach ($methods as $type => $method) {
                $aggregation = new \completion_aggregation(['course' => $courseid, 'criteriatype' => $type ?: null]);
                $aggregation->setMethod($method);
                $aggregation->save();
            }
        }
        \cache::make('core', 'coursecompletion')->purge();
    }

    /**
     * Whether learners already have completion data, so core locks the criteria.
     *
     * @param int $courseid Course id
     * @return bool
     */
    public function locked(int $courseid): bool {
        return (new \completion_info(get_course($courseid)))->is_course_locked();
    }
}

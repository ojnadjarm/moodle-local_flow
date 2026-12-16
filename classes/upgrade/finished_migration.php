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
 * Moves stored paths from written completion rules to Moodle-owned completion.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\upgrade;

/**
 * Old "all / these / keep" rules become "course completion" or picked tracked activities; what old paths wrote into
 * completion stays in Moodle and is no longer owned, so nothing later removes it. No completion data is touched.
 */
final class finished_migration {
    /** @var string[] Writer kinds of earlier versions that changed completion. */
    private const RELEASED = ['criteria', 'cm_completion'];

    /**
     * Migrates every path once.
     *
     * @return array<int, string> Plain words per changed path
     */
    public function run(): array {
        global $DB;
        $report = [];
        foreach ($DB->get_records('local_flow', ['scope' => 'path'], 'id') as $path) {
            $settings = (array) json_decode((string) $path->settings, true);
            $courses = $this->steps((int) $path->id, $settings['finished'] ?? null);
            if (array_key_exists('finished', $settings)) {
                unset($settings['finished']);
                $DB->set_field('local_flow', 'settings', json_encode($settings), ['id' => $path->id]);
            }
            [$inlist, $params] = $DB->get_in_or_equal(self::RELEASED);
            $params = array_merge([$path->id], $params);
            $released = $DB->count_records_select('local_flow_owned', "flowid = ? AND kind $inlist", $params);
            $DB->delete_records_select('local_flow_owned', "flowid = ? AND kind $inlist", $params);
            $this->course_fields((int) $path->id);
            if ($courses || $released) {
                $report[(int) $path->id] = get_string(
                    'migration:path',
                    'local_flow',
                    ['name' => $path->name, 'courses' => $courses, 'released' => $released]
                );
            }
        }
        return $report;
    }

    /**
     * Rewrites each course step's rule; steps already on the new rule stay.
     *
     * @param int $pathid Path id
     * @param array|null $pathrule The path-wide rule of the old version
     * @return int Steps changed
     */
    private function steps(int $pathid, ?array $pathrule): int {
        global $DB;
        $changed = 0;
        foreach ($DB->get_records('local_flow_step', ['flowid' => $pathid, 'kind' => 'course'], 'sortorder, id') as $step) {
            $settings = (array) json_decode((string) $step->settings, true);
            $rule = (array) ($settings['finished'] ?? $pathrule ?? ['type' => 'all']);
            $type = $rule['type'] ?? 'all';
            if (in_array($type, ['course', 'activities'], true) || !$DB->record_exists('course', ['id' => $step->instanceid])) {
                continue;
            }
            $settings['finished'] = $this->rule((int) $step->instanceid, $type, (array) ($rule['cmids'] ?? []));
            $DB->set_field('local_flow_step', 'settings', json_encode($settings), ['id' => $step->id]);
            $changed++;
        }
        return $changed;
    }

    /**
     * The new rule: course completion with criteria (what the old path read) or no tracked pick, else the tracked picks.
     *
     * @param int $courseid Course id
     * @param string $type Old type: all, these or keep
     * @param array $cmids Old picks
     * @return array
     */
    private function rule(int $courseid, string $type, array $cmids): array {
        global $DB;
        if ($type === 'keep' || $DB->record_exists('course_completion_criteria', ['course' => $courseid])) {
            return ['type' => 'course'];
        }
        $select = 'course = ? AND completion > 0 AND deletioninprogress = 0';
        $tracked = array_map('intval', $DB->get_fieldset_select('course_modules', 'id', $select . ' ORDER BY id', [$courseid]));
        if ($type === 'these') {
            $tracked = array_values(array_intersect($tracked, array_map('intval', $cmids)));
        }
        return $tracked ? ['type' => 'activities', 'cmids' => $tracked] : ['type' => 'course'];
    }

    /**
     * Drops the completion switch from owned course fields and re-hashes them as the dates-only writer reads them.
     *
     * @param int $pathid Path id
     */
    private function course_fields(int $pathid): void {
        global $DB;
        foreach ($DB->get_records('local_flow_owned', ['flowid' => $pathid, 'kind' => 'course_field']) as $row) {
            $owned = (array) json_decode((string) $row->ownerdata, true);
            if (!isset($owned['fields']['enablecompletion'])) {
                continue;
            }
            unset($owned['fields']['enablecompletion']);
            if (!$owned['fields']) {
                $DB->delete_records('local_flow_owned', ['id' => $row->id]);
                continue;
            }
            $course = $DB->get_record('course', ['id' => $row->targetid]);
            if ($course) {
                $dates = ['enddate' => (int) $course->enddate, 'startdate' => (int) $course->startdate];
                $old = json_encode(['enablecompletion' => (int) $course->enablecompletion] + $dates);
                if (sha1($old) === $row->datahash) {
                    $row->datahash = sha1(json_encode($dates));
                }
            }
            $row->ownerdata = json_encode($owned);
            $DB->update_record('local_flow_owned', $row);
        }
    }
}

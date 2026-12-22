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
 * Cohort enrolment through core.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * Enrols a cohort with core's cohort sync method.
 */
final class cohort_enrolment_adapter implements enrolment_port {
    /** @var string Name of the cohort a path will create. */
    private string $pending = '';

    #[\Override]
    public function available(): bool {
        return enrol_is_enabled('cohort');
    }

    #[\Override]
    public function cohorts(int $courseid): array {
        global $DB;
        $cohorts = [];
        foreach ($DB->get_records('enrol', ['courseid' => $courseid, 'enrol' => 'cohort'], 'id', 'id, customint1') as $row) {
            $cohorts[(int) $row->customint1] = $cohorts[(int) $row->customint1] ?? (int) $row->id;
        }
        return $cohorts;
    }

    #[\Override]
    public function add(int $courseid, int $cohortid): int {
        $plugin = enrol_get_plugin('cohort');
        $roleid = (int) $plugin->get_config('roleid') ?: (int) array_key_first(get_archetype_roles('student'));
        return (int) $plugin->add_instance(get_course($courseid), ['customint1' => $cohortid, 'roleid' => $roleid,
            'customint2' => 0]);
    }

    #[\Override]
    public function remove(int $instanceid): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['id' => $instanceid, 'enrol' => 'cohort']);
        if ($instance) {
            enrol_get_plugin('cohort')->delete_instance($instance);
        }
    }

    #[\Override]
    public function cohort_name(int $cohortid): string {
        global $DB;
        if ($cohortid === path_cohort::PENDING) {
            return format_string($this->pending, true, ['escape' => false]);
        }
        return format_string((string) $DB->get_field('cohort', 'name', ['id' => $cohortid]), true, ['escape' => false]);
    }

    #[\Override]
    public function name_pending(string $name): void {
        $this->pending = $name;
    }
}

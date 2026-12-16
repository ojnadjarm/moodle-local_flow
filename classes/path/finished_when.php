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
 * Turns a course's "Finished when" rule into wanted writes.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\write\cm_completion;
use local_flow\write\course_field;
use local_flow\write\criteria;

/**
 * "All its activities are done", "These activities" or "Keep the course's own rule", as wanted states.
 */
final class finished_when {
    /** @var string Every activity learners can mark done; when none can, all of them with the fix. */
    public const ALL = 'all';
    /** @var string Picked activities. */
    public const THESE = 'these';
    /** @var string Leave the course's rule alone. */
    public const KEEP = 'keep';

    /**
     * Builds the rule planner.
     *
     * @param completion_port $port Completion port
     */
    public function __construct(
        /** @var completion_port Completion port. */
        private readonly completion_port $port,
    ) {
    }

    /**
     * Activities a rule counts.
     *
     * @param int $courseid Course id
     * @param array $rule {type, cmids}
     * @return int[]
     */
    public function counted(int $courseid, array $rule): array {
        $activities = $this->port->activities($courseid);
        if (($rule['type'] ?? self::ALL) === self::THESE) {
            $picked = array_map('intval', $rule['cmids'] ?? []);
            return array_values(array_intersect(array_column($activities, 'id'), $picked));
        }
        $tracked = array_column(array_filter($activities, fn($a) => $a['tracked']), 'id');
        return $tracked ?: array_column($activities, 'id');
    }

    /**
     * Wanted writes for one course.
     *
     * @param int $courseid Course id
     * @param string $label Course name
     * @param array $rule {type, cmids}
     * @param bool $ownscriteria The flow wrote the criteria there now
     * @return array[] Wants for the planner
     */
    public function wants(int $courseid, string $label, array $rule, bool $ownscriteria): array {
        if (($rule['type'] ?? self::ALL) === self::KEEP) {
            return [];
        }
        $wants = [];
        $fields = $this->port->fields($courseid);
        if (!$fields['enablecompletion']) {
            $fields['enablecompletion'] = 1;
            $wants[] = ['kind' => course_field::KIND, 'targetid' => $courseid, 'label' => $label,
                'after' => json_encode($this->sorted($fields)), 'courseid' => $courseid];
        }
        $counted = $this->counted($courseid, $rule);
        foreach ($this->port->activities($courseid) as $activity) {
            if (!$activity['tracked'] && in_array($activity['id'], $counted, true)) {
                $wants[] = ['kind' => cm_completion::KIND, 'targetid' => $activity['id'], 'label' => $activity['name'],
                    'after' => json_encode(['completion' => COMPLETION_TRACKING_MANUAL]), 'courseid' => $courseid];
            }
        }
        $health = $this->port->health($courseid);
        if ($this->port->criteria($courseid) !== null && !$ownscriteria) {
            return $wants;
        }
        $refused = match (true) {
            $health['locked'] => get_string('refused:locked', 'local_flow'),
            !$counted => get_string('refused:noactivities', 'local_flow'),
            default => '',
        };
        $wants[] = ['kind' => criteria::KIND, 'targetid' => $courseid, 'label' => $label, 'refused' => $refused,
            'after' => criteria::encode(['activities' => $counted]), 'courseid' => $courseid];
        return $wants;
    }

    /**
     * Fields in key order.
     *
     * @param array $fields Fields
     * @return array
     */
    private function sorted(array $fields): array {
        ksort($fields);
        return $fields;
    }
}

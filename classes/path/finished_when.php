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
 * What finishes a course on a path, read from Moodle's own completion.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * "Course completion" or "These activities": the pick lives in the path, the state in Moodle; nothing is written.
 */
final class finished_when {
    /** @var string The course's own completion criteria. */
    public const COURSE = 'course';
    /** @var string Picked activities that have completion conditions. */
    public const ACTIVITIES = 'activities';

    /**
     * Builds the reader.
     *
     * @param completion_port $port Completion port
     */
    public function __construct(
        /** @var completion_port Completion port. */
        private readonly completion_port $port = new moodle_completion_adapter(),
    ) {
    }

    /**
     * A step's rule: the stored one with trackable picks, or the default (tracked activities without criteria, else the course).
     *
     * @param int $courseid Course id
     * @param array $settings Step settings
     * @return array{type: string, cmids: int[]}
     */
    public function rule(int $courseid, array $settings): array {
        $stored = (array) ($settings['finished'] ?? []);
        $type = $stored['type'] ?? null;
        if ($type === self::COURSE) {
            return ['type' => self::COURSE, 'cmids' => []];
        }
        $tracked = $this->port->tracked($courseid);
        if ($type === self::ACTIVITIES) {
            $picked = array_map('intval', (array) ($stored['cmids'] ?? []));
            return ['type' => self::ACTIVITIES, 'cmids' => array_values(array_intersect($tracked, $picked))];
        }
        if (!$tracked || $this->port->health($courseid)['criteria']) {
            return ['type' => self::COURSE, 'cmids' => []];
        }
        return ['type' => self::ACTIVITIES, 'cmids' => $tracked];
    }

    /**
     * Whether Moodle has the step finished for a user.
     *
     * @param int $courseid Course id
     * @param array $rule Rule from rule()
     * @param int $userid User id
     * @return bool
     */
    public function done(int $courseid, array $rule, int $userid): bool {
        if (($rule['type'] ?? self::COURSE) === self::COURSE) {
            return $this->port->course_done($courseid, $userid);
        }
        $cmids = $rule['cmids'] ?? [];
        foreach ($cmids as $cmid) {
            if (!$this->port->cm_done($courseid, (int) $cmid, $userid)) {
                return false;
            }
        }
        return (bool) $cmids;
    }

    /**
     * Why nobody can finish the step, empty when they can.
     *
     * @param int $courseid Course id
     * @param array $rule Rule from rule()
     * @return string
     */
    public function problem(int $courseid, array $rule): string {
        if ($rule['type'] === self::COURSE) {
            return $this->port->health($courseid)['criteria'] ? '' : get_string('problem:nocriteria', 'local_flow');
        }
        return $rule['cmids'] ? '' : get_string('problem:nothingpicked', 'local_flow');
    }
}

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
 * Counts learners who lose or gain access with a planned change.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\availability\preview_info_module;
use local_flow\availability\preview_info_section;
use local_flow\write\availability_cm;
use local_flow\write\availability_section;
use local_flow\write\planned_write;

/**
 * Evaluates the before and after trees per learner with core's own check, without saving.
 */
final class impact {
    /** @var int Learners checked per course; above it the count is a sample. */
    public const CAP = 500;

    /** @var array<int, array> Learner ids per course, and whether they were capped. */
    private array $learners = [];

    /**
     * Adds lose and gain counts to restriction writes; other writes pass through.
     *
     * @param planned_write[] $writes Planned writes
     * @return planned_write[]
     */
    public function measure(array $writes): array {
        $result = [];
        foreach ($writes as $write) {
            if (!in_array($write->kind, [availability_cm::KIND, availability_section::KIND], true)) {
                $result[] = $write;
                continue;
            }
            [$userids, $sampled] = $this->learners($write->courseid);
            $lose = 0;
            $gain = 0;
            foreach ($userids as $userid) {
                $before = $this->available($write, $write->before, $userid);
                $after = $this->available($write, $write->after, $userid);
                $lose += (int) ($before && !$after);
                $gain += (int) (!$before && $after);
            }
            $result[] = $write->with_impact($lose, $gain, $sampled);
        }
        return $result;
    }

    /**
     * Whether a tree for the write's target lets a user in, checked by core.
     *
     * @param planned_write $write Write
     * @param string|null $json Tree JSON
     * @param int $userid User id
     * @return bool
     */
    private function available(planned_write $write, ?string $json, int $userid): bool {
        $modinfo = get_fast_modinfo($write->courseid);
        $info = $write->kind === availability_cm::KIND
            ? new preview_info_module($modinfo->get_cm($write->targetid), $json ?: null)
            : new preview_info_section($modinfo->get_section_info_by_id($write->targetid, MUST_EXIST), $json ?: null);
        $information = '';
        return $info->is_available($information, false, $userid);
    }

    /**
     * Enrolled learners subject to restrictions, capped.
     *
     * @param int $courseid Course id
     * @return array [userids, sampled]
     */
    private function learners(int $courseid): array {
        if (!isset($this->learners[$courseid])) {
            $context = \context_course::instance($courseid);
            $users = get_enrolled_users($context, '', 0, 'u.id', 'u.id', 0, self::CAP * 2, true);
            $ids = [];
            foreach ($users as $user) {
                if (!has_capability('moodle/course:ignoreavailabilityrestrictions', $context, $user->id)) {
                    $ids[] = (int) $user->id;
                }
            }
            $sampled = count($ids) > self::CAP || count($users) >= self::CAP * 2;
            $this->learners[$courseid] = [array_slice($ids, 0, self::CAP), $sampled];
        }
        return $this->learners[$courseid];
    }
}

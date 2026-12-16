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
 * Writes a path's cohort enrolment into a course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

use local_flow\path\enrolment_port;
use local_flow\path\path_cohort;

/**
 * The cohorts enrolled in a course; the flow owns only the instances it created.
 */
final class enrol_instance implements target_writer {
    /** @var string Kind. */
    public const KIND = 'enrol_instance';

    /**
     * Builds the writer.
     *
     * @param enrolment_port $port Enrolment port
     */
    public function __construct(
        /** @var enrolment_port Enrolment port. */
        private readonly enrolment_port $port,
    ) {
    }

    /**
     * Instance id by cohort id of a state.
     *
     * @param string|null $data State
     * @return array<int, int>
     */
    private static function cohorts(?string $data): array {
        $cohorts = [];
        foreach ((array) json_decode((string) $data, true) as $cohortid => $instanceid) {
            $cohorts[(int) $cohortid] = (int) $instanceid;
        }
        ksort($cohorts);
        return $cohorts;
    }

    /**
     * A state that adds a cohort to what a course has.
     *
     * @param string|null $current State now
     * @param int $cohortid Cohort id
     * @return string
     */
    public static function with_cohort(?string $current, int $cohortid): string {
        $cohorts = self::cohorts($current);
        $cohorts[$cohortid] = $cohorts[$cohortid] ?? 0;
        ksort($cohorts);
        return json_encode((object) $cohorts);
    }

    /**
     * A state without a cohort.
     *
     * @param string|null $current State now
     * @param int $cohortid Cohort id
     * @return string
     */
    public static function without_cohort(?string $current, int $cohortid): string {
        $cohorts = self::cohorts($current);
        unset($cohorts[$cohortid]);
        return json_encode((object) $cohorts);
    }

    #[\Override]
    public function kind(): string {
        return self::KIND;
    }

    #[\Override]
    public function current(int $targetid): ?string {
        $cohorts = $this->port->cohorts($targetid);
        ksort($cohorts);
        return json_encode((object) $cohorts);
    }

    #[\Override]
    public function same(?string $a, ?string $b): bool {
        return array_keys(self::cohorts($a)) === array_keys(self::cohorts($b));
    }

    #[\Override]
    public function write(int $targetid, ?string $data): void {
        $want = self::cohorts($data);
        $have = $this->port->cohorts($targetid);
        foreach (array_diff_key($have, $want) as $instanceid) {
            $this->port->remove($instanceid);
        }
        foreach (array_keys(array_diff_key($want, $have)) as $cohortid) {
            $this->port->add($targetid, $cohortid);
        }
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        $names = array_map(fn($id) => $id === path_cohort::PENDING
            ? get_string('who:pending', 'local_flow', $this->port->cohort_name($id))
            : '“' . $this->port->cohort_name($id) . '”', array_keys(self::cohorts($data)));
        if (!$names) {
            return get_string('words:nopeople', 'local_flow');
        }
        return get_string('words:people', 'local_flow', implode(', ', $names));
    }

    #[\Override]
    public function without_owned(int $targetid, ?string $current, array $owned): ?string {
        $cohorts = self::cohorts($current);
        foreach ($this->owned_left($current, $owned)['instances'] ?? [] as $cohortid => $instanceid) {
            unset($cohorts[$cohortid]);
        }
        return json_encode((object) $cohorts);
    }

    #[\Override]
    public function owned_after(?string $before, ?string $after, array $owned): array {
        $old = self::cohorts($before);
        $instances = $this->owned_left($after, $owned)['instances'] ?? [];
        foreach (self::cohorts($after) as $cohortid => $instanceid) {
            if (!isset($old[$cohortid])) {
                $instances[$cohortid] = $instanceid;
            }
        }
        return $instances ? ['instances' => $instances] : [];
    }

    #[\Override]
    public function owned_left(?string $state, array $owned): array {
        $now = self::cohorts($state);
        $instances = [];
        foreach ($owned['instances'] ?? [] as $cohortid => $instanceid) {
            if (($now[(int) $cohortid] ?? 0) === (int) $instanceid) {
                $instances[(int) $cohortid] = (int) $instanceid;
            }
        }
        return $instances ? ['instances' => $instances] : [];
    }
}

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

use local_flow\model\flow;
use local_flow\model\step;
use local_flow\path\enrolment_port;
use local_flow\path\gates;
use local_flow\path\lock_enrolment;
use local_flow\path\path_cohort;
use local_flow\store\flow_repository;
use local_flow\store\owned_ledger;

/**
 * The cohorts enrolled in a course; the flow owns only the instances it created.
 */
final class enrol_instance extends shared_target {
    /** @var string Kind. */
    public const KIND = 'enrol_instance';

    /** @var int Path that writes. */
    private int $pathid = 0;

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
     * Names the path that writes; the enrolments other paths live on are kept from it.
     *
     * @param int $pathid Path id
     */
    public function writes_for(int $pathid): void {
        $this->pathid = $pathid;
    }

    /**
     * Another path that lives on the same cohort's enrolment in a course, with none of its own there.
     *
     * @param int $courseid Course id
     * @param int $cohortid Cohort id
     * @return flow|null
     */
    public function other_user(int $courseid, int $cohortid): ?flow {
        foreach ((new flow_repository())->paths_with_course($courseid) as $path) {
            $locked = gates::of($path->accesspolicy)->locks($path->step(step::COURSE . ':' . $courseid));
            $own = $locked || (new lock_enrolment())->instance($courseid, $path->id);
            if ($path->id !== $this->pathid && $path->cohortid === $cohortid && !$own) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Hands a cohort's enrolment over to another path that needs it.
     *
     * @param flow $path Path that owns it from now on
     * @param int $courseid Course id
     * @param int $cohortid Cohort id
     * @param int $instanceid Enrolment instance id
     */
    private function hand_over(flow $path, int $courseid, int $cohortid, int $instanceid): void {
        $ledger = new owned_ledger();
        $row = $ledger->get($path->id, self::KIND, $courseid);
        $instances = [$cohortid => $instanceid] + ($row->ownerdata['instances'] ?? []);
        $hash = sha1((string) $this->current($courseid));
        $ledger->own($path->id, self::KIND, $courseid, $hash, (int) ($row->revisionid ?? 0), ['instances' => $instances]);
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
        foreach (array_diff_key($have, $want) as $cohortid => $instanceid) {
            $other = $this->other_user($targetid, $cohortid);
            if ($other) {
                $this->hand_over($other, $targetid, $cohortid, $instanceid);
            } else {
                $this->port->remove($instanceid);
            }
        }
        foreach (array_keys(array_diff_key($want, $have)) as $cohortid) {
            $this->port->add($targetid, $cohortid);
        }
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        return self::everyone_in($this->port, array_keys(self::cohorts($data)));
    }

    /**
     * Everyone in these cohorts, in words.
     *
     * @param enrolment_port $port Enrolment port
     * @param int[] $cohortids Cohort ids
     * @return string
     */
    public static function everyone_in(enrolment_port $port, array $cohortids): string {
        $names = array_map(fn($id) => $id === path_cohort::PENDING
            ? get_string('who:pending', 'local_flow', $port->cohort_name($id))
            : '“' . $port->cohort_name($id) . '”', $cohortids);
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

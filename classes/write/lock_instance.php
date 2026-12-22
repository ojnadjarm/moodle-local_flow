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
 * Writes the paths that lock a course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

use local_flow\path\lock_enrolment;

/**
 * A course's lock instances as {path id: mode}; a write also brings the path's learners in line.
 */
final class lock_instance implements target_writer {
    /** @var string Kind. */
    public const KIND = 'lock_instance';

    /**
     * Builds the writer.
     *
     * @param lock_enrolment $locks Lock enrolments
     */
    public function __construct(
        /** @var lock_enrolment Lock enrolments. */
        private readonly lock_enrolment $locks = new lock_enrolment(),
    ) {
    }

    /**
     * Mode by path id of a state.
     *
     * @param string|null $data State
     * @return array<int, string>
     */
    private static function paths(?string $data): array {
        $paths = [];
        foreach ((array) json_decode((string) $data, true) as $pathid => $mode) {
            $paths[(int) $pathid] = (string) $mode;
        }
        ksort($paths);
        return $paths;
    }

    /**
     * Serialized state.
     *
     * @param array $paths Mode by path id
     * @return string
     */
    private static function encode(array $paths): string {
        ksort($paths);
        return json_encode((object) $paths);
    }

    /**
     * A state with one path's lock set, or removed when mode is null.
     *
     * @param string|null $current State now
     * @param int $pathid Path id
     * @param string|null $mode Policy name or null
     * @return string
     */
    public static function with_path(?string $current, int $pathid, ?string $mode): string {
        $paths = self::paths($current);
        unset($paths[$pathid]);
        if ($mode !== null) {
            $paths[$pathid] = $mode;
        }
        return self::encode($paths);
    }

    #[\Override]
    public function kind(): string {
        return self::KIND;
    }

    #[\Override]
    public function current(int $targetid): ?string {
        return self::encode(array_map(fn($i) => $i->mode, $this->locks->instances($targetid)));
    }

    #[\Override]
    public function same(?string $a, ?string $b): bool {
        return self::paths($a) === self::paths($b);
    }

    #[\Override]
    public function write(int $targetid, ?string $data): void {
        $want = self::paths($data);
        $have = $this->locks->instances($targetid);
        foreach (array_diff_key($have, $want) as $instance) {
            $this->locks->remove($instance);
        }
        foreach ($want as $pathid => $mode) {
            if (!isset($have[$pathid])) {
                $this->locks->add($targetid, $pathid, $mode);
            } else if ($have[$pathid]->mode !== $mode) {
                $this->locks->set_mode($have[$pathid], $mode);
            }
            $this->locks->sync_path($pathid, $targetid);
        }
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        $modes = array_unique(self::paths($data));
        if (!$modes) {
            return get_string('words:nolock', 'local_flow');
        }
        $words = array_map(fn($mode) => get_string('words:lock' . $mode, 'local_flow'), $modes);
        $others = $this->other_ways_in($targetid);
        if ($others) {
            $words[] = get_string('words:otherwaysin', 'local_flow', implode(', ', $others));
        }
        return implode('; ', $words);
    }

    /**
     * Enabled enrolment methods a learner could use to walk around the lock: open self enrolment and guest access.
     *
     * @param int $courseid Course id
     * @return string[] Method names
     */
    private function other_ways_in(int $courseid): array {
        $names = [];
        foreach (enrol_get_instances($courseid, true) as $instance) {
            $open = match ($instance->enrol) {
                'self' => $instance->customchar1 !== lock_enrolment::MARK && !empty($instance->customint6),
                'guest' => true,
                default => false,
            };
            if ($open) {
                $name = enrol_get_plugin($instance->enrol)->get_instance_name($instance);
                $names[] = html_entity_decode($name, ENT_QUOTES | ENT_HTML5);
            }
        }
        return $names;
    }

    #[\Override]
    public function without_owned(int $targetid, ?string $current, array $owned): ?string {
        $paths = self::paths($current);
        foreach (array_keys($this->owned_left($current, $owned)['paths'] ?? []) as $pathid) {
            unset($paths[$pathid]);
        }
        return self::encode($paths);
    }

    #[\Override]
    public function owned_after(?string $before, ?string $after, array $owned): array {
        $old = self::paths($before);
        $paths = $this->owned_left($after, $owned)['paths'] ?? [];
        foreach (self::paths($after) as $pathid => $mode) {
            if (!isset($old[$pathid]) || isset($paths[$pathid])) {
                $paths[$pathid] = $mode;
            }
        }
        return $paths ? ['paths' => $paths] : [];
    }

    #[\Override]
    public function owned_left(?string $state, array $owned): array {
        $now = self::paths($state);
        $paths = array_filter(
            (array) ($owned['paths'] ?? []),
            fn($mode, $pathid) => isset($now[(int) $pathid]),
            ARRAY_FILTER_USE_BOTH
        );
        return $paths ? ['paths' => $paths] : [];
    }
}

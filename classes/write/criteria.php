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
 * Writes what finishes a course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

use local_flow\path\completion_port;

/**
 * Course completion criteria made of activities; the flow owns the whole rule it wrote.
 */
final class criteria implements target_writer {
    /** @var string Kind. */
    public const KIND = 'criteria';

    /**
     * Builds the writer.
     *
     * @param completion_port $port Completion port
     */
    public function __construct(
        /** @var completion_port Completion port. */
        private readonly completion_port $port,
    ) {
    }

    /**
     * Serialized criteria in a stable form.
     *
     * @param array|null $criteria Criteria
     * @return string|null
     */
    public static function encode(?array $criteria): ?string {
        if ($criteria === null) {
            return null;
        }
        $activities = array_map('intval', $criteria['activities'] ?? []);
        sort($activities);
        $other = array_map('strval', $criteria['other'] ?? []);
        sort($other);
        return json_encode(['activities' => $activities, 'aggregation' => (int) ($criteria['aggregation'] ?? 1),
            'activityaggregation' => (int) ($criteria['activityaggregation'] ?? 1), 'other' => $other]);
    }

    #[\Override]
    public function kind(): string {
        return self::KIND;
    }

    #[\Override]
    public function current(int $targetid): ?string {
        return self::encode($this->port->criteria($targetid));
    }

    #[\Override]
    public function same(?string $a, ?string $b): bool {
        $decode = fn(?string $json) => $json === null ? null : json_decode($json, true);
        return self::encode($decode($a)) === self::encode($decode($b));
    }

    #[\Override]
    public function write(int $targetid, ?string $data): void {
        $this->port->write_criteria($targetid, $data === null ? null : json_decode($data, true));
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        $criteria = $data === null ? null : json_decode($data, true);
        if ($criteria === null) {
            return get_string('words:nocriteria', 'local_flow');
        }
        if ($criteria['other'] || $criteria['activityaggregation'] !== 1) {
            return get_string('words:customrule', 'local_flow');
        }
        return get_string('words:finishedwhen', 'local_flow', count($criteria['activities']));
    }

    #[\Override]
    public function without_owned(int $targetid, ?string $current, array $owned): ?string {
        return $this->owned_left($current, $owned) ? null : $current;
    }

    #[\Override]
    public function owned_after(?string $before, ?string $after, array $owned): array {
        return $after === null ? [] : ['criteria' => $after];
    }

    #[\Override]
    public function owned_left(?string $state, array $owned): array {
        return isset($owned['criteria']) && $this->same($state, $owned['criteria']) ? $owned : [];
    }
}

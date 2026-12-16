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
 * Base for writers whose state is a set of fields.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

use local_flow\path\completion_port;

/**
 * A target made of named fields: the flow owns each field it changed while it still holds the written value.
 */
abstract class field_target implements target_writer {
    /**
     * Builds the writer.
     *
     * @param completion_port $port Completion port
     */
    public function __construct(
        /** @var completion_port Completion port. */
        protected readonly completion_port $port,
    ) {
    }

    /**
     * Fields of a serialized state.
     *
     * @param string|null $data State
     * @return array
     */
    protected static function fields(?string $data): array {
        $fields = $data === null ? [] : (array) json_decode($data, true);
        ksort($fields);
        return array_map('intval', $fields);
    }

    /**
     * Serialized state of fields.
     *
     * @param array $fields Fields
     * @return string
     */
    protected static function encode(array $fields): string {
        ksort($fields);
        return json_encode(array_map('intval', $fields));
    }

    #[\Override]
    public function same(?string $a, ?string $b): bool {
        return self::fields($a) === self::fields($b);
    }

    #[\Override]
    public function owned_after(?string $before, ?string $after, array $owned): array {
        $old = self::fields($before);
        $fields = $owned['fields'] ?? [];
        foreach (self::fields($after) as $name => $value) {
            if (($old[$name] ?? null) !== $value) {
                $fields[$name] = ['before' => $fields[$name]['before'] ?? ($old[$name] ?? 0), 'after' => $value];
            } else if (isset($fields[$name]) && $fields[$name]['after'] !== $value) {
                unset($fields[$name]);
            }
        }
        return $fields ? ['fields' => $fields] : [];
    }

    #[\Override]
    public function owned_left(?string $state, array $owned): array {
        $now = self::fields($state);
        $unchanged = fn($f, $name) => ($now[$name] ?? null) === $f['after'];
        $fields = array_filter($owned['fields'] ?? [], $unchanged, ARRAY_FILTER_USE_BOTH);
        return $fields ? ['fields' => $fields] : [];
    }

    #[\Override]
    public function without_owned(int $targetid, ?string $current, array $owned): ?string {
        $now = self::fields($current);
        foreach ($this->owned_left($current, $owned)['fields'] ?? [] as $name => $field) {
            $now[$name] = $field['before'];
        }
        return self::encode($now);
    }
}

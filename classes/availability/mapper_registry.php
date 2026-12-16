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
 * Registry of condition mappers.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

/**
 * Mappers by core condition type; a new condition type is one more mapper here.
 */
final class mapper_registry {
    /** @var condition_mapper[] Mappers by type. */
    private array $mappers = [];

    /**
     * Builds a registry.
     *
     * @param condition_mapper[] $mappers Mappers
     */
    public function __construct(array $mappers) {
        foreach ($mappers as $mapper) {
            $this->mappers[$mapper->type()] = $mapper;
        }
    }

    /**
     * The registry with the core condition mappers.
     *
     * @return self
     */
    public static function default(): self {
        return new self([new mapper\completion(), new mapper\grade(), new mapper\date(), new mapper\group(),
            new mapper\grouping()]);
    }

    /**
     * The mapper of a type, or null.
     *
     * @param string $type Condition type
     * @return condition_mapper|null
     */
    public function for_type(string $type): ?condition_mapper {
        return $this->mappers[$type] ?? null;
    }

    /**
     * All mappers.
     *
     * @return condition_mapper[]
     */
    public function all(): array {
        return array_values($this->mappers);
    }
}

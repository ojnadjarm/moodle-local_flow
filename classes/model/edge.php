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
 * An edge between two steps.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\model;

/**
 * One arrow: a source of an after gate, or a suggested next step that locks nothing.
 */
final class edge {
    /** @var string The target waits for the source. */
    public const AFTER = 'after';
    /** @var string A suggestion only, never a lock. */
    public const SUGGESTED = 'suggested';

    /**
     * Builds an edge.
     *
     * @param string $from Source step key
     * @param string $to Target step key
     * @param string $kind after or suggested
     * @param string $mode Gate mode for after edges
     * @param int $anygroup Edges sharing it form one "any of" gate
     */
    public function __construct(
        /** @var string From key. */
        public readonly string $from,
        /** @var string To key. */
        public readonly string $to,
        /** @var string Kind. */
        public readonly string $kind = self::AFTER,
        /** @var string Mode. */
        public readonly string $mode = gate::DONE,
        /** @var int Any-of group. */
        public readonly int $anygroup = 0,
    ) {
        if (!in_array($kind, [self::AFTER, self::SUGGESTED], true)) {
            throw new \InvalidArgumentException('Unknown edge kind ' . $kind);
        }
    }

    /**
     * Plain array form.
     *
     * @return array
     */
    public function to_array(): array {
        return ['from' => $this->from, 'to' => $this->to, 'kind' => $this->kind, 'mode' => $this->mode,
            'anygroup' => $this->anygroup];
    }
}

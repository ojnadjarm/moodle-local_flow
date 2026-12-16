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
 * Writes one kind of Moodle object.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

/**
 * A kind of thing Path flow writes: read it fresh, compare, write, describe.
 */
interface target_writer {
    /**
     * Kind name stored in revisions and the owned ledger.
     *
     * @return string
     */
    public function kind(): string;

    /**
     * The target's state now, serialized, read fresh.
     *
     * @param int $targetid Target id
     * @return string|null
     */
    public function current(int $targetid): ?string;

    /**
     * Whether two serialized states mean the same.
     *
     * @param string|null $a State
     * @param string|null $b State
     * @return bool
     */
    public function same(?string $a, ?string $b): bool;

    /**
     * Writes a serialized state.
     *
     * @param int $targetid Target id
     * @param string|null $data State
     */
    public function write(int $targetid, ?string $data): void;

    /**
     * Plain words for a state of the target.
     *
     * @param int $targetid Target id
     * @param string|null $data State
     * @return string
     */
    public function describe(int $targetid, ?string $data): string;

    /**
     * State left after removing what a flow wrote, given what is there now; null removes the whole object.
     *
     * @param int $targetid Target id
     * @param string|null $current State now
     * @param array $owned What the flow recorded it wrote
     * @return string|null
     */
    public function without_owned(int $targetid, ?string $current, array $owned): ?string;

    /**
     * Owner data to record after a write: what in the new state belongs to the flow.
     *
     * @param string|null $before State before the write
     * @param string|null $after State written
     * @param array $owned Owner data recorded before, empty if none
     * @return array
     */
    public function owned_after(?string $before, ?string $after, array $owned): array;

    /**
     * Owner data still true for a state, after undo; empty when the flow owns nothing there any more.
     *
     * @param string|null $state State now
     * @param array $owned Owner data recorded
     * @return array
     */
    public function owned_left(?string $state, array $owned): array;
}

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
 * Writes whether learners can mark an activity done.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

/**
 * An activity's completion tracking, the "mark as done" fix.
 */
final class cm_completion extends field_target {
    /** @var string Kind. */
    public const KIND = 'cm_completion';

    #[\Override]
    public function kind(): string {
        return self::KIND;
    }

    #[\Override]
    public function current(int $targetid): ?string {
        return self::encode(['completion' => $this->port->cm_completion($targetid)]);
    }

    #[\Override]
    public function write(int $targetid, ?string $data): void {
        $this->port->write_cm_completion($targetid, self::fields($data)['completion'] ?? 0);
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        $completion = self::fields($data)['completion'] ?? 0;
        return get_string(['words:cannotmark', 'words:canmark', 'words:automatic'][min($completion, 2)], 'local_flow');
    }
}

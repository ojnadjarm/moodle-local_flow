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
 * Writes course fields: progress tracking and dates.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

/**
 * Course switch for tracking what learners finish, and the course dates.
 */
final class course_field extends field_target {
    /** @var string Kind. */
    public const KIND = 'course_field';

    #[\Override]
    public function kind(): string {
        return self::KIND;
    }

    #[\Override]
    public function current(int $targetid): ?string {
        return self::encode($this->port->fields($targetid));
    }

    #[\Override]
    public function write(int $targetid, ?string $data): void {
        $this->port->write_fields($targetid, self::fields($data));
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        $fields = self::fields($data);
        $words = [get_string(empty($fields['enablecompletion']) ? 'words:notracking' : 'words:tracking', 'local_flow')];
        $format = get_string('strftimedatefullshort', 'langconfig');
        if (!empty($fields['startdate'])) {
            $words[] = get_string('words:starts', 'local_flow', userdate($fields['startdate'], $format));
        }
        if (!empty($fields['enddate'])) {
            $words[] = get_string('words:ends', 'local_flow', userdate($fields['enddate'], $format));
        }
        return implode('; ', $words);
    }
}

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
 * No course is held back.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\model\step;

/**
 * Order is guidance only: nothing is enforced, and a lock the path set before is taken away.
 */
final class open_gate implements course_gate {
    /** @var string Policy name. */
    public const POLICY = 'open';

    #[\Override]
    public function policy(): string {
        return self::POLICY;
    }

    #[\Override]
    public function locks(step $step): bool {
        return false;
    }

    #[\Override]
    public function plan(flow $path): array {
        return lock_gate::wants($path, fn(step $step) => null);
    }

    #[\Override]
    public function enforced(flow $path, step $step, int $userid): bool {
        return false;
    }
}

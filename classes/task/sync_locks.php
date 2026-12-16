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
 * Hourly safety net for path locks.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\task;

use local_flow\path\lock_enrolment;
use local_flow\path\open_gate;
use local_flow\store\flow_repository;

/**
 * Brings every locked path's learners in line with Moodle's completion; events do it at once, this catches the rest.
 */
class sync_locks extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:synclocks', 'local_flow');
    }

    #[\Override]
    public function execute(): void {
        foreach ((new flow_repository())->paths() as $path) {
            if ($path->accesspolicy !== open_gate::POLICY) {
                (new lock_enrolment())->sync_path($path->id);
            }
        }
    }
}

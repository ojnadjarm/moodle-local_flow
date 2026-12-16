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
 * Test data generator for Path flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_flow\store\flow_repository;
use local_flow\template\registry;

/**
 * Creates paths for tests.
 */
class local_flow_generator extends component_generator_base {
    /**
     * Saves a path over existing courses, as the editor's Save does, without applying it.
     *
     * @param array $data name, courseids, and optionally shape and contextid
     * @return \local_flow\model\flow
     */
    public function create_path(array $data): \local_flow\model\flow {
        $path = registry::path(
            $data['shape'] ?? 'linear',
            $data['name'] ?? 'Path',
            (int) ($data['contextid'] ?? context_system::instance()->id),
            $data['courseids']
        );
        return (new flow_repository())->save($path, (int) ($data['userid'] ?? get_admin()->id));
    }
}

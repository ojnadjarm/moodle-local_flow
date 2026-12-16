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
 * Behat data generator for Path flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Behat entities of Path flow.
 */
class behat_local_flow_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'paths' => [
                'singular' => 'path',
                'datagenerator' => 'path',
                'required' => ['name', 'courses'],
            ],
        ];
    }

    /**
     * Turns the comma-separated course short names into ids.
     *
     * @param array $data Row
     * @return array
     */
    protected function preprocess_path(array $data): array {
        $data['courseids'] = array_map(fn($shortname) => $this->get_course_id(trim($shortname)), explode(',', $data['courses']));
        unset($data['courses']);
        return $data;
    }
}

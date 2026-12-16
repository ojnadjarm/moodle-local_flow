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
 * Saves a draft path.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_flow\service\path_service;

/**
 * Saves a path's courses, order, positions and settings; nothing in the courses changes.
 */
class save_path extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Path id, 0 for new'),
            'contextid' => new external_value(PARAM_INT, 'Category or system context of a new path', VALUE_DEFAULT, 0),
            'json' => new external_value(PARAM_RAW, 'Path as JSON'),
        ]);
    }

    /**
     * Saves the path.
     *
     * @param int $id Path id
     * @param int $contextid Context id for a new path
     * @param string $json Path data
     * @return array
     */
    public static function execute(int $id, int $contextid, string $json): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['id' => $id, 'contextid' => $contextid, 'json' => $json]);
        $context = $params['id']
            ? path_service::require_manage_path($params['id'])
            : path_service::require_manage($params['contextid'] ? \context::instance_by_id($params['contextid'])
                : \context_system::instance());
        self::validate_context($context);
        $data = json_decode($params['json'], true);
        if (!is_array($data)) {
            throw new \invalid_parameter_exception('json');
        }
        $saved = (new path_service())->save($params['id'], $context, $data, (int) $USER->id);
        return ['id' => $saved->id];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['id' => new external_value(PARAM_INT, 'Path id')]);
    }
}

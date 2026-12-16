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
 * External function apply_flow.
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
use local_flow\service\course_flow_service;
use local_flow\service\path_service;

/**
 * Applies a flow to Moodle.
 */
class apply_flow extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'scope' => new external_value(PARAM_ALPHA, 'course or path'),
            'id' => new external_value(PARAM_INT, 'Course id or path id'),
            'flow' => new external_value(PARAM_RAW, 'Wanted flow as JSON'),
            'contextid' => new external_value(PARAM_INT, 'Context of a new path (id 0)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Runs it.
     *
     * @param string $scope course or path
     * @param int $id Course id or path id
     * @param string $flow Wanted flow JSON
     * @param int $contextid Context of a new path
     * @return array
     */
    public static function execute(string $scope, int $id, string $flow, int $contextid = 0): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['scope' => $scope, 'id' => $id, 'flow' => $flow, 'contextid' => $contextid]
        );
        $data = json_decode($params['flow'], true);
        if (!is_array($data)) {
            throw new \invalid_parameter_exception('flow is not JSON');
        }
        if ($params['scope'] === 'path') {
            $context = path_service::require_manage_path_or_new($params['id'], $params['contextid']);
            self::validate_context($context);
            $service = new path_service();
            $people = null;
            if (is_array($data['people'] ?? null)) {
                $people = array_map(fn($p) => (int) (is_array($p) ? ($p['id'] ?? 0) : $p), $data['people']);
            }
            $wanted = $service->wanted($params['id'], $data, $context);
            return structures::clean_result($service->apply($wanted, (int) $USER->id, $people));
        } else {
            $context = course_flow_service::require_edit($params['id']);
            self::validate_context($context);
            $service = new course_flow_service($params['id']);
            $wanted = $service->wanted($data);
        }
        return structures::clean_result($service->apply($wanted, (int) $USER->id));
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return structures::result();
    }
}

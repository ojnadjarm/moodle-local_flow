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
 * External function get_flow.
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
 * Loads a course flow or a path for the editor.
 */
class get_flow extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'scope' => new external_value(PARAM_ALPHA, 'course or path'),
            'id' => new external_value(PARAM_INT, 'Course id or path id, 0 for a new path'),
            'contextid' => new external_value(PARAM_INT, 'Context of a new path (id 0)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Loads the flow.
     *
     * @param string $scope course or path
     * @param int $id Course id or path id
     * @param int $contextid Context of a new path
     * @return array
     */
    public static function execute(string $scope, int $id, int $contextid = 0): array {
        ['scope' => $scope, 'id' => $id, 'contextid' => $contextid] = self::validate_parameters(
            self::execute_parameters(),
            ['scope' => $scope, 'id' => $id, 'contextid' => $contextid]
        );
        if ($scope === 'path') {
            $context = path_service::require_manage_path_or_new($id, $contextid);
            self::validate_context($context);
            return ['json' => json_encode((new path_service())->load($id, $context))];
        }
        $context = course_flow_service::require_edit($id);
        self::validate_context($context);
        return ['json' => json_encode((new course_flow_service($id))->load())];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'json' => new external_value(PARAM_RAW, 'Flow, targets, groups, history as JSON'),
        ]);
    }
}

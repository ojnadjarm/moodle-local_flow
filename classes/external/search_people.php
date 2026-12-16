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
 * Finds people to put in a path's own cohort.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_flow\path\path_cohort;
use local_flow\service\path_service;

/**
 * Searches users by name, or lists the learners of one course.
 */
class search_people extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'pathid' => new external_value(PARAM_INT, 'Path id, 0 for a new path'),
            'query' => new external_value(PARAM_TEXT, 'Search words', VALUE_DEFAULT, ''),
            'courseid' => new external_value(PARAM_INT, 'Course whose learners to list, 0 to search', VALUE_DEFAULT, 0),
            'contextid' => new external_value(PARAM_INT, 'Context of a new path (id 0)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Searches.
     *
     * @param int $pathid Path id
     * @param string $query Search words
     * @param int $courseid Course id
     * @param int $contextid Context of a new path
     * @return array
     */
    public static function execute(int $pathid, string $query, int $courseid, int $contextid = 0): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['pathid' => $pathid, 'query' => $query, 'courseid' => $courseid, 'contextid' => $contextid]
        );
        self::validate_context(path_service::require_manage_path_or_new($params['pathid'], $params['contextid']));
        require_capability('moodle/cohort:assign', \context_system::instance());
        if ($params['courseid']) {
            return (new path_cohort())->learners($params['courseid']);
        }
        return (new path_cohort())->search(trim($params['query']));
    }

    /**
     * Returns.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'User id'),
            'name' => new external_value(PARAM_TEXT, 'Full name'),
            'detail' => new external_value(PARAM_TEXT, 'An identity field the user may see, such as the email', VALUE_DEFAULT, ''),
        ]));
    }
}

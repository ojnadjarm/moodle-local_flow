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
 * Finds courses to put in a path.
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
use local_flow\course\module_icon;
use local_flow\service\path_service;

/**
 * Searches the courses the user can edit.
 */
class search_courses extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'query' => new external_value(PARAM_TEXT, 'Search words'),
            'contextid' => new external_value(PARAM_INT, 'Category or system context the path lives in', VALUE_DEFAULT, 0),
            'ids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Course id'),
                'Read these courses again instead of searching',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Searches.
     *
     * @param string $query Search words
     * @param int $contextid Context id
     * @param int[] $ids Course ids, to read these courses instead of searching
     * @return array
     */
    public static function execute(string $query, int $contextid, array $ids = []): array {
        $params = self::validate_parameters(self::execute_parameters(), ['query' => $query, 'contextid' => $contextid,
            'ids' => $ids]);
        $context = $params['contextid'] ? \context::instance_by_id($params['contextid']) : \context_system::instance();
        self::validate_context(path_service::require_manage($context));
        return (new path_service())->search_courses($params['query'], ids: $params['ids']);
    }

    /**
     * Returns.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Course id'),
            'name' => new external_value(PARAM_TEXT, 'Course name'),
            'shortname' => new external_value(PARAM_TEXT, 'Short name'),
            'category' => new external_value(PARAM_TEXT, 'Category name'),
            'startdate' => new external_value(PARAM_INT, 'Course start'),
            'enddate' => new external_value(PARAM_INT, 'Course end, 0 for none'),
            'health' => new external_single_structure([
                'siteenabled' => new external_value(PARAM_BOOL, 'Site tracks what learners finish'),
                'enabled' => new external_value(PARAM_BOOL, 'Course tracks what learners finish'),
                'activities' => new external_value(PARAM_INT, 'Activities that can count'),
                'markable' => new external_value(PARAM_INT, 'Activities with completion conditions'),
                'criteria' => new external_value(PARAM_BOOL, 'The course has completion criteria'),
                'url' => new external_value(PARAM_URL, 'Course completion settings'),
            ]),
            'activities' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course module id'),
                'name' => new external_value(PARAM_TEXT, 'Name'),
                'modname' => new external_value(PARAM_PLUGIN, 'Module'),
                'icon' => module_icon::structure(),
                'tracked' => new external_value(PARAM_BOOL, 'Has completion conditions'),
                'conditions' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Condition in Moodle\'s words')),
                'url' => new external_value(PARAM_URL, 'Activity settings'),
            ])),
        ]));
    }
}

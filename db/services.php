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
 * External functions.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_flow_get_flow' => [
        'classname' => \local_flow\external\get_flow::class,
        'description' => 'Loads a course flow or a path for the editor.',
        'type' => 'read',
        'ajax' => true,
    ],
    'local_flow_preview_flow' => [
        'classname' => \local_flow\external\preview_flow::class,
        'description' => 'Plans the changes a flow would make in Moodle, with impact counts.',
        'type' => 'read',
        'ajax' => true,
    ],
    'local_flow_apply_flow' => [
        'classname' => \local_flow\external\apply_flow::class,
        'description' => 'Applies a flow to Moodle.',
        'type' => 'write',
        'ajax' => true,
    ],
    'local_flow_undo_flow' => [
        'classname' => \local_flow\external\undo_flow::class,
        'description' => 'Undoes the last apply of a flow.',
        'type' => 'write',
        'ajax' => true,
    ],
    'local_flow_save_path' => [
        'classname' => \local_flow\external\save_path::class,
        'description' => 'Saves a draft path; nothing in the courses changes.',
        'type' => 'write',
        'ajax' => true,
    ],
    'local_flow_delete_path' => [
        'classname' => \local_flow\external\delete_path::class,
        'description' => 'Deletes a path and removes what it wrote and still owns.',
        'type' => 'write',
        'ajax' => true,
    ],
    'local_flow_search_courses' => [
        'classname' => \local_flow\external\search_courses::class,
        'description' => 'Searches the courses the user can edit, to put in a path.',
        'type' => 'read',
        'ajax' => true,
    ],
    'local_flow_search_people' => [
        'classname' => \local_flow\external\search_people::class,
        'description' => 'Searches people, or lists a course\'s learners, to put in a path\'s own cohort.',
        'type' => 'read',
        'ajax' => true,
    ],
];

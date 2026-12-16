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
];

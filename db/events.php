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
 * Event observers.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\core\event\course_module_created', 'callback' => '\local_flow\observer::course_changed'],
    ['eventname' => '\core\event\course_module_updated', 'callback' => '\local_flow\observer::course_changed'],
    ['eventname' => '\core\event\course_module_deleted', 'callback' => '\local_flow\observer::course_changed'],
    ['eventname' => '\core\event\course_updated', 'callback' => '\local_flow\observer::course_changed'],
    ['eventname' => '\core\event\course_deleted', 'callback' => '\local_flow\observer::course_deleted'],
    ['eventname' => '\core\event\course_completion_updated', 'callback' => '\local_flow\observer::path_course_changed'],
    ['eventname' => '\core\event\enrol_instance_deleted', 'callback' => '\local_flow\observer::path_course_changed'],
    ['eventname' => '\core\event\cohort_deleted', 'callback' => '\local_flow\observer::cohort_deleted'],
    ['eventname' => '\core\event\course_completed', 'callback' => '\local_flow\observer::completion_changed'],
    ['eventname' => '\core\event\course_module_completion_updated', 'callback' => '\local_flow\observer::completion_changed'],
    ['eventname' => '\core\event\user_enrolment_updated', 'callback' => '\local_flow\observer::enrolment_changed'],
    ['eventname' => '\core\event\user_enrolment_deleted', 'callback' => '\local_flow\observer::enrolment_changed'],
    ['eventname' => '\core\event\cohort_member_added', 'callback' => '\local_flow\observer::cohort_member_changed'],
    ['eventname' => '\core\event\cohort_member_removed', 'callback' => '\local_flow\observer::cohort_member_changed'],
];

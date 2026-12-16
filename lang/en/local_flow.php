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
 * Plugin strings are defined here.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['confirmdelete'] = 'Delete the path “{$a}”? What it changed in its courses and still owns is removed; everything else stays.';
$string['courseflow'] = 'Course flow';
$string['coursescount'] = '{$a} courses';
$string['error:criterialocked'] = 'Learners already have progress in this course, so what finishes it cannot change.';
$string['error:cycle'] = 'These steps wait for each other in a circle, so none of them could ever open.';
$string['error:nopath'] = 'This path does not exist.';
$string['error:notinpath'] = 'You are not taking this path.';
$string['error:sectionnottracked'] = 'Nothing in this section can be marked done yet.';
$string['event:flow_applied'] = 'Flow applied';
$string['event:flow_undone'] = 'Flow change undone';
$string['event:path_created'] = 'Path created';
$string['event:path_deleted'] = 'Path deleted';
$string['flow:edit'] = 'Edit the flow of a course';
$string['flow:managepaths'] = 'Create and change paths of courses';
$string['flowtitle'] = '{$a}: Path flow';
$string['loading'] = 'Loading the editor…';
$string['needsupdate'] = 'Needs update';
$string['newpath'] = 'New path';
$string['nopaths'] = 'No paths yet. A path puts courses in order for a group of people.';
$string['paths'] = 'Paths';
$string['pathtitle'] = 'Path: {$a}';
$string['pluginname'] = 'Path flow';
$string['privacy:metadata:local_flow'] = 'Course flows and paths.';
$string['privacy:metadata:local_flow:name'] = 'The name of the flow or path.';
$string['privacy:metadata:local_flow:timemodified'] = 'When the flow was last changed.';
$string['privacy:metadata:local_flow:usermodified'] = 'The user who last changed the flow.';
$string['privacy:metadata:local_flow_revision'] = 'Changes applied to Moodle by a flow, kept for undo and history.';
$string['privacy:metadata:local_flow_revision:summary'] = 'What the change did, in plain words.';
$string['privacy:metadata:local_flow_revision:timecreated'] = 'When the change was applied.';
$string['privacy:metadata:local_flow_revision:userid'] = 'The user who applied or undid the change.';
$string['reason:after'] = 'After {$a} is finished';
$string['reason:starts'] = 'Starts {$a}';
$string['refused:locked'] = 'Learners already have progress here, so what finishes the course stays as it is.';
$string['refused:noactivities'] = 'No activity counts, so the course could never be finished.';
$string['restrictionsoff'] = 'Locking steps is turned off on this site, so the flow is read-only. Ask your site administrator to turn on "Restrict access".';
$string['summary:changed'] = 'Changed {$a} steps';
$string['summary:courses'] = 'Changed {$a} courses';
$string['summary:deleted'] = 'Path deleted';
$string['summary:removed'] = 'Courses taken out of the path';
$string['summary:turnoff'] = 'Turned the flow off';
$string['ui:loading'] = 'Loading the editor…';
$string['undosummary'] = 'Undo: {$a}';
$string['untitledpath'] = 'Untitled path';
$string['uptodate'] = 'Up to date';
$string['words:afterdone'] = 'after {$a->what} is done';
$string['words:afterfinished'] = 'after {$a->what} is finished';
$string['words:afterpassed'] = 'after {$a->what} is passed';
$string['words:afterscore'] = 'after {$a->what} scores at least {$a->min}%';
$string['words:anygroup'] = 'people in any group';
$string['words:anyof'] = 'any of {$a}';
$string['words:automatic'] = 'done when its own conditions are met';
$string['words:broken'] = 'a link to something that no longer exists';
$string['words:canmark'] = 'learners can mark it done';
$string['words:cannotmark'] = 'learners cannot mark it done';
$string['words:closes'] = 'closes {$a}';
$string['words:custom'] = 'a custom Moodle rule';
$string['words:customrule'] = 'Custom Moodle rule';
$string['words:ends'] = 'ends {$a}';
$string['words:finishedwhen'] = 'Finished when {$a} activities are done';
$string['words:hidden'] = '(hidden until it opens)';
$string['words:inorder'] = 'activities in order';
$string['words:missing'] = 'something deleted';
$string['words:nocriteria'] = 'Nothing finishes the course';
$string['words:nopeople'] = 'Only people already in the course';
$string['words:notracking'] = 'Does not track what learners finish';
$string['words:onlyfor'] = 'only for {$a}';
$string['words:open'] = 'Open to everyone';
$string['words:opens'] = 'opens {$a}';
$string['words:people'] = 'Everyone in {$a}';
$string['words:previous'] = 'the previous activity';
$string['words:relative'] = '{$a->date} ({$a->days} days after the course starts)';
$string['words:starts'] = 'starts {$a}';
$string['words:tracking'] = 'Tracks what learners finish';

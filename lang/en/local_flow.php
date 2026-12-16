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
$string['summary:changedone'] = 'Changed 1 step';
$string['summary:courses'] = 'Changed {$a} courses';
$string['summary:coursesone'] = 'Changed 1 course';
$string['summary:deleted'] = 'Path deleted';
$string['summary:removed'] = 'Courses taken out of the path';
$string['summary:turnoff'] = 'Turned the flow off';
$string['ui:add'] = 'Add';
$string['ui:addcourse'] = 'Add a course';
$string['ui:addsource'] = 'Add a step it waits for';
$string['ui:after'] = 'After {$a}';
$string['ui:afterfield'] = 'After';
$string['ui:afterhelp'] = 'Opens when these are done. Several in one line: any of them.';
$string['ui:allactivities'] = 'All its activities are done';
$string['ui:anyof'] = 'any of {$a}';
$string['ui:anytime'] = 'Any time';
$string['ui:applied'] = 'Applied {$a} changes.';
$string['ui:appliedone'] = 'Applied 1 change.';
$string['ui:apply'] = 'Apply';
$string['ui:broken'] = 'Broken link';
$string['ui:brokenhelp'] = 'It waits for an activity or section that no longer exists. Remove that link, or pick what it should wait for.';
$string['ui:cancel'] = 'Cancel';
$string['ui:canvas'] = 'Map of the steps';
$string['ui:cardhelp'] = 'Enter opens the step. Arrow keys move it. Press C, then Enter on another step, to make that step wait for this one.';
$string['ui:close'] = 'Close';
$string['ui:closes'] = 'Closes';
$string['ui:closeson'] = 'Closes {$a}';
$string['ui:confirmone'] = '1 change will be written to Moodle now. You can undo the last apply.';
$string['ui:confirmtext'] = '{$a} changes will be written to Moodle now. You can undo the last apply.';
$string['ui:confirmtitle'] = 'Apply these changes?';
$string['ui:conflict'] = 'Changed in Moodle since you opened the editor';
$string['ui:conflicthelp'] = 'Someone changed this in Moodle meanwhile. Apply leaves it as it is; reload to see their change.';
$string['ui:conflictskip'] = 'Changed in Moodle since you opened the editor: Apply leaves it as it is.';
$string['ui:connectcancel'] = 'Linking cancelled';
$string['ui:connected'] = '{$a->to} now opens after {$a->from}';
$string['ui:connecting'] = 'Linking from {$a}: go to the step that waits for it and press Enter. Escape cancels.';
$string['ui:course'] = 'Course';
$string['ui:custom'] = 'Custom Moodle rule';
$string['ui:customkept'] = 'A custom Moodle rule is kept as it is: {$a}';
$string['ui:daysafterstart'] = 'Days after the course starts';
$string['ui:dirty'] = '{$a} unsaved edits';
$string['ui:dirtyone'] = '1 unsaved edit';
$string['ui:disconnected'] = '{$a->to} no longer waits for {$a->from}';
$string['ui:done'] = 'done';
$string['ui:edgehelp'] = 'Press Enter to select this link, then Delete to remove it.';
$string['ui:edgelabel'] = '{$a->to} waits for {$a->from}';
$string['ui:empty'] = 'Nothing selected. Pick a step in the list to set when it opens.';
$string['ui:ends'] = 'Ends';
$string['ui:everyone'] = 'Everyone';
$string['ui:finished'] = 'finished';
$string['ui:finishedwhen'] = 'Finished when';
$string['ui:fit'] = 'Fit to screen';
$string['ui:fixtrack'] = 'Let learners mark it done';
$string['ui:fixtrackhelp'] = 'Turns on manual completion, so learners tick it off themselves. It is part of the review.';
$string['ui:flowfree'] = 'Free';
$string['ui:flowguided'] = 'Guided';
$string['ui:freehelp'] = 'Free: learners move through the course as Moodle allows. Choose Guided to set an order.';
$string['ui:gain'] = '{$a} learners get access';
$string['ui:gainsampled'] = 'About {$a} learners get access';
$string['ui:handle'] = 'Drag to the step that waits for this one';
$string['ui:health:custom'] = 'Has its own Moodle rule for being finished';
$string['ui:health:empty'] = 'No activities yet';
$string['ui:health:fix'] = '{$a} activities, none can be marked done: we will fix that';
$string['ui:health:locked'] = 'Learners already have progress: what finishes it stays as it is';
$string['ui:health:ok'] = '{$a->markable} of {$a->all} activities can be marked done';
$string['ui:hidden'] = 'Hidden from learners';
$string['ui:hidemap'] = 'Hide map';
$string['ui:hideuntil'] = 'Hide until it opens';
$string['ui:history'] = 'History';
$string['ui:historyempty'] = 'Nothing applied yet.';
$string['ui:inorder'] = 'Activities in order';
$string['ui:inorderhelp'] = 'Each activity in this section waits for the one before it.';
$string['ui:issue:cycle'] = 'Waits for itself through a loop';
$string['ui:issue:dates'] = 'Ends before it starts';
$string['ui:issue:nothingcounts'] = 'No activity counts, so it can never be finished';
$string['ui:issue:nottracked'] = '“{$a}” cannot be marked done';
$string['ui:keeprule'] = 'Keep the course\'s own rule';
$string['ui:list'] = 'Steps';
$string['ui:loading'] = 'Loading the editor…';
$string['ui:lose'] = '{$a} learners lose access for now';
$string['ui:losesampled'] = 'About {$a} learners lose access for now';
$string['ui:missing'] = 'Missing step';
$string['ui:mode'] = 'Flow';
$string['ui:movedown'] = 'Move {$a} down';
$string['ui:moveup'] = 'Move {$a} up';
$string['ui:name'] = 'Name';
$string['ui:needsupdate'] = 'Needs update: Moodle changed since this was set';
$string['ui:needsupdatehelp'] = 'The course changed under this step, for example a new activity. Review to bring it up to date.';
$string['ui:nochanges'] = 'Nothing to change in Moodle.';
$string['ui:nocohort'] = 'Pick a group of people';
$string['ui:noresults'] = 'No courses you can edit match.';
$string['ui:nottracked'] = 'Cannot be marked done';
$string['ui:now'] = 'Now';
$string['ui:onlyfor'] = 'Only for {$a}';
$string['ui:onlyforfield'] = 'Only for';
$string['ui:open'] = 'Open';
$string['ui:opens'] = 'Opens';
$string['ui:openson'] = 'Opens {$a}';
$string['ui:passed'] = 'passed';
$string['ui:pathsettings'] = 'Path settings';
$string['ui:pick'] = 'Pick…';
$string['ui:previous'] = 'the activity before';
$string['ui:qs:blank'] = 'Start blank';
$string['ui:qs:blankhelp'] = 'Guided, with nothing set yet. Add rules step by step.';
$string['ui:qs:everything'] = 'Everything in order';
$string['ui:qs:everythinghelp'] = 'Each section, and each activity inside it, waits for the one before it.';
$string['ui:qs:sections'] = 'Sections one after another';
$string['ui:qs:sectionshelp'] = 'Each section opens when the one before it is done.';
$string['ui:qs:weekly'] = 'One section per week';
$string['ui:qs:weeklyhelp'] = 'A new section opens every week from the course start.';
$string['ui:quickstarts'] = 'Start from';
$string['ui:redo'] = 'Redo';
$string['ui:remove'] = 'Remove {$a}';
$string['ui:removecourse'] = 'Take out of the path';
$string['ui:review'] = 'Review changes';
$string['ui:reviewcount'] = '{$a} changes in Moodle';
$string['ui:reviewone'] = '1 change in Moodle';
$string['ui:score'] = 'score at least';
$string['ui:search'] = 'Search courses';
$string['ui:showmap'] = 'Show map';
$string['ui:skippedn'] = 'Left as they are: {$a}.';
$string['ui:starts'] = 'Starts';
$string['ui:startson'] = 'Starts {$a}';
$string['ui:step'] = 'Step';
$string['ui:theseactivities'] = 'These activities';
$string['ui:tidy'] = 'Tidy up';
$string['ui:turnoff'] = 'Turning the flow off removes the rules it wrote. Rules made by hand stay.';
$string['ui:undo'] = 'Undo';
$string['ui:undoconfirm'] = 'Moodle goes back to how it was before the last apply.';
$string['ui:undolast'] = 'Undo last apply';
$string['ui:undone'] = 'The last apply is undone.';
$string['ui:undonelabel'] = 'Undone';
$string['ui:who'] = 'Who';
$string['ui:whohelp'] = 'Everyone in this group of people is enrolled in every course of the path.';
$string['ui:willbe'] = 'After Apply';
$string['ui:willtrack'] = 'Learners can mark it done after Apply';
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

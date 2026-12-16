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
 * Paths of a category or the site: list, create, delete.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_flow\service\path_service;
use local_flow\store\flow_repository;

$contextid = optional_param('contextid', context_system::instance()->id, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$context = context::instance_by_id($contextid);
$url = new moodle_url('/local/flow/paths.php', ['contextid' => $context->id]);

require_login();
path_service::require_manage($context);
if ($context->contextlevel == CONTEXT_SYSTEM) {
    admin_externalpage_setup('local_flow_paths', '', null, $url);
} else {
    $PAGE->set_url($url);
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('admin');
    $category = core_course_category::get($context->instanceid);
    $PAGE->set_heading($category->get_formatted_name());
    $PAGE->set_primary_active_tab('home');
    navigation_node::override_active_url($url);
}
$PAGE->set_title(get_string('paths', 'local_flow'));
$service = new path_service();

if ($action === 'create' && confirm_sesskey()) {
    $saved = $service->save(0, $context, [], (int) $USER->id);
    redirect(new moodle_url('/local/flow/path.php', ['id' => $saved->id, 'wizard' => 1]));
}
if ($action === 'delete' && $id) {
    $path = $service->get($id);
    if ($path->contextid != $context->id) {
        throw new moodle_exception('error:nopath', 'local_flow');
    }
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $service->delete($id, (int) $USER->id);
        redirect($url);
    }
    $own = (new \local_flow\path\path_cohort())->find($path->id);
    $question = $own ? get_string('confirmdeletecohort', 'local_flow', ['path' => format_string($path->name),
        'cohort' => format_string($own->name)]) : get_string('confirmdelete', 'local_flow', format_string($path->name));
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        $question,
        new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('paths', 'local_flow'));
echo $PAGE->get_renderer('local_flow')->render(
    new \local_flow\output\paths_page($context, (new flow_repository())->paths([$context->id]))
);
echo $OUTPUT->footer();

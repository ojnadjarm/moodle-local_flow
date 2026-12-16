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
 * The path editor page.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_flow\service\path_service;

$id = optional_param('id', 0, PARAM_INT);
$contextid = $id ? 0 : required_param('contextid', PARAM_INT);
$wizard = optional_param('wizard', 0, PARAM_BOOL);
require_login();
$context = path_service::require_manage_path_or_new($id, $contextid);
$listurl = new moodle_url('/local/flow/paths.php', ['contextid' => $context->id]);

$PAGE->set_url(new moodle_url('/local/flow/path.php', $id ? ['id' => $id] : ['contextid' => $contextid, 'wizard' => 1]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$name = $id ? format_string((new path_service())->get($id)->name) : get_string('newpath', 'local_flow');
$PAGE->set_title(get_string('pathtitle', 'local_flow', $name));
$PAGE->set_heading(get_string('paths', 'local_flow'));
navigation_node::override_active_url($listurl);
$PAGE->navbar->add($name);

echo $OUTPUT->header();
$editor = new \local_flow\output\editor_page('path', $id, ['listurl' => $listurl->out(false),
    'wizard' => $id ? (bool) $wizard : true, 'contextid' => $context->id]);
echo $PAGE->get_renderer('local_flow')->render($editor);
echo $OUTPUT->footer();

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
 * Renderer.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\output;

/**
 * Renders Path flow pages from templates.
 */
class renderer extends \plugin_renderer_base {
    /**
     * Renders the editor mount point and starts the editor.
     *
     * @param editor_page $page Page
     * @return string
     */
    protected function render_editor_page(editor_page $page): string {
        $data = $page->export_for_template($this);
        $version = get_config('local_flow', 'version');
        $this->page->requires->js_call_amd('local_flow/boot', 'init', [
            (new \moodle_url('/local/flow/dist/editor.js', ['v' => $version]))->out(false),
            (new \moodle_url('/local/flow/dist/editor.css', ['v' => $version]))->out(false),
        ]);
        return $this->render_from_template('local_flow/editor', $data);
    }
}

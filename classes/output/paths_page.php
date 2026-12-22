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
 * The list of paths.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\output;

use renderable;
use renderer_base;
use templatable;

/**
 * Paths of one context with links to open and delete them.
 */
class paths_page implements renderable, templatable {
    /**
     * Builds the page data.
     *
     * @param \context $context Category or system context
     * @param \local_flow\model\flow[] $paths Paths
     */
    public function __construct(
        /** @var \context Context. */
        private readonly \context $context,
        /** @var \local_flow\model\flow[] Paths. */
        private readonly array $paths,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $list = new \moodle_url('/local/flow/paths.php', ['contextid' => $this->context->id]);
        $paths = [];
        foreach ($this->paths as $path) {
            $courses = count($path->steps());
            $paths[] = [
                'name' => format_string($path->name, true, ['escape' => false]),
                'courses' => get_string($courses === 1 ? 'coursescountone' : 'coursescount', 'local_flow', $courses),
                'needsupdate' => $path->needsupdate,
                'openurl' => (new \moodle_url('/local/flow/path.php', ['id' => $path->id]))->out(false),
                'deleteurl' => (new \moodle_url($list, ['action' => 'delete', 'id' => $path->id]))->out(false),
            ];
        }
        return [
            'paths' => $paths,
            'haspaths' => (bool) $paths,
            'createurl' => (new \moodle_url($list, ['action' => 'create']))->out(false),
            'sesskey' => sesskey(),
        ];
    }
}

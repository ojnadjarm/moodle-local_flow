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
 * Editor page.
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
 * Mount point of the editor, with what it needs to start.
 */
class editor_page implements renderable, templatable {
    /**
     * Builds the page data.
     *
     * @param string $scope course or path
     * @param int $id Course id or path id
     * @param array $extra More config for the editor
     */
    public function __construct(
        /** @var string Scope. */
        private readonly string $scope,
        /** @var int Id. */
        private readonly int $id,
        /** @var array Extra config. */
        private readonly array $extra = [],
    ) {
    }

    /**
     * The editor's language strings and the plain words it shows.
     *
     * @return array<string, string>
     */
    public static function strings(): array {
        $strings = [];
        $all = get_string_manager()->load_component_strings('local_flow', current_language());
        foreach ($all as $key => $text) {
            if (str_starts_with($key, 'ui:') || str_starts_with($key, 'words:') || str_starts_with($key, 'reason:')) {
                $strings[$key] = $text;
            }
        }
        return $strings;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        global $CFG;
        $enabled = $this->scope === 'path' || !empty($CFG->enableavailability);
        $config = ['scope' => $this->scope, 'id' => $this->id, 'readonly' => !$enabled, 'wwwroot' => $CFG->wwwroot,
            'sesskey' => sesskey(), 'strings' => self::strings()] + $this->extra;
        return [
            'config' => json_encode($config),
            'disabled' => !$enabled,
        ];
    }
}

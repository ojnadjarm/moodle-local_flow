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
 * Availability of a section with a tree that is not saved.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

/**
 * Lets core check a wanted tree for a section, for the impact preview.
 */
final class preview_info_section extends \core_availability\info_section {
    /**
     * Builds the info with a given tree instead of the stored one.
     *
     * @param \section_info $section The section
     * @param string|null $json Tree to check, null for none
     */
    public function __construct(\section_info $section, ?string $json) {
        \core_availability\info::__construct($section->modinfo->get_course(), $section->visible, $json);
        $this->section = $section;
    }
}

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
 * The icon core draws for an activity.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\course;

use core_course\output\activity_icon;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Exports core's activity icon so every list in the editor draws the same one as the course page.
 */
final class module_icon {
    /**
     * Icon of one course module.
     *
     * @param \cm_info $cm Course module
     * @return array url, purpose, iconclass, branded, title
     */
    public static function of(\cm_info $cm): array {
        global $OUTPUT;
        $data = activity_icon::from_cm_info($cm)->export_for_template($OUTPUT);
        return ['url' => $data['icon']->out(false), 'purpose' => (string) $data['purpose'],
            'iconclass' => $data['iconclass'], 'branded' => (bool) $data['branded'], 'title' => $data['pluginname']];
    }

    /**
     * Return structure of an icon.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'url' => new external_value(PARAM_URL, 'Icon image'),
            'purpose' => new external_value(PARAM_ALPHA, 'Module purpose, colours the icon'),
            'iconclass' => new external_value(PARAM_TEXT, 'Image classes'),
            'branded' => new external_value(PARAM_BOOL, 'Keeps its own colours'),
            'title' => new external_value(PARAM_TEXT, 'Module name'),
        ]);
    }
}

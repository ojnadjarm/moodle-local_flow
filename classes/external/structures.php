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
 * Shared structures of the external functions.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\external;

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Return structures shared by preview, apply and undo.
 */
final class structures {
    /**
     * One planned write.
     *
     * @return external_single_structure
     */
    public static function write(): external_single_structure {
        return new external_single_structure([
            'kind' => new external_value(PARAM_ALPHANUMEXT, 'What is written'),
            'targetid' => new external_value(PARAM_INT, 'Target id'),
            'label' => new external_value(PARAM_TEXT, 'Target name'),
            'now' => new external_value(PARAM_TEXT, 'Plain words for now'),
            'after' => new external_value(PARAM_TEXT, 'Plain words after the change'),
            'conflict' => new external_value(PARAM_BOOL, 'Changed in Moodle since loaded'),
            'refused' => new external_value(PARAM_TEXT, 'Why it cannot be written, empty when it can'),
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'lose' => new external_value(PARAM_INT, 'Learners who lose access'),
            'gain' => new external_value(PARAM_INT, 'Learners who gain access'),
            'sampled' => new external_value(PARAM_BOOL, 'Counts are from a sample'),
            'keep' => new external_value(PARAM_BOOL, 'Learners keep the access they have'),
        ]);
    }

    /**
     * Result of apply or undo.
     *
     * @return external_single_structure
     */
    public static function result(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Path id, set when a path was saved', VALUE_OPTIONAL),
            'revisionid' => new external_value(PARAM_INT, 'Revision, 0 when nothing changed'),
            'applied' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Changed target')),
            'skipped' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Target changed in Moodle, left')),
        ]);
    }

    /**
     * Cleans a result for return.
     *
     * @param array $result Applier result
     * @return array
     */
    public static function clean_result(array $result): array {
        $clean = ['revisionid' => (int) $result['revisionid'], 'applied' => array_map('strval', $result['applied']),
            'skipped' => array_map('strval', $result['skipped'])];
        return isset($result['id']) ? ['id' => (int) $result['id']] + $clean : $clean;
    }
}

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
 * Registry of target writers.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

/**
 * Writers by kind; a new thing to write is one more writer here.
 */
final class writer_registry {
    /** @var target_writer[] Writers by kind. */
    private array $writers = [];

    /**
     * Builds a registry.
     *
     * @param target_writer[] $writers Writers
     */
    public function __construct(array $writers = []) {
        foreach ($writers as $writer) {
            $this->add($writer);
        }
    }

    /**
     * The writers of one course's restrictions.
     *
     * @param \local_flow\course\course_port $port Course port
     * @return self
     */
    public static function course(\local_flow\course\course_port $port): self {
        return new self([new availability_section($port), new availability_cm($port)]);
    }

    /**
     * The writers of a path: course dates, cohort enrolment, the lock on later courses.
     *
     * @param \local_flow\path\completion_port $completion Completion port
     * @param \local_flow\path\enrolment_port $enrolment Enrolment port
     * @return self
     */
    public static function path(\local_flow\path\completion_port $completion, \local_flow\path\enrolment_port $enrolment): self {
        return new self([new course_field($completion), new enrol_instance($enrolment), new lock_instance(port: $enrolment)]);
    }

    /**
     * Adds a writer.
     *
     * @param target_writer $writer Writer
     * @return self
     */
    public function add(target_writer $writer): self {
        $this->writers[$writer->kind()] = $writer;
        return $this;
    }

    /**
     * Whether a kind has a writer; kinds of older versions have none.
     *
     * @param string $kind Kind
     * @return bool
     */
    public function has(string $kind): bool {
        return isset($this->writers[$kind]);
    }

    /**
     * The writer of a kind.
     *
     * @param string $kind Kind
     * @return target_writer
     */
    public function get(string $kind): target_writer {
        if (!isset($this->writers[$kind])) {
            throw new \coding_exception('No writer for ' . $kind);
        }
        return $this->writers[$kind];
    }
}

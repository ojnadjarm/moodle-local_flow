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
 * One change Path flow would make in Moodle.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

/**
 * A write the planner proposes: target, before, after, plain words, conflict and impact.
 */
final class planned_write {
    /**
     * Builds a planned write.
     *
     * @param string $kind Target writer kind
     * @param int $targetid Target id
     * @param string $label What it is, e.g. the activity or course name
     * @param string|null $before Serialized state now
     * @param string|null $after Serialized state wanted
     * @param string $nowwords Plain words for now
     * @param string $afterwords Plain words for after
     * @param bool $conflict Changed in Moodle since the editor loaded it
     * @param int $courseid Course the target lives in
     * @param int $lose Learners who lose access
     * @param int $gain Learners who gain access
     * @param bool $sampled Impact counted on a sample
     * @param string $refused Why Moodle would not keep it, empty when it would
     * @param bool $keep Learners keep access though the change would not give it to them
     */
    public function __construct(
        /** @var string Kind. */
        public readonly string $kind,
        /** @var int Target id. */
        public readonly int $targetid,
        /** @var string Label. */
        public readonly string $label,
        /** @var string|null Before. */
        public readonly ?string $before,
        /** @var string|null After. */
        public readonly ?string $after,
        /** @var string Words now. */
        public readonly string $nowwords = '',
        /** @var string Words after. */
        public readonly string $afterwords = '',
        /** @var bool Conflict. */
        public readonly bool $conflict = false,
        /** @var int Course id. */
        public readonly int $courseid = 0,
        /** @var int Lose access. */
        public readonly int $lose = 0,
        /** @var int Gain access. */
        public readonly int $gain = 0,
        /** @var bool Sampled. */
        public readonly bool $sampled = false,
        /** @var string Why it cannot be written, empty when it can. */
        public readonly string $refused = '',
        /** @var bool Learners keep access. */
        public readonly bool $keep = false,
    ) {
    }

    /**
     * Key of the target.
     *
     * @return string
     */
    public function key(): string {
        return $this->kind . ':' . $this->targetid;
    }

    /**
     * Copy with impact counts.
     *
     * @param int $lose Lose access
     * @param int $gain Gain access
     * @param bool $sampled Sampled
     * @return self
     */
    public function with_impact(int $lose, int $gain, bool $sampled): self {
        return new self(
            $this->kind,
            $this->targetid,
            $this->label,
            $this->before,
            $this->after,
            $this->nowwords,
            $this->afterwords,
            $this->conflict,
            $this->courseid,
            $lose,
            $gain,
            $sampled,
            $this->refused
        );
    }

    /**
     * Copy that tells learners keep the access they have.
     *
     * @return self
     */
    public function with_keep(): self {
        return new self(...['keep' => true] + get_object_vars($this));
    }

    /**
     * Array form for web services.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'kind' => $this->kind, 'targetid' => $this->targetid, 'label' => $this->label, 'now' => $this->nowwords,
            'after' => $this->afterwords, 'conflict' => $this->conflict, 'courseid' => $this->courseid,
            'lose' => $this->lose, 'gain' => $this->gain, 'sampled' => $this->sampled, 'refused' => $this->refused,
            'keep' => $this->keep,
        ];
    }
}

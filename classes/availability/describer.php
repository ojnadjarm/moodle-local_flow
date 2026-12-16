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
 * Gates in plain words.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\gate;
use local_flow\model\source;

/**
 * Describes gates the way the editor and Review speak: no Moodle jargon.
 */
final class describer {
    /**
     * Builds a describer.
     *
     * @param array<string, string> $names Step key => name
     */
    public function __construct(
        /** @var array<string, string> Names. */
        private readonly array $names = [],
    ) {
    }

    /**
     * One sentence for a step's gates.
     *
     * @param gate[] $gates Gates
     * @return string
     */
    public function gates(array $gates): string {
        $parts = array_map(fn(gate $g) => $this->gate($g), writer::canonical(array_values(array_filter(
            $gates,
            fn(gate $g) => !in_array($g->type, [gate::STARTS, gate::ENDS], true)
        ))));
        if (!$parts) {
            return get_string('words:open', 'local_flow');
        }
        $text = implode(', ', $parts);
        return \core_text::strtoupper(\core_text::substr($text, 0, 1)) . \core_text::substr($text, 1);
    }

    /**
     * Words for one gate.
     *
     * @param gate $gate Gate
     * @return string
     */
    public function gate(gate $gate): string {
        $hidden = $gate->show ? '' : ' ' . get_string('words:hidden', 'local_flow');
        $text = match ($gate->type) {
            gate::AFTER => $this->after($gate),
            gate::OPENS => get_string('words:opens', 'local_flow', $this->date($gate)),
            gate::CLOSES => get_string('words:closes', 'local_flow', $this->date($gate)),
            gate::ONLYFOR => get_string('words:onlyfor', 'local_flow', $this->group($gate)),
            gate::INORDER => get_string('words:inorder', 'local_flow'),
            gate::BROKEN => get_string('words:broken', 'local_flow'),
            gate::STARTS => get_string('words:starts', 'local_flow', userdate($gate->time, get_string('strftimedate'))),
            gate::ENDS => get_string('words:ends', 'local_flow', userdate($gate->time, get_string('strftimedate'))),
            default => get_string('words:custom', 'local_flow'),
        };
        return $text . $hidden;
    }

    /**
     * Words for an after gate.
     *
     * @param gate $gate After gate
     * @return string
     */
    private function after(gate $gate): string {
        $names = array_map(fn(source $s) => $this->name($s), $gate->sources);
        $what = count($names) > 1 ? get_string('words:anyof', 'local_flow', implode(', ', $names)) : $names[0];
        $mode = $gate->mode === gate::SCORE ? 'score' : $gate->mode;
        return get_string('words:after' . $mode, 'local_flow', (object) ['what' => $what, 'min' => format_float(
            (float) $gate->min,
            -1
        )]);
    }

    /**
     * Name of a source.
     *
     * @param source $source Source
     * @return string
     */
    private function name(source $source): string {
        if ($source->kind === source::PREVIOUS) {
            return get_string('words:previous', 'local_flow');
        }
        $name = $this->names[$source->key()] ?? get_string('words:missing', 'local_flow');
        return '“' . $name . '”';
    }

    /**
     * Date of a gate, with its meaning when relative.
     *
     * @param gate $gate Gate
     * @return string
     */
    private function date(gate $gate): string {
        $date = userdate((int) $gate->time, get_string('strftimedatetimeshort'));
        if (($gate->meaning['rel'] ?? '') === compiler::COURSESTART) {
            return get_string('words:relative', 'local_flow', (object) ['date' => $date, 'days' => $gate->meaning['days']]);
        }
        return $date;
    }

    /**
     * Group or grouping name.
     *
     * @param gate $gate Only-for gate
     * @return string
     */
    private function group(gate $gate): string {
        if (!$gate->targetid) {
            return get_string('words:anygroup', 'local_flow');
        }
        $name = $gate->target === 'group' ? groups_get_group_name($gate->targetid) : groups_get_grouping_name($gate->targetid);
        return '“' . ($name ?: get_string('words:missing', 'local_flow')) . '”';
    }
}

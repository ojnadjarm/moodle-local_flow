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
 * Compiles semantic gates into what core can hold, and back.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\source;
use local_flow\model\step;

/**
 * "In order" becomes "after the previous activity" on each activity; relative dates become absolute; reading back
 * restores the meaning, or flags the step when Moodle moved under it.
 */
final class compiler {
    /** @var string Meaning key for a date relative to the course start. */
    public const COURSESTART = 'coursestart';

    /** @var int Seconds per day. */
    private const DAY = 86400;

    /**
     * Gates per target ("section:ID", "cm:ID") as core should hold them.
     *
     * @param flow $flow Course flow
     * @param lookup $lookup Course facts
     * @return array<string, gate[]>
     */
    public function compile(flow $flow, lookup $lookup): array {
        $targets = [];
        foreach ($flow->steps() as $key => $step) {
            $targets[$key] = array_map(fn(gate $g) => $this->absolute($g, $lookup), $step->gates);
        }
        foreach ($flow->steps() as $step) {
            if ($step->kind !== step::SECTION || !$step->gates_of(gate::INORDER)) {
                continue;
            }
            $show = $step->gates_of(gate::INORDER)[0]->show;
            $cmids = $lookup->tracked_by_section()[$step->instanceid] ?? [];
            foreach (array_slice($cmids, 1) as $cmid) {
                $key = 'cm:' . $cmid;
                $targets[$key] = array_merge($targets[$key] ?? [], [gate::after(
                    [new source(source::PREVIOUS, 0)],
                    gate::DONE,
                    null,
                    $show
                )]);
            }
        }
        return $targets;
    }

    /**
     * Settings a step stores so its compiled gates read back with their meaning.
     *
     * @param step $step Step
     * @return array
     */
    public static function meanings(step $step): array {
        $settings = [];
        foreach ($step->gates as $gate) {
            if ($gate->meaning && in_array($gate->type, [gate::OPENS, gate::CLOSES], true)) {
                $settings['meanings'][$gate->type] = $gate->meaning;
            }
            if ($gate->type === gate::AFTER && count($gate->sources) === 1 && $gate->sources[0]->kind === source::SECTION) {
                $settings['sections'][] = $gate->sources[0]->id;
            }
        }
        return $settings;
    }

    /**
     * Steps' gates from what core holds, with the stored meanings.
     *
     * @param array<string, string|null> $json Core JSON per target key
     * @param array<string, array> $stored Step settings per target key
     * @param lookup $lookup Course facts
     * @param reader|null $reader Reader
     * @return array<string, array{gates: gate[], needsupdate: bool}>
     */
    public function decompile(array $json, array $stored, lookup $lookup, ?reader $reader = null): array {
        $reader = $reader ?? new reader();
        $result = [];
        foreach ($json as $key => $value) {
            $settings = $stored[$key] ?? [];
            $gates = $reader->read($value, $lookup, $settings['sections'] ?? []);
            [$gates, $needsupdate] = $this->relift($gates, $settings['sections'] ?? [], $lookup);
            foreach ($gates as $i => $gate) {
                $meaning = $settings['meanings'][$gate->type] ?? null;
                if (!$meaning) {
                    continue;
                }
                if ($this->absolute($gate->with_meaning($meaning), $lookup)->time === $gate->time) {
                    $gates[$i] = $gate->with_meaning($meaning);
                } else {
                    $needsupdate = true;
                }
            }
            $result[$key] = ['gates' => $gates, 'needsupdate' => $needsupdate];
        }
        return $this->lift_inorder($result, $lookup);
    }

    /**
     * A section-done source whose section gained activities reads back as that section again, flagged.
     *
     * @param gate[] $gates Read gates
     * @param int[] $hints Sections the step was compiled from
     * @param lookup $lookup Course facts
     * @return array{0: gate[], 1: bool}
     */
    private function relift(array $gates, array $hints, lookup $lookup): array {
        $drift = false;
        $tracked = $lookup->tracked_by_section();
        foreach ($hints as $sectionid) {
            $at = [];
            foreach ($gates as $i => $gate) {
                if ($gate->type !== gate::AFTER) {
                    continue;
                }
                $source = $gate->sources[0];
                if ($source->kind === source::SECTION && $source->id === (int) $sectionid) {
                    continue 2;
                }
                if (
                    $gate->mode === gate::DONE && count($gate->sources) === 1 && $source->kind === source::CM
                        && in_array($source->id, $tracked[$sectionid] ?? [])
                ) {
                    $at[] = $i;
                }
            }
            if (!$at || count($at) >= count($tracked[$sectionid] ?? [])) {
                continue;
            }
            $show = $gates[$at[0]]->show;
            foreach (array_slice($at, 1) as $i) {
                unset($gates[$i]);
            }
            $gates[$at[0]] = gate::after([new source(source::SECTION, (int) $sectionid)], gate::DONE, null, $show);
            $gates = array_values($gates);
            $drift = true;
        }
        return [$gates, $drift];
    }

    /**
     * A gate with its relative time made absolute.
     *
     * @param gate $gate Gate
     * @param lookup $lookup Course facts
     * @return gate
     */
    private function absolute(gate $gate, lookup $lookup): gate {
        if (($gate->meaning['rel'] ?? '') !== self::COURSESTART) {
            return $gate;
        }
        $time = $lookup->course_start() + (int) $gate->meaning['days'] * self::DAY;
        $make = $gate->type === gate::OPENS ? 'opens' : 'closes';
        return gate::$make($time, $gate->show, $gate->meaning);
    }

    /**
     * Sections whose activities each wait for the previous one get one "in order" gate.
     *
     * @param array $result Per target gates
     * @param lookup $lookup Course facts
     * @return array
     */
    private function lift_inorder(array $result, lookup $lookup): array {
        $isprevious = fn(gate $g) => $g->type === gate::AFTER && $g->sources[0]->kind === source::PREVIOUS;
        foreach ($lookup->tracked_by_section() as $sectionid => $cmids) {
            $rest = array_slice($cmids, 1);
            if (!$rest) {
                continue;
            }
            $shows = [];
            foreach ($rest as $cmid) {
                $found = array_values(array_filter($result['cm:' . $cmid]['gates'] ?? [], $isprevious));
                if (!$found) {
                    continue 2;
                }
                $shows[] = $found[0]->show;
            }
            foreach ($rest as $cmid) {
                $key = 'cm:' . $cmid;
                $result[$key]['gates'] = array_values(array_filter($result[$key]['gates'], fn($g) => !$isprevious($g)));
            }
            $key = 'section:' . $sectionid;
            $result[$key] = $result[$key] ?? ['gates' => [], 'needsupdate' => false];
            $result[$key]['gates'][] = gate::inorder(!in_array(false, $shows, true));
        }
        return $result;
    }
}

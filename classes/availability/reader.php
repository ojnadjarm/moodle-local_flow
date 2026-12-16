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
 * Reads core availability JSON into gates.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use local_flow\model\gate;
use local_flow\model\source;

/**
 * Core JSON to gates; anything the flow cannot express becomes a custom gate kept byte-equal.
 */
final class reader {
    /** @var string Meaning of a custom gate that holds the whole tree. */
    public const WHOLE = 'whole';

    /** @var mapper_registry Mappers. */
    private mapper_registry $registry;

    /**
     * Builds a reader.
     *
     * @param mapper_registry|null $registry Mappers, default the core ones
     */
    public function __construct(?mapper_registry $registry = null) {
        $this->registry = $registry ?? mapper_registry::default();
    }

    /**
     * Reads one section's or activity's availability.
     *
     * @param string|null $json Core availability JSON
     * @param lookup $lookup Course facts
     * @param int[] $sectionhints Sections to show as "after section" even with one tracked activity
     * @return gate[]
     */
    public function read(?string $json, lookup $lookup, array $sectionhints = []): array {
        if ($json === null || trim($json) === '') {
            return [];
        }
        $tree = json_decode($json);
        if (!is_object($tree) || !isset($tree->op) || !isset($tree->c) || !is_array($tree->c)) {
            return [$this->whole($json)];
        }
        if ($tree->op === '&' && isset($tree->showc) && count($tree->showc) === count($tree->c)) {
            $gates = [];
            foreach ($tree->c as $i => $child) {
                $gates[] = $this->read_child($child, $lookup)->with_show((bool) $tree->showc[$i]);
            }
            return $this->lift_sections($gates, $lookup, $sectionhints);
        }
        if ($tree->op === '|' && isset($tree->show)) {
            $any = $this->read_any($tree->c, $lookup);
            if ($any) {
                return [$any->with_show((bool) $tree->show)];
            }
        }
        return [$this->whole(json_encode($tree))];
    }

    /**
     * A custom gate holding a whole tree.
     *
     * @param string $json Tree JSON
     * @return gate
     */
    private function whole(string $json): gate {
        return gate::custom($json)->with_meaning([self::WHOLE => true]);
    }

    /**
     * Reads one child of a root AND.
     *
     * @param mixed $child Decoded child
     * @param lookup $lookup Course facts
     * @return gate
     */
    private function read_child($child, lookup $lookup): gate {
        if (is_object($child) && isset($child->type)) {
            $gate = $this->registry->for_type((string) $child->type)?->read($child, $lookup);
            return $gate ?? gate::custom(json_encode($child));
        }
        if (is_object($child) && ($child->op ?? '') === '|' && is_array($child->c ?? null)) {
            $any = $this->read_any($child->c, $lookup);
            if ($any) {
                return $any;
            }
        }
        return gate::custom(json_encode($child));
    }

    /**
     * Reads an OR of completion and grade leaves as one "after any of" gate, or null.
     *
     * @param array $children Decoded children
     * @param lookup $lookup Course facts
     * @return gate|null
     */
    private function read_any(array $children, lookup $lookup): ?gate {
        $sources = [];
        $first = null;
        foreach ($children as $child) {
            if (!is_object($child) || !in_array($child->type ?? '', ['completion', 'grade'], true)) {
                return null;
            }
            $gate = $this->registry->for_type($child->type)?->read($child, $lookup);
            if (!$gate || $gate->type !== gate::AFTER) {
                return null;
            }
            if ($first && ($first->mode !== $gate->mode || $first->min !== $gate->min)) {
                return null;
            }
            $first = $first ?? $gate;
            $sources = array_merge($sources, $gate->sources);
        }
        return $first ? gate::after($sources, $first->mode, $first->min) : null;
    }

    /**
     * Replaces "done" gates covering every tracked activity of a section with one "after section" gate.
     *
     * @param gate[] $gates Gates in order
     * @param lookup $lookup Course facts
     * @param int[] $hints Sections lifted even with one tracked activity
     * @return gate[]
     */
    private function lift_sections(array $gates, lookup $lookup, array $hints): array {
        $single = [];
        foreach ($gates as $i => $gate) {
            if (
                $gate->type === gate::AFTER && $gate->mode === gate::DONE && count($gate->sources) === 1
                    && $gate->sources[0]->kind === source::CM
            ) {
                $single[$gate->sources[0]->id] = $i;
            }
        }
        foreach ($lookup->tracked_by_section() as $sectionid => $cmids) {
            if (!$cmids || (count($cmids) < 2 && !in_array($sectionid, $hints))) {
                continue;
            }
            $at = [];
            foreach ($cmids as $cmid) {
                if (!isset($single[$cmid])) {
                    continue 2;
                }
                $at[] = $single[$cmid];
            }
            $shows = array_unique(array_map(fn($i) => $gates[$i]->show, $at));
            if (count($shows) !== 1) {
                continue;
            }
            $first = min($at);
            foreach ($at as $i) {
                unset($single[$gates[$i]->sources[0]->id]);
                if ($i !== $first) {
                    $gates[$i] = null;
                }
            }
            $gates[$first] = gate::after([new source(source::SECTION, (int) $sectionid)], gate::DONE, null, reset($shows));
        }
        return array_values(array_filter($gates));
    }
}

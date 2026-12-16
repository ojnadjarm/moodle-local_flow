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
 * Writes gates as core availability JSON.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\availability;

use core_availability\tree;
use local_flow\model\gate;
use local_flow\model\source;

/**
 * Gates to core JSON through core's builders; custom subtrees go back byte-equal.
 */
final class writer {
    /** @var mapper_registry Mappers. */
    private mapper_registry $registry;

    /**
     * Builds a writer.
     *
     * @param mapper_registry|null $registry Mappers, default the core ones
     */
    public function __construct(?mapper_registry $registry = null) {
        $this->registry = $registry ?? mapper_registry::default();
    }

    /**
     * Gates in the order they are written: flow gates by type, then hand-made ones as they were.
     *
     * @param gate[] $gates Gates
     * @return gate[]
     */
    public static function canonical(array $gates): array {
        $own = array_values(array_filter($gates, fn(gate $g) => !$g->is_opaque()));
        $rank = array_flip(gate::ORDER);
        usort($own, fn(gate $a, gate $b) => $rank[$a->type] <=> $rank[$b->type]);
        return array_merge($own, array_values(array_filter($gates, fn(gate $g) => $g->is_opaque())));
    }

    /**
     * Core JSON for the gates of one section or activity; null when nothing is left.
     *
     * @param gate[] $gates Gates
     * @param lookup $lookup Course facts
     * @return string|null
     */
    public function write(array $gates, lookup $lookup): ?string {
        $gates = array_values(array_filter($gates, fn(gate $g) => !in_array(
            $g->type,
            [gate::INORDER, gate::STARTS, gate::ENDS],
            true
        )));
        if (count($gates) === 1 && $gates[0]->type === gate::CUSTOM && !empty($gates[0]->meaning[reader::WHOLE])) {
            $whole = json_decode($gates[0]->json);
            new tree($whole, true);
            return json_encode($whole);
        }
        $children = [];
        $showc = [];
        foreach (self::canonical($gates) as $gate) {
            foreach ($this->children($gate, $lookup) as $child) {
                $children[] = $child;
                $showc[] = $gate->show;
            }
        }
        if (!$children) {
            return null;
        }
        $root = tree::get_root_json($children, tree::OP_AND, $showc);
        new tree($root, true);
        return json_encode($root);
    }

    /**
     * Root children for one gate.
     *
     * @param gate $gate Gate
     * @param lookup $lookup Course facts
     * @return \stdClass[]
     */
    private function children(gate $gate, lookup $lookup): array {
        if ($gate->is_opaque()) {
            return [json_decode($gate->json)];
        }
        if ($gate->type !== gate::AFTER) {
            return [$this->leaf($gate, null, $lookup)];
        }
        if (count($gate->sources) === 1 && $gate->sources[0]->kind === source::SECTION) {
            return $this->section_leaves($gate, $gate->sources[0]->id, $lookup);
        }
        $leaves = [];
        foreach ($gate->sources as $source) {
            if ($source->kind === source::SECTION) {
                throw new \coding_exception('"After any of" cannot hold a whole section');
            }
            $leaves[] = $this->leaf($gate, $source, $lookup);
        }
        return count($leaves) === 1 ? $leaves : [tree::get_nested_json($leaves, tree::OP_OR)];
    }

    /**
     * One completion leaf per tracked activity of a section.
     *
     * @param gate $gate After gate
     * @param int $sectionid Section id
     * @param lookup $lookup Course facts
     * @return \stdClass[]
     */
    private function section_leaves(gate $gate, int $sectionid, lookup $lookup): array {
        $cmids = $lookup->tracked_by_section()[$sectionid] ?? [];
        if (!$cmids) {
            throw new \moodle_exception('error:sectionnottracked', 'local_flow');
        }
        return array_map(fn(int $cmid) => $this->leaf(
            gate::after([new source(source::CM, $cmid)]),
            new source(source::CM, $cmid),
            $lookup
        ), $cmids);
    }

    /**
     * The first mapper's leaf for a gate.
     *
     * @param gate $gate Gate
     * @param source|null $source Source of an after gate
     * @param lookup $lookup Course facts
     * @return \stdClass
     */
    private function leaf(gate $gate, ?source $source, lookup $lookup): \stdClass {
        foreach ($this->registry->all() as $mapper) {
            $leaf = $mapper->write($gate, $source, $lookup);
            if ($leaf) {
                return $leaf;
            }
        }
        throw new \coding_exception('No mapper writes a ' . $gate->type . ' gate');
    }
}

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
 * A flow: a course's flow or a path of courses.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\model;

/**
 * Steps with their gates, and the suggested edges; after edges come from the gates.
 */
final class flow {
    /** @var string Inside one course. */
    public const SCOPE_COURSE = 'course';
    /** @var string A path across courses. */
    public const SCOPE_PATH = 'path';
    /** @var string No flow: the course is free. */
    public const MODE_FREE = 'free';
    /** @var string The flow is on. */
    public const MODE_GUIDED = 'guided';

    /** @var step[] Steps keyed by step key, in sort order. */
    private array $steps = [];

    /**
     * Builds a flow.
     *
     * @param string $scope course or path
     * @param step[] $steps Steps
     * @param edge[] $suggested Suggested edges
     * @param int $id Flow id, 0 when new
     * @param int $contextid Course or category context id
     * @param int $courseid Course id for course scope
     * @param string $name Name
     * @param string $mode free or guided
     * @param string $accesspolicy Course gate policy name
     * @param int $cohortid Cohort taking a path, 0 = people already in the courses
     * @param array $settings Shape and finished-when rule
     * @param bool $needsupdate Moodle changed under the flow
     */
    public function __construct(
        /** @var string Scope. */
        public readonly string $scope,
        array $steps = [],
        /** @var edge[] Suggested edges. */
        public readonly array $suggested = [],
        /** @var int Id. */
        public readonly int $id = 0,
        /** @var int Context id. */
        public readonly int $contextid = 0,
        /** @var int Course id. */
        public readonly int $courseid = 0,
        /** @var string Name. */
        public readonly string $name = '',
        /** @var string Mode. */
        public readonly string $mode = self::MODE_FREE,
        /** @var string Access policy. */
        public readonly string $accesspolicy = 'open',
        /** @var int Cohort id. */
        public readonly int $cohortid = 0,
        /** @var array Settings. */
        public readonly array $settings = [],
        /** @var bool Needs update. */
        public readonly bool $needsupdate = false,
    ) {
        if (!in_array($scope, [self::SCOPE_COURSE, self::SCOPE_PATH], true)) {
            throw new \InvalidArgumentException('Unknown scope ' . $scope);
        }
        if (!in_array($mode, [self::MODE_FREE, self::MODE_GUIDED], true)) {
            throw new \InvalidArgumentException('Unknown mode ' . $mode);
        }
        foreach ($steps as $step) {
            $allowed = $scope === self::SCOPE_PATH ? [step::COURSE] : [step::SECTION, step::CM];
            if (!in_array($step->kind, $allowed, true)) {
                throw new \InvalidArgumentException('A ' . $scope . ' flow cannot hold a ' . $step->kind . ' step');
            }
            if (isset($this->steps[$step->key()])) {
                throw new \InvalidArgumentException('Duplicate step ' . $step->key());
            }
            $this->steps[$step->key()] = $step;
        }
        uasort($this->steps, fn(step $a, step $b) => $a->sortorder <=> $b->sortorder);
    }

    /**
     * Steps in sort order, keyed by step key.
     *
     * @return step[]
     */
    public function steps(): array {
        return $this->steps;
    }

    /**
     * One step.
     *
     * @param string $key Step key
     * @return step|null
     */
    public function step(string $key): ?step {
        return $this->steps[$key] ?? null;
    }

    /**
     * Copy with a step added or replaced.
     *
     * @param step $step Step
     * @return self
     */
    public function with_step(step $step): self {
        $steps = $this->steps;
        $steps[$step->key()] = $step;
        return $this->with(['steps' => array_values($steps)]);
    }

    /**
     * Copy without a step; gates pointing at it lose that source.
     *
     * @param string $key Step key
     * @return self
     */
    public function without_step(string $key): self {
        $steps = [];
        foreach ($this->steps as $k => $step) {
            if ($k === $key) {
                continue;
            }
            $gates = [];
            foreach ($step->gates as $gate) {
                if ($gate->type !== gate::AFTER) {
                    $gates[] = $gate;
                    continue;
                }
                $sources = array_values(array_filter($gate->sources, fn(source $s) => $s->key() !== $key));
                if ($sources) {
                    $gates[] = gate::after($sources, $gate->mode, $gate->min, $gate->show);
                }
            }
            $steps[] = $step->with_gates($gates);
        }
        $suggested = array_values(array_filter($this->suggested, fn(edge $e) => $e->from !== $key && $e->to !== $key));
        return $this->with(['steps' => $steps, 'suggested' => $suggested]);
    }

    /**
     * Copy without a step; what waited for it waits for what it waited for.
     *
     * @param string $key Step key
     * @return self
     */
    public function around_step(string $key): self {
        $before = $this->steps[$key]->gates_of(gate::AFTER);
        $steps = [];
        foreach ($this->steps as $step) {
            $gates = [];
            foreach ($step->gates as $gate) {
                $others = array_filter($gate->sources, fn(source $s) => $s->key() !== $key);
                if (count($others) === count($gate->sources)) {
                    $gates[] = $gate;
                    continue;
                }
                foreach ($before as $earlier) {
                    $sources = [];
                    foreach (array_merge($others, $earlier->sources) as $source) {
                        $sources[$source->key()] = $source;
                    }
                    $gates[] = gate::after($sources, $gate->mode, $gate->min, $gate->show);
                }
            }
            $steps[] = $step->with_gates($gates);
        }
        return $this->with(['steps' => $steps])->without_step($key);
    }

    /**
     * Copy with some fields replaced.
     *
     * @param array $changes Field => value
     * @return self
     */
    public function with(array $changes): self {
        $f = [
            'scope' => $this->scope, 'steps' => array_values($this->steps), 'suggested' => $this->suggested,
            'id' => $this->id, 'contextid' => $this->contextid, 'courseid' => $this->courseid, 'name' => $this->name,
            'mode' => $this->mode, 'accesspolicy' => $this->accesspolicy, 'cohortid' => $this->cohortid,
            'settings' => $this->settings, 'needsupdate' => $this->needsupdate,
        ];
        foreach ($changes as $name => $value) {
            if (!array_key_exists($name, $f)) {
                throw new \InvalidArgumentException('Unknown flow field ' . $name);
            }
            $f[$name] = $value;
        }
        return new self(...$f);
    }

    /**
     * All edges: one per source of every after gate, then the suggested ones.
     *
     * @return edge[]
     */
    public function edges(): array {
        $edges = [];
        foreach ($this->steps as $key => $step) {
            foreach ($step->gates as $i => $gate) {
                if ($gate->type !== gate::AFTER) {
                    continue;
                }
                foreach ($gate->sources as $source) {
                    $edges[] = new edge($source->key(), $key, edge::AFTER, $gate->mode, $i);
                }
            }
        }
        return array_merge($edges, $this->suggested);
    }

    /**
     * Whether after edges between steps of this flow form a cycle.
     *
     * @return bool
     */
    public function has_cycle(): bool {
        $next = [];
        foreach ($this->edges() as $edge) {
            if ($edge->kind === edge::AFTER && isset($this->steps[$edge->from])) {
                $next[$edge->from][] = $edge->to;
            }
        }
        $state = [];
        $visit = function (string $key) use (&$visit, &$state, $next): bool {
            $state[$key] = 1;
            foreach ($next[$key] ?? [] as $to) {
                if (($state[$to] ?? 0) === 1 || (($state[$to] ?? 0) === 0 && $visit($to))) {
                    return true;
                }
            }
            $state[$key] = 2;
            return false;
        };
        foreach (array_keys($this->steps) as $key) {
            if (($state[$key] ?? 0) === 0 && $visit($key)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Plain array form.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'id' => $this->id, 'scope' => $this->scope, 'contextid' => $this->contextid, 'courseid' => $this->courseid,
            'name' => $this->name, 'mode' => $this->mode, 'accesspolicy' => $this->accesspolicy,
            'cohortid' => $this->cohortid, 'settings' => $this->settings, 'needsupdate' => $this->needsupdate,
            'steps' => array_values(array_map(fn(step $s) => $s->to_array(), $this->steps)),
            'suggested' => array_map(fn(edge $e) => $e->to_array(), $this->suggested),
        ];
    }

    /**
     * Builds a flow from its array form.
     *
     * @param array $data Array form
     * @return self
     */
    public static function from_array(array $data): self {
        return new self(
            (string) $data['scope'],
            array_map(fn($s) => step::from_array((array) $s), (array) ($data['steps'] ?? [])),
            array_map(
                fn($e) => new edge((string) $e['from'], (string) $e['to'], edge::SUGGESTED),
                (array) ($data['suggested'] ?? [])
            ),
            (int) ($data['id'] ?? 0),
            (int) ($data['contextid'] ?? 0),
            (int) ($data['courseid'] ?? 0),
            (string) ($data['name'] ?? ''),
            (string) ($data['mode'] ?? self::MODE_FREE),
            (string) ($data['accesspolicy'] ?? 'open'),
            (int) ($data['cohortid'] ?? 0),
            (array) ($data['settings'] ?? []),
            (bool) ($data['needsupdate'] ?? false),
        );
    }
}

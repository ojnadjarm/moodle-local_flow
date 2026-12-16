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
 * One step of a flow.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\model;

/**
 * A section, an activity or a course, with its gates and editor data.
 */
final class step {
    /** @var string A course section. */
    public const SECTION = 'section';
    /** @var string An activity. */
    public const CM = 'cm';
    /** @var string A course in a path. */
    public const COURSE = 'course';

    /**
     * Builds a step.
     *
     * @param string $kind section, cm or course
     * @param int $instanceid Section, course module or course id
     * @param gate[] $gates Gates, all must pass
     * @param string $label Editor label
     * @param float|null $x Canvas x
     * @param float|null $y Canvas y
     * @param array $settings Per-step settings (finished when, overrides)
     * @param string $hash Hash of the Moodle state last seen
     * @param bool $needsupdate Moodle changed under a compiled gate
     * @param int $sortorder Position in the flow
     */
    public function __construct(
        /** @var string Kind. */
        public readonly string $kind,
        /** @var int Instance id. */
        public readonly int $instanceid,
        /** @var gate[] Gates. */
        public readonly array $gates = [],
        /** @var string Label. */
        public readonly string $label = '',
        /** @var float|null X. */
        public readonly ?float $x = null,
        /** @var float|null Y. */
        public readonly ?float $y = null,
        /** @var array Settings. */
        public readonly array $settings = [],
        /** @var string Hash. */
        public readonly string $hash = '',
        /** @var bool Needs update. */
        public readonly bool $needsupdate = false,
        /** @var int Sort order. */
        public readonly int $sortorder = 0,
    ) {
        if (!in_array($kind, [self::SECTION, self::CM, self::COURSE], true)) {
            throw new \InvalidArgumentException('Unknown step kind ' . $kind);
        }
        foreach ($gates as $gate) {
            if (!$gate instanceof gate) {
                throw new \InvalidArgumentException('Gates must be gate objects');
            }
        }
    }

    /**
     * Unique key inside a flow.
     *
     * @return string
     */
    public function key(): string {
        return $this->kind . ':' . $this->instanceid;
    }

    /**
     * Copy with other gates.
     *
     * @param gate[] $gates Gates
     * @return self
     */
    public function with_gates(array $gates): self {
        return $this->with(['gates' => array_values($gates)]);
    }

    /**
     * Copy with some fields replaced.
     *
     * @param array $changes Field => value
     * @return self
     */
    public function with(array $changes): self {
        $f = get_object_vars($this);
        foreach ($changes as $name => $value) {
            if (!array_key_exists($name, $f)) {
                throw new \InvalidArgumentException('Unknown step field ' . $name);
            }
            $f[$name] = $value;
        }
        return new self(...$f);
    }

    /**
     * Gates of one type.
     *
     * @param string $type Gate type
     * @return gate[]
     */
    public function gates_of(string $type): array {
        return array_values(array_filter($this->gates, fn(gate $g) => $g->type === $type));
    }

    /**
     * Plain array form.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'kind' => $this->kind,
            'instanceid' => $this->instanceid,
            'gates' => array_map(fn(gate $g) => $g->to_array(), $this->gates),
            'label' => $this->label,
            'x' => $this->x,
            'y' => $this->y,
            'settings' => $this->settings,
            'hash' => $this->hash,
            'needsupdate' => $this->needsupdate,
            'sortorder' => $this->sortorder,
        ];
    }

    /**
     * Builds a step from its array form.
     *
     * @param array $data Array form
     * @return self
     */
    public static function from_array(array $data): self {
        return new self(
            (string) $data['kind'],
            (int) $data['instanceid'],
            array_map(fn($g) => gate::from_array((array) $g), (array) ($data['gates'] ?? [])),
            (string) ($data['label'] ?? ''),
            isset($data['x']) ? (float) $data['x'] : null,
            isset($data['y']) ? (float) $data['y'] : null,
            (array) ($data['settings'] ?? []),
            (string) ($data['hash'] ?? ''),
            (bool) ($data['needsupdate'] ?? false),
            (int) ($data['sortorder'] ?? 0),
        );
    }
}

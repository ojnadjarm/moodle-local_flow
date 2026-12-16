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
 * One gate on a step.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\model;

/**
 * A condition a step waits for; all gates of a step must pass.
 */
final class gate {
    /** @var string After one or more sources (several = any of). */
    public const AFTER = 'after';
    /** @var string Opens at a time. */
    public const OPENS = 'opens';
    /** @var string Closes at a time. */
    public const CLOSES = 'closes';
    /** @var string Only for a group or grouping. */
    public const ONLYFOR = 'onlyfor';
    /** @var string Activities of a section in order. */
    public const INORDER = 'inorder';
    /** @var string A hand-made rule kept as it is. */
    public const CUSTOM = 'custom';
    /** @var string A rule pointing at something that no longer exists. */
    public const BROKEN = 'broken';
    /** @var string A course starts. */
    public const STARTS = 'starts';
    /** @var string A course ends. */
    public const ENDS = 'ends';

    /** @var string Source done. */
    public const DONE = 'done';
    /** @var string Source passed. */
    public const PASSED = 'passed';
    /** @var string Source scored at least a percentage. */
    public const SCORE = 'score';
    /** @var string Course finished. */
    public const FINISHED = 'finished';

    /** @var string[] Order gates are written in. */
    public const ORDER = [self::AFTER, self::OPENS, self::CLOSES, self::ONLYFOR, self::INORDER, self::STARTS, self::ENDS];

    /**
     * Use the named constructors.
     *
     * @param string $type Gate type
     * @param source[] $sources After sources
     * @param string $mode After mode
     * @param float|null $min Minimum score percentage
     * @param int|null $time Unix time
     * @param string $target group or grouping for onlyfor
     * @param int $targetid Group or grouping id, 0 = any
     * @param bool $show Shown to learners before it opens
     * @param string $json Raw core subtree for custom and broken
     * @param array $meaning Semantic form of a compiled gate
     */
    private function __construct(
        /** @var string Type. */
        public readonly string $type,
        /** @var source[] Sources. */
        public readonly array $sources = [],
        /** @var string Mode. */
        public readonly string $mode = self::DONE,
        /** @var float|null Minimum. */
        public readonly ?float $min = null,
        /** @var int|null Time. */
        public readonly ?int $time = null,
        /** @var string Target. */
        public readonly string $target = '',
        /** @var int Target id. */
        public readonly int $targetid = 0,
        /** @var bool Show. */
        public readonly bool $show = true,
        /** @var string Raw json. */
        public readonly string $json = '',
        /** @var array Meaning of a compiled gate. */
        public readonly array $meaning = [],
    ) {
    }

    /**
     * After any of the sources.
     *
     * @param source[] $sources Sources
     * @param string $mode done, passed, score or finished
     * @param float|null $min Minimum percentage for score
     * @param bool $show Show before it opens
     * @return self
     */
    public static function after(array $sources, string $mode = self::DONE, ?float $min = null, bool $show = true): self {
        if (!$sources) {
            throw new \InvalidArgumentException('An after gate needs a source');
        }
        if (!in_array($mode, [self::DONE, self::PASSED, self::SCORE, self::FINISHED], true)) {
            throw new \InvalidArgumentException('Unknown mode ' . $mode);
        }
        if ($mode === self::SCORE && ($min === null || $min < 0 || $min > 100)) {
            throw new \InvalidArgumentException('A score gate needs a minimum from 0 to 100');
        }
        return new self(self::AFTER, array_values($sources), $mode, $mode === self::SCORE ? $min : null, null, '', 0, $show);
    }

    /**
     * Opens at a time.
     *
     * @param int $time Unix time
     * @param bool $show Show before it opens
     * @param array $meaning Semantic form, e.g. relative to course start
     * @return self
     */
    public static function opens(int $time, bool $show = true, array $meaning = []): self {
        return new self(self::OPENS, [], self::DONE, null, $time, '', 0, $show, '', $meaning);
    }

    /**
     * Closes at a time.
     *
     * @param int $time Unix time
     * @param bool $show Show after it closes
     * @param array $meaning Semantic form
     * @return self
     */
    public static function closes(int $time, bool $show = true, array $meaning = []): self {
        return new self(self::CLOSES, [], self::DONE, null, $time, '', 0, $show, '', $meaning);
    }

    /**
     * Only for a group or grouping.
     *
     * @param string $target group or grouping
     * @param int $targetid Id, 0 = any group
     * @param bool $show Show to others
     * @return self
     */
    public static function onlyfor(string $target, int $targetid, bool $show = true): self {
        if (!in_array($target, ['group', 'grouping'], true)) {
            throw new \InvalidArgumentException('Unknown target ' . $target);
        }
        return new self(self::ONLYFOR, [], self::DONE, null, null, $target, $targetid, $show);
    }

    /**
     * Activities of a section in order.
     *
     * @param bool $show Show locked activities
     * @return self
     */
    public static function inorder(bool $show = true): self {
        return new self(self::INORDER, [], self::DONE, null, null, '', 0, $show);
    }

    /**
     * A hand-made rule kept byte-equal.
     *
     * @param string $json Raw JSON subtree
     * @param bool $show Its showc flag
     * @return self
     */
    public static function custom(string $json, bool $show = true): self {
        return new self(self::CUSTOM, [], self::DONE, null, null, '', 0, $show, $json);
    }

    /**
     * A rule pointing at a missing activity.
     *
     * @param string $json Raw JSON subtree
     * @param bool $show Its showc flag
     * @return self
     */
    public static function broken(string $json, bool $show = true): self {
        return new self(self::BROKEN, [], self::DONE, null, null, '', 0, $show, $json);
    }

    /**
     * A course starts.
     *
     * @param int $time Unix time
     * @return self
     */
    public static function starts(int $time): self {
        return new self(self::STARTS, [], self::DONE, null, $time);
    }

    /**
     * A course ends.
     *
     * @param int $time Unix time
     * @return self
     */
    public static function ends(int $time): self {
        return new self(self::ENDS, [], self::DONE, null, $time);
    }

    /**
     * Copy with another show flag.
     *
     * @param bool $show Show flag
     * @return self
     */
    public function with_show(bool $show): self {
        return new self(
            $this->type,
            $this->sources,
            $this->mode,
            $this->min,
            $this->time,
            $this->target,
            $this->targetid,
            $show,
            $this->json,
            $this->meaning
        );
    }

    /**
     * Copy with a semantic form.
     *
     * @param array $meaning Meaning
     * @return self
     */
    public function with_meaning(array $meaning): self {
        return new self(
            $this->type,
            $this->sources,
            $this->mode,
            $this->min,
            $this->time,
            $this->target,
            $this->targetid,
            $this->show,
            $this->json,
            $meaning
        );
    }

    /**
     * Whether the gate is kept as Moodle wrote it.
     *
     * @return bool
     */
    public function is_opaque(): bool {
        return $this->type === self::CUSTOM || $this->type === self::BROKEN;
    }

    /**
     * Plain array form, stable for comparison and transport.
     *
     * @return array
     */
    public function to_array(): array {
        $data = ['type' => $this->type, 'show' => $this->show];
        if ($this->type === self::AFTER) {
            $data['sources'] = array_map(fn(source $s) => ['kind' => $s->kind, 'id' => $s->id], $this->sources);
            $data['mode'] = $this->mode;
            if ($this->min !== null) {
                $data['min'] = $this->min;
            }
        }
        if ($this->time !== null) {
            $data['time'] = $this->time;
        }
        if ($this->type === self::ONLYFOR) {
            $data['target'] = $this->target;
            $data['targetid'] = $this->targetid;
        }
        if ($this->is_opaque()) {
            $data['json'] = $this->json;
        }
        if ($this->meaning) {
            $data['meaning'] = $this->meaning;
        }
        return $data;
    }

    /**
     * Builds a gate from its array form.
     *
     * @param array $data Array form
     * @return self
     */
    public static function from_array(array $data): self {
        $show = (bool) ($data['show'] ?? true);
        $meaning = (array) ($data['meaning'] ?? []);
        $gate = match ($data['type'] ?? '') {
            self::AFTER => self::after(
                array_map(fn($s) => new source((string) $s['kind'], (int) $s['id']), (array) ($data['sources'] ?? [])),
                (string) ($data['mode'] ?? self::DONE),
                isset($data['min']) ? (float) $data['min'] : null,
                $show
            ),
            self::OPENS => self::opens((int) $data['time'], $show),
            self::CLOSES => self::closes((int) $data['time'], $show),
            self::ONLYFOR => self::onlyfor((string) $data['target'], (int) ($data['targetid'] ?? 0), $show),
            self::INORDER => self::inorder($show),
            self::CUSTOM => self::custom((string) $data['json'], $show),
            self::BROKEN => self::broken((string) $data['json'], $show),
            self::STARTS => self::starts((int) $data['time']),
            self::ENDS => self::ends((int) $data['time']),
            default => throw new \InvalidArgumentException('Unknown gate type'),
        };
        return $meaning ? $gate->with_meaning($meaning) : $gate;
    }

    /**
     * Whether two gates say the same.
     *
     * @param gate $other Other gate
     * @return bool
     */
    public function equals(gate $other): bool {
        return $this->to_array() == $other->to_array();
    }
}

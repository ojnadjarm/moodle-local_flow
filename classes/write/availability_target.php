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
 * Availability of sections and activities.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

use local_flow\availability\describer;
use local_flow\availability\reader;
use local_flow\availability\writer;
use local_flow\course\course_port;
use local_flow\model\gate;

/**
 * Writes one course's restrictions through its course port; compares by meaning, not bytes.
 */
abstract class availability_target implements target_writer {
    /** @var describer|null Describer with the course's names. */
    private ?describer $describer = null;

    /**
     * Builds the writer for one course.
     *
     * @param course_port $port Course port
     */
    public function __construct(
        /** @var course_port Course port. */
        protected readonly course_port $port,
    ) {
    }

    /**
     * Target key prefix in the course port.
     *
     * @return string
     */
    abstract protected function prefix(): string;

    #[\Override]
    public function current(int $targetid): ?string {
        return $this->port->current($this->prefix() . ':' . $targetid);
    }

    #[\Override]
    public function same(?string $a, ?string $b): bool {
        $reader = new reader();
        $canon = fn(?string $json) => array_map(
            fn(gate $g) => $g->to_array(),
            writer::canonical($reader->read($json, $this->port))
        );
        return $canon($a) === $canon($b);
    }

    #[\Override]
    public function write(int $targetid, ?string $data): void {
        $this->port->write($this->prefix() . ':' . $targetid, $data);
    }

    #[\Override]
    public function describe(int $targetid, ?string $data): string {
        if (!$this->describer) {
            $this->describer = new describer(array_column($this->port->targets(), 'name', 'key'));
        }
        return $this->describer->gates((new reader())->read($data, $this->port));
    }

    #[\Override]
    public function without_owned(int $targetid, ?string $current, array $owned): ?string {
        $mine = $owned['gates'] ?? [];
        $keep = array_filter((new reader())->read($current, $this->port), fn(gate $g) => !in_array($g->to_array(), $mine));
        return (new writer())->write($keep, $this->port);
    }

    #[\Override]
    public function owned_after(?string $before, ?string $after, array $owned): array {
        $reader = new reader();
        $was = array_map(fn(gate $g) => $g->to_array(), $reader->read($before, $this->port));
        $mine = $owned['gates'] ?? [];
        $gates = [];
        foreach ($reader->read($after, $this->port) as $gate) {
            $data = $gate->to_array();
            if (!$gate->is_opaque() && (!in_array($data, $was) || in_array($data, $mine))) {
                $gates[] = $data;
            }
        }
        return ['gates' => $gates];
    }

    #[\Override]
    public function owned_left(?string $state, array $owned): array {
        $now = array_map(fn(gate $g) => $g->to_array(), (new reader())->read($state, $this->port));
        $gates = array_values(array_filter($owned['gates'] ?? [], fn($g) => in_array($g, $now)));
        return $gates ? ['gates' => $gates] : [];
    }
}

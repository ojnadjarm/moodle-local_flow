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
 * The paths a learner takes.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\output;

use renderable;
use renderer_base;
use templatable;

/**
 * Each path's courses in order with a state chip, progress and one "Continue".
 */
class mypaths_page implements renderable, templatable {
    /**
     * Builds the page data.
     *
     * @param array[] $graphs Paths as path_reader::graph() returns them
     */
    public function __construct(
        /** @var array[] Paths as path_reader::graph() returns them. */
        private readonly array $graphs,
    ) {
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $chips = ['done' => 'bg-success text-white', 'upnext' => 'bg-primary text-white', 'open' => 'bg-info text-white',
            'waiting' => 'bg-secondary text-dark', 'locked' => 'bg-dark text-white'];
        $paths = [];
        foreach (array_filter($this->graphs, fn($graph) => $graph['steps']) as $graph) {
            $courses = [];
            foreach ($graph['steps'] as $step) {
                $locked = $step['state'] === 'waiting' && $step['enforced'];
                $label = $locked ? 'locked' : ($step['state'] === 'waiting' ? 'later' : $step['state']);
                $courses[] = [
                    'number' => $step['order'] + 1, 'name' => $step['name'], 'url' => $step['enter'] ? $step['url'] : '',
                    'state' => $step['state'], 'locked' => $locked,
                    'chip' => get_string('state:' . $label, 'local_flow'),
                    'chipclass' => $chips[$locked ? 'locked' : $step['state']],
                    'reason' => $step['reason'], 'progress' => $step['progress'], 'upnext' => $step['state'] === 'upnext',
                ];
            }
            $done = count(array_filter($graph['steps'], fn($s) => $s['state'] === 'done'));
            $total = count($graph['steps']);
            $paths[] = [
                'id' => $graph['id'], 'name' => $graph['name'], 'courses' => $courses,
                'anyorder' => !$graph['enforced'], 'inorder' => $graph['enforced'],
                'summary' => get_string('mypaths:summary', 'local_flow', ['done' => $done, 'total' => $total]),
                'progress' => $total ? (int) round(100 * $done / $total) : 0,
            ];
        }
        return ['paths' => $paths, 'haspaths' => (bool) $paths];
    }
}

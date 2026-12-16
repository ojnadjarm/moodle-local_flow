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
 * A learner's flow inside one course.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\course\moodle_course_adapter;
use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\store\flow_repository;

/**
 * Sections and activities with the user's state, from core availability and completion.
 */
final class student_graph {
    /**
     * The course flow for a user, or null when the course has no guided flow.
     *
     * @param int $courseid Course id
     * @param int $userid User id
     * @return array|null
     */
    public function build(int $courseid, int $userid): ?array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $stored = (new flow_repository())->for_course($courseid);
        if (!$stored || $stored->mode !== flow::MODE_GUIDED) {
            return null;
        }
        $flow = (new course_flow())->load(new moodle_course_adapter($courseid));
        $modinfo = get_fast_modinfo($courseid, $userid);
        $completion = new \completion_info($modinfo->get_course());
        $steps = [];
        foreach ($flow->steps() as $key => $step) {
            if ($step->kind === 'section') {
                $item = $modinfo->get_section_info_by_id($step->instanceid);
                $done = null;
            } else {
                $item = $modinfo->get_cm($step->instanceid);
                $done = $item->completion ? in_array(
                    $completion->get_data($item, false, $userid)->completionstate,
                    [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS]
                ) : null;
            }
            $shown = $item->uservisible || !empty($item->availableinfo);
            if (!$item->visible || !$shown) {
                continue;
            }
            $state = $done ? 'done' : ($item->uservisible ? 'open' : 'waiting');
            $reason = $item->uservisible ? '' : trim(preg_replace('/\s+/', ' ', strip_tags(
                \core_availability\info::format_info($item->availableinfo, $modinfo->get_course())
            )));
            $steps[$key] = ['kind' => $step->kind, 'id' => $step->instanceid, 'state' => $state, 'reason' => $reason,
                'opens' => $step->gates_of(gate::OPENS)[0]->time ?? null];
        }
        $edges = [];
        foreach ($flow->edges() as $edge) {
            if (isset($steps[$edge->from], $steps[$edge->to])) {
                $edges[] = ['from' => $edge->from, 'to' => $edge->to, 'kind' => $edge->kind];
            }
        }
        return ['steps' => array_values($steps), 'edges' => $edges];
    }
}

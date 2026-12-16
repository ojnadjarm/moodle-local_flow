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
 * Revisions: one per apply or undo.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\store;

/**
 * Stores the before and after of every write, keeps the last revisions per flow.
 */
final class revision_repository {
    /** @var int Revisions kept per flow. */
    public const KEEP = 20;

    /**
     * Adds a revision with its items.
     *
     * @param int $flowid Flow id
     * @param int $userid User
     * @param string $summary Plain words
     * @param array $items Each ['kind' => , 'targetid' => , 'before' => ?string, 'after' => ?string]
     * @return int Revision id
     */
    public function add(int $flowid, int $userid, string $summary, array $items): int {
        global $DB;
        $id = $DB->insert_record('local_flow_revision', ['flowid' => $flowid, 'userid' => $userid, 'timecreated' => time(),
            'summary' => $summary, 'undone' => 0]);
        foreach ($items as $item) {
            $DB->insert_record('local_flow_rev_item', ['revisionid' => $id, 'kind' => $item['kind'],
                'targetid' => $item['targetid'], 'databefore' => $item['before'], 'dataafter' => $item['after']]);
        }
        $this->trim($flowid);
        return $id;
    }

    /**
     * The last applied revision that is not undone, or null.
     *
     * @param int $flowid Flow id
     * @return \stdClass|null
     */
    public function last_applied(int $flowid): ?\stdClass {
        global $DB;
        $rows = $DB->get_records('local_flow_revision', ['flowid' => $flowid, 'undone' => 0], 'id DESC', '*', 0, 1);
        $row = reset($rows);
        return $row ?: null;
    }

    /**
     * Items of a revision.
     *
     * @param int $revisionid Revision id
     * @return \stdClass[]
     */
    public function items(int $revisionid): array {
        global $DB;
        return array_values($DB->get_records('local_flow_rev_item', ['revisionid' => $revisionid], 'id'));
    }

    /**
     * Marks a revision undone.
     *
     * @param int $revisionid Revision id
     */
    public function mark_undone(int $revisionid): void {
        global $DB;
        $DB->set_field('local_flow_revision', 'undone', 1, ['id' => $revisionid]);
    }

    /**
     * History of a flow, newest first.
     *
     * @param int $flowid Flow id
     * @return \stdClass[]
     */
    public function history(int $flowid): array {
        global $DB;
        return array_values($DB->get_records('local_flow_revision', ['flowid' => $flowid], 'id DESC', '*', 0, self::KEEP));
    }

    /**
     * Drops revisions beyond the kept count.
     *
     * @param int $flowid Flow id
     */
    private function trim(int $flowid): void {
        global $DB;
        $old = array_keys($DB->get_records('local_flow_revision', ['flowid' => $flowid], 'id DESC', 'id', self::KEEP));
        if ($old) {
            $DB->delete_records_list('local_flow_rev_item', 'revisionid', $old);
            $DB->delete_records_list('local_flow_revision', 'id', $old);
        }
    }
}

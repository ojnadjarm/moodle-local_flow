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
 * What Path flow wrote and still owns.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\store;

/**
 * One row per Moodle object a flow wrote, by kind, with the hash of what it wrote.
 */
final class owned_ledger {
    /**
     * Records or refreshes ownership.
     *
     * @param int $flowid Flow id
     * @param string $kind Target writer kind
     * @param int $targetid Target id
     * @param string $datahash Hash of what was written
     * @param int $revisionid Revision that wrote it
     * @param array $data What the flow wrote, to remove it later
     */
    public function own(int $flowid, string $kind, int $targetid, string $datahash, int $revisionid, array $data = []): void {
        global $DB;
        $record = ['flowid' => $flowid, 'kind' => $kind, 'targetid' => $targetid];
        $existing = $DB->get_record('local_flow_owned', $record);
        $record += ['datahash' => $datahash, 'revisionid' => $revisionid, 'ownerdata' => json_encode($data)];
        if ($existing) {
            $record['id'] = $existing->id;
            $DB->update_record('local_flow_owned', $record);
        } else {
            $DB->insert_record('local_flow_owned', $record);
        }
    }

    /**
     * Forgets one owned object.
     *
     * @param int $flowid Flow id
     * @param string $kind Kind
     * @param int $targetid Target id
     */
    public function disown(int $flowid, string $kind, int $targetid): void {
        global $DB;
        $DB->delete_records('local_flow_owned', ['flowid' => $flowid, 'kind' => $kind, 'targetid' => $targetid]);
    }

    /**
     * The ownership row of one object, or null.
     *
     * @param int $flowid Flow id
     * @param string $kind Kind
     * @param int $targetid Target id
     * @return \stdClass|null
     */
    public function get(int $flowid, string $kind, int $targetid): ?\stdClass {
        global $DB;
        $row = $DB->get_record('local_flow_owned', ['flowid' => $flowid, 'kind' => $kind, 'targetid' => $targetid]);
        if (!$row) {
            return null;
        }
        $row->ownerdata = (array) json_decode((string) $row->ownerdata, true);
        return $row;
    }

    /**
     * Everything a flow owns.
     *
     * @param int $flowid Flow id
     * @return \stdClass[]
     */
    public function all(int $flowid): array {
        global $DB;
        $rows = array_values($DB->get_records('local_flow_owned', ['flowid' => $flowid], 'id'));
        foreach ($rows as $row) {
            $row->ownerdata = (array) json_decode((string) $row->ownerdata, true);
        }
        return $rows;
    }

    /**
     * Owners of one object across flows.
     *
     * @param string $kind Kind
     * @param int $targetid Target id
     * @return \stdClass[]
     */
    public function owners(string $kind, int $targetid): array {
        global $DB;
        return array_values($DB->get_records('local_flow_owned', ['kind' => $kind, 'targetid' => $targetid]));
    }
}
